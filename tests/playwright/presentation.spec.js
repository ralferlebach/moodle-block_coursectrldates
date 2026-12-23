// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * User stories: the block in every presentation Moodle offers (dates #7, #8).
 *
 * @module     block_coursectrldates/presentation.spec
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const { test, expect } = require('@playwright/test');
const { loginAs, open, env, fitsViewport, expectAccessible, setDark } = require('./helpers');

const BLOCK = '[data-region="block-coursectrldates"]';
const THEMES = env('COURSECTRL_THEMES').split(',');
const SPLASH = '[data-region="coursectrldates-splash"]';

/** Classes that are hooks for scripts, tests or Moodle itself, not styles. */
const HOOKS = /^(block-coursectrldates|coursectrl-|cc$|cc-|ccwf-|icon$|iconsize|activityicon|fa$|fa-|month-current)/;

/**
 * Open a course page with the block visible, also where a narrow screen keeps it in a drawer.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {string} courseid Course id.
 * @param {string} theme Theme name.
 * @returns {Promise<import('@playwright/test').Locator>} First block.
 */
async function openBlock(page, courseid, theme = 'boost') {
  await open(page, `/course/view.php?id=${courseid}&theme=${theme}`);
  const block = page.locator(BLOCK).first();
  const drawer = page.getByRole('button', { name: 'Open block drawer' });
  if (!(await block.isVisible()) && await drawer.count()) {
    await drawer.click();
  }
  await expect(block).toBeVisible();
  if (await page.locator('.drawer.drawer-right').count()) {
    await expect.poll(async () => (await block.boundingBox()).x, { intervals: [250, 250, 500] }).toBeGreaterThanOrEqual(0);
    await page.waitForTimeout(600);
  }
  return block;
}

for (const theme of THEMES) {
  for (const width of [320, 360, 768, 1280]) {
    test(`${theme}, ${width} px: dates and assistant fit and are accessible`, async ({ page }, testInfo) => {
      await page.setViewportSize({ width, height: 900 });
      await loginAs(page, env('COURSECTRL_TEACHER'), env('COURSECTRL_PASSWORD'));
      for (const [name, course] of [['dates', 'COURSECTRLDATES_COURSEID'], ['assistant', 'COURSECTRLDATES_NEWCOURSEID']]) {
        const block = await openBlock(page, env(course), theme);
        expect(await page.evaluate(() => M.cfg.theme)).toBe(theme);
        await fitsViewport(page, BLOCK);
        // A long name is shortened; its icons stay whole and beside each other.
        const covered = await page.locator(`${BLOCK} li a[data-link]:visible`).evaluateAll((els) => els.filter((el) => {
          el.scrollIntoView({ block: 'center', behavior: 'instant' });
          const box = el.getBoundingClientRect();
          const hit = document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2);
          return !el.contains(hit);
        }).map((el) => el.outerHTML.slice(0, 160)));
        expect(covered).toEqual([]);
        await expectAccessible(page, BLOCK);
        await testInfo.attach(`${theme}-${width}-${name}`, { body: await block.screenshot(), contentType: 'image/png' });
      }
    });
  }

  test(`${theme}: every style class the block uses exists in this theme`, async ({ page }) => {
    await loginAs(page, env('COURSECTRL_TEACHER'), env('COURSECTRL_PASSWORD'));
    const unknown = new Set();
    for (const course of ['COURSECTRLDATES_COURSEID', 'COURSECTRLDATES_NEWCOURSEID']) {
      await openBlock(page, env(course), theme);
      const missing = await page.evaluate((selector) => {
        const defined = new Set();
        const collect = (rules) => {
          for (const rule of rules) {
            for (const match of (rule.selectorText || '').matchAll(/\.((?:[\w-]|\\.)+)/g)) {
              defined.add(match[1].replace(/\\/g, ''));
            }
            if (rule.cssRules) {
              collect(rule.cssRules);
            }
          }
        };
        [...document.styleSheets].forEach((sheet) => collect(sheet.cssRules));
        const used = new Set();
        document.querySelectorAll(`${selector}, ${selector} *`).forEach((el) => el.classList.forEach((c) => used.add(c)));
        return [...used].filter((c) => !defined.has(c));
      }, BLOCK);
      missing.filter((name) => !HOOKS.test(name)).forEach((name) => unknown.add(name));
    }
    // Pairs written for both Bootstrap versions: one of the two is enough.
    const pairs = { 'visually-hidden': 'sr-only', 'sr-only': 'visually-hidden' };
    const left = [...unknown].filter((name) => !(pairs[name] && !unknown.has(pairs[name])));
    expect(left).toEqual([]);
  });
}

for (const [name, media, dark] of [
  ['dark', { colorScheme: 'dark' }, true],
  ['high contrast', { forcedColors: 'active' }, false],
  ['reduced motion', { reducedMotion: 'reduce' }, false],
]) {
  test(`${name}: the dates stay readable and today and dated days are recognisable`, async ({ page }, testInfo) => {
    await page.emulateMedia(media);
    await loginAs(page, env('COURSECTRL_TEACHER'), env('COURSECTRL_PASSWORD'));
    const block = await openBlock(page, env('COURSECTRLDATES_COURSEID'));
    if (dark) {
      test.skip(!await setDark(page), 'Moodle itself is not readable with dark colours in this release');
    }
    await expectAccessible(page, BLOCK);
    const styles = await block.evaluate((el) => {
      const box = (cell) => {
        const style = getComputedStyle(cell);
        return [style.borderTopWidth, style.borderTopStyle, style.outlineStyle, style.backgroundColor].join('|');
      };
      const plain = [...el.querySelectorAll('.cc')].find((c) => c.className.trim() === 'cc');
      return { today: box(el.querySelector('.cc-today')), dated: box(el.querySelector('.cc-primary, .cc-danger')),
        plain: box(plain) };
    });
    expect(styles.today).not.toBe(styles.plain);
    expect(styles.dated).not.toBe(styles.plain);
    await testInfo.attach(name, { body: await block.screenshot(), contentType: 'image/png' });
  });
}

test('with the keyboard a teacher goes from a calendar day to its dates', async ({ page }) => {
  await loginAs(page, env('COURSECTRL_TEACHER'), env('COURSECTRL_PASSWORD'));
  const block = await openBlock(page, env('COURSECTRLDATES_COURSEID'));
  await expect(block.locator('[aria-current="date"]')).toHaveCount(1);
  const day = block.locator('a.block-coursectrldates-day[data-daykey]').first();
  const key = await day.getAttribute('data-daykey');
  await expect(day).toHaveAccessibleName(/\d{4}: 1 date/);
  await day.focus();
  await page.keyboard.press('Enter');
  const heading = block.locator(`[data-region="coursectrldates-day"][data-daykey="${key}"] [tabindex="-1"]`);
  await expect(heading).toBeFocused();
  // The next stop is an action of that day, not the top of the page.
  await page.keyboard.press('Tab');
  expect(await page.evaluate((k) => document.activeElement.closest('[data-daykey]')?.dataset.daykey === k, key)).toBe(true);
});

test('the links of an entry are the same as on the timeline and really open', async ({ page }) => {
  await loginAs(page, env('COURSECTRL_TEACHER'), env('COURSECTRL_PASSWORD'));
  const course = env('COURSECTRLDATES_COURSEID');
  for (const theme of THEMES) {
    for (const [name, module] of [['Essay due soon', 'assign'], ['Quiz closing soon', 'quiz']]) {
      const targets = {};
      for (const kind of ['position', 'view', 'settings']) {
        await openBlock(page, course, theme);
        const link = page.locator(`${BLOCK} li`).filter({ hasText: name }).locator(`[data-link="${kind}"]`);
        targets[kind] = await link.getAttribute('href');
        await link.click();
        await page.waitForLoadState('domcontentloaded');
      }
      expect(targets.view).toContain(`/mod/${module}/view.php?id=`);
      expect(targets.settings).toContain('/course/modedit.php?update=');
      await open(page, targets.position);
      const id = new URL(targets.position).hash;
      await expect(page.locator(id)).toContainText(name);
      await open(page, `/local/coursectrl/timeline.php?courseid=${course}&theme=${theme}`);
      const row = page.locator('[data-region="local_coursectrl-days"] li').filter({ hasText: name }).first();
      for (const [kind, href] of Object.entries(targets)) {
        await expect(row.locator(`[data-link="${kind}"]`), kind).toHaveAttribute('href', href);
      }
    }
  }
});

test('shift actions are marked as such and open the shift dialog', async ({ page }) => {
  await loginAs(page, env('COURSECTRL_TEACHER'), env('COURSECTRL_PASSWORD'));
  await openBlock(page, env('COURSECTRLDATES_COURSEID'));
  const entry = page.locator(`${BLOCK} li`).filter({ hasText: 'Essay due soon' });
  await expect(entry.locator('[data-link="shift"]')).toHaveAccessibleName(/^Shift this date: Essay due soon/);
  await expect(page.locator(BLOCK).getByRole('group', { name: /^Shift the dates at/ }).first()).toBeVisible();
  await entry.locator('[data-link="shift"]').click();
  await expect(page.locator('#coursectrl-shift-dialog')).toBeVisible();
});

test('a teacher without editing rights sees no settings and no shift actions', async ({ page }) => {
  await loginAs(page, env('COURSECTRLDATES_ASSISTANT'), env('COURSECTRL_PASSWORD'));
  const block = await openBlock(page, env('COURSECTRLDATES_COURSEID'));
  await expect(block.locator('[data-link="position"]').first()).toBeVisible();
  await expect(block.locator('[data-link="view"]').first()).toBeVisible();
  await expect(block.locator('[data-link="settings"], [data-link="shift"]')).toHaveCount(0);
  // Non-editing teachers cannot open the timeline by default: no link that ends in an error page.
  await expect(block.locator('a[href*="/local/coursectrl/"]')).toHaveCount(0);
});

test('two blocks on a page work independently, with unique ids and one reaction per click', async ({ page }) => {
  await loginAs(page, env('COURSECTRL_TEACHER'), env('COURSECTRL_PASSWORD'));
  await openBlock(page, env('COURSECTRLDATES_TWINCOURSEID'));
  await expect(page.locator(BLOCK)).toHaveCount(2);
  const ids = await page.locator(`${BLOCK} [id]`).evaluateAll((els) => els.map((el) => el.id));
  expect(new Set(ids).size).toBe(ids.length);
  const assisted = page.locator(BLOCK).filter({ has: page.locator(SPLASH) });
  const plain = page.locator(BLOCK).filter({ hasNot: page.locator(SPLASH) });
  await expect(assisted).toHaveCount(1);
  await expect(plain.locator('[data-region="coursectrldates-main"]')).toBeVisible();
  // Initialised once more, as after rendering another block: one reaction per click.
  await page.evaluate((selector) => new Promise((resolve) => {
    require(['block_coursectrldates/block'], (B) => {
      document.querySelectorAll(selector).forEach(B.init);
      window.scrolls = 0;
      const original = Element.prototype.scrollIntoView;
      Element.prototype.scrollIntoView = function(...args) {
        window.scrolls++;
        return original.apply(this, args);
      };
      resolve();
    });
  }), BLOCK);
  const target = plain.locator('[data-region="coursectrldates-day"] [tabindex="-1"]').first();
  await plain.locator('a.block-coursectrldates-day[data-daykey]').first().click();
  await expect(target).toBeFocused();
  expect(await page.evaluate(() => window.scrolls)).toBe(1);
  // "Later" affects its own block and the focus moves to the dates that appear.
  await page.locator(SPLASH).getByRole('button', { name: 'Later' }).click();
  await expect(page.locator(SPLASH)).toHaveCount(0);
  await expect(page.locator(`${BLOCK} [data-region="coursectrldates-main"]:focus`)).toBeVisible();
  await expect(page.locator(`${BLOCK} [data-region="coursectrldates-main"]:visible`)).toHaveCount(2);
});
