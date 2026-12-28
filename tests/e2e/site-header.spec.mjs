// Keyboard behaviour of the ishot/site-header block and the skip link (B4 subset), on the wp-env dev site.
// The skip-link target test needs the dev page shells (wordpress/dev/page-shells-dev.php) for /about/ and the journal post.
// Matches the prototype's Header, MenuSheet and useFocusTrap (src/lib/hooks.js at 50e60f4): focus moves to
// the first menu link on open, Tab and Shift+Tab wrap, Escape and the close button close the sheet, focus
// returns to the toggle, body scroll is locked while open, and menu links close it. Read-only: the dev
// site's content is not changed (the menu comes from the "Primary" navigation or the built-in fallback).
import { test, expect } from '@playwright/test';

const LABELS = ['Home', 'About', 'Services', 'Portfolio', 'Creative direction', 'Journal', 'Contact', 'Book a session'];

const toggle = (page) => page.locator('button.fo-menu-toggle');
const sheet = (page) => page.locator('#site-menu');
const focused = (page) =>
  page.evaluate(() => {
    const el = document.activeElement;
    return el ? { tag: el.tagName, text: el.textContent.trim(), label: el.getAttribute('aria-label'), cls: el.className } : null;
  });
const overflow = (page) => page.evaluate(() => document.body.style.overflow);

let errors;
test.beforeEach(({ page }) => {
  errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
});
test.afterEach(() => {
  expect(errors).toEqual([]);
});

async function openWithKeyboard(page) {
  await toggle(page).focus();
  await page.keyboard.press('Enter');
  await expect(sheet(page)).toBeVisible();
  // The trap is in place once focus has moved to the first menu link.
  await expect(sheet(page).locator('[data-autofocus]')).toBeFocused();
}

test('the skip link is the only one and the first Tab stop, and it shows on focus', async ({ page }) => {
  await page.goto('/about/');
  await expect(page.locator('.skip-link')).toHaveCount(0);
  await expect(page.locator('a[href="#main"]')).toHaveCount(1);
  const first = await page.evaluate(() => document.body.firstElementChild?.outerHTML);
  expect(first).toBe('<a href="#main" class="ish-skip">Skip to content</a>');

  await page.keyboard.press('Tab');
  expect(await focused(page)).toMatchObject({ tag: 'A', text: 'Skip to content', cls: 'ish-skip' });
  const box = await page.locator('.ish-skip').boundingBox();
  expect(box.y).toBeGreaterThanOrEqual(0);
});

test('activating the skip link moves focus to main#main on every base template', async ({ page }) => {
  // page, single, 404, search and index (the posts home) all print main#main[tabindex=-1] (src/App.jsx).
  for (const url of ['/about/', '/journal/what-to-wear-for-your-portrait-session/', '/this-page-does-not-exist/', '/?s=portrait', '/']) {
    await page.goto(url);
    await expect(page.locator('#main')).toHaveCount(1);
    await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');
    expect(await page.evaluate(() => ({ tag: document.activeElement?.tagName, id: document.activeElement?.id })), url).toEqual({ tag: 'MAIN', id: 'main' });
    // The prototype hides the focus ring on main (app.css .ish-app > main:focus).
    expect(await page.evaluate(() => getComputedStyle(document.activeElement).outlineStyle), url).toBe('none');
  }
});

// Safari does not focus a button that is clicked, so the opener must not be read from document.activeElement.
test('after opening the menu with the mouse, Escape and the close button return focus to the toggle', async ({ page }) => {
  await page.goto('/about/');
  for (const close of [() => page.keyboard.press('Escape'), () => sheet(page).getByRole('button', { name: /close/i }).click()]) {
    await toggle(page).click();
    await expect(sheet(page).locator('[data-autofocus]')).toBeFocused();
    await close();
    await expect(sheet(page)).toBeHidden();
    await expect(toggle(page)).toBeFocused();
  }
});

test('the sheet is closed on load: hidden, toggle aria-expanded false and controlling it', async ({ page }) => {
  await page.goto('/about/');
  await expect(sheet(page)).toBeHidden();
  await expect(toggle(page)).toHaveAttribute('aria-expanded', 'false');
  await expect(toggle(page)).toHaveAttribute('aria-controls', 'site-menu');
  await expect(sheet(page)).toHaveAttribute('role', 'dialog');
  await expect(sheet(page)).toHaveAttribute('aria-modal', 'true');
  await expect(sheet(page)).toHaveAttribute('aria-label', 'Site menu');
  expect(await overflow(page)).toBe('');
});

test('opening moves focus to the first menu link, sets aria-expanded and locks body scroll', async ({ page }) => {
  await page.goto('/about/');
  await openWithKeyboard(page);

  await expect(toggle(page)).toHaveAttribute('aria-expanded', 'true');
  expect(await focused(page)).toMatchObject({ tag: 'A', text: '01Home' });
  expect(await overflow(page)).toBe('hidden');
  await expect(sheet(page).locator('nav[aria-label="Main"] ol.fo-menu__list > li > a')).toHaveText(LABELS.map((l, i) => `${String(i + 1).padStart(2, '0')}${l}`));
});

test('Tab and Shift+Tab wrap inside the sheet', async ({ page }) => {
  await page.goto('/about/');
  await openWithKeyboard(page);

  // The same visible-focusable list the trap uses.
  const count = await sheet(page).evaluate((root) => {
    const sel = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
    return [...root.querySelectorAll(sel)].filter((el) => el.getClientRects().length > 0).length;
  });
  expect(count).toBeGreaterThan(10);

  // Home is item 3 (logo, close, Home, ...): Tab to the last item, then once more wraps to the logo.
  for (let i = 0; i < count - 3; i += 1) await page.keyboard.press('Tab');
  const last = await focused(page);
  await page.keyboard.press('Tab');
  expect(await sheet(page).evaluate((root) => root.contains(document.activeElement))).toBe(true);
  expect(await page.evaluate(() => document.activeElement.closest('.ish-menu__top .fo-logo') !== null)).toBe(true);

  await page.keyboard.press('Shift+Tab');
  expect(await focused(page)).toEqual(last);

  // A full lap of Tab never leaves the sheet.
  for (let i = 0; i < count + 2; i += 1) {
    await page.keyboard.press('Tab');
    expect(await sheet(page).evaluate((root) => root.contains(document.activeElement))).toBe(true);
  }
});

// Stage 4: Safari's Tab skips links unless the visitor changes a setting, so the sheet's last link never has the focus and
// Tab went from its last button to the page behind. Written to pass in every engine (no assumed Tab order).
test('Tab never leaves the open sheet, whichever elements the browser lets Tab reach', async ({ page }) => {
  await page.goto('/about/');
  await openWithKeyboard(page);
  const inside = () => sheet(page).evaluate((root) => root.contains(document.activeElement));
  for (const key of ['Tab', 'Shift+Tab']) {
    for (let i = 0; i < 24; i += 1) {
      await page.keyboard.press(key);
      expect(await inside(), `${key} ${i + 1}`).toBe(true);
    }
  }
  // Focus that was lost (a click on the sheet's empty part) comes back at the next Tab, to its first or last element.
  for (const [key, end] of [['Tab', 'first'], ['Shift+Tab', 'last']]) {
    await page.evaluate(() => document.activeElement.blur());
    await page.keyboard.press(key);
    const links = sheet(page).locator('a[href]:visible, button:visible');
    await expect(links[end](), `${key} with the focus lost`).toBeFocused();
  }
  await page.keyboard.press('Escape');
  await expect(sheet(page)).toBeHidden();
  await expect(page.locator('.fo-menu-toggle')).toBeFocused();
});

// Stage 4 review, R-6: as behind the photo viewer (D27), so a screen reader's cursor cannot wander into the page behind.
test('the page behind the open sheet is inert, and only then', async ({ page }) => {
  await page.goto('/about/');
  // The page's own inert must survive.
  await page.evaluate(() => {
    const own = document.createElement('div');
    own.id = 'own-inert';
    own.setAttribute('inert', '');
    document.body.append(own);
  });
  const live = () => page.evaluate(() => Object.fromEntries(['.ish-skip', 'header.fo-header', '#main', 'footer', '#site-menu', '#own-inert'].map((s) => [s, !document.querySelector(s).closest('[inert]')])));
  const atRest = { '.ish-skip': true, 'header.fo-header': true, '#main': true, footer: true, '#site-menu': true, '#own-inert': false };
  expect(await live()).toEqual(atRest);
  for (let i = 0; i < 2; i += 1) {
    await openWithKeyboard(page);
    expect(await live()).toEqual({ '.ish-skip': false, 'header.fo-header': false, '#main': false, footer: false, '#site-menu': true, '#own-inert': false });
    await page.keyboard.press('Escape');
    await expect(toggle(page)).toBeFocused();
    expect(await live()).toEqual(atRest);
  }
});

test('what is added to the page while the sheet is open is inert until it closes', async ({ page }) => {
  await page.goto('/about/');
  await openWithKeyboard(page);
  await page.evaluate(() => {
    for (const [id, parent] of [['late-body', document.body], ['late-main', document.querySelector('#main')], ['late-sheet', document.querySelector('#site-menu')]]) {
      const el = document.createElement('div');
      el.id = id;
      parent.append(el);
    }
  });
  const inert = () => page.evaluate(() => ['late-body', 'late-main', 'late-sheet'].map((id) => Boolean(document.getElementById(id).closest('[inert]'))));
  await expect.poll(inert).toEqual([true, true, false]);
  await page.keyboard.press('Escape');
  await expect(toggle(page)).toBeFocused();
  expect(await inert()).toEqual([false, false, false]);
});

// Regression (Task 1.4): opening the sheet before its Interactivity region had hydrated left focus on
// the toggle about 1 time in 10, because the trap ran while the sheet still had `hidden`. A slowed CPU
// and an open at DOMContentLoaded make that window wide; every early open must still focus the first link.
test('an early open, before the sheet has hydrated, still moves focus into the sheet', async ({ page }) => {
  test.setTimeout(120_000);
  const cdp = await page.context().newCDPSession(page);
  await cdp.send('Emulation.setCPUThrottlingRate', { rate: 6 });
  for (let i = 0; i < 20; i += 1) {
    await page.goto('/about/', { waitUntil: 'domcontentloaded' });
    await toggle(page).focus();
    await page.keyboard.press('Enter');
    await expect(sheet(page)).toBeVisible();
    await expect(sheet(page).locator('[data-autofocus]'), `open ${i + 1}`).toBeFocused();
  }
});

test('Escape closes the sheet, returns focus to the toggle and unlocks scroll', async ({ page }) => {
  await page.goto('/about/');
  await openWithKeyboard(page);
  await page.keyboard.press('Escape');

  await expect(sheet(page)).toBeHidden();
  await expect(toggle(page)).toHaveAttribute('aria-expanded', 'false');
  await expect(toggle(page)).toBeFocused();
  await expect.poll(() => overflow(page)).toBe('');
});

test('the close button closes the sheet and returns focus to the toggle', async ({ page }) => {
  await page.goto('/about/');
  await openWithKeyboard(page);
  await page.getByRole('button', { name: 'Close menu' }).click();

  await expect(sheet(page)).toBeHidden();
  await expect(toggle(page)).toBeFocused();
  await expect.poll(() => overflow(page)).toBe('');

  // And it opens again (the entrance animation replays on every open, as in the prototype).
  await openWithKeyboard(page);
  expect(await focused(page)).toMatchObject({ text: '01Home' });
});

test('a menu link closes the sheet', async ({ page }) => {
  await page.goto('/about/');
  await openWithKeyboard(page);
  // Keep the page: the link's own navigation is cancelled, its close action still runs.
  await page.evaluate(() => document.addEventListener('click', (e) => e.preventDefault(), { capture: true }));
  await sheet(page).getByRole('link', { name: '04 Portfolio' }).click();

  await expect(sheet(page)).toBeHidden();
  await expect(toggle(page)).toHaveAttribute('aria-expanded', 'false');
  await expect.poll(() => overflow(page)).toBe('');
  await expect(toggle(page)).toBeFocused();
});

test('aria-current marks the current page only', async ({ page }) => {
  for (const [path, label] of [['/', '01Home'], ['/about/', '02About'], ['/journal/a-post/', '06Journal']]) {
    await page.goto(path);
    const current = sheet(page).locator('[aria-current="page"]');
    await expect(current).toHaveCount(1);
    await expect(current).toHaveText(label);
  }
  await page.goto('/account/');
  await expect(sheet(page).locator('[aria-current]')).toHaveCount(0);
});

for (const width of [375, 768, 1440]) {
  test(`the header stays stuck to the top after scrolling 1500 px (${width} px)`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/about/');
    // Make the page tall enough to scroll; the layout around the header is untouched.
    await page.evaluate(() => {
      const spacer = document.createElement('div');
      spacer.style.height = '5000px';
      document.querySelector('main').append(spacer);
    });
    await page.evaluate(() => window.scrollTo(0, 1500));
    expect(await page.evaluate(() => window.scrollY)).toBe(1500);
    const top = await page.locator('header.fo-header').evaluate((el) => el.getBoundingClientRect().top);
    expect(top).toBe(0);
    expect(await page.locator('header.fo-header').evaluate((el) => getComputedStyle(el).position)).toBe('sticky');
  });
}
