// A pretend TigerStop amp for tests, close enough to the real one to replay
// logs/serial.log: it collects characters until "\r" and only then acts, so a
// command that lost its "\r" waits for the next bytes and runs late (with
// parseFloat semantics, "MG22.31P" moves to 22.31); MG answers "MGS <target>",
// sends a position report every reportMs while moving and "MGF <target>" on
// arrival; P answers with the position; MS stops it and answers "MSS".
//
// mangle(cmd, n) rewrites the n-th command the bridge sends (counted at each
// "\r" it writes) before the amp receives it, the way the real serial line
// drops characters. dropRx(line) loses a reply on its way back.
// hardStop is the physical end of travel: driving past it sets crashed.

const { EventEmitter } = require('node:events');

function createAmp({
  position = 10,
  speed = 2000, // inches per second
  reportMs = 5,
  hardStop = null,
  mangle = (cmd) => cmd,
  dropRx = () => false,
  // where the stop really goes for a requested target (a faulty amp)
  goTo = (target) => target,
} = {}) {
  const parser = new EventEmitter();
  const amp = {
    position,
    moving: false,
    crashed: false,
    mgWhileMoving: 0,
    commands: [], // what the bridge sent, one entry per "\r"
    received: [], // what the amp parsed, one entry per "\r" it got
    writes: [], // raw port.write chunks
    replies: [],
    parser,
  };

  let bridgeLine = '';
  let input = '';
  let timer = null;
  let dest = null;
  let echoed = null;

  function reply(line) {
    if (dropRx(line)) return;
    amp.replies.push(line);
    setImmediate(() => parser.emit('data', `\n${line}`));
  }

  function halt() {
    clearInterval(timer);
    timer = null;
    amp.moving = false;
  }

  function step() {
    const delta = (speed * reportMs) / 1000;
    const dir = Math.sign(dest - amp.position);
    let next = amp.position + dir * delta;
    if ((dest - next) * dir <= 0) next = dest;
    if (hardStop !== null && next < hardStop) {
      amp.position = hardStop;
      amp.crashed = true;
      halt();
      return;
    }
    amp.position = Number(next.toFixed(3));
    reply(amp.position.toFixed(3));
    if (amp.position === dest) {
      halt();
      reply(`MGF ${echoed.toFixed(3)}`);
    }
  }

  // start moving toward target without any command (a late move, a reboot seek)
  amp.startMove = (target) => {
    if (amp.moving) amp.mgWhileMoving++;
    echoed = target;
    dest = goTo(target);
    amp.moving = true;
    clearInterval(timer);
    timer = setInterval(step, reportMs);
  };

  function execute(raw) {
    amp.received.push(raw);
    const cmd = raw.replace(/\s+/g, '');
    if (cmd === '') return;
    if (cmd.startsWith('MG')) {
      const t = parseFloat(cmd.slice(2));
      if (!Number.isFinite(t)) return reply('  X  EC=2 BAD ARG');
      const target = Number(t.toFixed(3));
      reply(`MGS ${target.toFixed(3)}`);
      amp.startMove(target);
      return;
    }
    if (cmd.startsWith('MS')) {
      halt();
      reply('MSS');
      return;
    }
    if (cmd.startsWith('P')) return reply(amp.position.toFixed(3));
    reply('  X  EC=1 BAD COMD');
  }

  function receive(text) {
    for (const ch of text) {
      if (ch === '\r') {
        const cmd = input;
        input = '';
        execute(cmd);
      } else {
        input += ch;
      }
    }
  }

  amp.port = {
    write(chunk, cb) {
      amp.writes.push(chunk);
      for (const ch of chunk) {
        bridgeLine += ch;
        if (ch === '\r') {
          const cmd = bridgeLine;
          bridgeLine = '';
          amp.commands.push(cmd);
          receive(mangle(cmd, amp.commands.length));
        }
      }
      if (cb) cb();
    },
  };

  amp.dispose = () => halt();

  return amp;
}

module.exports = { createAmp };
