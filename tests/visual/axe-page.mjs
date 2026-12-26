// axe on a page as it stands, with this project's tags.
import AxeBuilder from '@axe-core/playwright';
import { AXE_TAGS } from './axe-config.mjs';

/**
 * Playwright's Firefox crashes when both Playwright's own script world (getByLabel(), getByRole()) and the page's, where
 * axe runs, read an element's ariaLabelledByElements: docs/phase-3e-evidence/firefox-axe-crash.mjs. axe is given a page
 * without that property, as in a browser that lacks it, and reads the aria-labelledby attributes, which this site uses.
 *
 * @param {import('@playwright/test').Page} page
 */
export async function axeOn(page) {
  await page.evaluate(() => { delete Element.prototype.ariaLabelledByElements; });
  return new AxeBuilder({ page }).withTags(AXE_TAGS);
}
