// Dynamic content hidden (visibility: hidden, so layout is untouched) before the screenshot only.
// Geometry and style probes still read these elements. Every mask needs a reason (plan §5.1).
export const MASKS = [
  {
    selector: '.fo-footer__legal',
    reason: 'Footer year: the prototype reads the browser clock (fixed to 2026-11-23), WordPress renders the server year.',
  },
  {
    // Task 3.3c (plan §6, contact state): the frame box (div.fo-img.ish-r-wide and the iframe's size) is still compared.
    selector: '.fo-img > iframe',
    reason: 'Map embed: Google Maps tiles are third-party content that load late and change; both sides hide the iframe contents.',
  },
];

// Clock used on both sides for every date the page computes ("today", booking lead days, sample bookings).
export const FIXED_TIME = '2026-11-23T09:00:00Z';
