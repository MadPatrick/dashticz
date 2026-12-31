const assert = require('node:assert/strict');
const path = require('node:path');
const test = require('node:test');
const { execFileSync } = require('node:child_process');

const root = path.resolve(__dirname, '..');

// Runs a PHP snippet with the garbage providers loaded and returns its JSON.
function php(code) {
  const script = `
    function report($msg, $type) {}
    require '${path.join(root, 'vendor/dashticz/garbage/providers.php').replace(/\\/g, '/')}';
    echo json_encode((function () { ${code} })());
  `;
  return JSON.parse(execFileSync('php', ['-r', script], { encoding: 'utf8' }));
}

test('Burgerportaal knows Utrecht and turns the calendar into dates', () => {
  assert.equal(
    php("return burgerportaalOrganisations()['utrecht'];"),
    '452048812597339479'
  );
  const dates = php(`return burgerportaalCalendarToDates(array(
      array('fraction' => 'GFT', 'collectionDate' => '2027-01-02T00:00:00.000Z'),
      array('fraction' => 'REST', 'collectionDate' => '2027-01-02'),
      array('fraction' => '', 'collectionDate' => '2027-01-03'),
      'junk',
    ));`);
  assert.deepEqual(dates, {
    '2027-01-02': { GFT: '2027-01-02', REST: '2027-01-02' },
  });
});

test('Reinis: the session action id is found on the page or in a chunk', () => {
  const id = '40e9e910c92ad2df3a6e7323c73dc0a3658eb0fb12';
  const js = `(0,a.createServerReference)("${id}",a.callServer,void 0,a.findSourceMapURL,"ensureAnonSessionAction")`;
  assert.equal(
    php(
      `return reinisFindActionId(${JSON.stringify(js)}, function ($u) { return ''; });`
    ),
    id
  );
  assert.equal(
    php(`return reinisFindActionId('<script src="/_next/static/chunks/app-1.js"></script>',
      function ($u) { return $u === 'https://reinis.nl/_next/static/chunks/app-1.js' ? ${JSON.stringify(js)} : ''; });`),
    id
  );
  assert.equal(
    php(
      "return reinisFindActionId('<html></html>', function ($u) { return ''; });"
    ),
    ''
  );
});

test('Reinis: only calendar links on Reinis or Scoop are fetched', () => {
  assert.equal(
    php(
      "return reinisIcalUrlAllowed('https://reinis.nl/api/proxy/pickups/ical/abc?t=1');"
    ),
    true
  );
  assert.equal(
    php(
      "return reinisIcalUrlAllowed('https://website.scoopresident.com/ical/x');"
    ),
    true
  );
  assert.equal(
    php("return reinisIcalUrlAllowed('http://reinis.nl/x');"),
    false
  );
  assert.equal(
    php("return reinisIcalUrlAllowed('https://evilreinis.nl/x');"),
    false
  );
  assert.equal(
    php("return reinisIcalUrlAllowed('https://127.0.0.1/x');"),
    false
  );
});

test('iCal events become date => title', () => {
  const ical = [
    'BEGIN:VCALENDAR',
    'BEGIN:VEVENT',
    'DTSTART;VALUE=DATE:20270104',
    'SUMMARY:Restafval inzameling',
    'END:VEVENT',
    'BEGIN:VEVENT',
    'DTSTART;VALUE=DATE:20270104',
    'SUMMARY:GFT',
    '  inzameling', // folded line: the first space is the fold
    'END:VEVENT',
    'END:VCALENDAR',
  ].join('\r\n');
  assert.deepEqual(php(`return icalToDates(${JSON.stringify(ical)});`), {
    '2027-01-04': {
      'Restafval inzameling': '2027-01-04',
      'GFT inzameling': '2027-01-04',
    },
  });
});
