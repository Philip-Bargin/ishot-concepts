# C1 and C2: implementation and test report

2026-12-24, branch `redesign/wp-phase-3b-3c`. Authorised by the owner on 2026-12-24. Nothing is merged or deployed.

**Both are fixed.** C1: a failed privacy erasure is never reported as done. C2: a public request does a small, bounded amount of clean-up, and lapsed holds never block a time.

## 1. C1: privacy erasure

**What was wrong.** Failed writes, a failed COMMIT and failed reads went unnoticed, so WordPress marked the request completed. All 36 combinations of write step and failure tried on the old code reported success.

**What it does now**

| Requirement | How |
|---|---|
| 1. Verify every write and result | `Persistence\Transaction`, taken out of `BookingRepository`, checks every statement and the COMMIT. Erasure reads are checked too, because WordPress returns a failed read as "no rows" |
| 2. Never a false success | `done` only after a second look finds nothing left to erase |
| 3, 4. Deadlocks, rollback | Each booking is one all-or-nothing change: three tries, 5 s lock wait, no reconnecting half-way |
| 5. WordPress's callback | Unchanged shape. A failure returns `WP_Error`, the only answer that keeps the request open: WordPress completes a request on `done: true` even with `items_retained` |
| 6. Removed, retained, failed | Three separate lists in the error's data; retained bookings each get their reason |
| 7. Safe retries | Whatever failed is unchanged; running the request again continues from there |
| 8. Tests | Section 3 |

**Also:** administrators see a notice with the booking numbers, since WordPress's own screen shows only "An error occurred". The daily retention job uses the same checks. The export log no longer keeps what staff searched for, often a client's name or email, and an erasure removes old entries.

If the database connection dies in wp-admin, WordPress ends the request with its own error page. The request stays open and nothing is half-erased (tested by really killing the connection).

## 2. C2: expired holds

**What was wrong.** Every availability read first released up to 200 lapsed holds, each waiting up to 5 s, three times. Measured: **one request took 120.7 s** with 8 locked holds.

**What it does now**

| Requirement | How |
|---|---|
| 1. Limit | At most 5 holds per request, none started after 0.5 s (filters) |
| 2. Responsive | One request cleans up at a time; the others carry on. Clean-up tries once and waits at most 1 s for a lock |
| 3. Eventually processed | The five-minute sweep works through the backlog, 20 s per run, past holds that are stuck |
| 4. Double booking | The unique slot lock still decides. Availability ignores lapsed holds; a booking, move or staff block releases exactly the lapsed holds on the time it wants, or answers "busy, try again" |
| 5. No interference | Clean-up gives way to clients and staff |
| 6. Tests | Section 3 |
| 7. Scheduler | Plugin README, "Hold expiry": `DISABLE_WP_CRON`, and a system cron running `wp cron event run --due-now` every minute |

**After the change:** 20 availability requests at once with 2,000 lapsed holds waiting, two rounds on the development computer: every request took 0.80 to 0.85 s with the old code. With the new code the median is 0.025 to 0.027 s and the slowest, which does the clean-up, 0.10 to 0.12 s. With 8 locked holds, a request now ends within 3 s (tested), against 120.7 s.

## 3. Tests

- **C1:** `ErasureFailureTest`: a deadlock, a lock wait, a write error and a lost connection at every step; failed reads; a failed COMMIT; retries; a booking that changes during the erasure; the time limit; a connection killed by the server. `RealLockWaitTest` uses two real connections.
- **C2:** `HoldSweepLimitTest`: backlogs, budgets, locked rows, buffers, a full batch of stuck holds, repeated and interrupted sweeps, staff and client paths. `HoldSweepConcurrencyTest`: 16 bookings, 4 sweeps and 12 availability reads in separate processes at the same instant gave one booking and 15 clean refusals; a sweep killed half-way left whole bookings, and the next run finished.
- The first tests for each fix, and those for the review findings on staff blocks and moves, releasing holds and the status change during erasure, were seen to fail on the code before the fix. Four of the later C2 tests were checked by breaking the code on purpose.

| Check | Result |
|---|---|
| PHP suites | booking 552, blocks 539, theme 398 tests: all pass, locally and in CI (booking was 471 before) |
| Booking race tests (`ConcurrencyTest`, 50 processes, and the two above) | pass, in the booking suite |
| PHPCS, PHPStan level 6 | clean |
| `build`, `build:blocks:check`, `test:scripts` | pass |
| CI | run 51566054787 on `8000fc5`: all 4 jobs passed |

The visual, axe and browser suites were not repeated: no page, block or style changed.

## 4. Independent reviews

Four reviewers, separate from the author: specification and code quality, for each fix.

| Review | First answer | What it found | After the fixes |
|---|---|---|---|
| C1 specification | Changes required | A booking changed during the erasure could be missed; failures were invisible to staff; searches kept in the export log | Approve with nits |
| C1 code quality | Changes required | A really dropped connection behaves differently from the simulated one; an unchecked read in the retention job | Approve with nits |
| C2 specification | Approve with nits | Staff could not use a time shown as free | Approve with nits |
| C2 code quality | Approve with nits | A misleading "taken, try the same time"; test gaps | Approve |

Findings that were there before and are left open are F-1 to F-7 in `docs/outstanding-acceptance.md` §7. Accepted as they are: a general erasure failure stays in the admin notice for two days; with 50,000 lapsed holds the clean-up query takes 76 ms.

## 5. Commits

| Commit | What |
|---|---|
| `f180c63` | Checked transaction moved to its own class, so erasure can use it |
| `1531992` | C1 fix |
| `ed7f3e5`, `32c7a38`, `bb1b968` | C1 review follow-ups |
| `8bb011b` | C2 fix (also carries a few C1 README and wording corrections) |
| `1455e03`, `8000fc5` | C2 review follow-ups |
