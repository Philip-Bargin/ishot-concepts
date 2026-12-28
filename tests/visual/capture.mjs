// Controlled rendering (plan §5.1). One capture = one page state at one width and theme.
//   captureState(page, { url, width, theme, landmarks?, masks?, rebase?, press? }) -> { png, geometry, styles, counts, rebaseCheck? }
//   captureComponent(page, { url, width, theme, root, landmarks?, action?, styleProps?, motion? }) -> { png, geometry, styles, counts }
// Every capture uses reduced motion, except a component entry with `motion: true` (a state visitors without reduced
// motion see, such as the marquee's toggle); its action then holds the page still (components.mjs ACTIONS).
import { probeLandmarks } from './geometry.mjs';
import { componentLandmarksFor, findMissingRequired, landmarksFor } from './landmarks.mjs';
import { ACTIONS, relativeToRoot } from './components.mjs';
import { FIXED_TIME, MASKS } from './masks.mjs';

export const THEME_KEY = 'ishot-theme'; // src/lib/theme.js
export const VIEWPORTS = {
  375: { width: 375, height: 812 },
  768: { width: 768, height: 1024 },
  1440: { width: 1440, height: 900 },
};
export const THEMES = ['light', 'dark'];

/** The reduced-motion preference a capture emulates: `reduce`, or `no-preference` for an entry with motion: true. */
const reducedMotionFor = (motion) => (motion === true ? 'no-preference' : 'reduce');

/** Context options shared by every capture (prototype and WordPress). */
export const contextOptions = (width, { motion = false } = {}) => ({
  viewport: VIEWPORTS[width],
  deviceScaleFactor: 1,
  locale: 'en-US',
  timezoneId: 'Africa/Monrovia',
  reducedMotion: reducedMotionFor(motion),
  serviceWorkers: 'block',
});

// Zero delays, zero animation and transition durations (under reduced motion the design system's own
// `.fo-root *` 1ms rule, bundle.css, is more specific and keeps 1ms inside .fo-root), caret hidden, scroll reveals
// shown, marquee frozen. Every rule is !important, so where the style sits in the document does not matter.
export const FREEZE_CSS = `
*, *::before, *::after {
  animation-duration: 0s !important; animation-delay: 0s !important; animation-iteration-count: 1 !important;
  transition-duration: 0s !important; transition-delay: 0s !important;
  caret-color: transparent !important; scroll-behavior: auto !important;
}
.fo-reveal { opacity: 1 !important; transform: none !important; }
.fo-marquee__track { animation-play-state: paused !important; }
`;

const maskCss = (masks) => masks.map((m) => `${m.selector} { visibility: hidden !important; }`).join('\n');

/**
 * Hides the masked elements and waits until the browser has painted that: every match reports
 * visibility hidden, then two animation frames pass. Screenshotting straight after addStyleTag
 * sometimes caught the frame before the mask (Task 1.3: the footer year showed in ~21 of 96 states).
 */
export async function applyMasks(page, masks) {
  if (!masks.length) return;
  await page.addStyleTag({ content: maskCss(masks) });
  await page.evaluate(async (selectors) => {
    const frame = () => new Promise((r) => requestAnimationFrame(() => r()));
    const hidden = () => selectors.every((s) => [...document.querySelectorAll(s)].every((el) => getComputedStyle(el).visibility === 'hidden'));
    for (let i = 0; i < 60 && !hidden(); i += 1) await frame();
    await frame();
    await frame();
  }, masks.map((m) => m.selector));
}

/**
 * Waits until every animation on the page has finished, at most `timeoutMs`. The menu sheet's links rise
 * in with staggered delays (app.css ish-rise); reduced motion shortens the duration but not the delay, so
 * a check run straight after opening can see a link mid-fade (Task 1.4: an intermittent axe colour-contrast hit).
 */
export async function waitForAnimations(page, timeoutMs = 3000) {
  await page.evaluate(async (timeout) => {
    const all = Promise.all(document.getAnimations().map((a) => a.finished.catch(() => {})));
    await Promise.race([all, new Promise((r) => setTimeout(r, timeout))]);
    await new Promise((r) => requestAnimationFrame(() => r()));
  }, timeoutMs);
}

/**
 * Runs before page scripts: theme, freeze stylesheet. An init script runs when the document is created, before the
 * parser has made <html>: document.documentElement is still null (Task 2.1c re-review N1: appending to it threw, so the
 * freeze never applied on either target). The stylesheet goes in as soon as the root element exists, which is still
 * before any page script runs (observer callbacks are microtasks, which the parser runs before each script); a style
 * element anywhere in the tree applies.
 */
export function initScript({ theme, themeKey, css }) {
  try {
    localStorage.setItem(themeKey, theme);
  } catch {
    /* storage unavailable */
  }
  const addFreeze = () => {
    const root = document.documentElement;
    if (!root) return false;
    if (!document.querySelector('style[data-visual-freeze]')) {
      const style = document.createElement('style');
      style.setAttribute('data-visual-freeze', '');
      style.textContent = css;
      root.appendChild(style);
    }
    return true;
  };
  if (!addFreeze()) {
    const observer = new MutationObserver(() => {
      if (addFreeze()) observer.disconnect();
    });
    observer.observe(document, { childList: true });
  }
  document.addEventListener('DOMContentLoaded', () => {
    document.documentElement.dataset.theme = theme;
  });
}

/** Throws unless the freeze stylesheet is in the loaded page (a silent init-script failure must not pass unnoticed). */
export async function assertFrozen(page, url) {
  const present = await page.evaluate(() => !!document.querySelector('style[data-visual-freeze]'));
  if (!present) throw new Error(`Freeze stylesheet missing at ${url}`);
}

export const SETTLE_IMAGES_TIMEOUT_MS = 10_000;

/**
 * Task 3.0b (N-2). Brings the root (or the document) into view, makes every img inside it eager, and waits until each
 * has loaded with naturalWidth > 0 or errored, then decodes it (decode errors are recorded, not thrown) and lets two
 * animation frames pass. The scroll position is put back before the frames, so the capture is otherwise unchanged.
 * Each img is also set to decode with the page (Task 3.7): both sites print decoding="async", and a full-page screenshot
 * of a long page drew before such photos were decoded again, leaving blank boxes that only the region review showed.
 * Resolves { settled, failed: [src of each image that errored or did not decode] }; rejects with
 * "images not settled: {src list}" when images are still loading after the timeout (10 s).
 */
export async function settleImages(page, rootSelector = null, { timeoutMs = SETTLE_IMAGES_TIMEOUT_MS } = {}) {
  const out = await page.evaluate(
    async ({ selector, timeout }) => {
      const root = selector ? document.querySelector(selector) : document.documentElement;
      if (!root) return { missingRoot: true };
      const back = [window.scrollX, window.scrollY];
      root.scrollIntoView({ block: 'start' });
      const imgs = [...root.querySelectorAll('img')];
      imgs.forEach((img) => {
        img.loading = 'eager';
        img.decoding = 'sync';
      });
      const pending = new Set(imgs);
      const failed = [];
      let settled = 0;
      const one = async (img) => {
        if (!img.complete) await new Promise((r) => { img.addEventListener('load', r, { once: true }); img.addEventListener('error', r, { once: true }); });
        let ok = img.naturalWidth > 0;
        if (ok) ok = await img.decode().then(() => true, () => false);
        pending.delete(img);
        if (ok) settled += 1;
        else failed.push(img.currentSrc || img.src);
      };
      let timer;
      const timedOut = await Promise.race([
        Promise.all(imgs.map(one)).then(() => false),
        new Promise((r) => { timer = setTimeout(() => r(true), timeout); }),
      ]);
      clearTimeout(timer);
      if (timedOut) return { pending: [...pending].map((img) => img.currentSrc || img.src) };
      window.scrollTo(back[0], back[1]);
      await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));
      return { settled, failed };
    },
    { selector: rootSelector, timeout: timeoutMs }
  );
  if (out.missingRoot) throw new Error(`settleImages: root "${rootSelector}" not found`);
  if (out.pending) throw new Error(`images not settled: ${out.pending.join(', ')}`);
  return out;
}

async function settle(page, viewportHeight) {
  // scroll through so lazy images and observers fire
  await page.evaluate(async (step) => {
    const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
    for (let y = 0; y < document.documentElement.scrollHeight; y += step) {
      window.scrollTo(0, y);
      await sleep(40);
    }
    window.scrollTo(0, document.documentElement.scrollHeight);
  }, viewportHeight);
  await settleImages(page);
  await page.evaluate(async () => {
    await document.fonts.ready;
    window.scrollTo(0, 0);
    document.activeElement?.blur?.();
    await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));
  });
}

/**
 * Task 3.0b (R-3-7): a route's exceptions.rebase names a landmark (e.g. section[3]) that must contain the `contains`
 * selector, on whichever side is being captured. The landmark is found the way probeLandmarks names it (rendered
 * matches of its spec, in order). Returns the check, recorded on the capture as `rebaseCheck`; throws when it fails.
 * With an agreed `delta` it also measures the height `contains` takes up: from the bottom of the part above it to its own.
 */
export async function checkRebase(page, specs, { landmark, contains, delta }, url) {
  const [, base, index] = landmark.match(/^(.+?)(?:\[(\d+)\])?$/);
  const spec = specs.find((s) => s.name === base);
  if (!spec) throw new Error(`Rebase landmark "${landmark}": no landmark spec "${base}" at ${url}`);
  const { contained, extent } = await page.evaluate(
    ({ selector, all, i, inner }) => {
      const rendered = [...document.querySelectorAll(selector)].filter((el) => {
        const r = el.getBoundingClientRect();
        return r.width !== 0 || r.height !== 0;
      });
      const el = all ? rendered[i] : rendered[0];
      const part = el?.querySelector(inner);
      const above = part?.previousElementSibling;
      return { contained: Boolean(part), extent: above ? part.getBoundingClientRect().bottom - above.getBoundingClientRect().bottom : null };
    },
    { selector: spec.selector, all: spec.all, i: Number(index ?? 0), inner: contains }
  );
  if (!contained) throw new Error(`Rebase landmark "${landmark}" does not contain "${contains}" at ${url}`);
  return delta === undefined ? { landmark, contains, contained } : { landmark, contains, contained, extent };
}

/** Controlled rendering up to a settled page: viewport, media, fixed clock, theme, freeze stylesheet, load. */
export async function openState(page, { url, width, theme, motion = false }) {
  const viewport = VIEWPORTS[width];
  if (!viewport) throw new Error(`Unsupported width ${width}`);
  await page.setViewportSize(viewport);
  await page.emulateMedia({ reducedMotion: reducedMotionFor(motion) });
  await page.clock.setFixedTime(FIXED_TIME);
  await page.addInitScript(initScript, { theme, themeKey: THEME_KEY, css: FREEZE_CSS });
  await page.goto(url, { waitUntil: 'load' });
  // prototype: wait for the lazy route chunk (Suspense fallback gone); harmless where the class is absent
  await page.waitForSelector('.ish-loading', { state: 'detached' });
  await page.waitForLoadState('networkidle');
  await assertFrozen(page, url);

  // slideshow must be on slide 1 (it starts paused under reduced motion)
  const slides = await page.$$eval('.ish-slide', (els) => els.map((e) => e.classList.contains('is-active')));
  if (slides.length && !slides[0]) throw new Error(`Slideshow is not on slide 1 at ${url}`);
  if (slides.slice(1).some(Boolean)) throw new Error(`More than one active slide at ${url}`);
  return viewport;
}

/**
 * requireLandmarks: false for the WordPress target, where a missing landmark is a comparison failure
 * (count mismatch) and must be reported, not thrown.
 */
export async function captureState(page, { url, width, theme, landmarks = 'common', masks = MASKS, requireLandmarks = true, rebase = null, press = null }) {
  const viewport = await openState(page, { url, width, theme });
  // `press` (routes.mjs wpPress): one control pressed before anything is measured; a missing control fails the capture.
  if (press) await page.locator(press).click({ timeout: 10_000 });

  await settle(page, viewport.height);
  const specs = landmarksFor(landmarks);
  const { geometry, styles, counts } = await probeLandmarks(page, specs);
  const absent = findMissingRequired(specs, counts);
  if (requireLandmarks && absent.length) throw new Error(`Required landmarks not found at ${url} (${width}px, ${theme}): ${absent.join(', ')}`);
  const rebaseCheck = rebase ? await checkRebase(page, specs, rebase, url) : null;
  await applyMasks(page, masks);
  await page.mouse.move(0, 0);
  const png = await page.screenshot({ fullPage: true, animations: 'disabled', caret: 'hide' });
  return rebaseCheck ? { png, geometry, styles, counts, rebaseCheck } : { png, geometry, styles, counts };
}

/**
 * One component (plan §6 Stage 2, R-2-C) at one width and theme: the same controlled rendering as captureState,
 * then the optional `action` (components.mjs ACTIONS), then a probe resolved inside `root`. Geometry is relative
 * to the root (relativeToRoot); the screenshot is clipped to the root's box. A missing root throws with
 * code ROOT_MISSING (the caller decides whether that is a capture error or a reported failure).
 */
export async function captureComponent(page, { url, width, theme, root, landmarks = 'component', action, styleProps = [], masks = MASKS, motion = false }) {
  const viewport = await openState(page, { url, width, theme, motion });
  await settle(page, viewport.height);
  if (action) {
    if (!Object.hasOwn(ACTIONS, action)) throw new Error(`Unknown component action "${action}"`);
    await ACTIONS[action](page);
  }
  await waitForAnimations(page);
  const raw = await probeLandmarks(page, componentLandmarksFor(landmarks), { root, extraProps: styleProps });
  const state = relativeToRoot(raw, { root, url });
  await applyMasks(page, masks);
  await page.mouse.move(0, 0);
  await settleImages(page, root);
  const { x, y, width: w, height: h } = raw.root;
  const png = await page.screenshot({ fullPage: true, clip: { x, y, width: w, height: h }, animations: 'disabled', caret: 'hide' });
  return { png, ...state };
}
