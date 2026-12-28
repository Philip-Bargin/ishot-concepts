# Accessibility sign-off sheet (B1 to B3)

For a person with the devices. These checks must pass before launch. Do them on staging, then repeat them after Phase 3e, when the booking screens and forms exist. The automated checks (B4, B5) are in `docs/phase-3b-3c-verification.md`.

Write **Pass**, or **Fail** with a note of what happened. Turn Night on for at least one full round.

## B1. Real devices

| Check | iPhone, current iOS | iPhone, previous iOS | iPad | Android Chrome |
|---|---|---|---|---|
| Menu opens, scrolls and closes; the page behind stays still | | | | |
| Home: slides change; pause and play work; dots work | | | | |
| Portfolio: categories filter; a photo opens; swiping left and right changes it | | | | |
| In an open photo: dragging from the photo onto its caption, and a short drag, do not close it by mistake | | | | |
| Contact: "Show map" loads the map; it can be moved and zoomed | | | | |
| Contact: phone, email and WhatsApp links open the right app | | | | |
| Book: all four steps work; the bar with Back and Continue does not cover the field while the on-screen keyboard is open | | | | |
| Manage booking and My bookings: reschedule and cancel work; nothing is cut off | | | | |
| Text is readable at the largest text size; nothing is cut off | | | | |

Also open two project pages in desktop **Firefox** and scroll through them: they should load normally (the test tool, not the page, crashed there).

## B2. Screen readers

| Check | VoiceOver, iPhone | VoiceOver, Mac Safari | NVDA, Windows |
|---|---|---|---|
| "Skip to content" is first and moves to the page's content | | | |
| Menu: announced as a dialog; Tab stays inside; closing returns to the Menu button | | | |
| Home slides: the pause button is named; slide changes are not announced | | | |
| Photo viewer: photo name and position are read; arrows work; closing returns to the photo | | | |
| Photo viewer: after a mouse click, Tab and Shift+Tab show where the focus is | | | |
| Contact form: every field has a name; errors are read and lead to their field; "Message sent." is read | | | |
| Book: each step's heading is read; the calendar works with the arrow keys; chosen date and time are read | | | |
| Book: errors are read and lead to their field; "Request received" is read | | | |
| Manage booking and My bookings: status is read; reschedule and cancel can be done and their result is read | | | |
| My bookings: after "Load more" the reading goes on at the first new booking | | | |
| Map: "Show map" is read as a button with the notice about Google; after it, the map's name is read; "Open in Google Maps" is read as a link | | | |
| Headings and page areas make sense when listed | | | |

On a Mac, also try the menu with Safari's setting "Press Tab to highlight each item on a webpage" off and on.

## B3. Reduced motion

Turn on the system setting (iPhone: Accessibility, Motion; Windows: Accessibility, Visual effects).

| Check | iPhone or Mac | Windows | Android |
|---|---|---|---|
| Home slides and the moving category strip start paused | | | |
| Sections appear without sliding in; photos do not zoom | | | |
| The menu and photo viewer open without animation | | | |

**Round 1 (before 3e):** name ____________ date ____________ result ____________

**Round 2 (after 3e):** name ____________ date ____________ result ____________
