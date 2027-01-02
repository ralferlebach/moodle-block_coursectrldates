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
 * User stories: a teacher keeps an eye on upcoming course dates.
 *
 * @module     block_coursectrldates/course_dates.spec
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const { test, expect } = require('@playwright/test');
const { loginAs, open, env, fitsViewport, expectAccessible } = require('./helpers');

// This file always records a trace, so that the CI artifact holds one also for a green run.
test.use({ trace: 'on' });

const BLOCK = '[data-region="block-coursectrldates"]';

test.beforeEach(async ({ page }) => {
  await loginAs(page, env('COURSECTRL_TEACHER'), env('COURSECTRL_PASSWORD'));
});

test('a teacher sees the next due date of the course in the block', async ({ page }) => {
  await open(page, `/course/view.php?id=${env('COURSECTRLDATES_COURSEID')}`);
  const list = page.locator(`${BLOCK} [data-region="coursectrldates-eventlist"]`);
  await expect(list).toBeVisible();
  await expect(list).toContainText('Essay due soon');
  await expect(page.locator(`${BLOCK} [data-region="coursectrldates-splash"]`)).toHaveCount(0);
});

test('an entry leads to the course position, the activity and its settings', async ({ page }) => {
  await open(page, `/course/view.php?id=${env('COURSECTRLDATES_COURSEID')}`);
  const entry = page.locator(`${BLOCK} [data-region="coursectrldates-eventlist"] li`).filter({ hasText: 'Essay due soon' });
  const position = await entry.locator('[data-link="position"]').getAttribute('href');
  const view = await entry.locator('[data-link="view"]').getAttribute('href');
  const settings = await entry.locator('[data-link="settings"]').getAttribute('href');
  expect(position).toMatch(/\/course\/(view|section)\.php\?id=\d+#module-\d+$/);
  expect(view).toMatch(/\/mod\/assign\/view\.php\?id=\d+/);
  expect(settings).toMatch(/\/course\/modedit\.php\?update=\d+/);
  for (const href of [position, view, settings]) {
    expect((await page.request.get(href)).status(), href).toBe(200);
  }
});

test('in a new course the Scheduling Assistant is offered and can be postponed with the keyboard', async ({ page }) => {
  await open(page, `/course/view.php?id=${env('COURSECTRLDATES_NEWCOURSEID')}`);
  const splash = page.locator(`${BLOCK} [data-region="coursectrldates-splash"]`);
  await expect(splash).toBeVisible();
  await expect(splash).toContainText('Scheduling Assistant');
  const later = splash.locator('[data-action="defer-help"]');
  await later.focus();
  await page.keyboard.press('Enter');
  await expect(splash).toBeHidden();
  await expect(page.locator(`${BLOCK} [data-region="coursectrldates-main"]`)).toBeVisible();
});

test('the block fits a 360 px wide screen and has no serious accessibility violations', async ({ page }) => {
  await page.setViewportSize({ width: 360, height: 800 });
  await open(page, `/course/view.php?id=${env('COURSECTRLDATES_COURSEID')}`);
  // On narrow screens Boost shows blocks in a drawer that starts closed.
  const block = page.locator(BLOCK);
  if (!(await block.isVisible())) {
    await page.getByRole('button', { name: 'Open block drawer' }).click();
  }
  await expect(block).toBeVisible();
  // Let the drawer finish sliding in before measuring.
  await expect(page.locator('.drawer.drawer-right.show')).toHaveCount(1);
  await expect.poll(async () => (await block.boundingBox()).x, { intervals: [250, 250, 500] }).toBeGreaterThanOrEqual(0);
  await page.waitForTimeout(600);
  await fitsViewport(page, BLOCK);
  await expectAccessible(page, BLOCK);
});
