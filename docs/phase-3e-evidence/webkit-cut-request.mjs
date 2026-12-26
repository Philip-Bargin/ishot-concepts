// Evidence: WebKit reports "<address> due to access control checks." for a request to the page's own site that starts while the
// page is being left, also when the page catches the failure. No code of this site is involved. A request that was already
// running when the page is left, or was answered, is not reported.
// Run with: node docs/phase-3e-evidence/webkit-cut-request.mjs
import { createServer } from 'node:http';
import { chromium, firefox, webkit } from '@playwright/test';

const server = createServer((req, res) => {
  if (req.url === '/slow') return setTimeout(() => res.end('{}'), 1500);
  if (req.url === '/api') return res.end('{}');
  res.setHeader('Content-Type', 'text/html');
  res.end('<!doctype html><title>t</title><p>page<script>window.ask = (url) => fetch(url).catch(() => "caught")</script>');
}).listen(0);
const base = `http://localhost:${server.address().port}`;
const cases = {
  'request starts while the page is left': () => { addEventListener('pagehide', () => window.ask('/slow')); },
  'request already running': () => { window.ask('/slow'); },
  'request answered': () => window.ask('/api'),
};
for (const [name, engine] of Object.entries({ chromium, firefox, webkit })) {
  const browser = await engine.launch();
  for (const [title, act] of Object.entries(cases)) {
    const said = [];
    for (let i = 0; i < 5; i++) {
      const page = await browser.newPage();
      const lines = [];
      page.on('pageerror', (e) => lines.push(e.message));
      page.on('console', (m) => m.type() === 'error' && lines.push(m.text()));
      await page.goto(`${base}/`);
      await page.evaluate(act);
      await page.goto(`${base}/next`);
      await page.waitForTimeout(300);
      if (lines.length) said.push(lines[0]);
      await page.close();
    }
    console.log(`${name}, ${title}: ${said.length} of 5${said.length ? `, "${said[0]}"` : ''}`);
  }
  await browser.close();
}
server.close();
