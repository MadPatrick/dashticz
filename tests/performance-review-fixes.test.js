const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');

test('DT_dial exposes make() for switches.js and tempcontrol.js', () => {
  const dial = read('js/components/dial.js');
  assert.match(dial, /make: function \(block\) \{/);
  assert.match(dial, /block\._dialMe/);
});

test('graph gradients use the Chart.js 4 API', () => {
  const graph = read('js/components/graph.js');
  assert.doesNotMatch(graph, /_meta|_model/);
  assert.match(graph, /dataset\.backgroundColor = gradientFill/);
  assert.match(graph, /parseInt\(me\.block\.interval, 10\)/);
  assert.doesNotMatch(graph, /me\.hasBlock/);
});

test('sonarr keeps refreshing after a refresh and after a failure', () => {
  const sonarr = read('js/sonarr.js');
  assert.doesNotMatch(sonarr, /\.state'\)\.replaceWith/);
  assert.match(sonarr, /\.fail\(scheduleRefresh\)/);
});

test('garbage and xmltv keep old data after a failed refresh', () => {
  assert.match(
    read('js/components/garbage.js'),
    /if \(!me\.hasData\) renderTemplate/
  );
  assert.match(read('js/components/xmltvguide.js'), /if \(!me\.hasData\)/);
});

test('ical bridge never returns an empty body for invalid UTF-8', () => {
  const php = read('vendor/dashticz/ical/index.php');
  assert.match(php, /JSON_INVALID_UTF8_SUBSTITUTE/);
});

test('lms and garbage config no longer poll every 500 ms', () => {
  for (const file of ['js/lmsconfig.js', 'js/garbageconfig.js']) {
    const src = read(file);
    assert.doesNotMatch(
      src,
      /setInterval\((tick|refreshGarbageEnhancements), POLL_MS\)/
    );
    assert.match(src, /MutationObserver/);
  }
});

test('small fixes: battery level replace, evohome hold release', () => {
  assert.match(read('js/blocks.js'), /container\.replaceWith\(html\)/);
  assert.match(
    read('js/tempcontrol.js'),
    /Domoticz\.release\(idx\); \/\/release the hold/
  );
});
