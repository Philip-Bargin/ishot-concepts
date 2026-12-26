# Phase 3e: staging acceptance script

For people, on staging, after the owner has approved a staging deployment. Nothing here has been done yet.
What was tested on the development computer is in `docs/phase-3e-verification.md`.

Write **Pass**, or **Fail** with what happened. Use test names and addresses that you own. Cancel every test booking at the end.

## Before you start

| # | Setting | How to check | Result |
|---|---|---|---|
| S1 | Staging is closed to the public (password or allow-list) | Open it in a private window | |
| S2 | Real services have prices, deposits and lengths, or are left empty on purpose | Bookings screens; an empty price shows "to be confirmed", never 0 | |
| S3 | Deposit instructions are the studio's own, approved text | Booking settings. Nothing about banks or Mobile Money was invented for you | |
| S4 | Studio email, sender address and time zone (Africa/Monrovia) are right | Send yourself a test booking | |
| S5 | Contact page uses the new form block | A page saved before this phase shows **no form** until its block is replaced (`docs/phase-3e-integration.md`) | |
| S6 | System cron runs every minute, `DISABLE_WP_CRON` is set | `wp cron event list` shows no overdue events | |
| S7 | The visitor's real address reaches the plugin | Behind a proxy or CDN, set the `ishot_booking_client_ip` filter. **Without it all visitors share one limit: 10 booking attempts per 10 minutes and 30 bookings a day for the whole site** | |
| S8 | The filter in S7 reads the forwarded address only when the request comes from the proxy | Ask the host | |
| S9 | WordPress login: neutral error messages, limited attempts, a minimum password length | WordPress itself has none of these | |

## The journeys

| # | Do this | Expect | Result |
|---|---|---|---|
| 1 | Book as a guest on a phone | "Request received" with a reference. An email in a real inbox (not spam) that says "Hi there" | |
| 2 | As staff, ask for the deposit, then record it | One email each time. The booking page shows the deposit steps, then "Confirmed" | |
| 3 | Open the calendar file from the email on iPhone, Android and Outlook or Google | The right date and time in studio time | |
| 4 | Reschedule from the emailed link | New time in the page, in the email and in the calendar entry (moved, not doubled). The old time is free again | |
| 5 | Cancel from the emailed link | "Cancelled"; the calendar entry goes; the time is free again | |
| 6 | Two phones ask for the same time at once | One gets it; the other is offered the nearest free times and keeps the typed details | |
| 7 | Leave a request unanswered until its hold ends (shorten the hold on staging) | The time is free at once; the email comes within about six minutes | |
| 8 | Turn on flight mode just after "Send request", then go online and press "Try again" | One booking only | |
| 9 | Tick "Create an account", set the password from the email, open My bookings | The booking is listed. A client who opens `/wp-admin/` is sent back to My bookings | |
| 10 | Send four requests from one email address | The fourth is refused, with the studio's contact details; typed details stay | |
| 11 | Send an enquiry with and without a preferred date | "Message sent."; the studio's email arrives; replying goes to the visitor | |

## The host

| # | Do this | Expect | Result |
|---|---|---|---|
| 12 | With the real cache, CDN and security plugins on, open `/book/`, `/account/` and `/manage-booking/` twice | `/account/` and `/manage-booking/` are never served from a cache. `/book/` is not for a signed-in client | |
| 13 | Sign in as client A, open the three pages, sign out, sign in as client B | Nothing of client A is ever shown | |
| 14 | Use the site for a while, then look at the security plugin's log | `/wp-json/ishot/v1/` is not blocked, cached or challenged | |
| 15 | Search the access log for `token=` | Nothing | |
| 16 | Lighthouse on mobile, median of 5 runs: Home, Portfolio, an article, Book | Performance 90 or more, SEO 95 or more (register, S4-4 and S4-5) | |

## People and devices

17. Fill in `docs/accessibility-signoff.md`, round 2: real devices, screen readers, reduced motion. Include the booking bar with the on-screen keyboard open.

**Tested by** ____________ **date** ____________ **result** ____________
