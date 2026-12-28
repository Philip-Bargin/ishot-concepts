import { test } from 'node:test';
import assert from 'node:assert/strict';
import { chromium } from '@playwright/test';
import { FREEZE_CSS, applyMasks, assertFrozen, checkRebase, contextOptions, initScript, openState, waitForAnimations } from './capture.mjs';
import { landmarksFor } from './landmarks.mjs';

// A stand-in for a Playwright page that records the calls applyMasks makes.
function fakePage({ paintDelay = 20 } = {}) {
  const calls = [];
  return {
    calls,
    async addStyleTag({ content }) {
      calls.push(['addStyleTag', content]);
    },
    async evaluate(fn, arg) {
      calls.push(['evaluate', arg]);
      await new Promise((r) => setTimeout(r, paintDelay));
      calls.push(['painted']);
    },
  };
}

test('masks: the mask style is added, then the page waits until it is painted', async () => {
  const page = fakePage();
  await applyMasks(page, [{ selector: '.fo-footer__legal', reason: 'year' }]);
  assert.deepEqual(page.calls.map((c) => c[0]), ['addStyleTag', 'evaluate', 'painted']);
  assert.match(page.calls[0][1], /\.fo-footer__legal \{ visibility: hidden !important; \}/);
  assert.deepEqual(page.calls[1][1], ['.fo-footer__legal']);
});

test('masks: nothing to mask adds no style and does not wait', async () => {
  const page = fakePage();
  await applyMasks(page, []);
  assert.deepEqual(page.calls, []);
});

test('animations: the page waits for every running animation to finish, bounded by a timeout', async () => {
  const page = fakePage();
  await waitForAnimations(page, 1500);
  assert.deepEqual(page.calls.map((c) => c[0]), ['evaluate', 'painted']);
  assert.equal(page.calls[0][1], 1500);
});

test('animations: the in-page wait resolves once animations finish or the bound passes', async () => {
  // Run the function waitForAnimations hands to the page against a stand-in document.
  let fn;
  await waitForAnimations({ evaluate: async (f) => { fn = f; } }, 50);
  let finished = false;
  const anim = { finished: new Promise((r) => setTimeout(() => { finished = true; r(); }, 10)) };
  globalThis.document = { getAnimations: () => [anim] };
  globalThis.requestAnimationFrame = (cb) => setTimeout(cb, 0);
  try {
    await fn(50);
    assert.equal(finished, true, 'waited for the animation');
    const never = { finished: new Promise(() => {}) };
    globalThis.document = { getAnimations: () => [never] };
    const t0 = Date.now();
    await fn(50);
    assert.ok(Date.now() - t0 < 1000, 'an endless animation does not hang the run');
  } finally {
    delete globalThis.document;
    delete globalThis.requestAnimationFrame;
  }
});

test('motion: captures use reduced motion unless the entry asks for motion (Task 2.1c fix round 1, spec I2)', () => {
  assert.equal(contextOptions(375).reducedMotion, 'reduce');
  assert.equal(contextOptions(375, { motion: false }).reducedMotion, 'reduce');
  assert.equal(contextOptions(1440, { motion: true }).reducedMotion, 'no-preference');
  assert.deepEqual(contextOptions(768, { motion: true }).viewport, { width: 768, height: 1024 });
});

test('motion: openState emulates the asked reduced-motion preference and keeps the freeze stylesheet', async () => {
  for (const [motion, expected] of [[undefined, 'reduce'], [true, 'no-preference']]) {
    const calls = [];
    const page = {
      setViewportSize: async () => {},
      emulateMedia: async (o) => calls.push(['emulateMedia', o.reducedMotion]),
      clock: { setFixedTime: async () => {} },
      addInitScript: async (fn, arg) => calls.push(['init', arg.css]),
      goto: async () => {
        throw new Error('stop');
      },
    };
    await assert.rejects(openState(page, { url: 'u', width: 375, theme: 'light', motion }), /stop/);
    assert.deepEqual(calls[0], ['emulateMedia', expected]);
    assert.match(calls[1][1], /\.fo-marquee__track \{ animation-play-state: paused !important; \}/, 'the track stays frozen');
  }
});

// Real browser (Task 2.1c re-review N1): the init script once threw on a null documentElement, so no page had the freeze.
test('freeze: the stylesheet is in place before page scripts run and zeroes transitions and animations', { timeout: 60000 }, async () => {
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage();
    await page.addInitScript(initScript, { theme: 'dark', themeKey: 'ishot-theme', css: FREEZE_CSS });
    const html = `<!doctype html><html><head>
      <script>window.__seenByHeadScript = !!document.querySelector('style[data-visual-freeze]');</script>
      <style>.t { transition: opacity 2s 1s; } .a { animation: spin 5s infinite; } @keyframes spin { to { transform: rotate(1turn); } }</style>
      </head><body><div class="t">t</div><div class="a">a</div><div class="fo-reveal" style="opacity:0">r</div></body></html>`;
    await page.goto(`data:text/html,${encodeURIComponent(html)}`);
    await assertFrozen(page, 'data:');
    const probe = await page.evaluate(() => {
      const cs = (sel) => getComputedStyle(document.querySelector(sel));
      return {
        count: document.querySelectorAll('style[data-visual-freeze]').length,
        headScript: window.__seenByHeadScript,
        transition: [cs('.t').transitionDuration, cs('.t').transitionDelay],
        animation: [cs('.a').animationDuration, cs('.a').animationIterationCount],
        reveal: cs('.fo-reveal').opacity,
        theme: document.documentElement.dataset.theme,
      };
    });
    assert.deepEqual(probe, { count: 1, headScript: true, transition: ['0s', '0s'], animation: ['0s', '1'], reveal: '1', theme: 'dark' });
  } finally {
    await browser.close();
  }
});

test('freeze: assertFrozen throws when the stylesheet is missing', async () => {
  const page = { evaluate: async () => false };
  await assert.rejects(assertFrozen(page, 'http://x/'), /Freeze stylesheet missing at http:\/\/x\//);
});

test('freeze: initScript adds one stylesheet when the root already exists', { timeout: 60000 }, async () => {
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage();
    await page.goto(`data:text/html,${encodeURIComponent('<!doctype html><p>x</p>')}`);
    const arg = { theme: 'light', themeKey: 'ishot-theme', css: FREEZE_CSS };
    await page.evaluate(`(${initScript})(${JSON.stringify(arg)}); (${initScript})(${JSON.stringify(arg)});`);
    assert.equal(await page.evaluate(() => document.querySelectorAll('style[data-visual-freeze]').length), 1);
  } finally {
    await browser.close();
  }
});

test('freeze: openState refuses a page without the freeze stylesheet', async () => {
  const page = {
    setViewportSize: async () => {},
    emulateMedia: async () => {},
    clock: { setFixedTime: async () => {} },
    addInitScript: async () => {},
    goto: async () => {},
    waitForSelector: async () => {},
    waitForLoadState: async () => {},
    evaluate: async () => false,
    $$eval: async () => [],
  };
  await assert.rejects(openState(page, { url: 'http://wp/', width: 375, theme: 'light' }), /Freeze stylesheet missing at http:\/\/wp\//);
});

// Task 3.0b (R-3-7): a route's rebase landmark must contain its `contains` selector, or the capture fails.
test('rebase: checkRebase finds the named landmark and fails the capture when it lacks the `contains` selector', { timeout: 60000 }, async () => {
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage();
    const html = `<!doctype html><main><section style="height:50px"><h2>a</h2></section><section hidden><h2 id="t">hidden</h2></section>
      <section style="height:80px"><h2 id="t-title">b</h2></section></main>`;
    await page.goto(`data:text/html,${encodeURIComponent(html)}`);
    const specs = landmarksFor('page');
    // the hidden section is not rendered, so it is not counted: section[1] is the third element
    assert.deepEqual(await checkRebase(page, specs, { landmark: 'section[1]', contains: '#t-title' }, 'data:'), { landmark: 'section[1]', contains: '#t-title', contained: true });
    await assert.rejects(checkRebase(page, specs, { landmark: 'section[0]', contains: '#t-title' }, 'data:'), /Rebase landmark "section\[0\]" does not contain "#t-title" at data:/);
    await assert.rejects(checkRebase(page, specs, { landmark: 'section[5]', contains: '#t-title' }, 'data:'), /does not contain/);
    // With an agreed `delta`, the height the named part takes up is measured too: from the part above it to its own bottom.
    await page.setContent('<main><section><div style="height:50px"></div><p id="x" style="margin:12px 0 0;height:24px"></p></section></main>');
    assert.equal((await checkRebase(page, specs, { landmark: 'section[0]', contains: '#x', delta: 36 }, 'data:')).extent, 36);
    await assert.rejects(checkRebase(page, specs, { landmark: 'nonsense[0]', contains: '#t-title' }, 'data:'), /no landmark spec "nonsense"/);
  } finally {
    await browser.close();
  }
});
