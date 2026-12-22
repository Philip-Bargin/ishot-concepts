// Component visual gate (plan §6 Stage 2, ruling R-2-C). Stage 2 builds no real pages, so each Stage 2 section is
// compared on its own: the prototype section on its route against the WordPress section on a dev-only fixture
// page (/ishot-fixtures/{component}/, created by wordpress/dev/component-fixtures-dev.php).
//
// Entry fields:
//   name           component name (VISUAL_COMPONENTS); also the fixture page slug unless wpPath says otherwise
//   task           the Stage 2 task that builds and gates it
//   prototypePath  prototype route;  prototypeRoot  selector of the component root there
//   wpPath         WordPress path;   wpRoot         selector of the component root there
//   landmarks      key into COMPONENT_EXTRAS (landmarks.mjs); 'component' = the generic COMPONENT_LANDMARKS
//   action         optional interaction run before the probe (ACTIONS below), e.g. the lightbox state
//   motion         optional; true captures without reduced motion (contextOptions / openState), for a state only those
//                  visitors see (the marquee toggle). Its action must leave the page still (marquee-playing freezes the track).
//   checks         optional, default ['A', 'C']; ['C'] = style gate only (count mismatches still fail)
//   styleProps     optional extra computed properties read for check C, after landmarks.mjs STYLE_PROPS
//                  (the reference must be regenerated for the component when they change)
//   exceptions     optional { skip?: landmark names, styles?: { landmark: [properties] },
//                  geometry?: { landmark: [x|y|width|height] }, reason } — each one needs the owner's agreement in
//                  the Stage 2 review pack. `geometry` drops single fields of one landmark from check A only.
//                  The same fields (plus rebase) are accepted by routes.mjs entries; compare.mjs applies both.
// Geometry is measured relative to the root (components.mjs relativeToRoot): the root keeps its absolute x and
// width (container alignment is still checked) and its height; its page y is ignored (E-1 page lengths).
// Entries are added by the task that builds the component.
import { applyExceptions, compareGeometry, compareRegions, compareStyles, countMismatches, dropGeometryFields, TOLERANCE } from './compare.mjs';

// D19: the portfolio filter chips are links in WordPress (ruling R-2-11) and buttons in the prototype.
const CHIP_LINKS = {
  skip: ['control'],
  reason:
    'D19. Owner agreed 2026-12-16 (Stage 2 checkpoint). The eight portfolio filter chips are links in WordPress (ruling R-2-11: ' +
    'they navigate and work without JavaScript) and buttons in the prototype, so the prototype counts them as controls (14 / 10 against ' +
    '6 / 2) only there. Only the `control` landmark is dropped; the `chip` and `tile` landmarks still compare every chip and photo.',
};

export const COMPONENTS = [
  {
    name: 'strip',
    task: '2.1b',
    prototypePath: '/',
    prototypeRoot: 'main .ish-strip',
    wpPath: '/ishot-fixtures/strip/',
    wpRoot: 'main .ish-strip',
    landmarks: 'component',
  },
  // Task 2.1b block styles (inc/BlockStyles.php): check C only, on the one element carrying the design-system class.
  // The prototype root is an element of / or /journal with that class; the WordPress root is the styled block on the
  // block-styles fixture page. Geometry is not gated (the fixture is not a prototype section).
  ...[
    ['style-eyebrow', '/', 'main section:has(#statement-title) .fo-eyebrow', 'main p.is-style-eyebrow'],
    ['style-statement', '/', 'main .fo-statement', 'main h2.is-style-statement'],
    ['style-button-text', '/', 'main section:has(#statement-title) .fo-btn--text', 'main .is-style-text > .wp-block-button__link'],
    ['style-band', '/', 'main section.fo-band', 'main section.is-style-band'],
    ['style-mist', '/', 'main section.fo-mist', 'main section.is-style-mist'],
    ['style-image-portrait', '/', 'main section:has(#why-title) .fo-img', 'main figure.is-style-portrait'],
    ['style-image-landscape', '/', 'main section:has(#categories-title) .fo-img', 'main figure.is-style-landscape'],
    ['style-image-square', '/', 'main section:has(#recent-title) li:nth-child(3) .fo-img', 'main figure.is-style-square'],
    // The WordPress root is the term link inside the styled wrapper: it is the text visitors read (fix round 1, I2).
    ['style-post-terms-eyebrow', '/journal', 'main .fo-card__meta .fo-eyebrow', 'main .wp-block-post-terms.is-style-eyebrow a'],
    // Task 3.3a: the About page's own photos (About.jsx:20 media band, 44 story).
    ['style-image-tall', '/about', 'main section:has(#story-title) .fo-img.ish-r-tall', 'main figure.is-style-tall'],
    ['style-image-wide', '/about', 'main .ish-media-band .fo-img.ish-r-wide', 'main figure.is-style-wide'],
  ].map(([name, prototypePath, prototypeRoot, wpRoot]) => ({
    name,
    task: prototypePath === '/about' ? '3.3a' : '2.1b',
    prototypePath,
    prototypeRoot,
    wpPath: '/ishot-fixtures/block-styles/',
    wpRoot,
    landmarks: 'root',
    checks: ['C'],
    // The term link's underline (theme.json link element) is what made it differ from the prototype's eyebrow.
    ...(name === 'style-post-terms-eyebrow' ? { styleProps: ['text-decoration-line'] } : {}),
  })),
  // Task 2.1c section patterns, ishot/marquee and the contact-details contact variant. Root = the prototype section,
  // found by its heading id where it has one (the WordPress fixtures print the same ids).
  ...[
    ['statement', '/', 'main section:has(#statement-title)'],
    ['why-us', '/', 'main section:has(#why-title)'],
    ['process', '/services', 'main section:has(#process-title)'],
    ['cta-band', '/', 'main section:has(#cta-title)'],
    ['cta-band-no-text', '/about', 'main section:has(#cta-title)'],
    ['marquee', '/', 'main .fo-marquee'],
    ['contact-list', '/contact', 'main .ish-contact-list'],
  ].map(([name, prototypePath, root]) => ({
    name,
    task: '2.1c',
    prototypePath,
    prototypeRoot: root,
    wpPath: `/ishot-fixtures/${name}/`,
    wpRoot: root,
    landmarks: 'section',
  })),
  // Fix round 1 (spec I2): the marquee as visitors without reduced motion see it, playing, with its pause toggle shown
  // (app.css hides the toggle under reduced motion, so the row above never sees it). The action freezes the track.
  {
    name: 'marquee-motion',
    task: '2.1c',
    prototypePath: '/',
    prototypeRoot: 'main .fo-marquee',
    wpPath: '/ishot-fixtures/marquee/',
    wpRoot: 'main .fo-marquee',
    landmarks: 'section',
    motion: true,
    action: 'marquee-playing',
  },
  // Task 2.2: the photo hero. The Home hero is compared on the real front page (front-page.html, home-hero pattern;
  // the module starts paused under the gate's reduced motion, as the prototype); the static Creative hero on its fixture.
  ...[
    ['hero', '/', '/'],
    ['hero-static', '/creative-direction', '/ishot-fixtures/hero-static/'],
  ].map(([name, prototypePath, wpPath]) => ({
    name,
    task: '2.2',
    prototypePath,
    prototypeRoot: 'main .fo-hero',
    wpPath,
    wpRoot: 'main .fo-hero',
    landmarks: 'hero',
  })),
  // Task 2.3a: ishot/project-gallery. Recent work (Home.jsx:119-139: the section heading with its two text links and the
  // masonry in `recent` mode) and the Portfolio page's gallery section (Portfolio.jsx:29-64: title, filter chips, masonry,
  // count) for all work and for one category. Root = the section, found by its heading id (the WordPress fixtures print
  // the same ids; the gallery's h2#gallery-title labels its section). D19 (Task 3.0a): the two portfolio rows drop the
  // `control` landmark only.
  ...[
    ['recent-work', '/', 'main section:has(#recent-title)'],
    ['portfolio', '/portfolio', 'main section:has(#gallery-title)', true],
    ['portfolio-portraits', '/portfolio/portraits', 'main section:has(#gallery-title)', true],
  ].map(([name, prototypePath, root, chipLinks]) => ({
    name,
    task: '2.3a',
    prototypePath,
    prototypeRoot: root,
    wpPath: `/ishot-fixtures/${name}/`,
    wpRoot: root,
    landmarks: 'gallery',
    ...(chipLinks ? { exceptions: CHIP_LINKS } : {}),
  })),
  // Task 2.3b: the gallery lightbox (Lightbox.jsx), open at the first tile of recent work: on / in the prototype and on
  // the recent-work fixture in WordPress. Root = the dialog (fixed, the whole viewport).
  {
    name: 'lightbox',
    task: '2.3b',
    prototypePath: '/',
    prototypeRoot: '.fo-lightbox',
    wpPath: '/ishot-fixtures/recent-work/',
    wpRoot: '.fo-lightbox',
    landmarks: 'lightbox',
    action: 'open-first-tile',
  },
  // Task 2.4a: ishot/service-tiles in the services band (Home.jsx:81-95: the section heading with "Book now" and the tiles
  // of the first four services), ishot/service-list in the Services page's details section (Services.jsx:21-47) and
  // ishot/category-cards in "Explore the work" (Home.jsx:98-116). Root = the section, found by its heading id (the
  // WordPress fixtures print the same ids).
  ...[
    ['services-band', '/', 'main section:has(#services-title)'],
    ['service-details', '/services', 'main section:has(#details-title)'],
    ['explore-work', '/', 'main section:has(#categories-title)'],
  ].map(([name, prototypePath, root]) => ({
    name,
    task: '2.4a',
    prototypePath,
    prototypeRoot: root,
    wpPath: `/ishot-fixtures/${name}/`,
    wpRoot: root,
    landmarks: 'services',
  })),
  // Task 3.3b: ishot/project-cards (overlay) in the Creative page's featured concepts (Creative.jsx:54-62), compared on
  // the real page (/creative-direction/, filled by site setup; its projects published by page-fixtures-dev.php run).
  {
    name: 'featured-concepts',
    task: '3.3b',
    prototypePath: '/creative-direction',
    prototypeRoot: 'main section:has(#concepts-title)',
    wpPath: '/creative-direction/',
    wpRoot: 'main section:has(#concepts-title)',
    landmarks: 'services',
  },
  // Task 2.4b: ishot/testimonials (Testimonials.jsx), the band section on / and on its fixture (three dev-only testimonials
  // carrying the prototype's placeholder copy, R-2-19). Root = the section, found by its heading id.
  {
    name: 'testimonials',
    task: '2.4b',
    prototypePath: '/',
    prototypeRoot: 'main section:has(#testimonials-title)',
    wpPath: '/ishot-fixtures/testimonials/',
    wpRoot: 'main section:has(#testimonials-title)',
    landmarks: 'testimonials',
    exceptions: {
      skip: ['notice'],
      geometry: { 'component-root': ['height'] },
      styles: { quote: ['color', 'border'], 'quote-caption': ['color', 'border'], avatar: ['color', 'border'], 'quote-meta': ['color', 'border'] },
      reason:
        'The prototype reference shows its placeholder state (Testimonials.jsx:15, 49, 63-67): each card carries ish-placeholder ' +
        '(index.css:253, muted text inherited by the quote, its caption, avatar and name) and a "Placeholder testimonials." notice ' +
        'follows the track. WordPress never renders either: it shows only approved testimonials with consent, three or none (plan §1, ' +
        'R-2-18). So colour on the quote landmarks is excluded from C, with border: it is 0px none on both sides and differs only ' +
          'by its currentColor, the same muted colour. The notice and the section height (which includes the ' +
        'notice) from A. Plan R-2-19; needs owner agreement in the Stage 2 review pack.',
    },
  },
  // Task 2.5: ishot/founder (Founder.jsx) on / and on its fixture (Task 3.0a, D34 b: the owner's name, title and photo with
  // the biography pending, the state the reference shows; no exception), and ishot/share-links
  // as the Article's Share stack (Article.jsx:26-56) on the sample post and on its fixture (the Article body's container).
  {
    name: 'founder',
    task: '2.5',
    prototypePath: '/',
    prototypeRoot: 'main section:has(#founder-title)',
    wpPath: '/ishot-fixtures/founder/',
    wpRoot: 'main section:has(#founder-title)',
    landmarks: 'founder',
  },
  {
    name: 'share',
    task: '2.5',
    prototypePath: '/journal/what-to-wear-for-your-portrait-session',
    prototypeRoot: 'main .ish-stack:has(> .ish-social)',
    wpPath: '/ishot-fixtures/share/',
    wpRoot: 'main .ish-stack:has(> .ish-social)',
    landmarks: 'share',
  },
  // Task 3.5b: the article's text (Article.jsx:114-116) on the real post, as core blocks (page-fixtures-dev.php run).
  {
    name: 'article-body',
    task: '3.5b',
    prototypePath: '/journal/what-to-wear-for-your-portrait-session',
    prototypeRoot: 'main .fo-prose',
    wpPath: '/journal/what-to-wear-for-your-portrait-session/',
    wpRoot: 'main .fo-prose',
    landmarks: 'article-body',
  },
];

export const ROOT = 'component-root';

/** Interactions run after the page settles and before the probe (captureComponent then waits for animations). */
export const ACTIONS = {
  // The row is playing (the WordPress module has hydrated; the prototype mounts playing) and its pause toggle shows.
  // Then the track's animation is paused at its start, so both sides are captured at the same frame: the freeze
  // stylesheet is not relied on here (until 9e8c7d9 it applied on neither target; under reduced motion its durations
  // are also outranked inside .fo-root), so the frame is pinned explicitly.
  'marquee-playing': async (page) => {
    await page.locator('main .fo-marquee:not(.is-paused) .ish-marquee__toggle[aria-label="Pause scrolling categories"]').waitFor({ state: 'visible' });
    await page.evaluate(() => {
      document.querySelectorAll('main .fo-marquee .fo-marquee__track').forEach((track) =>
        track.getAnimations().forEach((a) => {
          a.pause();
          a.currentTime = 0;
        })
      );
    });
  },
  'open-first-tile': async (page) => {
    await page.locator('main .ish-tile').first().click();
    await page.locator('.fo-lightbox').first().waitFor({ state: 'visible' });
    // The photo's box depends on its natural size: capture only once it has loaded (both sides).
    await page.waitForFunction(() => {
      const img = document.querySelector('.fo-lightbox .ish-lb__img');
      return Boolean(img && img.complete && img.naturalWidth > 0);
    });
  },
};

/** Report / reference / file key. The prefix keeps component keys apart from the page-state keys. */
export const componentKey = (name, width, theme) => `component.${name}@${width}@${theme}`;

const r2 = (n) => Math.round(n * 100) / 100;

/**
 * Turns a raw component probe (absolute page boxes, geometry.mjs probeLandmarks with a root) into the compared
 * state. Children are relative to the root's top-left corner; the root entry keeps absolute x and width, its
 * height, and y 0. A missing root fails the capture.
 */
export function relativeToRoot(raw, { root, url }) {
  if (!raw.root) throw Object.assign(new Error(`Component root "${root}" not found at ${url}`), { code: 'ROOT_MISSING' });
  const { x, y, width, height, styles } = raw.root;
  return {
    geometry: [
      { name: ROOT, x, y: 0, width, height },
      ...raw.geometry.map((l) => ({ ...l, x: r2(l.x - x), y: r2(l.y - y) })),
    ],
    styles: [{ name: ROOT, styles }, ...raw.styles],
    counts: { [ROOT]: 1, ...raw.counts },
  };
}

/** The screenshot is clipped to the root's box, so for region crops the root starts at x 0 as well. */
export const regionGeometry = (geometry) => geometry.map((l) => (l.name === ROOT ? { ...l, x: 0 } : l));

/**
 * Compares a component reference with an actual capture under the entry's checks and exceptions.
 * Returns the compare.mjs result shape, so the report and evaluateGate work unchanged.
 */
export function compareComponent(component, ref, actual, opts = {}) {
  const tolerance = { ...TOLERANCE, ...(opts.tolerance ?? {}) };
  const checks = component.checks ?? ['A', 'C'];
  const a = applyExceptions(ref, component.exceptions);
  const b = applyExceptions(actual, component.exceptions);
  const mismatches = countMismatches(a, b);
  const skip = new Set(mismatches.map((m) => m.name));
  const geometryFailures = [
    ...mismatches,
    ...dropGeometryFields(checks.includes('A') ? compareGeometry(a.geometry, b.geometry, tolerance, skip) : [], component.exceptions?.geometry),
  ];
  const styleFailures = checks.includes('C') ? compareStyles(a.styles, b.styles, skip) : [];
  const havePngs = Boolean(ref.png && actual.png);
  return {
    geometryFailures,
    styleFailures,
    regionDiffs: havePngs ? compareRegions(ref.png, actual.png, regionGeometry(a.geometry), regionGeometry(b.geometry), skip) : [],
    regionStatus: havePngs ? 'compared' : 'not-run',
    regionNote: havePngs ? undefined : ref.regionNote ?? 'reference or actual PNG missing',
    checks,
    exceptions: component.exceptions ?? null,
  };
}
