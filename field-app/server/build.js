'use strict';
const fs = require('fs');
const path = require('path');

/**
 * The build stamp the Dockerfile writes into public/app.js (`const BUILD = { date, tag, commit }`), read from the
 * file this server actually serves, so /healthz can never disagree with the code phones download. Phones compare
 * it with the stamp they are running and reload when it differs. Empty when run from source (no stamp).
 */
function readBuild(file = path.join(__dirname, '..', 'public', 'app.js')) {
  try {
    const m = fs.readFileSync(file, 'utf8').match(/^const BUILD = \{ date: '([^']*)', tag: '([^']*)', commit: '([^']*)' \};/m);
    return m ? buildId({ date: m[1], tag: m[2], commit: m[3] }) : '';
  } catch {
    return '';
  }
}

/** One string for a build; the same rule runs in app.js (buildId there). */
const buildId = (b) => (b.date || b.commit ? [b.date, b.tag, b.commit].join('|') : '');

module.exports = { readBuild, buildId };
