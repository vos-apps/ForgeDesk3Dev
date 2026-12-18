require('dotenv').config();

const crypto = require('crypto');
const fs = require('fs');
const path = require('path');
const express = require('express');
const net = require('net');
const { SerialPort } = require('serialport');
const { ReadlineParser } = require('@serialport/parser-readline');

// Single source of truth is package.json — bump it there on every bridge change
// and raise TigerBridgeClient::MIN_BRIDGE_VERSION in ForgeDesk when Laravel
// starts depending on new behaviour. Reported via GET /status so the app can
// tell when the Windows box is still running an old copy.
const VERSION = require('./package.json').version;

function envNumber(raw) {
  if (raw === undefined || raw === '') return null;
  const n = Number(raw);
  return Number.isFinite(n) ? n : null;
}

const app = express();
app.use(express.json());

const BRIDGE_PORT = process.env.BRIDGE_PORT || 9111;
const SERIAL_PATH = process.env.SERIAL_PORT || 'COM3';
const BAUD_RATE = parseInt(process.env.BAUD_RATE || '57600', 10);
const PRINTER_HOST = process.env.PRINTER_HOST || '192.168.1.50';
const PRINTER_PORT = parseInt(process.env.PRINTER_PORT || '9100', 10);
const BRIDGE_TOKEN = process.env.BRIDGE_TOKEN || '';
const MOCK_SERIAL = process.env.MOCK_SERIAL === 'true';
// Only used with MOCK_SERIAL — a real amp reports its own limits (D10/D11).
const MOCK_LIMIT_MIN = envNumber(process.env.MOCK_LIMIT_MIN);
const MOCK_LIMIT_MAX = envNumber(process.env.MOCK_LIMIT_MAX);
const ALLOWED_CLIENT_IPS = (process.env.ALLOWED_CLIENT_IPS || '')
  .split(',')
  .map((ip) => ip.trim())
  .filter(Boolean);

// --- auth --------------------------------------------------------------
//
// This service drives real hardware (a saw's stop position, a printer) for
// any client that can reach it over the LAN. BRIDGE_TOKEN is a long-lived
// shared secret: only the ForgeDesk instance configured with the matching
// TIGER_BRIDGE_TOKEN is allowed to issue commands. Without a token
// configured, this refuses to start rather than silently running open —
// there is no hardware-safe "no auth" mode.
if (!BRIDGE_TOKEN) {
  console.error(
    '[tiger-bridge] BRIDGE_TOKEN is not set. Refusing to start: without it, ' +
    'anyone on the network could move the saw or trigger the printer. ' +
    'Set BRIDGE_TOKEN in .env (see .env.example) to a long random value ' +
    'and configure the same value as TIGER_BRIDGE_TOKEN in ForgeDesk.'
  );
  process.exit(1);
}

function timingSafeEqual(a, b) {
  const bufA = Buffer.from(a);
  const bufB = Buffer.from(b);
  if (bufA.length !== bufB.length) {
    // still run a compare of matching length so this doesn't short-circuit
    // on length and leak timing info about the token's length.
    crypto.timingSafeEqual(bufA, bufA);
    return false;
  }
  return crypto.timingSafeEqual(bufA, bufB);
}

function requireToken(req, res, next) {
  const header = req.get('authorization') || '';
  const presented = header.startsWith('Bearer ') ? header.slice(7) : '';

  if (!presented || !timingSafeEqual(presented, BRIDGE_TOKEN)) {
    return res.status(401).json({ ok: false, error: 'missing or invalid bridge token' });
  }

  next();
}

// --- IP allowlist --------------------------------------------------------
//
// Second, independent layer on top of the token: even a request carrying a
// valid BRIDGE_TOKEN is rejected unless it comes from a source address in
// ALLOWED_CLIENT_IPS. In this deployment the only thing that ever calls the
// bridge over the network is the ForgeDesk app server (TigerBridgeClient),
// so this should normally be set to that single host's IP (or its /32,
// or a narrow CIDR if it's a small trusted subnet). Left unset, this layer
// is skipped and the token alone gates access — set ALLOWED_CLIENT_IPS as
// soon as the app server's IP is known.
//
// Only exact IPs and simple IPv4 CIDR ranges are supported — no DNS names
// (a spoofed/poisoned lookup would defeat the point of an IP check).

function normalizeIp(ip) {
  return ip && ip.startsWith('::ffff:') ? ip.slice(7) : ip;
}

function ipv4ToInt(ip) {
  const parts = ip.split('.').map(Number);
  if (parts.length !== 4 || parts.some((p) => !Number.isInteger(p) || p < 0 || p > 255)) {
    return null;
  }
  return ((parts[0] << 24) | (parts[1] << 16) | (parts[2] << 8) | parts[3]) >>> 0;
}

function ipMatches(clientIp, rule) {
  if (rule === clientIp) return true;

  if (rule.includes('/')) {
    const [rangeIp, prefixStr] = rule.split('/');
    const prefix = Number(prefixStr);
    const rangeInt = ipv4ToInt(rangeIp);
    const clientInt = ipv4ToInt(clientIp);
    if (rangeInt === null || clientInt === null || !Number.isInteger(prefix) || prefix < 0 || prefix > 32) {
      return false;
    }
    const mask = prefix === 0 ? 0 : (0xffffffff << (32 - prefix)) >>> 0;
    return (rangeInt & mask) === (clientInt & mask);
  }

  return false;
}

function requireAllowedIp(req, res, next) {
  if (ALLOWED_CLIENT_IPS.length === 0) {
    return next();
  }

  const clientIp = normalizeIp(req.socket.remoteAddress);

  if (!ALLOWED_CLIENT_IPS.some((rule) => ipMatches(clientIp, rule))) {
    console.warn(`[tiger-bridge] rejected request from disallowed IP ${clientIp}`);
    return res.status(403).json({ ok: false, error: 'source address not authorized' });
  }

  next();
}

// Not behind a reverse proxy — remoteAddress is the real peer, not a
// spoofable X-Forwarded-For header. If this ever moves behind one, trust
// proxy config and this check both need revisiting together.
app.set('trust proxy', false);

app.use(requireAllowedIp);
app.use(requireToken);

let port;
let parser;
let portReady = false;
let reconnectTimer = null;
let shuttingDown = false;

// Last confirmed stop position — set once sendMove() resolves (real or
// mocked), reported back via GET /status. Without this, ForgeDesk's
// wire:poll.10s status refresh has nothing but null to read every 10s,
// which stomps the position it set optimistically right after a move.
let lastPosition = null;
let lastPositionAt = null;

// Travel limits read from the amp's system data on connect (D10 = Lim Max,
// D11 = Lim Min — see docs/tigerstop-sdk/RS-232-TigerStop-Serial.md). null
// until read; while null, range checking is skipped and the amp's own
// ERR_MOVEMAX/ERR_MOVEMIN (EC=6/7) is the only guard.
let limitMin = null;
let limitMax = null;
let readingLimits = false;

// The amp answers one command at a time and replies carry no request id, so
// every serial exchange (moves, D queries) runs through this chain — a limits
// query can never interleave with a move's MGS/MGF acks.
let serialQueue = Promise.resolve();

function enqueueSerial(task) {
  const run = serialQueue.then(task, task);
  serialQueue = run.catch(() => {});
  return run;
}

// Own timestamped record of every serial exchange (commands sent, lines
// received), written next to server.js regardless of how the bridge was
// launched — the scheduled task's bridge.log only exists for that launch path.
// Needed to tell a corrupted command (e.g. a dropped digit) from a mechanical
// problem after the fact. Rotates once past 5 MB, keeping one previous file.
const SERIAL_LOG_DIR = path.join(__dirname, 'logs');
const SERIAL_LOG = path.join(SERIAL_LOG_DIR, 'serial.log');
const SERIAL_LOG_MAX = 5 * 1024 * 1024;

function serialLog(direction, text) {
  if (process.env.NODE_ENV === 'test') return;
  try {
    fs.mkdirSync(SERIAL_LOG_DIR, { recursive: true });
    if (fs.existsSync(SERIAL_LOG) && fs.statSync(SERIAL_LOG).size > SERIAL_LOG_MAX) {
      fs.renameSync(SERIAL_LOG, `${SERIAL_LOG}.1`);
    }
    fs.appendFileSync(SERIAL_LOG, `${new Date().toISOString()} ${direction} ${JSON.stringify(text)}\n`);
  } catch (e) {
    // logging must never get in the way of a move
  }
}

// --- TigerStop serial connection ------------------------------------------
// Protocol: plain ASCII, \r terminated. "MG<inches>\r" moves the stop.
// The amp replies "MGS <target>" (move started), position reports every ~0.3 s
// while moving, then "MGF <target>" (move finished). See "moving the stop".
// Requires TigerSET enabled on the amp (firmware v5.60+).

function connectSerial() {
  if (MOCK_SERIAL) {
    // No real TigerStop attached — skip opening a COM port entirely and
    // just pretend one is connected so /move can be exercised standalone.
    portReady = true;
    limitMin = MOCK_LIMIT_MIN;
    limitMax = MOCK_LIMIT_MAX;
    console.log('[tiger-bridge] MOCK_SERIAL enabled — no real COM port opened');
    return;
  }

  port = new SerialPort({ path: SERIAL_PATH, baudRate: BAUD_RATE }, (err) => {
    if (err) {
      console.error('[tiger-bridge] serial open failed:', err.message);
      portReady = false;
      if (!shuttingDown) reconnectTimer = setTimeout(connectSerial, 3000);
      return;
    }
    portReady = true;
    console.log(`[tiger-bridge] connected to TigerStop on ${SERIAL_PATH} @ ${BAUD_RATE}`);
    readLimits();
  });

  parser = port.pipe(new ReadlineParser({ delimiter: '\r' }));
  parser.on('data', (line) => serialLog('RX', line));
  parser.on('data', noteStray);

  port.on('close', () => {
    portReady = false;
    if (shuttingDown) return;
    console.warn('[tiger-bridge] serial port closed, retrying in 3s');
    reconnectTimer = setTimeout(connectSerial, 3000);
  });

  port.on('error', (e) => console.error('[tiger-bridge] serial error:', e.message));
}

if (require.main === module) {
  connectSerial();
}

// "D<index>\r" reads one system data item. The amp echoes the command ("d10")
// on its own line, then sends the value ("78.000"); a bad index comes back as
// "X EC=3 BAD INDEX".
function queryData(index) {
  return enqueueSerial(async () => {
    if (!portReady) throw new Error('serial port not connected');
    const reader = openReader();
    try {
      await writeCommand(`D${index}\r`);
      const deadline = Date.now() + 3000;
      for (;;) {
        const msg = await reader.next(deadline - Date.now());
        if (!msg) throw new Error(`timed out waiting for TigerStop reply to D${index}`);
        if (msg.kind === 'error') throw new Error(`TigerStop reported an error: ${msg.line}`);
        if (msg.kind === 'number') return msg.value;
        // anything else (the "d10" echo) is ignored
      }
    } finally {
      reader.close();
    }
  });
}

async function readLimits() {
  if (readingLimits || MOCK_SERIAL) return;
  readingLimits = true;

  try {
    const max = await queryData(10);
    const min = await queryData(11);
    limitMax = max;
    limitMin = min;
    console.log(`[tiger-bridge] TigerStop travel limits: ${min}" to ${max}"`);
  } catch (e) {
    console.warn(`[tiger-bridge] could not read travel limits: ${e.message}`);
  } finally {
    readingLimits = false;
  }
}

// null when the move is fine (or limits aren't known yet), else a message.
function rangeError(inches) {
  if (limitMin !== null && inches < limitMin - 0.0005) {
    return `${inches}" is below the TigerStop's minimum position (${limitMin}")`;
  }
  if (limitMax !== null && inches > limitMax + 0.0005) {
    return `${inches}" is beyond the TigerStop's maximum position (${limitMax}")`;
  }
  return null;
}

// --- moving the stop ---------------------------------------------------------
//
// What logs/serial.log (Nov 20 - Dec 11 2026) showed: the amp regularly loses
// characters from the commands sent to it ("MG32.438" acked as 32.8, "MG12.250"
// as 12, "X EC=2 BAD ARG" replies), sometimes including the closing "\r". Then
// half a command sits in the amp's input buffer until the next bytes finish it
// ("MG22.31" + "P\r" -> a move to 22.31, seventeen seconds late). On Dec 10 that
// late move was already running when the bridge read the stop as standing still
// and sent another MG mid-move, and the stop ran into the end of its travel.
//
// So every exchange with the amp now follows these rules:
//  - commands are written one character at a time, CHAR_DELAY_MS apart, so the
//    amp's input buffer can keep up;
//  - no MG is sent until two P readings STILL_GAP_MS apart agree (the stop is
//    standing still), and a stop that turns out to be moving is stopped (MS);
//  - a wrong MGS echo stops the move immediately (MS) instead of waiting for MGF;
//  - no MGS at all means a half command may be buffered: a lone "\r" ends it
//    while the bridge watches, and whatever it starts is checked the same way;
//  - position reports during a move that run past the target (or out of the
//    travel limits) stop it, and so does a move with no MGF in time;
//  - MGS, MGF or position reports nobody asked for are logged as STRAY.
// A move that went wrong only because the command was garbled (BAD ARG, wrong
// or missing echo) is tried again, from a standstill, up to MOVE_ATTEMPTS times.

// Max allowed difference (inches) between requested and amp-acked target.
const TARGET_TOLERANCE = 0.002;

// Max allowed difference (inches) between the stop's measured position (P) and
// the requested one - for deciding a move isn't needed, and for confirming one
// landed. Also how far apart two readings may be for the stop to count as
// standing still. Looser than TARGET_TOLERANCE (a command-text check) since this
// is a physical reading.
const POSITION_TOLERANCE = envNumber(process.env.POSITION_TOLERANCE) ?? 0.005;
const POSITION_TIMEOUT_MS = envNumber(process.env.POSITION_TIMEOUT_MS) ?? 2000;

// Pause between characters of a command. 0 writes the whole command at once.
const CHAR_DELAY_MS = envNumber(process.env.CHAR_DELAY_MS) ?? 3;
// The amp acks MG with "MGS <target>" within ~10 ms when it got the command whole.
const MGS_TIMEOUT_MS = envNumber(process.env.MGS_TIMEOUT_MS) ?? 1000;
// Longest a move may take from MGS to MGF before the bridge stops it.
const MOVE_TIMEOUT_MS = envNumber(process.env.MOVE_TIMEOUT_MS) ?? 15000;
// Gap between the two P readings that must agree before a move.
const STILL_GAP_MS = envNumber(process.env.STILL_GAP_MS) ?? 150;
const STILL_TRIES = 20;
// How long to wait for the amp's MSS ack to a stop (MS) before sending it again.
const STOP_TIMEOUT_MS = envNumber(process.env.STOP_TIMEOUT_MS) ?? 500;
// How far (inches) a position report may go past the target before it's a runaway.
const OVERRUN_TOLERANCE = envNumber(process.env.OVERRUN_TOLERANCE) ?? 0.25;
const MOVE_ATTEMPTS = 3;

// Last position the mock "stop" was sent to (null until the first mock move).
let mockPosition = null;

// Last line that arrived while no exchange was waiting for one, if it was a
// sign of movement (MGS, MGF or a position report). Reported in /status.
let lastStray = null;

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

// One line from the amp, sorted by what it means. The amp starts each reply
// with "\n" and ends it with "\r" (the parser's delimiter), so lines arrive as
// "\n25.313"; a reboot sends NUL bytes and a banner.
function classifyLine(raw) {
  const line = String(raw).replace(/\u0000/g, '').trim();
  let m;
  if (!line) return { kind: 'blank', line };
  if (/^MGS/.test(line)) {
    m = line.match(/^MGS\s*(-?\d+(?:\.\d+)?)/);
    return { kind: 'mgs', value: m ? parseFloat(m[1]) : null, line };
  }
  if (/^MGF/.test(line)) {
    m = line.match(/^MGF\s*(-?\d+(?:\.\d+)?)/);
    return { kind: 'mgf', value: m ? parseFloat(m[1]) : null, line };
  }
  if (/^MSS/.test(line)) return { kind: 'mss', line };
  if (/^X\s/.test(line)) {
    m = line.match(/EC=(\d+)/);
    return { kind: 'error', code: m ? Number(m[1]) : null, line };
  }
  if (/^-?\d+(\.\d+)?$/.test(line)) return { kind: 'number', value: parseFloat(line), line };
  // command echoes ("d10"), the reboot banner, "ShutDown coming" ...
  return { kind: 'other', line };
}

const isMotion = (msg) => msg.kind === 'mgs' || msg.kind === 'mgf' || msg.kind === 'number';

// Exchanges run one at a time (the serial queue), each with a reader that
// buffers what the amp says until the exchange asks for it.
let readersOpen = 0;

function openReader() {
  const buffered = [];
  let waiter = null;

  const onData = (raw) => {
    const msg = classifyLine(raw);
    if (msg.kind === 'blank' || msg.kind === 'other') return;
    if (waiter) {
      const w = waiter;
      waiter = null;
      clearTimeout(w.timer);
      w.resolve(msg);
    } else {
      buffered.push(msg);
    }
  };

  parser.on('data', onData);
  readersOpen++;

  return {
    // next line, or null after ms with nothing
    next(ms) {
      if (buffered.length) return Promise.resolve(buffered.shift());
      return new Promise((resolve) => {
        const timer = setTimeout(() => {
          waiter = null;
          resolve(null);
        }, Math.max(0, ms));
        waiter = { resolve, timer };
      });
    },
    // everything that has arrived and not been read yet
    drain() {
      return buffered.splice(0);
    },
    close() {
      parser.off('data', onData);
      readersOpen--;
      if (waiter) {
        clearTimeout(waiter.timer);
        waiter.resolve(null);
        waiter = null;
      }
    },
  };
}

// Lines that arrive with no exchange open: anything that says the stop is
// moving gets its own log entry, so a move nobody asked for is easy to find.
function noteStray(raw) {
  if (readersOpen > 0) return;
  const msg = classifyLine(raw);
  if (!isMotion(msg)) return;
  lastStray = { line: msg.line, at: new Date().toISOString() };
  console.warn(`[tiger-bridge] unrequested reply from TigerStop: ${msg.line}`);
  serialLog('STRAY', msg.line);
}

function writeChunk(chunk) {
  return new Promise((resolve, reject) => {
    port.write(chunk, (err) => {
      if (err) return reject(err);
      // wait until it has actually left the PC, so the pause is between
      // characters on the wire and not just between buffer writes
      if (typeof port.drain === 'function') {
        port.drain((e) => (e ? reject(e) : resolve()));
      } else {
        resolve();
      }
    });
  });
}

async function writeCommand(cmd) {
  if (!portReady) throw new Error('serial port not connected');
  serialLog('TX', cmd);
  if (CHAR_DELAY_MS <= 0) return writeChunk(cmd);
  const chars = [...cmd];
  for (let i = 0; i < chars.length; i++) {
    await writeChunk(chars[i]);
    if (i < chars.length - 1) await sleep(CHAR_DELAY_MS);
  }
}

function moveError(message, { retryable = false, position = null, motion = false } = {}) {
  const err = new Error(message);
  err.retryable = retryable;
  err.position = position;
  err.motion = motion;
  return err;
}

const fmt = (n) => Number(n).toFixed(3);

// "P\r" returns the stop's current position ("29.500"). While the stop moves
// the amp also sends position reports on its own every ~0.3 s. Unless
// allowMotion is set, any MGS/MGF/report that comes before the answer means the
// stop is moving and throws a motion error. One missing answer gets a lone "\r"
// (in case the "\r" of the P was lost) before giving up.
async function readPosition(reader, { allowMotion = false } = {}) {
  for (const msg of reader.drain()) {
    if (!allowMotion && isMotion(msg)) {
      throw moveError(`TigerStop sent "${msg.line}" without being asked`, { motion: true });
    }
  }

  await writeCommand('P\r');
  let flushed = false;
  let deadline = Date.now() + POSITION_TIMEOUT_MS;

  for (;;) {
    const msg = await reader.next(deadline - Date.now());
    if (!msg) {
      if (flushed) throw moveError('TigerStop did not answer a position check (P)');
      flushed = true;
      serialLog('FLUSH', 'no answer to P');
      await writeCommand('\r');
      deadline = Date.now() + POSITION_TIMEOUT_MS;
      continue;
    }
    if (msg.kind === 'number') return msg.value;
    if (msg.kind === 'error') throw moveError(`TigerStop reported an error: ${msg.line}`);
    if ((msg.kind === 'mgs' || msg.kind === 'mgf') && !allowMotion) {
      throw moveError(`TigerStop sent "${msg.line}" without being asked`, { motion: true });
    }
  }
}

// Two readings STILL_GAP_MS apart that agree. Without allowMotion a stop that
// is moving throws a motion error at once; with it (after a stop command) this
// keeps reading until the stop has come to rest.
async function stillPosition(reader, { allowMotion = false } = {}) {
  let prev = await readPosition(reader, { allowMotion });
  for (let i = 0; i < STILL_TRIES; i++) {
    await sleep(STILL_GAP_MS);
    const cur = await readPosition(reader, { allowMotion });
    if (Math.abs(cur - prev) <= POSITION_TOLERANCE) return cur;
    if (!allowMotion) {
      throw moveError(`TigerStop is moving (read ${prev}" then ${cur}")`, { motion: true });
    }
    prev = cur;
  }
  throw moveError('TigerStop did not come to rest');
}

// MS, sent until the amp acks it with MSS (three tries).
async function stopMotion(reader, why) {
  console.error(`[tiger-bridge] stopping the TigerStop: ${why}`);
  serialLog('STOP', why);
  for (let attempt = 0; attempt < 3; attempt++) {
    await writeCommand('MS\r');
    const deadline = Date.now() + STOP_TIMEOUT_MS;
    for (;;) {
      const msg = await reader.next(deadline - Date.now());
      if (!msg) break;
      if (msg.kind === 'mss') return true;
    }
  }
  console.error('[tiger-bridge] TigerStop never acknowledged the stop command (MS)');
  return false;
}

// Stop the stop, find out where it came to rest, and fail with message. Only
// retryable when it did come to rest (so the retry starts from a known place).
async function stopAndFail(reader, why, message, { retryable = false } = {}) {
  const acked = await stopMotion(reader, why);
  let position = null;
  try {
    position = await stillPosition(reader, { allowMotion: true });
  } catch (e) {
    console.error(`[tiger-bridge] could not read where the stop came to rest: ${e.message}`);
  }
  const where = position === null ? '' : ` It is at ${position}".`;
  const unacked = acked ? '' : ' It did not confirm the stop command - check it now.';
  throw moveError(`${message}.${where}${unacked} Do not cut`, {
    retryable: retryable && acked && position !== null,
    position,
  });
}

// One MG, watched until MGF. `from` is where the stop stood still before it.
async function moveOnce(reader, target, from) {
  const t = fmt(target);
  reader.drain();
  await writeCommand(`MG${t}\r`);

  // 1. the MGS echo
  let ampTarget = null;
  let flushed = false;
  let deadline = Date.now() + MGS_TIMEOUT_MS;

  while (ampTarget === null) {
    const msg = await reader.next(deadline - Date.now());

    if (!msg) {
      if (!flushed) {
        // Probably half the command is sitting in the amp ("MG22.31", its
        // "3\r" lost). End it now, while we watch, rather than letting the
        // next command's bytes finish it later; what it starts gets checked
        // below like any other echo.
        flushed = true;
        console.warn(`[tiger-bridge] no MGS for MG${t} - flushing the amp's input`);
        serialLog('FLUSH', `no MGS for MG${t}`);
        await writeCommand('\r');
        deadline = Date.now() + MGS_TIMEOUT_MS;
        continue;
      }
      // nothing at all: make sure nothing is moving, then start over
      await stopAndFail(reader, `no reply to MG${t}`, `TigerStop did not answer the move to ${t}"`, { retryable: true });
    }

    if (msg.kind === 'error') {
      // EC=2 BAD ARG: the command arrived garbled and was refused - nothing
      // moved. After a flush, any refusal means the same thing.
      const garbled = msg.code === 2 || flushed;
      throw moveError(
        garbled
          ? `TigerStop received a garbled move command (${msg.line}) - nothing moved, do not cut`
          : `TigerStop reported an error: ${msg.line}`,
        { retryable: garbled, position: garbled ? from : null },
      );
    }

    if (msg.kind === 'mgs') {
      if (msg.value === null || Math.abs(msg.value - target) > TARGET_TOLERANCE) {
        console.error(`[tiger-bridge] target mismatch: sent ${t}, amp acked ${msg.value}`);
        await stopAndFail(
          reader,
          `amp acked ${msg.value} for MG${t}`,
          `TigerStop started toward ${msg.value}" instead of ${t}" and was stopped`,
          { retryable: true },
        );
      }
      ampTarget = msg.value;
    } else if (msg.kind === 'number') {
      // position reports without the echo: it's moving, to who knows where
      await stopAndFail(
        reader,
        `moving (${msg.value}) with no MGS for MG${t}`,
        `TigerStop started moving without confirming its target for ${t}" and was stopped`,
        { retryable: true },
      );
    } else if (msg.kind === 'mgf') {
      // a move finished without ever saying where it was going
      console.error(`[tiger-bridge] no MGS target echo seen for move to ${t}`);
      throw moveError(`TigerStop did not confirm its target for ${t}" - do not cut`, { retryable: true });
    }
  }

  // 2. the move itself, until MGF
  const direction = Math.sign(target - from) || 1;
  deadline = Date.now() + MOVE_TIMEOUT_MS;

  for (;;) {
    const msg = await reader.next(deadline - Date.now());

    if (!msg) {
      await stopAndFail(reader, `no MGF for MG${t}`, `TigerStop did not finish the move to ${t}" in time and was stopped`);
    }

    if (msg.kind === 'number') {
      const overrun = (msg.value - target) * direction > OVERRUN_TOLERANCE;
      const outside = (limitMin !== null && msg.value < limitMin - OVERRUN_TOLERANCE)
        || (limitMax !== null && msg.value > limitMax + OVERRUN_TOLERANCE);
      if (overrun || outside) {
        await stopAndFail(
          reader,
          `at ${msg.value}, past the target ${t}`,
          `TigerStop ran past ${t}" (read ${msg.value}") and was stopped`,
        );
      }
    } else if (msg.kind === 'mgs') {
      await stopAndFail(reader, `second MGS (${msg.line}) during MG${t}`, `TigerStop started another move during the move to ${t}" and was stopped`);
    } else if (msg.kind === 'error') {
      throw moveError(`TigerStop reported an error: ${msg.line}`);
    } else if (msg.kind === 'mgf') {
      return { started: true, finished: true, raw: msg.line, ampTarget };
    }
  }
}

// Resolves { skipped, ampTarget, position } - position is the measured P after
// the move, and is what /status reports as lastPosition. Rejects with a "do not
// cut" error (err.position = where the stop is, when known) otherwise.
function sendMove(inches) {
  const target = Number(fmt(inches));

  if (MOCK_SERIAL) return mockMove(target);

  return enqueueSerial(async () => {
    if (!portReady) throw new Error('serial port not connected');

    const reader = openReader();
    try {
      for (let attempt = 1; ; attempt++) {
        let before;
        try {
          before = await stillPosition(reader);
        } catch (e) {
          if (!e.motion) throw moveError(`${e.message} - nothing moved, check the TigerStop and try again`);
          await stopAndFail(reader, `moving before MG${fmt(target)}: ${e.message}`, 'TigerStop was moving on its own and was stopped');
        }

        if (Math.abs(before - target) <= POSITION_TOLERANCE) {
          console.log(`[tiger-bridge] already at ${before}" (wanted ${fmt(target)}") - move skipped`);
          serialLog('SKIP', `already at ${before}, wanted ${fmt(target)}`);
          return { started: false, finished: true, skipped: true, raw: 'P', ampTarget: before, position: before };
        }

        try {
          const result = await moveOnce(reader, target, before);

          let position;
          try {
            position = await readPosition(reader, { allowMotion: true });
          } catch (e) {
            throw moveError(`Could not confirm where the TigerStop stopped (${e.message}) - do not cut`, { retryable: true });
          }

          if (Math.abs(position - target) > POSITION_TOLERANCE) {
            console.error(`[tiger-bridge] position mismatch after move: wanted ${fmt(target)}, stop reads ${position}`);
            throw moveError(`TigerStop reads ${position}" instead of ${fmt(target)}" after the move - do not cut`, { position });
          }

          return { ...result, skipped: false, position };
        } catch (e) {
          if (!e.retryable || attempt >= MOVE_ATTEMPTS) throw e;
          console.warn(`[tiger-bridge] ${e.message} - trying again`);
          serialLog('RETRY', e.message);
        }
      }
    } finally {
      reader.close();
    }
  });
}

function mockMove(target) {
  return enqueueSerial(async () => {
    if (mockPosition !== null && Math.abs(mockPosition - target) <= POSITION_TOLERANCE) {
      return { started: false, finished: true, skipped: true, raw: 'P', ampTarget: mockPosition, position: mockPosition };
    }
    console.log(`[tiger-bridge] MOCK_SERIAL: would send ${JSON.stringify(`MG${fmt(target)}\r`)}`);
    // roughly realistic timing instead of an instant ack
    await sleep(1000);
    console.log(`[tiger-bridge] MOCK_SERIAL: move complete, stop at ${fmt(target)}"`);
    mockPosition = target;
    return { started: true, finished: true, skipped: false, raw: 'MGF (mocked)', ampTarget: target, position: target };
  });
}

app.post('/move', async (req, res) => {
  const inches = Number(req.body.inches);

  if (!Number.isFinite(inches)) {
    return res.status(400).json({ ok: false, error: 'inches must be a number' });
  }

  const outOfRange = rangeError(inches);
  if (outOfRange) {
    return res.status(400).json({ ok: false, error: outOfRange, outOfRange: true, limitMin, limitMax });
  }

  try {
    const result = await sendMove(inches);
    // a fresh move means whatever the sensor reported for the previous cut
    // no longer applies - back to idle until this new cut completes.
    sensorState = 'idle';
    lastPosition = result.position ?? result.ampTarget;
    lastPositionAt = new Date().toISOString();
    res.json({ ok: true, lastPosition, lastPositionAt, ...result });
  } catch (e) {
    // where the stop ended up, when a failed move found out
    if (typeof e.position === 'number') {
      lastPosition = e.position;
      lastPositionAt = new Date().toISOString();
    }
    res.status(502).json({ ok: false, error: e.message, position: e.position ?? null });
  }
});

// --- Zebra printer: raw ZPL over TCP port 9100 -----------------------------
//
// 1" x 4" label at 203dpi (~203 x 812 dots). Layout per docs/cutlist.txt:
//   top-left, stacked: job name / part number - finish / part use
//   bottom-left: elevation - length
//   right side: QR code linking to that cut's page in CutFlow (qrUrl) —
//   scanning it opens /cuts/{uuid}, which shows this same record.
//
// Manual-entry stickers (no part/job) omit the top block and print only the
// size + operator/timestamp + QR, per the same spec ("Manual size entry
// print sticker with only size and cut record data").

// The label has no ^CI, so the printer reads ^FD text as single-byte CP850 —
// but Node sends UTF-8, so any non-ASCII character comes out as 2+ garbage
// glyphs (e.g. "·" U+00B7 = C2 B7 prints as "┬À"). Everything is reduced to
// printable ASCII here instead: common punctuation is mapped to a plain
// equivalent, accents are stripped, and anything else is dropped.
const ZPL_ASCII_MAP = {
  '·': '-', '•': '-', '‐': '-', '‑': '-', '‒': '-', '–': '-', '—': '-', '−': '-',
  '‘': "'", '’': "'", '“': '"', '”': '"', '″': '"', '′': "'",
  '×': 'x', '\u00a0': ' ', '…': '...',
};

function escapeZpl(value) {
  return String(value ?? '')
    .replace(/[^\x00-\x7f]/g, (c) => ZPL_ASCII_MAP[c] ?? c)
    .normalize('NFD')
    .replace(/[^\x20-\x7e]/g, '')
    .replace(/[\^~]/g, '');
}

// The label is only 1" tall (203 dots), so the QR code has to be sized to
// its payload: a fixed magnification overflows once the payload (the cut-
// record URL, ~75 bytes) pushes the symbol past version 5. Byte-mode
// capacities per version (1-10) at each error-correction level; a QR symbol
// is (17 + 4*version) modules per side, and ZPL prints each module as
// `magnification` dots. ZPL adds no quiet zone, so the margin is just the
// bare label stock around it.
const LABEL_HEIGHT_DOTS = 203;
const QR_MAX_DOTS = 183; // leaves ~10 dots top and bottom
const QR_BYTE_CAPACITY = {
  Q: [11, 20, 32, 46, 60, 74, 86, 108, 130, 151],
  M: [14, 26, 42, 62, 84, 106, 122, 152, 180, 213],
  L: [17, 32, 53, 78, 106, 134, 154, 192, 230, 271],
};

// Picks the sturdiest error-correction level that still prints at a module
// size of at least 5 dots (reliable for phone cameras on thermal prints),
// else the largest module size achievable at level L. Returns the y offset
// that vertically centres the symbol on the label.
function qrLayout(payload) {
  const bytes = Buffer.byteLength(payload, 'utf8');
  let best = null;

  for (const ecLevel of ['Q', 'M', 'L']) {
    const version = QR_BYTE_CAPACITY[ecLevel].findIndex((cap) => cap >= bytes) + 1;
    if (version === 0) continue;

    const modules = 17 + 4 * version;
    const magnification = Math.min(10, Math.floor(QR_MAX_DOTS / modules));
    if (magnification < 1) continue;

    best = { ecLevel, magnification, size: modules * magnification };
    if (magnification >= 5) break;
  }

  if (!best) {
    // Payload too large for any symbol we can fit; fall back to the old
    // fixed size rather than refusing to print the label.
    return { ecLevel: 'L', magnification: 2, y: 15, size: 0 };
  }

  return { ...best, y: Math.max(0, Math.floor((LABEL_HEIGHT_DOTS - best.size) / 2)) };
}

// Drop-rack tag: profile image left, SKU + length to its right. A scrap tag
// swaps the length for "SCRAP" with the real length as a small detail line.
// `image` is a pre-rendered 1-bit bitmap ({ bytesPerRow, total, hex }) so the
// bridge needs no image library.
function buildDropZpl({ kind, sku, size, detail, image }) {
  const lines = ['^XA'];
  let textX = 20;

  if (image && image.hex) {
    lines.push(`^FO10,10^GFA,${image.total},${image.total},${image.bytesPerRow},${image.hex}^FS`);
    textX = 10 + image.bytesPerRow * 8 + 20;
  }

  lines.push('^CF0,28');
  lines.push(`^FO${textX},12^FD${escapeZpl(kind === 'scrap' ? 'SCRAP' : 'DROP')}^FS`);
  lines.push('^CF0,56');
  lines.push(`^FO${textX},44^FD${escapeZpl(sku)}^FS`);
  lines.push('^CF0,80');
  lines.push(`^FO${textX},108^FD${escapeZpl(size)}${kind === 'scrap' ? '' : '"'}^FS`);

  if (detail) {
    lines.push('^CF0,28');
    lines.push(`^FO${textX + 340},150^FD${escapeZpl(detail)}^FS`);
  }

  lines.push('^XZ');

  return lines.join('\n');
}

function buildZpl({ job, workOrder, part, partUse, elevation, size, operator, timestamp, uuid, qrUrl, kind, sku, detail, image }) {
  if (kind === 'drop' || kind === 'scrap') {
    return buildDropZpl({ kind, sku, size, detail, image });
  }

  const lines = ['^XA'];

  if (part) {
    // top-left: job name / WO# / part number - finish / part use
    // (older ForgeDesk builds send no workOrder — then the WO line is skipped
    // and the rest keeps its original spacing)
    lines.push('^CF0,26');
    let y = 15;
    lines.push(`^FO20,${y}^FD${escapeZpl(job)}^FS`);
    y += 30;
    if (workOrder) {
      lines.push(`^FO20,${y}^FDWO# ${escapeZpl(workOrder)}^FS`);
      y += 30;
    }
    lines.push(`^FO20,${y}^FD${escapeZpl(part)}^FS`);
    y += 30;
    lines.push(`^FO20,${y}^FD${escapeZpl(partUse)}^FS`);

    // bottom-left: elevation - length
    lines.push('^CF0,34');
    lines.push(`^FO20,160^FD${escapeZpl(elevation)} - ${escapeZpl(size)}"^FS`);
  } else {
    // manual entry: size only, no job/part fields
    lines.push('^CF0,50');
    lines.push(`^FO20,20^FD${escapeZpl(size)}"^FS`);
    lines.push('^CF0,20');
    lines.push(`^FO20,80^FD${escapeZpl(operator)}^FS`);
    lines.push(`^FO20,105^FD${escapeZpl(timestamp)}^FS`);
  }

  // right side: QR code — points at the cut's page when a URL was given
  // (current behavior), falls back to the bare uuid for callers that
  // haven't been updated to send qrUrl yet.
  const qrPayload = qrUrl || uuid;
  if (qrPayload) {
    const qr = qrLayout(escapeZpl(qrPayload));
    lines.push(`^FO600,${qr.y}`);
    lines.push(`^BQN,2,${qr.magnification}`);
    lines.push(`^FD${qr.ecLevel}A,${escapeZpl(qrPayload)}^FS`);
  }

  lines.push('^XZ');

  return lines.join('\n');
}

app.post('/print', (req, res) => {
  const { job, workOrder, part, partUse, elevation, size, operator, timestamp, uuid, qrUrl, kind, sku, detail, image } = req.body;
  const zpl = buildZpl({ job, workOrder, part, partUse, elevation, size, operator, timestamp, uuid, qrUrl, kind, sku, detail, image });

  if (MOCK_SERIAL) {
    // No real Zebra printer either in this mode — same spirit as the
    // mocked /move: skip the real socket, log what would have been sent,
    // and report success so the dashboard's move/print/confirm flow can be
    // exercised end-to-end without any hardware attached.
    console.log(`[tiger-bridge] MOCK_SERIAL: would print label uuid=${uuid}`);
    return res.json({ ok: true, mocked: true });
  }

  const socket = new net.Socket();
  socket.setTimeout(5000);

  // A failed connection fires BOTH 'error' and 'close' on the same socket —
  // without this guard both handlers would call res.*() and crash the whole
  // process with ERR_HTTP_HEADERS_SENT the moment the printer is
  // unreachable, taking TigerStop control down with it since it's the same
  // process. Only the first event to land gets to respond.
  let responded = false;

  function respondOnce(fn) {
    if (responded) return;
    responded = true;
    fn();
  }

  socket.connect(PRINTER_PORT, PRINTER_HOST, () => {
    socket.write(zpl, () => socket.end());
  });

  socket.on('close', () => respondOnce(() => res.json({ ok: true })));
  socket.on('timeout', () => {
    socket.destroy();
    respondOnce(() => res.status(504).json({ ok: false, error: 'printer connection timed out' }));
  });
  socket.on('error', (e) => respondOnce(() => res.status(502).json({ ok: false, error: e.message })));
});

// --- cut-complete sensor -----------------------------------------------------
//
// Hardware TBD (see docs/plans/multi-job-cutflow-plan.md, Phase 4) — likely
// another serial line off the TigerStop or a GPIO/relay board once it's
// picked. Until then this is an in-memory stub: idle by default, settable
// via POST /sensor/trigger so the Laravel side (nextCut() / checkSensor())
// can be built and tested against it now. Swap sensorState's writes for
// real hardware events later; GET /sensor/status doesn't need to change.

let sensorState = 'idle'; // idle | cutting | complete

app.get('/sensor/status', (req, res) => {
  res.json({ ok: true, status: sensorState });
});

// Dev/test hook until real hardware fires this. Not for shop-floor use.
app.post('/sensor/trigger', (req, res) => {
  const { status } = req.body;

  if (!['idle', 'cutting', 'complete'].includes(status)) {
    return res.status(400).json({ ok: false, error: 'status must be idle, cutting, or complete' });
  }

  sensorState = status;
  res.json({ ok: true, status: sensorState });
});

// --- status -----------------------------------------------------------------

app.get('/status', (req, res) => {
  // limits unread (amp was off when we connected, or the first query failed)
  // — retry in the background; the next poll picks them up.
  if (portReady && limitMin === null && limitMax === null) {
    readLimits();
  }

  res.json({
    ok: true,
    version: VERSION,
    serialConnected: portReady,
    serialPath: SERIAL_PATH,
    baudRate: BAUD_RATE,
    mockSerial: MOCK_SERIAL,
    printerHost: PRINTER_HOST,
    printerPort: PRINTER_PORT,
    lastPosition,
    lastPositionAt,
    limitMin,
    limitMax,
    lastStray,
  });
});

// --- shutdown -----------------------------------------------------------
//
// A plain `kill`/window-close on the old code left the OS to reclaim the
// COM handle whenever it got around to it — usually fine, but on some
// USB-serial adapters the port stays "busy" for a few seconds after an
// ungraceful exit, so a quick stop/start could fail to reopen it. This
// closes the serial port explicitly before exiting so the handle is
// released immediately, and stops the reconnect loop from re-opening it
// again the instant we've asked it to close.

let httpServer;

function shutdown(signal) {
  if (shuttingDown) return;
  shuttingDown = true;
  console.log(`[tiger-bridge] ${signal} received, shutting down...`);

  if (reconnectTimer) clearTimeout(reconnectTimer);

  // don't hang forever if the serial close (or an in-flight request)
  // never calls back — e.g. a wedged USB-serial adapter.
  const forceExit = setTimeout(() => {
    console.error('[tiger-bridge] shutdown timed out, forcing exit');
    process.exit(1);
  }, 5000);

  const finish = () => {
    clearTimeout(forceExit);
    process.exit(0);
  };

  httpServer.close(() => {
    if (port && port.isOpen) {
      port.close((err) => {
        if (err) console.error('[tiger-bridge] error closing serial port:', err.message);
        else console.log(`[tiger-bridge] serial port ${SERIAL_PATH} released`);
        finish();
      });
    } else {
      finish();
    }
  });
}

if (require.main === module) {
  httpServer = app.listen(BRIDGE_PORT, () => {
    console.log(`[tiger-bridge] v${VERSION} listening on http://localhost:${BRIDGE_PORT}`);
  });

  // SIGINT: Ctrl+C in the console this was started from, or `pm2 stop`.
  // SIGTERM: sent by most service managers/`taskkill` (without /F) on stop.
  process.on('SIGINT', () => shutdown('SIGINT'));
  process.on('SIGTERM', () => shutdown('SIGTERM'));
}

module.exports = {
  app,
  buildZpl,
  qrLayout,
  VERSION,
  // test hook: swap in a fake serial port + line parser (see test/move-verification.test.js)
  _setSerial: (fakePort, fakeParser) => {
    port = fakePort;
    parser = fakeParser;
    parser.on('data', noteStray);
    portReady = true;
    mockPosition = null;
  },
  _lastStray: () => lastStray,
  // test hook: pretend the amp reported these limits
  _setLimits: (min, max) => { limitMin = min; limitMax = max; },
};
