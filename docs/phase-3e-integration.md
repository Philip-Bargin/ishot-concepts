# Phase 3e: front-end integration requirements

Phase 3e is the booking flow, My bookings, the manage-booking page and the contact form in the WordPress theme. It starts after Phase 3b/3c, which are on hold until the owner approves the Phase 1 visuals.

The backend for all of it is built and tested; this is the contract the front end must follow. API base: `/wp-json/ishot/v1`. Full details are in `wordpress/wp-content/plugins/ishot-booking/README.md`.

## 1. Booking flow (`/book`)

| Step | Call | Notes |
|---|---|---|
| Services | `GET /services` | Published, bookable, approved services only. |
| Prices | `GET /services` | `price_from` and `deposit_amount` are `null` when the studio has not entered them: say the studio will confirm the price. Never show 0. |
| Calendar | `GET /availability/month?service=&month=YYYY-MM` | `{month, today, first_month, last_month, open}`. Enable only the days in `open`; keep the month buttons between `first_month` and `last_month`. Advisory, like the times. |
| Times | `GET /availability?service=&date=YYYY-MM-DD` | `{date, times, min, step, longest}`. The client chooses the length (since 2026-12-30): in minutes, from `min` in steps of `step` to `longest[start]`, which is 4 hours at most (setting `max_session_minutes`, 240; a service that is itself longer keeps its own length). Send it as `duration_min` with `POST /bookings`; without it the session has the shortest length. 422 `ishot_invalid_length` for one that is not offered. Advisory only; the server re-checks on submit. |
| Reading too fast | 429 `ishot_rate_limited` | The calendar and times share 120 requests per 10 minutes per address, counted from the first one (the allowance is whole again 10 minutes after it, however much was asked in between). Don't fetch months or days nobody asked for; reuse a month already fetched while the person goes back and forth, and refresh it after a clash. |
| Submit | `POST /bookings` | Send an `Idempotency-Key` header (8-64 `[A-Za-z0-9_-]`) so a double click can't book twice. Include the hidden honeypot field `website`, left empty. `consent: true` is required. |
| Account option | `create_account: true` | Offered to guests only. The response's `account` is `check_email` or `not_created`; show the same neutral text for both (for example "If you don't have an account yet, check your email to set a password"). Never say "an account already exists". |
| Clash | 409 `ishot_slot_taken` | Show `data.alternatives` (ISO times) as one-tap choices, as the prototype does. |
| Policy | 422 `ishot_*` | Show `message` next to the date/time field. |
| Too many requests waiting | 422 `ishot_too_many_open`, `ishot_too_many_today` | Another time does not help: keep the chosen time and the details, show `message` and name the studio's contact details. |
| Busy | 503 `ishot_busy` (header `Retry-After: 2`, `data.retry_after` = 2) | Rare: the database was too contended to save. Nothing was stored. Keep the form filled in, show "The calendar is busy right now. Nothing was changed. Please try again in a moment." with a "Try again" button, wait at least `retry_after` seconds before resending, and resend with the **same** `Idempotency-Key` (so a retry can never create a second booking). Do not auto-retry more than once. |
| Not confirmed | 503 `ishot_unconfirmed` (same `Retry-After` and `data.retry_after`) | Rare, normally on a repeated request: an earlier one with this key has saved a booking, or may have, and it could not be read. Show "We could not check your booking just now. It may already be saved. Please try again." Never say that nothing changed. Keep the form filled in and resend with the **same** `Idempotency-Key`, as for busy. |
| Success | 201 | Has `reference` (`#123`, as in the emails), `token` and `hold_expires_at` (ISO 8601; it can be `null`: then the email has it). A repeated request (200 `replayed`) has the `reference` and the **current** `status`, which can be `expired`, but no `token`. The key is looked up before any rule, so a repeated request is found also when its time, day or service could not be booked any more. Build the manage link with the fragment convention (section 3) and **never put the token in a URL path or query**. |

## 2. My bookings (`/account`)

- Signed-in clients only. Call `GET /me/bookings?page=&per_page=&when=upcoming|past|all` with the `X-WP-Nonce` header (from `wp_create_nonce('wp_rest')` printed into the page).
- **Lists:** `upcoming` is what is still going to happen (a session in progress included); `past` is everything else, cancelled and lapsed requests included. Don't sort or filter again in the browser.
- **Each item** has `id` and the same fields as `GET /manage` (section 3).
- **Pagination:** read `X-WP-Total` and `X-WP-TotalPages`; `per_page` is at most 50.
- **401:** show sign-in. **403 has two meanings; tell them apart by `code`:**
  - `rest_forbidden`: the account isn't a client account (staff, for example). Say so.
  - `rest_cookie_invalid_nonce`: the page has been open too long, or came from a cache, and its nonce is out of date. The account is fine: ask the person to reload the page (they may have to sign in again). Never say it isn't a client account. WordPress answers this before the plugin runs, on every `ishot/v1` route that is sent an old `X-WP-Nonce`, public ones included.
- **Explain the guest-booking rule:** guest bookings made under the same email appear once the client has set a password from an email link. That's how ownership of the address is proved, so the page should say so.
- **Open and change a booking:** `GET /me/bookings/{id}` and `PATCH /me/bookings/{id}`, same body, rules and errors as `/manage` (section 3), with the `X-WP-Nonce` header.
  - Where it can move to: `GET /me/bookings/{id}/availability/month?month=` and `GET /me/bookings/{id}/availability?date=`, as `/manage/availability` in section 3.
  - 503 `ishot_busy`: also when the booking could not be read. Nothing was changed; never show it as "not found".
  - 404 `ishot_not_found`: not this client's booking, or it doesn't exist (the answer never says which).
  - 409 has two meanings: `ishot_slot_taken` (show `data.alternatives`) and `ishot_stale` (it was changed elsewhere: load it again, then let the person decide).
  - 503 `ishot_unconfirmed`: the change **was saved** but the booking could not be read back. Load the booking again and show its state (section 3).
  - 429: 30 requests per 10 minutes per signed-in client, whatever address they use.
  - With `ishot_busy` or a 4xx, this request changed nothing. That is the original booking and its time, unless an earlier attempt had already been saved: a cancel that went through and is sent again answers 422 `ishot_not_changeable`, and the booking is cancelled. So after an attempt whose answer was lost or not confirmed, load the booking again before saying what its state is.

## 3. Manage-booking page (`/manage-booking/`)

**Link format:** `https://<site>/manage-booking/#token=<64 hex>`. Build it with `IShot\Booking\Frontend\ManageUrl::for()` in PHP, or the same format in JS.

**The page must:**
1. Read the token from `location.hash` on load, then **immediately** remove it with `history.replaceState(null, '', location.pathname)`. That keeps it out of browser history, bookmarks and screen shares.
2. Keep the token in memory only: no `localStorage`, `sessionStorage` or cookies.
3. Call `GET /manage` and `PATCH /manage` (`{action:"cancel"}` or `{action:"reschedule", start:"YYYY-MM-DDTHH:MM"}`) with the token in the **`X-Ishot-Manage-Token` header**. Never put the token in a path or a query: no route accepts it there.
   The answer has `reference`, `status`, `name`, `service`, `start`, `end`, `location`, `deposit`, `hold_expires_at`, `change_deadline`, `can_cancel` and `can_reschedule`. `deposit` is `{amount, currency, status, instructions}`:
   - `instructions` is text only while the deposit is due, else `null`: show the "Deposit needed" box only when it is there. It is plain text with line breaks; escape it.
   - `amount` is `null` when the studio entered none: say the studio will confirm it, never 0.
   - Say a deposit was received only when `status` is `received`.
4. Load **no third-party scripts, fonts, images or iframes**. The server sends a Content-Security-Policy allowing only same-origin `script/connect/img`, so any third-party tag will be blocked. Extend it only deliberately, through `ishot_booking_manage_csp`.
5. Handle 404 as "this link has expired or is not valid" (the same text for unknown and expired links), 422 (past the cut-off, the booking can't be changed, or `ishot_too_many_changes`: an unanswered request moves 3 times at most), 409 (`ishot_slot_taken`: show alternatives; `ishot_stale`: changed elsewhere, load the booking again), 429 (wait and retry) and 503 `ishot_busy` (cancel or reschedule: "The calendar is busy right now. Nothing was changed." with a "Try again" button, after at least `Retry-After` seconds; nothing was changed, so resending the same request is safe). 503 `ishot_unconfirmed` is different: the cancel or reschedule **was saved**, but the booking could not be read back. Say it may already be saved, then load the booking again (after `Retry-After`) instead of sending the change again.
6. Treat **any** 503, even one whose body is not JSON (some hosts and proxies replace 5xx bodies with an HTML page, or answer 503 themselves), as "this may not have been saved, try again", never as success. What each answer guarantees:
   - 200 or 201: saved.
   - JSON 503 `ishot_busy`: this request changed nothing. It is the only 5xx that guarantees this for a booking or a change to one.
   - JSON 503 `ishot_unconfirmed`: on a cancel or reschedule, the change was saved; on `POST /bookings`, an earlier request with the same key saved a booking, or may have. Never show "nothing was changed".
   - Any other 5xx, or no answer at all: unknown, it may or may not be saved.

   Retrying is still safe: the booking form resends the same `Idempotency-Key` (a booking that did save comes back as 200 `replayed`), and a cancel that did go through answers the retry with 422 `ishot_not_changeable`, so reload the booking and show its current state. This applies to the booking form (section 1) too.

**Already enforced by the server:**
- `Referrer-Policy: no-referrer`, `Cache-Control: no-store, private` and `X-Robots-Tag: noindex` on the page.
- **Calendar file:** `GET /manage/calendar.ics` with the token in the same header answers `text/calendar`, not JSON; download it through a Blob URL. It has the UID of the emails' invitation and is tentative until the booking is confirmed. A booking that holds no time answers 422 `ishot_not_changeable`. It counts against the limit of `/manage`.
- **Where it can move to:** `GET /manage/availability/month?month=YYYY-MM` and `GET /manage/availability?date=YYYY-MM-DD`, with the token in the same header. The answers have the shape of `/availability/month` and `/availability` and share their allowance, but follow the booking's own length and buffers, so they stay right when its service was edited or withdrawn. The time the booking holds now counts as free, except its current start. Do not use the service's own `/availability` to reschedule. 422 `ishot_not_changeable` or `ishot_past_cutoff` when the booking cannot be changed.
- Links with the token in the path or the query (`/manage/<token>`, `?token=`) no longer work; production never issued any.
- Rate limiting, and links expire 30 days after the session.

**Legacy removal:** done 2026-12-27, before launch. The `/bookings/{token}` route and the legacy redirects are gone.

## 4. Contact form (`/contact`)

- `POST /contact` with `name`, `email`, `phone` (optional), `enquiry` (optional), `date` (optional, `YYYY-MM-DD`, today or later in studio time), `message` (required, 10-2000), `consent: true`, and the hidden honeypot `website`.
- **Difference from the prototype (owner decision Q-3, 2026-12-24):** the prototype's message was optional; here it is required, at least 10 characters not counting blank space at either end. Check it in the form as well, with an inline error.
- **Built (Task 8)** as `ishot/contact-form`: `Frontend\ContactForm` prints it, `blocks/contact-form/send.js` reads the answers. "Try again" is the same **Send message** button, and it sends no nonce: the route needs none, and an old one would refuse the message of somebody who is signed in.
- Send an `Idempotency-Key` header, one per message: keep it for "Try again", and make a new one when the person changes any field. The same key with the same content is stored once and answers 202; the same key with changed content stores nothing and answers 409.
- **202:** show the prototype's "Message sent." with "Send another message". **400:** show the field errors (`data.params`). **503** `ishot_not_saved`: "We could not save your message"; any other 503, or no answer: "We couldn't confirm that your message arrived". In both, keep the form filled in, and offer "Try again" with the same key. **409** `ishot_key_reused`: an earlier version of this message was already received and this one was **not** stored; keep the form filled in and send it with a new key (never show it as sent). **429:** "Please wait up to 30 minutes and send it again", with the email (the window is 30 minutes from the first message).
- **Other differences from the prototype (for the owner to agree to):** the consent label links to the privacy page when the site has one; the optional date has an error line, for a day gone by and for half a date. If the person changes a field while the message is on its way, the form stays and says that the earlier version arrived.
- **A site set up before Task 8:** its saved Contact page still holds `ishot/form-shell`, which now prints nothing there. Replace that block with `ishot/contact-form`; `wp ishot-theme setup` fills empty pages only and does not do it.
- Remove the Web3Forms code and `VITE_WEB3FORMS_ACCESS_KEY` from the theme port; WordPress handles delivery and retries.

## 5. Page cache and security plugins (from plan §2.6)

- **Exclude from page cache:** `/book/*`, `/account/*`, `/manage-booking/*` and `/wp-json/ishot/*`.
- **REST API allowlist:** security plugins must allow the `ishot/v1` namespace for guests.

## 6. Acceptance tests (Playwright, as in plan §7)

- **Guest booking:** guest books, staff confirm the deposit in wp-admin, the client reschedules through the emailed link, then cancels.
- **Account:** a guest asks for an account, sets the password from Mailpit, and sees the earlier guest booking in My bookings.
- **Manage page:** the token is gone from `location.href` after load, no request carries it in a URL (check the network log), and a third-party script injected for testing is blocked by CSP.
- **Contact form:** an enquiry reaches Mailpit with `Reply-To` set to the sender.

Outstanding manual acceptance checks (real devices, screen readers, OS-level reduced motion) are listed in `docs/outstanding-acceptance.md` §2.
