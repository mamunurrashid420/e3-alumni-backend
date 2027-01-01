# Member ID card with QR

Approved by the user 2027-01-01. Part 5 of the 2026-12-29 feedback round ("Member ID card with QR for partner
verification").

**Why:** a partner (shop, hospital) can check a membership by scanning the card with a phone camera, without an app or
a login.

## What it does
- **Card:** bank card size (85.6 x 54 mm), front and back, as a two-page PDF. Front: logo, photo, name, member ID,
  type, batch, blood group. Back: QR, return address, President's signature. No expiry date, because it would be
  wrong after every renewal.
- **Who makes it:** members download their own at `/id-card`; the admin can download anyone's from the member page.
  A photo is required.
- **QR page** `/m/<code>`: valid or not valid (expired, or disabled by the admin), photo, name, member ID, type, batch
  and the date it is valid until. Never phone, address or email.
- **Code:** random, not the member ID. The admin can issue a new one; cards with the old code stop working.

## Approaches
- **A (picked):** members and the admin can both download cards.
- **B:** only the admin makes cards. More control, but every card is work for the admin.

## Builder's calls
- New npm package in both React apps: `qrcode-generator` (MIT, no dependencies). The QR is drawn in the browser.
- The code is created when the card is first opened, so members who never open it have none.
- A General or Associate member with no known expiry date shows as valid without a date, as elsewhere on the site.
