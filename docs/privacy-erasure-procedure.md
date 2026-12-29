# Procedure: a request to erase personal data

For administrators of the WordPress site. Written 2026-12-29 (F-1). It describes what the software does and the steps to follow. It is not legal advice: the studio decides, with advice where needed, which records the law obliges it to keep and how quickly it must answer.

## What the tools do and do not do

| Data | Tools → Erase Personal Data |
|---|---|
| Past, cancelled and expired bookings | Anonymised. Date, service, status and deposit amount stay for the studio's accounts |
| Upcoming live bookings (requested, awaiting deposit, confirmed) | **Kept**, and listed in the result |
| Enquiries from the contact form | Deleted |
| Comments | Handled by WordPress itself |
| **The person's WordPress account** (name, email address, login, password, profile) | **Not deleted, ever.** The result says when an account with that address, or an account that made one of the erased bookings, is still there |
| Emails in the studio's mailbox, WhatsApp messages, photographs, paper and exported CSV files, backups | Not touched. Handle them separately |

## Who may do it

Erasing needs an administrator; the studio manager role cannot do it. Deleting an account needs an administrator too.

## 1. Verify the request

1. Under **Tools → Erase Personal Data**, enter the person's email address, leave **Send personal data erasure confirmation email** ticked and send the request.
2. Wait until the request shows **Confirmed**. The person has then clicked the link sent to that address, which shows that they control it.
3. If they cannot use that address any more, check who they are in another way first, for example against details of a booking that only they would know. Do not erase on the word of a caller. Ask for no more personal data than the check needs. Then make the request with the confirmation box **unticked**: it is Confirmed at once. WordPress still sends its completion email to the old address.
4. Do not use **Force erase personal data** (it skips the confirmation) or **Complete request** (it marks a request as completed and erases nothing) as a shortcut.

## 2. Decide what must be kept

Before erasing anything:

- **Upcoming session?** Agree with the person whether to cancel it. While it is live, it is kept.
- **Is there a legal or other justified reason to keep something,** such as accounting rules, an unpaid amount, a dispute or a complaint? Keep only what that reason needs, note the reason and until when, and tell the person. If a booking's client details themselves must be kept, do not run the erasure yet: it cannot leave out one finished booking.
  - **The daily clean-up does not know about such a reason.** It anonymises bookings and deletes enquiries by itself after **Keep client details** months (Bookings → Settings, 24 by default). If the record is needed for longer, keep a separate copy of just that record in a safe place, or raise the setting. The setting applies to every client, so set it back afterwards.
- **Does the person want a copy first?** Use Tools → Export Personal Data before erasing.

## 3. Look for an account

Look **before** erasing. The erasure finds bookings through the account as well, and removes that link.

1. Under **Users**, search for the email address. Search for the name too: the person may have an account with another address.
2. An account with another address needs its own check and its own request for that address. It may belong to somebody else, such as a relative who booked for the person.
3. Note the username and role. Do not delete it yet.

## 4. Erase the personal data

1. Under **Tools → Erase Personal Data**, choose **Erase personal data** beside the confirmed request.
2. Read the whole result:
   - *"Booking #… was kept"*: see step 2.
   - *"The WordPress account … was not deleted"*: go on with step 5.
   - *"Erased bookings had been made from another WordPress account"*: note the user ID now. The erasure has removed the link, so the message comes back only if you run it again within a week. Check whether the account is the same person's before doing anything with it (step 3).
   - *An error*: nothing is finished. Run it again. An admin notice names the bookings that failed.
3. WordPress emails the person that the request is completed. The email also says that an account is not deleted by this, and that a booking still ahead is kept.

**Order matters:** erase first, delete the account afterwards. Bookings made while signed in under another email address are found only through the account.

## 5. Decide about the account

| Situation | What to do |
|---|---|
| Role **Client** only, no kept bookings, nothing to retain, and the person asked for everything to be erased | Delete it |
| A booking was kept | Keep the account until that booking is over or cancelled, erase again (a new request), then delete it |
| The person wants to keep using My bookings | Keep it. Tell them it still holds their name and email address |
| Role other than Client (staff, photographer, administrator), or the account has written posts or uploaded photos | Do not treat it as a client account. An administrator and the owner decide. |
| A justified reason to keep the account | Keep it, note the reason and the review date, tell the person |

To delete: **Users**, hover over the account, **Delete**, check the username, confirm. It cannot be undone.

WordPress may ask *"What should be done with content owned by this user?"*, for ordinary clients too, because it counts the erasure request itself as their content. Choose **Attribute all content to** and an administrator. Never choose to delete all content.

## 6. Confirm completion

1. **Users:** if the account was deleted, searching for the email address finds nobody.
2. **Tools → Export Personal Data:** make a request for the address with the confirmation box **unticked**, and choose **Download personal data** under the address (not **Send export link**, which emails the person). It should contain only what was kept on purpose: no other bookings, no enquiries, and no user profile if the account was deleted. Then tick the request, choose the bulk action **Delete requests**, and delete the file you downloaded. WordPress removes its own copy after about three days.
3. Tell the person what was erased, what was kept, why and until when, and whether the account was deleted. **Do not write "all your data has been deleted" while an account, a booking or anything else is still there.**
4. Keep a short record: date of the request, how it was verified, who did it, what was erased, what was kept and why, and the decision about the account. Leave out details that were just erased. The request listed in WordPress still contains the email address: decide how long the studio keeps it as proof, then use **Remove request**.
