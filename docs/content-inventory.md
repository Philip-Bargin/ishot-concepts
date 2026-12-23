# Content inventory: owner sign-off sheet (Phase 0)

Fill in every field marked ☐. Phase 1 (design migration) can start with placeholders, but **the booking system (Phase 2) cannot be finished without sections A–C**. Sections E–G block launch.

Reply in this file or in any format. Approximate answers are fine to start with.

---

## A. Services (drive booking durations, prices and deposits)
The design system's 4 "service tiles" show your top 4 services on the Home page. All services get a detail block on the Services page.

| # | Service | Bookable online? | Session length | Prep/travel buffer before/after | "From" price (LRD or USD?) | Deposit (amount or %) | Show in top 4? |
|---|---|---|---|---|---|---|---|
| 01 | Birthday & Portrait | ☐ | ☐ | ☐ / ☐ | ☐ | ☐ | ☐ |
| 02 | Weddings, Renewals & Engagements | ☐ | ☐ | ☐ / ☐ | ☐ | ☐ | ☐ |
| 03 | Corporate & Executive | ☐ | ☐ | ☐ / ☐ | ☐ | ☐ | ☐ |
| 04 | Creative Direction & Concepts | ☐ | ☐ | ☐ / ☐ | ☐ | ☐ | ☐ |
| 05 | Videography & Reels/Films | ☐ | ☐ | ☐ / ☐ | ☐ | ☐ | ☐ |
| 06 | Studio & Outdoor Sessions | ☐ | ☐ | ☐ / ☐ | ☐ | ☐ | ☐ |

- ☐ What's included in each service (3–6 bullet points each)
- ☐ Should weddings/full-day events be "request a quote" rather than instant booking?

## B. Availability and booking rules
- ☐ Studio opening hours per weekday (e.g. Mon–Fri 09:00–18:00, Sat 10:00–16:00, Sun closed)
- ☐ Known closures / holidays for the next 6 months
- ☐ Minimum notice before a booking (suggested: 48 hours)
- ☐ How far ahead clients can book (suggested: 6 months)
- ☐ How long an unpaid request holds the slot before it's released (suggested: 48 hours)
- ☐ Cancellation / reschedule policy, cut-off and whether deposits are refundable (suggested: free up to 72h before)

## C. Deposits (manual/offline)
- ☐ Payment methods to show clients (bank transfer details, MTN MoMo / Orange Money number, cash at studio)
- ☐ Who confirms a deposit was received (name/role)
- ☐ Currency shown on the site: LRD, USD or both

## D. Staff accounts
| Name | Role (Manager = full control · Photographer = calendar & bookings) | Email for login |
|---|---|---|
| ☐ | ☐ | ☐ |

## E. Brand assets and copy
- ☐ **Vector logo** (SVG, AI or PDF). Only PNGs are available now.
- ◐ Founder: name (**Judah Darlington Lindah**) and portrait photo supplied 2026-11-25; title shown as "Founder" (☐ confirm). ☐ **Short bio (60–100 words) still needed**; the Home page shows a labelled placeholder bio until then.
- ☐ Studio story for the About page (150–300 words)
- ☐ Stats you can back up (e.g. years in business, sessions shot). The design system forbids unsourced numbers.
- ☐ 4 "Why us" points (title + one sentence each)
- ☐ 4–8 FAQs with answers
- ☐ Social links. The site shows **only Instagram, Facebook and WhatsApp** (owner decision 2026-11-21):
  - Instagram: ☑ `@ishot_concept` (owner-supplied 2026-11-25).
  - Facebook: ☑ `facebook.com/people/Ishot-Concept/100083810506889/` (owner-supplied 2026-11-25).
  - WhatsApp: ☑ 0881405259 (+231) confirmed 2026-11-25; linked as `wa.me/231881405259`. ☐ The owner's Linktree uses `wa.me/0881405259`, which doesn't open a chat; fix there.
  - Where to enter these in WordPress: **Booking → Settings → Studio details** (Instagram address, Facebook address, WhatsApp number, phone, public email).
- ☐ Studio address and/or "on-location only"
  - Enter it in WordPress at **Booking → Settings → Studio details → Address**.
- ☐ Contact page notes (prototype copy, `Contact.jsx:203, 210` at eafae59; shown by default in the WordPress Contact details block, editable or removable there). Please confirm both:
  - "studio & on-location", after the address: confirm the studio offers sessions both in a studio and on location (this depends on the address item above).
  - "Call or WhatsApp", under the phone number: confirm that visitors can both call and message this number on WhatsApp (the WhatsApp number 0881405259 was confirmed on 2026-11-25, above).

## F. Testimonials (section is hidden unless there are at least 3)
The prototype's Home page shows three clearly labelled placeholder cards with no names or ratings. WordPress publishes only consented, approved `ishot_testimonial` entries (Task 2.4b, D33). Ratings are never shown. **Before launch and after any database copy:** `wp post list --post_type=page,ishot_testimonial --post_status=any --meta_key=_ishot_dev_fixture` must return nothing (the dev fixture's three placeholder testimonials are marked approved, D31(b)). This is one of several checks: the full list, which also covers the sample journal posts and their categories, is in D31.
| Client first name / initials | Session type | Quote (15–40 words, their own words) | Consent to publish? | Rating |
|---|---|---|---|---|
| ☐ | ☐ | ☐ | ☐ | ☐ |
| ☐ | ☐ | ☐ | ☐ | ☐ |
| ☐ | ☐ | ☐ | ☐ | ☐ |

## G. Photography
- ☐ Original high-resolution photos per category: Portraits, Weddings, Corporate, Creative Concepts, Studio, Outdoor, Reels/Films (≥ 6 per category ideal)
- ☐ 3–5 hero images (landscape) and matching portrait crops for mobile
- ☐ A replacement for the About-page placeholder photo (currently from picsum.photos)
- ☐ Confirmation that the people shown have consented to portfolio use
- ☐ A short description of each photo for alt text (e.g. "Bride laughing under her veil, Monrovia"), or permission for us to write them

## H. Hosting and domain
- ☐ Is `ishotconcept.com` registered? Who controls its DNS?
- ☐ Preferred hosting budget per month (needed for a managed WordPress host with staging and backups)
- ☐ Email address that should receive booking notifications (currently `ishotconcept01@gmail.com`)

## Where each item goes in WordPress (added 2026-12-23)

| Item | Where |
|---|---|
| Services: name, text, what's included, session length, buffers, price, deposit, icon (A) | **Services**, each service. Set its content status to approved, or a live site hides it |
| Opening hours, holidays (B) | **Bookings → Opening hours** |
| Notice, booking window, hold time, change cut-off (B) | **Bookings → Settings** |
| Notification address and sender (H) | **Bookings → Emails** |
| Address, phone, email, WhatsApp, Instagram, Facebook (E) | **Bookings → Settings → Studio details**. The header, footer, Contact page and map follow it |
| Staff accounts (D) | **Users → Add New**, with the studio role |
| Page words: Home, About, Services, Creative direction, Contact, "Why us" (E) | **Pages**, each page. Sections are locked in place; their words and photos can be changed |
| Founder name, title, biography, photo (E) | **Pages → Home**, the founder section |
| Hero photos (G) | **Pages → Home**, the hero section |
| Portfolio photos and their descriptions (G) | **Media**: give each photo its category and alternative text; any photo with a category is in the portfolio |
| Projects, testimonials with consent (F, G) | **Projects** and **Testimonials** |
| Journal posts | **Posts**, with a category and a featured image |
| Menus | **Appearance → Editor** (administrators) |
| Logo (E), a new category's colour | In code: send the file or the colour |
| FAQs (E), deposit payment details (C) | No place yet. Payment details belong to Phase 3e; the design has no FAQ section |

---
**Sign-off:** ☐ Name ____________ Date ____________
