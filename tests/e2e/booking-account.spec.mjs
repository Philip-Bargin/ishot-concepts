// Phase 3e Task 7 on the wp-env dev site: the account journey (docs/phase-3e-integration.md §6) with real bookings, emails and
// sign-ins. The screens with mocked answers are in booking-account-screens.spec.mjs. Everything it makes is deleted: the marked
// service, its bookings, the emails and the accounts of its own two addresses. So are ALL counters of the booking, account and
// reading rate limits on this local site.
// Run with: npx playwright test --config playwright.e2e.config.mjs tests/e2e/booking-account.spec.mjs --workers=1
// Not at the same time as booking-manage or booking-submit: they book in the same calendar.
import { test, expect } from '@playwright/test';
import { isLeftPage } from './left-page.mjs';
import { MARKER, clearMarked, onDevSite } from './dev-site.mjs';

const MINE = 'booking-account';
const MAILPIT = 'http://localhost:8026/api/v1';
const EMAIL = 'e2e-account@client.test';
const OTHER = 'e2e-account-other@client.test';
const PASSWORD = 'e2e only: Correct-horse 7';
const LIMITS = `global $wpdb; foreach ( $wpdb->get_col( "SELECT option_name FROM $wpdb->options WHERE option_name REGEXP '^_transient_ishot_rl_(book|account|my_booking|read)_'" ) as $name ) { delete_transient( substr( $name, 11 ) ); }`;
/** Bookings of the marked services only; accounts of these two addresses only when they are clients and nothing else. */
const CLEAR = `${LIMITS} $gone = 0;
  $tables = array( \\IShot\\Booking\\Persistence\\Schema::locks(), \\IShot\\Booking\\Persistence\\Schema::events(), \\IShot\\Booking\\Persistence\\Schema::notifications(), \\IShot\\Booking\\Persistence\\Schema::links() );
  $bookings = \\IShot\\Booking\\Persistence\\Schema::bookings();
  foreach ( get_posts( array( 'post_type' => 'ishot_service', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '${MARKER}', 'meta_value' => '${MINE}' ) ) as $service ) {
    foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $bookings WHERE service_id = %d AND client_email IN ( %s, %s )", $service, '${EMAIL}', '${OTHER}' ) ) as $id ) {
      foreach ( $tables as $table ) { $wpdb->delete( $table, array( 'booking_id' => $id ) ); }
      $gone += $wpdb->delete( $bookings, array( 'id' => $id ) );
    }
  }
  foreach ( array( '${EMAIL}', '${OTHER}' ) as $email ) {
    $user = get_user_by( 'email', $email );
    if ( $user && array( 'ishot_client' ) === array_values( $user->roles ) ) { wp_delete_user( $user->ID ); }
  }
  ${clearMarked(MINE)}`;
const clearMail = () => fetch(`${MAILPIT}/search?query=${encodeURIComponent('to:e2e-account')}`, { method: 'DELETE' }).catch(() => {});

let service;
test.beforeAll(async ({ baseURL }) => {
  await clearMail();
  service = onDevSite(`${CLEAR}
    return wp_insert_post( array( 'post_type' => 'ishot_service', 'post_status' => 'publish', 'post_title' => 'E2E account session', 'menu_order' => 900, 'meta_input' => array( 'bookable' => '1', 'duration_min' => 90, '${MARKER}' => '${MINE}' ) ) );`, baseURL);
});
test.afterAll(async ({ baseURL }) => {
  onDevSite(`${CLEAR} return $gone;`, baseURL);
  await clearMail();
});
test.use({ viewport: { width: 1440, height: 900 } });

const press = (page, name) => page.getByRole('button', { name, exact: true }).and(page.locator(':visible')).click();
const title = (page) => page.locator('main h1:visible');

/** A guest's real request for the last open day there is, at its `nth` free time. */
async function book(baseURL, email, nth, more = {}) {
  const api = `${baseURL}/wp-json/ishot/v1`;
  const get = async (path) => (await fetch(api + path)).json();
  const { last_month: last } = await get(`/availability/month?service=${service}&month=${new Date().toISOString().slice(0, 7)}`);
  const { open } = await get(`/availability/month?service=${service}&month=${last}`);
  const { times } = await get(`/availability?service=${service}&date=${open.at(-1)}`);
  const response = await fetch(`${api}/bookings`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ service, start: `${open.at(-1)}T${times.at(nth)}`, name: 'Ada Account', email, consent: true, ...more }),
  });
  expect(response.status).toBe(201);
  return response.json();
}

async function signIn(page, email) {
  await page.locator('#user_login').fill(email);
  await page.locator('#user_pass').fill(PASSWORD);
  await page.locator('#wp-submit').click();
}

test('a guest asks for an account, sets the password from the email, signs in, sees the booking and moves it', async ({ page, browser, baseURL, browserName }) => {
  test.setTimeout(120_000);
  const errors = [];
  page.on('pageerror', (e) => isLeftPage(browserName, baseURL, e.message) || errors.push(e.message));
  const saved = await book(baseURL, EMAIL, 0, { create_account: true });
  expect(saved.account).toBe('check_email');
  const theirs = await book(baseURL, OTHER, -1);

  let mail;
  await expect.poll(async () => (mail = (await (await fetch(`${MAILPIT}/search?query=${encodeURIComponent(`to:${EMAIL} "action=rp"`)}`)).json()).messages[0])?.ID, { timeout: 20_000 }).toBeTruthy();
  const { Text } = await (await fetch(`${MAILPIT}/message/${mail.ID}`)).json();
  await page.goto(Text.match(/https?:\/\/\S+wp-login\.php\?\S*action=rp\S*/)[0]);
  await expect(page.locator('#pass1')).not.toHaveValue(''); // WordPress suggests one a moment after loading.
  await page.locator('#pass1').fill(PASSWORD);
  await expect(page.locator('#pass1')).toHaveValue(PASSWORD);
  await page.locator('#wp-submit').click();
  await expect(page.locator('body')).toContainText('Your password has been reset');

  await page.goto('/account/');
  await page.getByRole('link', { name: 'Sign in' }).click();
  await signIn(page, EMAIL);
  await expect(page).toHaveURL(`${baseURL}/account/`);
  await expect(page.locator('main .lead:visible')).toHaveText(`Signed in as Ada Account (${EMAIL}).`);
  const { headers } = await page.evaluate(async () => ({ headers: Object.fromEntries((await fetch('/account/')).headers) }));
  expect([headers['cache-control'], headers['x-frame-options'], headers['content-security-policy']]).toEqual(['no-store, private', 'SAMEORIGIN', "frame-ancestors 'self'"]);
  await expect(page.locator('#wpadminbar')).toHaveCount(0);
  const row = page.locator('section[aria-labelledby="upcoming-title"] .ish-booking');
  await expect(row).toHaveCount(1);
  await expect(row).toContainText(`Ref ${saved.reference}`);
  await expect(row.locator('.fo-badge:visible')).toHaveText('Requested');
  await expect(page.getByText('No past or cancelled bookings.')).toBeVisible();

  await row.getByRole('link', { name: /^Manage/ }).click();
  await expect(title(page)).toHaveText('Your booking');
  await expect(title(page)).toBeFocused();
  await press(page, 'Reschedule');
  await page.locator('#resched .ish-cal__day:enabled').first().waitFor();
  await page.locator('#resched').getByRole('button', { name: 'Next month' }).click();
  await page.locator('#resched .ish-cal__day:enabled').last().click();
  await page.locator('#resched .fo-slot:enabled').first().click();
  const chosen = await page.locator('#resched .fo-slot[aria-pressed="true"]').textContent();
  await press(page, 'Confirm new time');
  await expect(page.locator('#m-success')).toContainText(`${chosen}.`);
  await page.getByRole('link', { name: 'Back to my bookings' }).and(page.locator(':visible')).click();
  await expect(title(page)).toHaveText('My bookings');
  await expect(title(page)).toBeFocused();
  await expect(row).toContainText(`${chosen}–`);

  // Somebody else's booking, by its address and by the API with this client's own nonce.
  const id = theirs.reference.slice(1);
  await page.goto(`/account/#booking-${id}`);
  await page.reload();
  await expect(title(page)).toHaveText("We couldn't find that booking");
  const answers = await page.evaluate(async ({ id, own }) => {
    const { nonce, rest } = JSON.parse(document.getElementById('wp-script-module-data-@wordpress/interactivity').textContent).config['ishot/booking'];
    const ask = async (path, options = {}) => (await fetch(`${rest}me/bookings/${path}`, { ...options, headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' } })).status;
    const body = JSON.stringify({ action: 'cancel', id: own, user: 1 });
    return [await ask(id), await ask(`${id}?id=${own}`), await ask(id, { method: 'PATCH', body }), await ask(`${id}/availability/month?month=2027-01&id=${own}`), await ask(own)];
  }, { id, own: saved.reference.slice(1) });
  expect(answers).toEqual([404, 404, 404, 404, 200]);

  // wp-admin is not for clients.
  await page.goto('/wp-admin/');
  await expect(page).toHaveURL(`${baseURL}/account/`);
  await page.goto('/wp-admin/profile.php');
  await expect(page).toHaveURL(`${baseURL}/account/`);

  // After signing out nothing is left, also with Back.
  await expect(row).toHaveCount(1);
  await page.getByRole('link', { name: 'Sign out' }).click();
  await expect(page.getByRole('link', { name: 'Sign in' })).toBeVisible();
  await expect(page).toHaveURL(new RegExp(`^${baseURL}/account/`));
  await page.goBack();
  await expect(page.getByRole('link', { name: 'Sign in' })).toBeVisible();
  await expect(page.locator('main')).not.toContainText(saved.reference);
  expect(errors).toEqual([]);
});

test('a client whose address is not verified does not see guest bookings, and is told how', async ({ page, baseURL }) => {
  onDevSite(`$id = wp_insert_user( array( 'user_login' => 'e2e-account-other', 'user_pass' => '${PASSWORD}', 'user_email' => '${OTHER}', 'display_name' => 'Other', 'role' => 'ishot_client', 'meta_input' => array( '${MARKER}' => '${MINE}' ) ) ); return is_wp_error( $id ) ? $id->get_error_message() : $id;`, baseURL);
  await book(baseURL, OTHER, 1);
  await page.goto('/wp-login.php');
  await signIn(page, OTHER);
  await expect(page, 'without a page to return to').toHaveURL(`${baseURL}/account/`);
  await expect(page.getByText('No upcoming sessions yet.')).toBeVisible();
  await expect(page.getByRole('link', { name: 'Set your password by email' })).toBeVisible();
  await expect(page.getByText(/once you have set your password from the link we email you/)).toBeVisible();
});

test('the page is never cached, signed out either', async ({ request }) => {
  expect((await request.get('/account/')).headers()['cache-control']).toBe('no-store, private');
});
