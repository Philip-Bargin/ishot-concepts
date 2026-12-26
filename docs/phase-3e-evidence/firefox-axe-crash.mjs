// Why some axe tests ended in "Page crashed" in Firefox (Phase 3e, Tasks 8 and 9). On a page of a few lines, with nothing
// of this site in it, Playwright's Firefox crashes when two separate script worlds read the same element's
// ariaLabelledByElements: Playwright's own (its searches by label) and the page's (where axe runs). One world may read it
// as often as it likes. A visitor's page has one world, and this site never reads the property.
// tests/visual/axe-page.mjs takes the property away before axe runs.
// Result on 2026-12-26 with Playwright 1.65.1, Firefox 159.0 (build 1572), Windows 11: see the comments at the cases.
//   node docs/phase-3e-evidence/firefox-axe-crash.mjs
import { firefox } from '@playwright/test';
import { axeOn } from '../../tests/visual/axe-page.mjs';
import AxeBuilder from '@axe-core/playwright';

const HTML = '<!doctype html><html lang="en"><head><title>t</title></head><body><main><h1>Plain</h1><section aria-labelledby="x"><h2 id="x">Two</h2><p>Text</p></section></main></body></html>';
const ROUNDS = 6;
const byPlaywright = (tab) => tab.getByLabel('Full name').count();
const byPage = (tab) => tab.evaluate(() => document.querySelector('section').ariaLabelledByElements?.length);

for (const [name, first, second] of [
  ['Playwright, then the page', byPlaywright, byPage], // 6 of 6
  ['Playwright, then axe', byPlaywright, (tab) => new AxeBuilder({ page: tab }).analyze()], // 6 of 6
  ['the page twice', byPage, byPage], // 0 of 6
  ['Playwright twice', byPlaywright, byPlaywright], // 0 of 6
  ['Playwright, then axeOn()', byPlaywright, async (tab) => (await axeOn(tab)).analyze()], // 0 of 6
]) {
  let crashed = 0;
  for (let i = 0; i < ROUNDS; i += 1) {
    const browser = await firefox.launch();
    const tab = await (await browser.newContext()).newPage();
    try {
      await tab.setContent(HTML);
      await first(tab);
      await second(tab);
      await tab.title();
    } catch (error) {
      if (!/crash/i.test(error.message)) throw error;
      crashed += 1;
    }
    await browser.close();
  }
  console.log(`${name}: crashed ${crashed} of ${ROUNDS}`);
}
