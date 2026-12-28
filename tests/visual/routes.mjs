// The 16 page states compared between the React prototype and the WordPress site.
// prototypePath: route in the Vite prototype (pinned at eafae59; see integrity.mjs). wpPath: URL on the wp-env dev site.
// landmarks: key into landmarks.mjs (common landmarks plus that page's extras).
// gate: optional, default true. gate: false = review-only: geometry (A) and style (C) results are reported
//   but do not fail the run; the state needs the owner's manual visual review (plan §5.3).
// wpPress: optional selector of a control pressed on the WordPress page before the capture (no exception to any gate).
// exceptions: optional (Task 3.0b, R-3-7), the component fields of components.mjs { skip?, styles?, geometry?, reason }
//   plus rebase?: { landmark, contains }. Prototype landmarks at or below the bottom of `landmark` (e.g. 'section[3]')
//   are compared with y shifted by its height difference (WordPress minus prototype) and its own height is excluded;
//   the capture fails unless `landmark` contains the `contains` selector. With `delta` (px) the exception is for
//   exactly that height, taken up by `contains` alone, and nothing is excluded; WordPress only (exceptionsFor).
//   Each needs a reason and owner agreement in the Stage 3 pack; compare-report.html lists every applied exception with its reason.
import { categories } from '../../src/data.js';
import { projects, posts, sampleBookings } from '../../src/prototype/sampleContent.js';

const category = categories.find((c) => c.slug === 'portraits').slug;
const [project, secondProject] = projects.map((p) => p.slug);
const post = posts[0].slug;
const bookingToken = sampleBookings.find((b) => b.status === 'confirmed').token; // mock token, see sampleContent.js

/**
 * Phase 3e Task 9: the booking pages. What is inside main depends on the visitor and on live availability, so
 * booking-states.spec.mjs compares it, state by state, on the same data. Here the frame is compared, with everything
 * below main moved by its height difference.
 */
const bookingPage = (...parts) => ({
  rebase: { landmark: 'main', contains: 'h1' },
  skip: ['section', 'heading', 'button', 'title-block', ...parts],
  geometry: { 'container-edge': ['height'] }, // The prototype's notice stands in the title.
  reason: 'The booking screens show live data and depend on the visitor: booking-states.spec.mjs compares the inside of main in 17 states, each difference with its reason (booking-states.mjs).',
});

export const ROUTES = [
  {
    name: 'home',
    prototypePath: '/',
    wpPath: '/',
    landmarks: 'home',
    // Task 3.2. section[6] is the testimonials band (hero, statement, services, explore, recent work, why us, then
    // testimonials; Home.jsx:36-153), present on WordPress with the three R-2-19 fixture testimonials.
    exceptions: {
      rebase: { landmark: 'section[6]', contains: '#testimonials-title' },
      reason:
        'D33 cause (owner agreement 2026-12-16): the prototype\'s testimonials band shows its placeholder state, whose ' +
        '"Placeholder testimonials." notice follows the track (Testimonials.jsx:63-67), so the band is taller than ' +
        'WordPress\'s, which never renders that notice (R-2-18). Landmarks below the band are compared with y shifted by ' +
        'the band\'s height difference, and the band\'s own height is excluded. Stats (Q-3 b, 2026-12-19): counted live, ' +
        'no exception; their numerals are region B text only.',
    },
  },
  { name: 'about', prototypePath: '/about', wpPath: '/about/', landmarks: 'page' },
  { name: 'services', prototypePath: '/services', wpPath: '/services/', landmarks: 'page' },
  { name: 'portfolio', prototypePath: '/portfolio', wpPath: '/portfolio/', landmarks: 'portfolio' },
  { name: 'portfolio-category', prototypePath: `/portfolio/${category}`, wpPath: `/portfolio/${category}/`, landmarks: 'portfolio' },
  { name: 'work', prototypePath: `/work/${project}`, wpPath: `/work/${project}/`, landmarks: 'page' },
  { name: 'creative-direction', prototypePath: '/creative-direction', wpPath: '/creative-direction/', landmarks: 'hero-page' },
  {
    name: 'journal',
    prototypePath: '/journal',
    wpPath: '/journal/',
    landmarks: 'journal',
    // Task 3.5a.
    exceptions: {
      rebase: { landmark: 'notice[0]', contains: 'strong' },
      reason:
        'R-3-11: the notice keeps only its first sentence, because the prototype\'s second ("Real posts are written in WordPress ' +
        'in Phase 3.") is untrue in WordPress, so the notice is one or more text lines shorter. Landmarks below it are compared ' +
        'with y shifted by that difference, and the notice\'s own height is excluded.',
    },
  },
  { name: 'journal-article', prototypePath: `/journal/${post}`, wpPath: `/journal/${post}/`, landmarks: 'page' },
  // Q-8 (owner decision 2026-12-21): WordPress loads the map only on request, the prototype with the page. "Show map" is
  // pressed first, so the same state is compared; contact.spec.mjs covers the state before the press.
  {
    name: 'contact', prototypePath: '/contact', wpPath: '/contact/', landmarks: 'form', wpPress: '.ish-map__ask > button',
    exceptions: {
      rebase: { landmark: 'section[1]', contains: '.ish-map__link', delta: 36 },
      reason:
        'R-4 (owner decision 2026-12-28): the link "Open in Google Maps" below the map takes up 36 px that the prototype does not ' +
        'have. The capture measures the link; any other height, or a difference from anything else, still fails.',
    },
  },
  { name: 'book', prototypePath: '/book', wpPath: '/book/', landmarks: 'book', exceptions: bookingPage('steps', 'step-options', 'step-option', 'step-nav', 'summary') },
  { name: 'account', prototypePath: '/account', wpPath: '/account/', landmarks: 'page', exceptions: bookingPage('lead') },
  // Prototype route is /manage/<mock token>; the WordPress page is /manage-booking/ (token supplied by the plugin).
  {
    name: 'manage-booking', prototypePath: `/manage/${bookingToken}`, wpPath: '/manage-booking/', landmarks: 'manage',
    // Opened without a link, WordPress asks for one; the reference is a booking. Their title containers are not the same part.
    exceptions: bookingPage('notice', 'container-edge'),
  },
  // Unknown URL: the prototype's catch-all route renders the "Page not found" template.
  { name: '404', prototypePath: '/this-page-does-not-exist', wpPath: '/this-page-does-not-exist/', landmarks: 'page' },
  // The prototype has NO search page. For this state the prototype reference is its 404 (NotFound) route, the
  // closest template, and the WordPress side is a search for "portrait". The two pages differ by design, so
  // the A and C gates cannot apply: gate: false makes this a review-only state (owner manual review item).
  { name: 'search', prototypePath: '/search-is-not-in-the-prototype', wpPath: '/?s=portrait', landmarks: 'page', gate: false },
  // A second project page so the "Sample content" PrototypeNotice (label default) is covered as its own state.
  { name: 'sample-notice', prototypePath: `/work/${secondProject}`, wpPath: `/work/${secondProject}/`, landmarks: 'notice' },
];

/** The route's exceptions for this target: one with an agreed `delta` is about a WordPress part the prototype lacks. */
export const exceptionsFor = (route, isWp) => (!isWp && route.exceptions?.rebase?.delta !== undefined ? null : route.exceptions ?? null);
