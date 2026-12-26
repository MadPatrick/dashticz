// @ts-check
/* global Domoticz */
import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

// The compact Selector Switch with two to four levels is a switch with a
// sliding knob (js/blocks.js selectorKnob(), themes/modern-dark).

const baseUrl = process.env.DASHTICZ_TEST_URL || 'http://build:8082';
const root = path.join(__dirname, '..');

const SECTION = `
config['theme'] = 'modern-dark';
blocks['shutter'] = {idx: 9001, width: 3, hide_data: false, last_update: false, image: 'custom/blinds.png', compactSelector: true};
blocks['scene'] = {idx: 9002, width: 3, last_update: false, compactSelector: true};
if (typeof screens === 'undefined') var screens = {}
screens[1] = {layout: 'grid', gridColumns: 12, rowHeight: 10, gap: 5, mobileLayout: 'stack', blocks: [
  {key: 'shutter', grid: {x: 1, y: 1, w: 4, h: 9}},
  {key: 'scene', grid: {x: 5, y: 1, w: 4, h: 9}},
]};
`;

let cfgName = '';
let cfgPath = '';

test.beforeEach(async ({ request }, testInfo) => {
  cfgName = `CONFIGSEL${process.pid}${testInfo.workerIndex}${Date.now()}.js`;
  cfgPath = path.join(root, 'custom', cfgName);
  fs.writeFileSync(
    cfgPath,
    fs.readFileSync(path.join(root, 'tests', 'CONFIG.pw.js'), 'utf8') +
      SECTION +
      `// ${cfgName}\n`
  );
  const served = await request
    .get(`${baseUrl}/custom/${cfgName}`)
    .then((response) => response.text())
    .catch(() => '');
  test.skip(
    !served.includes(`// ${cfgName}`),
    'dashboard is not served from this checkout'
  );
});

test.afterEach(async ({ page }) => {
  await page.goto('about:blank').catch(() => {});
  fs.rmSync(cfgPath, { force: true });
});

const setDevice = (page, idx, Name, names, Level) =>
  page.evaluate(
    ([idx, Name, names, Level]) =>
      Domoticz.setDevice(idx, {
        idx: String(idx),
        Name,
        Type: 'Light/Switch',
        SubType: 'Selector Switch',
        SwitchType: 'Selector',
        Status: 'Set Level',
        Data: 'Set Level',
        LastUpdate: '2026-01-01 10:00:00',
        Level,
        LevelInt: Level,
        LevelNames: Domoticz.info.levelNamesEncoded ? btoa(names) : names,
        LevelActions: '',
        LevelOffHidden: false,
        SelectorStyle: 0,
        Image: 'Light',
        HardwareName: 'test',
      }),
    [idx, Name, names, Level]
  );

test('the knob slides to the level that is tapped', async ({ browser }) => {
  const context = await browser.newContext({
    baseURL: baseUrl,
    hasTouch: true,
    viewport: { width: 1000, height: 600 },
  });
  const page = await context.newPage();
  try {
    await page.goto(`/?cfg=${cfgName}`);
    await expect(page.locator('body')).not.toHaveClass(/loading/);
    await page.waitForFunction(() => typeof Domoticz !== 'undefined');
    await setDevice(page, 9001, 'Bay 1', 'Open|Half|Dicht', 0);
    await setDevice(page, 9002, 'Scene', 'A|B|C|D|E', 10);

    const tile = page.locator('.mh:has(.dt-sc-slide)');
    await expect(tile).toHaveCount(1); // five levels stay separate buttons
    const buttons = tile.locator('.btn');
    await expect(buttons).toHaveCount(3);
    const center = async (locator) => {
      const box = await locator.boundingBox();
      return box ? box.x + box.width / 2 : -1;
    };
    const knobAt = (index) =>
      expect
        .poll(async () =>
          Math.abs(
            (await center(tile.locator('.dt-sc-knob'))) -
              (await center(buttons.nth(index)))
          )
        )
        .toBeLessThan(3);
    await knobAt(0);

    // Big enough to tap, inside the tile and clear of the title.
    const box = await tile.boundingBox();
    const track = await tile.locator('.dt-sc-slide').boundingBox();
    const title = await tile.locator('.title').boundingBox();
    expect(track.height).toBeGreaterThanOrEqual(40);
    expect(track.width).toBeGreaterThan(box.width - 40);
    expect(track.y).toBeGreaterThanOrEqual(title.y + title.height);
    expect(track.y + track.height).toBeLessThan(box.y + box.height);

    await buttons.nth(2).tap();
    await expect(tile.locator('.dt-sc-knob')).toHaveClass(/dt-sc-move/);
    // Domoticz confirms: the tile is rendered again, the knob stays there.
    await setDevice(page, 9001, 'Bay 1', 'Open|Half|Dicht', 20);
    await knobAt(2);
    await expect(buttons.nth(2)).toHaveClass(/active/);

    // A level that is none of the buttons has no knob.
    await setDevice(page, 9001, 'Bay 1', 'Open|Half|Dicht', 55);
    await expect(tile.locator('.dt-sc-knob')).toHaveCount(0);
  } finally {
    await context.close();
  }
});
