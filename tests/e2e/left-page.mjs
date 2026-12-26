/**
 * WebKit writes "<address> due to access control checks." for a request that starts while the page is being left, also when the
 * page catches it: docs/phase-3e-evidence/webkit-cut-request.mjs. Only that line, only for the site's own address (which no
 * access control forbids) and only in WebKit.
 */
export const isLeftPage = (browserName, baseURL, text) => 'webkit' === browserName && / due to access control checks\.$/.test(text) && text.includes(`/${new URL(baseURL).host}/`);
