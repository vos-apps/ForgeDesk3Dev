// /move against a pretend amp (test/helpers/fake-amp.js) that buffers input
// until "\r", moves with position reports, and can have characters dropped
// from any command: the failures seen in logs/serial.log, scripted.

const { test } = require('node:test');
const assert = require('node:assert/strict');
const { createAmp } = require('./helpers/fake-amp');

const SERVER_PATH = require.resolve('../server.js');

async function withAmp(ampOptions, fn, env = {}) {
  Object.assign(process.env, {
    BRIDGE_TOKEN: 'test-token',
    ALLOWED_CLIENT_IPS: '',
    NODE_ENV: 'test',
    POSITION_TIMEOUT_MS: '40',
    MGS_TIMEOUT_MS: '40',
    MOVE_TIMEOUT_MS: '300',
    STOP_TIMEOUT_MS: '40',
    STILL_GAP_MS: '5',
    CHAR_DELAY_MS: '0',
    ...env,
  });
  delete require.cache[SERVER_PATH];
  const mod = require(SERVER_PATH);

  const amp = createAmp(ampOptions);
  mod._setSerial(amp.port, amp.parser);

  const server = await new Promise((resolve) => {
    const s = mod.app.listen(0, () => resolve(s));
  });
  try {
    await fn(`http://127.0.0.1:${server.address().port}`, amp, mod);
  } finally {
    amp.dispose();
    server.close();
  }
}

const headers = { Authorization: 'Bearer test-token', 'Content-Type': 'application/json' };
const move = (baseUrl, inches) =>
  fetch(`${baseUrl}/move`, { method: 'POST', headers, body: JSON.stringify({ inches }) });

// mangle() for the n-th MG command only (1-based); other commands pass through
function onMg(byIndex) {
  let mg = 0;
  return (cmd) => {
    if (!cmd.startsWith('MG')) return cmd;
    mg++;
    return byIndex[mg] ?? cmd;
  };
}

const mgCount = (amp) => amp.commands.filter((c) => c.startsWith('MG')).length;
const msCount = (amp) => amp.commands.filter((c) => c === 'MS\r').length;

test('moves only from a standstill, then confirms with P', async () => {
  await withAmp({ position: 10 }, async (baseUrl, amp) => {
    const res = await move(baseUrl, 29.5);
    assert.equal(res.status, 200);
    const body = await res.json();
    assert.equal(body.skipped, false);
    assert.equal(body.ampTarget, 29.5);
    assert.equal(body.position, 29.5);
    assert.equal(body.lastPosition, 29.5);
    assert.deepEqual(amp.commands, ['P\r', 'P\r', 'MG29.500\r', 'P\r']);
  });
});

test('already at the target: no MG is sent', async () => {
  await withAmp({ position: 29.5 }, async (baseUrl, amp) => {
    const res = await move(baseUrl, 29.5);
    assert.equal(res.status, 200);
    const body = await res.json();
    assert.equal(body.skipped, true);
    assert.equal(body.position, 29.5);
    assert.equal(mgCount(amp), 0);
  });
});

test('within tolerance of the target counts as already there', async () => {
  await withAmp({ position: 29.498 }, async (baseUrl, amp) => {
    const res = await move(baseUrl, 29.5);
    assert.equal((await res.json()).skipped, true);
    assert.equal(mgCount(amp), 0);
  });
});

test('commands go out one character at a time', async () => {
  await withAmp({ position: 10 }, async (baseUrl, amp) => {
    const res = await move(baseUrl, 29.5);
    assert.equal(res.status, 200);
    assert.ok(amp.writes.length > 0);
    assert.ok(amp.writes.every((w) => w.length === 1), `chunks: ${JSON.stringify(amp.writes)}`);
    assert.ok(amp.commands.includes('MG29.500\r'));
  }, { CHAR_DELAY_MS: '1' });
});

test('dropped digits: the wrong echo stops the stop at once, the retry gets there', async () => {
  // "MG32.438" arriving as "MG32.8" (Dec 8, 13:41)
  await withAmp({ position: 20, speed: 200, mangle: onMg({ 1: 'MG32.8\r' }) }, async (baseUrl, amp) => {
    const res = await move(baseUrl, 32.438);
    assert.equal(res.status, 200);
    const body = await res.json();
    assert.equal(body.position, 32.438);
    assert.equal(msCount(amp), 1);
    assert.equal(mgCount(amp), 2);
    assert.equal(amp.mgWhileMoving, 0);
  });
});

test('BAD ARG (garbled command, nothing moved) is retried', async () => {
  await withAmp({ position: 20, mangle: onMg({ 1: 'MG\r' }) }, async (baseUrl, amp) => {
    const res = await move(baseUrl, 25);
    assert.equal(res.status, 200);
    assert.equal(mgCount(amp), 2);
  });
});

test('a lost "\\r": the half command is flushed and checked, not left for the next command', async () => {
  // "MG22.313" with its "3\r" lost sits in the amp as "MG22.31"
  await withAmp({ position: 25.313, speed: 20, mangle: onMg({ 1: 'MG22.31' }) }, async (baseUrl, amp) => {
    const res = await move(baseUrl, 22.313);
    assert.equal(res.status, 200);
    assert.equal((await res.json()).position, 22.313);
    // the flush ran the half command (22.31, wrong) and it was stopped
    assert.ok(amp.received.includes('MG22.31'));
    assert.equal(msCount(amp), 1);
    assert.equal(amp.mgWhileMoving, 0);
  });
});

test('wrong echo every time: fails with do-not-cut, stop never left moving', async () => {
  await withAmp({ position: 10, speed: 20, mangle: (c) => (c.startsWith('MG') ? 'MG29.0\r' : c) }, async (baseUrl, amp) => {
    const res = await move(baseUrl, 29.5);
    assert.equal(res.status, 502);
    const body = await res.json();
    assert.match(body.error, /Do not cut/);
    assert.equal(mgCount(amp), 3);
    assert.equal(amp.moving, false);
    assert.equal(typeof body.position, 'number');
  });
});

test('no echo but position reports: it is stopped right away', async () => {
  // MG arrives as MG2.313, and its MGS is lost on the way back
  await withAmp({
    position: 25,
    speed: 20,
    hardStop: 12,
    mangle: onMg({ 1: 'MG2.313\r' }),
    dropRx: (line) => line.startsWith('MGS 2.313'),
  }, async (baseUrl, amp) => {
    const res = await move(baseUrl, 22.313);
    assert.equal(res.status, 200);
    assert.equal(amp.crashed, false);
    assert.equal(msCount(amp), 1);
  });
});

test('a stop that runs past its target is stopped', async () => {
  // echo is right, but the amp keeps going (goTo sends it to 5")
  await withAmp({ position: 30, speed: 40, goTo: () => 5 }, async (baseUrl, amp) => {
    const res = await move(baseUrl, 25);
    assert.equal(res.status, 502);
    const { error } = await res.json();
    assert.match(error, /ran past 25.000/);
    assert.ok(amp.position > 24, `stopped at ${amp.position}`);
    assert.equal(mgCount(amp), 1, 'a runaway is not retried');
  });
});

test('no MGF in time: the move is stopped', async () => {
  await withAmp({ position: 10, speed: 1 }, async (baseUrl, amp) => {
    const res = await move(baseUrl, 60);
    assert.equal(res.status, 502);
    assert.match((await res.json()).error, /did not finish/);
    assert.equal(amp.moving, false);
    assert.equal(msCount(amp), 1);
  });
});

test('a stop already moving on its own is stopped, and no MG is sent', async () => {
  await withAmp({ position: 40, speed: 20 }, async (baseUrl, amp) => {
    amp.startMove(10);
    const res = await move(baseUrl, 30);
    assert.equal(res.status, 502);
    assert.match((await res.json()).error, /moving on its own/);
    assert.equal(mgCount(amp), 0);
    assert.equal(amp.moving, false);
  });
});

test('the echo is right but the stop did not arrive: fail after the move', async () => {
  await withAmp({ position: 10, goTo: () => 28.75 }, async (baseUrl) => {
    const res = await move(baseUrl, 29.5);
    assert.equal(res.status, 502);
    const { error } = await res.json();
    assert.match(error, /reads 28.75/);
    assert.match(error, /do not cut/);
  });
});

test('a P that is never answered: nothing is sent', async () => {
  await withAmp({ position: 10, mangle: (c) => (c === 'P\r' || c === '\r' ? '' : c) }, async (baseUrl, amp) => {
    const res = await move(baseUrl, 29.5);
    assert.equal(res.status, 502);
    assert.match((await res.json()).error, /did not answer a position check/);
    assert.equal(mgCount(amp), 0);
  });
});

test('an amp error other than BAD ARG is not retried', async () => {
  await withAmp({ position: 10, mangle: onMg({ 1: 'MG\r' }) }, async (baseUrl, amp, mod) => {
    // swap the BAD ARG for a limit error
    const emit = amp.parser.emit.bind(amp.parser);
    amp.parser.emit = (ev, line) => emit(ev, String(line).includes('EC=2') ? '\n  X  EC=6 ERR_MOVEMAX' : line);
    const res = await move(baseUrl, 29.5);
    assert.equal(res.status, 502);
    assert.equal(mgCount(amp), 1);
  });
});

test('replies nobody asked for are logged as stray and reported in /status', async () => {
  await withAmp({ position: 10 }, async (baseUrl, amp, mod) => {
    amp.parser.emit('data', '\nMGS 10000.000');
    assert.equal(mod._lastStray().line, 'MGS 10000.000');
    const res = await fetch(`${baseUrl}/status`, { headers });
    assert.equal((await res.json()).lastStray.line, 'MGS 10000.000');
  });
});

// The crash on Dec 10 2026 (docs/samples/serial.log lines 15583-15595), with
// the stop at 25.313" and the end of travel at 12":
//   14:17:04  MG22.313 -> "X EC=2 BAD ARG"
//   14:17:06  MG22.313 -> nothing for 17 s (its "3\r" lost: "MG22.31" buffered)
//   14:17:23  P -> completes it: "MGS 22.309", the stop starts moving; the old
//             bridge read a position report as the P answer and sent MG22.313
//             again mid-move; 17.957, 12.933 ... into the end of travel.
// The third MG is assumed to have arrived as "MG2.313" (a lost "2"), which is
// where the stop was heading.
test('replay of the Dec 10 crash: every bad command is stopped, nothing crashes', async () => {
  await withAmp({
    position: 25.313,
    speed: 20,
    hardStop: 12,
    mangle: onMg({ 1: 'MG\r', 2: 'MG22.31', 3: 'MG2.313\r' }),
  }, async (baseUrl, amp) => {
    const res = await move(baseUrl, 22.313);
    assert.equal(res.status, 502);
    const body = await res.json();
    assert.match(body.error, /Do not cut/);

    assert.equal(amp.crashed, false);
    assert.equal(amp.moving, false);
    assert.equal(amp.mgWhileMoving, 0, 'no MG was sent while the stop was moving');
    assert.ok(amp.position > 22, `stop came to rest at ${amp.position}`);
    // the half command was flushed and stopped, and so was MG2.313
    assert.ok(amp.received.includes('MG22.31'));
    assert.equal(msCount(amp), 2);
    assert.equal(body.position, amp.position);
  });
});

test('replay of the Dec 10 crash with only the first two commands garbled: the third try gets there', async () => {
  await withAmp({
    position: 25.313,
    speed: 20,
    hardStop: 12,
    mangle: onMg({ 1: 'MG\r', 2: 'MG22.31' }),
  }, async (baseUrl, amp) => {
    const res = await move(baseUrl, 22.313);
    assert.equal(res.status, 200);
    assert.equal((await res.json()).position, 22.313);
    assert.equal(amp.crashed, false);
    assert.equal(amp.mgWhileMoving, 0);
  });
});
