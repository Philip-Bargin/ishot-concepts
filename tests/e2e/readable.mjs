// WCAG 1.4.4 and 1.4.12 for a page as it stands. The design's sizes are in px, so a person enlarges text with the zoom of
// the browser: 200% of a 1280 px window is a 640 px viewport. Then the text spacing that 1.4.12 names, at 640 and 320 px.
import { expect } from '@playwright/test';

const SPACING = '*, *::before, *::after { line-height: 1.5 !important; letter-spacing: 0.12em !important; word-spacing: 0.16em !important; } p { margin-bottom: 2em !important; }';
/** Controls and labels whose box has to hold their text. */
const BOXES = 'main :is(.fo-btn, .fo-slot, .fo-badge, .ish-option, .fo-alert, .fo-summary, .ish-booking, .fo-steps > li), .ish-bookbar';

/** Runs in the page: what is wider than the window, and every box that its text sticks out of or is cut off by. */
const problems = (selector) => {
  const found = [];
  const { scrollWidth, clientWidth } = document.documentElement;
  if (scrollWidth > clientWidth) found.push(`page: ${scrollWidth} in ${clientWidth}`);
  for (const el of document.querySelectorAll(selector)) {
    const box = el.getBoundingClientRect();
    if (!box.width || !box.height || !el.checkVisibility({ visibilityProperty: true })) continue;
    const words = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
    while (words.nextNode()) {
      const node = words.currentNode;
      if (!node.data.trim() || node.parentElement.closest('.fo-sr, [hidden]')) continue;
      const range = document.createRange();
      range.selectNodeContents(node);
      const text = range.getBoundingClientRect();
      if (text.width && (text.left < box.left - 1 || text.right > box.right + 1 || text.top < box.top - 1 || text.bottom > box.bottom + 1)) found.push(`${el.className}: "${node.data.trim().slice(0, 40)}"`);
    }
  }
  return found;
};

/** @param {import('@playwright/test').Page} page Its viewport and spacing are left changed: call this last. */
export async function expectReadable(page, name) {
  await page.setViewportSize({ width: 640, height: 450 });
  expect(await page.evaluate(problems, BOXES), `${name}: 200% zoom`).toEqual([]);
  await page.addStyleTag({ content: SPACING });
  for (const width of [640, 320]) {
    await page.setViewportSize({ width, height: 640 });
    expect(await page.evaluate(problems, BOXES), `${name}: text spacing at ${width} px`).toEqual([]);
  }
}
