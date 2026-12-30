// Phase 3e Task 9 on the wp-env dev site: what holds for the booking pages together.
// - One real booking by keyboard alone, from the service to the cancellation: the focus is never lost to the page itself,
//   and no message is said twice.
// - The booking scripts load on their own pages only.
// - Nobody but an administrator can change the templates that hold the booking blocks.
// The service, its booking, its emails and the editor account are marked and deleted.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/booking-gate.spec.mjs --workers=1
// Not beside booking-submit or booking-manage: they use the same calendar.
import { test, expect } from '@playwright/test';
import { MARKER, clearBookings, onDevSite } from './dev-site.mjs';

const MINE = 'booking-gate';
const EMAIL = 'e2e-gate@client.test';
const SERVICE = 'E2E gate session';
const EDITOR = { login: 'e2e-gate-editor', password: 'e2e only: Correct-horse 7' };
/** clearMarked() deletes clients only; this editor account is known by its marker, its name and its role. */
const CLEAR = `${clearBookings(MINE, EMAIL)}
  $editor = get_user_by( 'login', '${EDITOR.login}' );
  if ( $editor && array( 'editor' ) === array_values( $editor->roles ) && '${MINE}' === get_user_meta( $editor->ID, '${MARKER}', true ) ) { wp_delete_user( $editor->ID ); }`;

test.beforeAll(({ baseURL }) => {
  onDevSite(`${CLEAR}
    wp_insert_post( array( 'post_type' => 'ishot_service', 'post_status' => 'publish', 'post_title' => '${SERVICE}', 'menu_order' => 900, 'meta_input' => array( 'bookable' => '1', 'duration_min' => 90, '${MARKER}' => '${MINE}' ) ) );
    wp_insert_user( array( 'user_login' => '${EDITOR.login}', 'user_pass' => '${EDITOR.password}', 'user_email' => '${EDITOR.login}@client.test', 'role' => 'editor', 'meta_input' => array( '${MARKER}' => '${MINE}' ) ) );
    return true;`, baseURL);
});
test.afterAll(async ({ baseURL }) => {
  onDevSite(`${CLEAR} return $gone;`, baseURL);
  await fetch(`http://localhost:8026/api/v1/search?query=${encodeURIComponent(`"${SERVICE}"`)}`, { method: 'DELETE' }).catch(() => {});
});

test.use({ viewport: { width: 1440, height: 900 } });

/** Keeps every new text of a live region, and every moment the focus is on the page itself. */
const watch = () => {
  window.said = [];
  window.lost = [];
  const last = new WeakMap();
  const read = () => {
    for (const el of document.querySelectorAll('[role="status"], [role="alert"], [aria-live="polite"], [aria-live="assertive"]')) {
      const text = el.checkVisibility() ? el.textContent.replace(/\s+/g, ' ').trim() : '';
      if (text && text !== last.get(el)) window.said.push({ text, at: Math.round(performance.now()) });
      last.set(el, text);
    }
  };
  new MutationObserver(read).observe(document, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['hidden', 'class'] });
  document.addEventListener('focusout', () => setTimeout(() => {
    if (document.activeElement === document.body) window.lost.push(document.querySelector('main h1, main h2')?.textContent ?? '');
  }, 300), true);
};

async function tabTo(page, locator, key = 'Tab') {
  await expect(locator).toBeVisible();
  for (let i = 0; i < 70; i += 1) {
    if (await locator.evaluate((el) => el === document.activeElement)) return;
    await page.keyboard.press(key);
  }
  throw new Error(`no tab stop: ${locator}`);
}
/** Goes to a button with Tab and presses it. */
async function use(page, name, key = 'Enter') {
  await tabTo(page, page.getByRole('button', { name, exact: true }).and(page.locator(':visible')).first());
  await page.keyboard.press(key);
}
/** The first free time of the last open day of next month: never inside the studio's cut-off. */
async function chooseTime(page, root) {
  await expect(root.locator('.ish-cal__day:enabled').first()).toBeVisible();
  const month = await root.locator('.ish-cal__head').textContent();
  await use(page, 'Next month');
  await expect(root.locator('.ish-cal__head')).not.toHaveText(month);
  await expect(root.locator('.ish-cal__day:enabled').first()).toBeVisible();
  const stop = root.locator('.ish-cal__day[tabindex="0"]');
  await tabTo(page, stop);
  await page.keyboard.press('Enter');
  const slot = root.locator('.fo-slot:enabled').first();
  await tabTo(page, slot);
  await page.keyboard.press('Space');
  await expect(slot).toHaveAttribute('aria-pressed', 'true');
}

test('one real booking by keyboard alone, from the service to the cancellation', async ({ page }) => {
  test.setTimeout(120_000);
  await page.addInitScript(watch);
  const kept = async (step) => {
    await page.waitForTimeout(350);
    const { said, lost } = await page.evaluate(() => ({ said: window.said.splice(0), lost: window.lost.splice(0) }));
    expect(lost, `${step}: focus on the page itself`).toEqual([]);
    expect(said.filter((one, i) => said.some((other, j) => j < i && other.text === one.text && one.at - other.at < 1000)), `${step}: said twice`).toEqual([]);
    return said.map(({ text }) => text).join('\n');
  };

  await page.goto('/book/');
  await tabTo(page, page.locator('.ish-option', { hasText: SERVICE }));
  await page.keyboard.press('Space');
  await use(page, 'Continue');
  const heading = page.locator('main h2.ish-step-title');
  await expect(heading).toHaveText('02 · Date & time');
  await expect(heading).toBeFocused();
  await kept('service');

  await chooseTime(page, page.locator('main .ish-book'));
  const finish = page.locator('main .ish-book .fo-slot[data-minutes]').first();
  await tabTo(page, finish);
  await page.keyboard.press('Space');
  await expect(finish).toHaveAttribute('aria-pressed', 'true');
  await use(page, 'Continue');
  await expect(heading).toHaveText('03 · Your details');
  await expect(heading).toBeFocused();
  await kept('date');

  await use(page, 'Continue'); // Nothing is filled in: the errors come first.
  await expect(page.locator('#b-name-error')).toBeVisible();
  await kept('errors');
  await tabTo(page, page.locator('#b-name'));
  await page.keyboard.type('Ada Gate');
  await tabTo(page, page.locator('#b-email'));
  await page.keyboard.type(EMAIL);
  await tabTo(page, page.locator('#b-consent'));
  await page.keyboard.press('Space');
  await use(page, 'Continue');
  await expect(heading).toHaveText('04 · Confirm');
  await expect(heading).toBeFocused();
  await kept('details');

  await use(page, 'Send request');
  await expect(page.locator('#done-title')).toBeFocused();
  await kept('sent');

  await use(page, 'Change or cancel');
  await page.waitForURL((url) => '/manage-booking/' === url.pathname);
  await expect(page.locator('main h1:visible')).toHaveText('Your booking');
  await use(page, 'Reschedule');
  await expect(page.locator('#m-move')).toBeFocused();
  await chooseTime(page, page.locator('#resched'));
  await use(page, 'Confirm new time');
  await expect(page.locator('#m-success')).toContainText('Rescheduled to');
  await expect(page.locator('#m-success')).toBeFocused();
  await kept('moved');

  await use(page, 'Cancel booking');
  await expect(page.locator('#m-cancel')).toBeFocused();
  await use(page, 'Yes, cancel booking');
  await expect(page.locator('#m-success')).toContainText('Your booking is cancelled.');
  await expect(page.locator('#m-success')).toBeFocused();
  await kept('cancelled');
});

test('the booking scripts load on their own pages only', async ({ page }) => {
  const OWN = { '/book/': 'booking-flow', '/account/': 'my-bookings', '/manage-booking/': 'manage-booking', '/contact/': 'contact-form' };
  for (const path of ['/', '/about/', '/services/', '/portfolio/', '/journal/', ...Object.keys(OWN)]) {
    const loaded = new Set();
    const asked = [];
    const listen = (request) => {
      const block = request.url().match(/\/ishot-booking\/build\/blocks\/([\w-]+)\//);
      if (block) loaded.add(block[1]);
      if (request.url().includes('/ishot/v1/')) asked.push(request.url());
    };
    page.on('request', listen);
    await page.goto(path, { waitUntil: 'networkidle' });
    page.off('request', listen);
    expect([...loaded], path).toEqual(OWN[path] ? [OWN[path]] : []);
    if ('/book/' !== path) expect(asked, `${path}: the booking API`).toEqual([]);
  }
});

test('an editor cannot change the templates of the booking pages', async ({ page }) => {
  await page.goto('/wp-login.php');
  await page.fill('#user_login', EDITOR.login);
  await page.fill('#user_pass', EDITOR.password);
  await page.click('#wp-submit');
  await page.waitForURL(/wp-admin/);
  await page.goto('/wp-admin/post-new.php?post_type=page');
  await page.waitForFunction(() => window.wpApiSettings?.nonce || window.wp?.apiFetch);
  for (const slug of ['page-book', 'page-account', 'page-manage-booking']) {
    const refused = await page.evaluate((id) => window.wp.apiFetch({ path: `/wp/v2/templates/ishot-concept//${id}`, method: 'POST', data: { content: '' } }).then(() => 'saved', (error) => error.data?.status), slug);
    expect(refused, slug).toBe(403);
  }
  const response = await page.goto('/wp-admin/site-editor.php?postType=wp_template&postId=ishot-concept%2F%2Fpage-book&canvas=edit');
  expect(response.status()).toBe(403);
});
