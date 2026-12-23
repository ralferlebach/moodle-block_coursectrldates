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
 * User stories: the Scheduling Assistant only reports success the server confirmed (dates #6).
 *
 * @module     block_coursectrldates/assistant_errors.spec
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const { test, expect } = require('@playwright/test');
const { loginAs, open, env, expectAccessible } = require('./helpers');

const BLOCK = '[data-region="block-coursectrldates"]';
const SPLASH = `${BLOCK} [data-region="coursectrldates-splash"]`;
const ERROR = `${BLOCK} [data-region="coursectrldates-splash-error"]`;
const SERVICE = /lib\/ajax\/service(-nologin)?\.php.*block_coursectrldates_block_action/;

test.describe.configure({ mode: 'serial' });

/**
 * Open the new course as the teacher and wait for the assistant.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {string} courseid Course id.
 * @returns {Promise<void>}
 */
async function openAssistant(page, courseid = env('COURSECTRLDATES_NEWCOURSEID')) {
  await loginAs(page, env('COURSECTRL_TEACHER'), env('COURSECTRL_PASSWORD'));
  await open(page, `/course/view.php?id=${courseid}`);
  await expect(page.locator(SPLASH)).toBeVisible();
}

/**
 * Turn the assistant off and confirm the question about its scope.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @returns {Promise<void>}
 */
async function turnOff(page) {
  await page.locator(SPLASH).getByRole('button', { name: 'Switch off for this course' }).click();
  const dialog = page.getByRole('dialog').filter({ hasText: 'for all teachers of the course' });
  await expect(dialog).toBeVisible();
  await dialog.getByRole('button', { name: 'Switch off for this course' }).click();
}

const failures = [
  ['HTTP 500', (route) => route.fulfill({ status: 500, body: 'Internal Server Error' }), 'could not be saved'],
  ['HTTP 403', (route) => route.fulfill({ status: 403, body: 'Forbidden' }), 'not allowed'],
  ['a Moodle permission exception', (route) => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify([{ error: true, exception: { errorcode: 'nopermissions', message: 'No permission' } }]),
  }), 'not allowed'],
  ['a dropped connection', (route) => route.abort('internetdisconnected'), 'could not be saved'],
];

for (const [name, handler, message] of failures) {
  test(`"Switch off for this course" with ${name} keeps the assistant and says so`, async ({ page }) => {
    await openAssistant(page);
    await page.route(SERVICE, handler);
    let reloaded = false;
    page.on('framenavigated', (frame) => {
      if (frame === page.mainFrame()) {
        reloaded = true;
      }
    });
    await turnOff(page);
    const error = page.locator(ERROR);
    await expect(error).toBeVisible();
    await expect(error).toContainText(message);
    await expect(error).toBeFocused();
    expect(reloaded).toBe(false);
    // The button is usable again for a retry.
    await expect(page.locator(SPLASH).getByRole('button', { name: 'Switch off for this course' })).toBeEnabled();
    await expectAccessible(page, SPLASH);
    // The server state did not change: after a reload the assistant is still offered.
    await page.unroute(SERVICE);
    await page.reload();
    await expect(page.locator(SPLASH)).toBeVisible();
  });
}

test('"Check dates now" does not navigate when the server fails', async ({ page }) => {
  await openAssistant(page);
  await page.route(SERVICE, (route) => route.fulfill({ status: 500, body: 'Internal Server Error' }));
  const url = page.url();
  await page.locator(SPLASH).getByRole('link', { name: 'Check dates now' }).click();
  await expect(page.locator(ERROR)).toBeVisible();
  expect(page.url()).toBe(url);
});

test('a request that never answers ends with a timeout message', async ({ page }) => {
  await openAssistant(page);
  let held = null;
  await page.route(SERVICE, (route) => {
    // Held until the client gave up; then dropped so it never reaches the server.
    held = route;
  });
  await page.locator(BLOCK).evaluate((el) => {
    el.dataset.ajaxTimeout = '1500';
  });
  await turnOff(page);
  await expect(page.locator(ERROR)).toContainText('did not answer in time');
  expect(held).not.toBeNull();
  await held.abort('timedout');
  await page.unroute(SERVICE);
  await page.reload();
  await expect(page.locator(SPLASH)).toBeVisible();
});

test('a student is not offered the assistant', async ({ page }) => {
  await loginAs(page, env('COURSECTRLDATES_STUDENT'), env('COURSECTRL_PASSWORD'));
  await open(page, `/course/view.php?id=${env('COURSECTRLDATES_NEWCOURSEID')}`);
  // The page is fully rendered (the block, if shown, is in the DOM even when the drawer is closed).
  await expect(page.locator('#page-footer, footer').first()).toBeAttached();
  await expect(page.locator(SPLASH)).toHaveCount(0);
  await expect(page.getByText('Would you like to set up all new dates')).toHaveCount(0);
});

test('"Switch off for this course" reloads only after the server confirmed it, and the assistant stays off', async ({ page }) => {
  await openAssistant(page, env('COURSECTRLDATES_OFFCOURSEID'));
  // Pass the real request through and keep its answer; the page reloads right after it.
  let body = null;
  await page.route(SERVICE, async (route) => {
    const response = await route.fetch();
    body = await response.json();
    await route.fulfill({ response });
  });
  const reloaded = page.waitForEvent('load');
  await turnOff(page);
  await reloaded;
  expect(body[0].error).toBe(false);
  expect(body[0].data).toBe(true);
  await page.unroute(SERVICE);
  await expect(page.locator(SPLASH)).toHaveCount(0);
  await page.reload();
  await expect(page.locator(SPLASH)).toHaveCount(0);
});

test('cancelling "Switch off for this course" sends nothing and returns the focus', async ({ page }) => {
  await openAssistant(page);
  let requests = 0;
  await page.route(SERVICE, (route) => {
    requests++;
    return route.continue();
  });
  const button = page.locator(SPLASH).getByRole('button', { name: 'Switch off for this course' });
  await button.click();
  const dialog = page.getByRole('dialog').filter({ hasText: 'for all teachers of the course' });
  await expect(dialog).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(button).toBeFocused();
  expect(requests).toBe(0);
});

test('"Later" hides the message until the page is loaded again', async ({ page }) => {
  await openAssistant(page);
  await expect(page.locator(SPLASH)).toContainText('until you reload the page');
  await page.locator(SPLASH).getByRole('button', { name: 'Later' }).click();
  await expect(page.locator(SPLASH)).toHaveCount(0);
  await expect(page.locator(`${BLOCK} [data-region="coursectrldates-main"]`)).toBeVisible();
  await page.reload();
  await expect(page.locator(SPLASH)).toBeVisible();
});
