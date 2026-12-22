// A spec that matches nothing is recorded with count 0 and compared like any other count, so an element that
// appears on one side only is a failure. Common specs (card, image, ...) legitimately match nothing on pages
// without that component; that is the explicit choice. Specs marked required must match: capture fails if not.
// Named landmark lists (plan §5.2). Selectors rely on the shared design-system classes (.fo-*), which the
// WordPress theme emits too, so one list is read on both sides.
//   all:  every match is probed and named name[0], name[1], ...
//   text: a text block; its height may differ by 4 px (wrapping / hinting) instead of 2 px.
const L = (name, selector, opts = {}) => ({ name, selector, all: false, text: false, required: false, ...opts });

export const COMMON = [
  L('skip-link', '.ish-skip'),
  L('header', '.fo-header', { required: true }),
  L('header-container', '.fo-header .fo-container'),
  L('logo', '.fo-header .fo-logo', { required: true }),
  L('header-nav', '.fo-header nav', { all: true }),
  L('header-actions', '.fo-header__actions'),
  L('main', 'main', { required: true }),
  L('container-edge', 'main .fo-container'),
  L('section', 'main section', { all: true }),
  L('heading', 'main h1, main h2', { all: true, text: true }),
  L('button', 'main .fo-btn', { all: true }),
  L('card', 'main .fo-card', { all: true }),
  L('image', 'main .fo-img', { all: true }),
  L('footer', '.fo-footer', { required: true }),
  L('footer-column', '.fo-footer__col', { all: true }),
  L('footer-grid', '.fo-footer .ish-footer__grid'),
  L('footer-legal', '.fo-footer__legal'),
  L('footer-legal-container', '.fo-footer__legal .fo-container'),
];

export const EXTRAS = {
  home: [
    L('hero', '.fo-hero', { required: true }),
    L('hero-heading', '.fo-hero h1', { text: true, required: true }),
    L('marquee', '.fo-marquee'),
    L('tile', 'main .fo-tile', { all: true }),
    L('stat', 'main .fo-stat', { all: true }),
    L('feature', 'main .fo-feature', { all: true }),
  ],
  page: [L('title-block', 'main .ish-title', { required: true }), L('lead', 'main .lead', { all: true, text: true })],
  portfolio: [
    L('title-block', 'main .ish-title', { required: true }),
    L('filter-chip', 'main .fo-chip', { all: true }),
    L('gallery-item', 'main .ish-tile', { all: true }),
  ],
  journal: [
    L('title-block', 'main .ish-title', { required: true }),
    L('notice', 'main .ish-alert--info', { all: true, text: true, required: true }),
  ],
  form: [
    L('title-block', 'main .ish-title', { required: true }),
    L('form', 'main form', { required: true }),
    L('field', 'main .fo-field', { all: true }),
    L('label', 'main .fo-label', { all: true, text: true }),
  ],
  notice: [
    L('title-block', 'main .ish-title', { required: true }),
    L('notice', 'main .ish-alert--info', { all: true, text: true, required: true }),
  ],
  // Manage booking has a compact title block and a sample notice but no lead paragraph.
  manage: [
    L('title-block', 'main .ish-title', { required: true }),
    L('notice', 'main .ish-alert--info', { all: true, text: true, required: true }),
  ],
  // Creative direction opens with a photo hero instead of the shared title block.
  'hero-page': [L('hero', '.fo-hero', { required: true }), L('hero-heading', '.fo-hero h1', { text: true, required: true })],
  // Booking: only step 1 (service choice) is rendered on load. The slot picker, details form and review
  // steps appear after interaction and are NOT covered by this static reference (see task report).
  book: [
    L('title-block', 'main .ish-title', { required: true }),
    L('steps', 'main .fo-steps', { required: true }),
    L('step-options', 'main .ish-options', { required: true }),
    L('step-option', 'main .ish-option', { all: true, required: true }),
    L('step-nav', 'main .ish-stepnav'),
    L('summary', 'main .fo-summary'),
  ],
};

// Component gate (R-2-C, tests/visual/components.mjs). These selectors are resolved inside the component root
// (root.querySelectorAll), never from the document, so a section's landmarks are its own. The root itself is
// recorded by the capture as `component-root`. Selectors use design-system classes and native elements only,
// which the prototype and the WordPress blocks both print.
export const COMPONENT_LANDMARKS = [
  L('section', 'section', { all: true }),
  L('heading', 'h1, h2, h3', { all: true, text: true }),
  L('eyebrow', '.fo-eyebrow', { all: true, text: true }),
  L('button', '.fo-btn', { all: true }),
  L('image', '.fo-img', { all: true }),
  L('card', '.fo-card', { all: true }),
  L('tile', '.fo-tile, .ish-tile', { all: true }),
  L('chip', '.fo-chip', { all: true }),
  L('feature', '.fo-feature', { all: true }),
  L('stat', '.fo-stat', { all: true }),
  L('quote', 'blockquote, .fo-quote', { all: true, text: true }),
  L('control', 'button, [role="button"], input, select, textarea', { all: true }),
];

// Extra specs per component, keyed by the component entry's `landmarks` value. Later tasks add keys here.
export const COMPONENT_EXTRAS = {
  component: [],
  // Task 2.1c sections: the text and parts the generic list does not reach (leads, numerals, stat labels, the strip,
  // the spectrum bars, the marquee track and the contact list's groups and lines).
  section: [
    L('lead', '.lead, .body-lg', { all: true, text: true }),
    L('numeral', '.fo-numeral', { all: true }),
    L('feature-text', '.fo-feature__text', { all: true, text: true }),
    L('stat-label', '.fo-stat__label', { all: true, text: true }),
    L('stat-value', '.fo-stat__value', { all: true }),
    L('strip', '.ish-strip'),
    L('spectrum', '.fo-spectrum'),
    L('marquee-track', '.fo-marquee__track'),
    L('contact-group', '.ish-contact-list > div', { all: true }),
    L('contact-label', '.ish-contact-list .h5', { all: true, text: true }),
    L('contact-line', '.ish-contact-list .small', { all: true, text: true }),
  ],
  // Task 2.2 hero (HeroSlideshow.jsx, Home.jsx:36-52, Creative.jsx:16-42): the full-bleed media box and its slides and
  // images, the body and the container-aligned inner grid, the tagline row and its actions, and the slideshow controls.
  hero: [
    L('hero-media', '.fo-hero__media'),
    L('slide', '.ish-slide', { all: true }),
    L('cover', '.ish-cover', { all: true }),
    L('hero-body', '.fo-hero__body'),
    L('hero-inner', '.ish-hero__inner'),
    L('hero-row', '.fo-hero__row'),
    L('tagline', '.ish-hero__tagline', { text: true }),
    L('hero-actions', '.ish-actions'),
    L('hero-controls', '.ish-hero__controls'),
    L('dots', '.fo-dots'),
  ],
  // Task 2.3a gallery sections (Gallery.jsx, Home.jsx:119-139, Portfolio.jsx:29-64): the heading row and its actions,
  // the filter row, the masonry and each tile's caption, the empty state, and the count line (the generic list already
  // reaches the chips, tiles, images, headings and buttons).
  gallery: [
    L('heading-row', '.fo-heading__row'),
    L('actions', '.ish-actions'),
    L('filters', '.fo-filters'),
    L('masonry', '.fo-masonry'),
    L('tile-item', '.fo-masonry > li', { all: true }),
    L('caption', '.ish-tile__cap', { all: true, text: true }),
    L('empty', '.ish-empty'),
    L('count', '.ish-count'),
    L('count-text', '.ish-count p', { text: true }),
  ],
  // Task 2.3b lightbox (Lightbox.jsx, index.css:204-210): the bar and its counter, the stage, the three icon buttons, the
  // figure, the photo (required: the state is the open dialog) and the caption.
  lightbox: [
    L('lightbox-bar', '.fo-lightbox__bar'),
    L('lightbox-counter', '.fo-lightbox__bar > span', { text: true }),
    L('lightbox-stage', '.fo-lightbox__stage'),
    L('icon-button', '.fo-icon-btn', { all: true }),
    L('lightbox-figure', '.ish-lb__figure'),
    L('lightbox-image', '.ish-lb__img', { required: true }),
    L('lightbox-caption', '.ish-lb__caption', { text: true }),
  ],
  // Task 2.4a service and category sections (ui.jsx:103-128, Services.jsx:21-47, Home.jsx:81-116): the heading row and
  // its action, the tile row and each tile's numeral, icon and label, each service article with its text column, eyebrow,
  // category bar, text and action row, and the card grid with each card's bar and text (the generic list already reaches
  // the headings, buttons, images, cards and tiles).
  services: [
    L('heading-row', '.fo-heading__row'),
    L('actions', '.ish-actions', { all: true }),
    L('tiles', '.fo-tiles'),
    L('numeral', '.fo-numeral', { all: true }),
    L('tile-icon', '.fo-tile__icon', { all: true }),
    L('tile-label', '.fo-tile__label', { all: true, text: true }),
    L('detail', '.ish-detail', { all: true }),
    L('detail-text', '.ish-detail .ish-stack', { all: true }),
    L('detail-eyebrow', '.ish-detail__eyebrow', { all: true, text: true }),
    L('catbar', '.fo-catbar', { all: true }),
    L('lead', '.body-lg', { all: true, text: true }),
    L('grid', '.fo-grid'),
    L('card-text', '.fo-card__text', { all: true, text: true }),
  ],
  // Task 2.4b testimonials (Testimonials.jsx, index.css:245-256): the heading row and its nav with the two icon buttons,
  // the track, and each quote's caption, avatar, name and session; the notice is the prototype's placeholder notice
  // (an exception: WordPress never prints it). The generic list already reaches the heading, eyebrow, quotes and buttons.
  testimonials: [
    L('heading-row', '.fo-heading__row'),
    L('actions', '.ish-actions'),
    L('icon-button', '.fo-icon-btn', { all: true }),
    L('track', '.ish-quotes'),
    L('quote-caption', '.fo-quote figcaption', { all: true }),
    L('avatar', '.fo-avatar', { all: true }),
    L('quote-meta', '.ish-quote__meta', { all: true, text: true }),
    L('quote-session', '.ish-quote__meta small', { all: true, text: true }),
    L('notice', '.ish-notice', { text: true }),
  ],
  // Task 2.5 founder (Founder.jsx:10-37, index.css:261-264): the split, the text column, the name group and its title
  // line, the biography and the notice (the generic list already reaches the section, heading, eyebrow, image and link).
  founder: [
    L('split', '.ish-split'),
    L('text-column', '.ish-stack--lg'),
    L('name-group', '.ish-stack--lg > .ish-stack'),
    L('title-line', '.ish-stack--lg > .ish-stack > .small', { text: true }),
    L('lead', '.body-lg', { text: true }),
    L('notice', '.fo-alert', { text: true }),
  ],
  // Task 2.5 share (Article.jsx:26-56): the icon row, its three icon buttons and the status line (the generic list already
  // reaches the eyebrow and the copy button).
  share: [
    L('social', '.ish-social'),
    L('icon-button', '.fo-icon-btn', { all: true }),
    L('status', '[role="status"]', { text: true }),
  ],
  // Task 3.5b (Article.jsx:10-26): every part of the text. A core quote holds a paragraph, so only the text's own count;
  // the generic list reaches the headings and the quote.
  'article-body': [
    L('paragraph', ':scope > p', { all: true, text: true }),
    L('list', ':scope > ul', { all: true }),
    L('list-item', ':scope > ul > li', { all: true, text: true }),
  ],
};

// 'root': no specs inside the root, so only the root itself is probed (the block-style C checks of Task 2.1b compare
// one element carrying a design-system class; its children differ between the prototype and WordPress by design).
export const ROOT_ONLY = 'root';

export function componentLandmarksFor(key) {
  if (key === ROOT_ONLY) return [];
  if (!Object.hasOwn(COMPONENT_EXTRAS, key)) throw new Error(`Unknown component landmark set "${key}". Known: ${Object.keys(COMPONENT_EXTRAS).join(', ')}`);
  return [...COMPONENT_LANDMARKS, ...COMPONENT_EXTRAS[key]];
}

/** Names of required specs that matched nothing. Capture fails when this is non-empty. */
export const findMissingRequired = (specs, counts) => specs.filter((sp) => sp.required && !counts[sp.name]).map((sp) => sp.name);

export const landmarksFor = (key) => [...COMMON, ...(EXTRAS[key] ?? [])];

// Properties read for check C (plan §5.2). Border and padding are read per side because the shorthand
// computed value is empty when the sides differ.
export const STYLE_PROPS = [
  'font-family',
  'font-size',
  'font-weight',
  'line-height',
  'letter-spacing',
  'color',
  'background-color',
  'border',
  'padding',
];
