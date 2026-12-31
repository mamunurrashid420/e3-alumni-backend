# Event approval, card links and photo card (client feedback Dec 29 2026, part 3)

Approved in chat 2026-12-29.

## What the user decided

- The admin only **uploads a photo card design**. Registrants open their link, see their photo already on the card, and adjust it or add their own photo. No box drawing by the admin, no name printed.

## Design

- **Status** on every registration: `PENDING` (also all existing rows), `APPROVED`, `REJECTED` with an optional reason. An admin approves or rejects by hand and may change their mind; approving always sends the message, rejecting sends nothing.
- **Message** (`EventApprovalMessage`): SMS and email, sent at once (production has no queue worker). A failure never undoes the approval; the admin can resend. Members living abroad get email only. The SMS is plain ASCII and cut to 160 characters by shortening the event name, so it stays one paid SMS.
- **Links**: `/e/{token}` (event card PDF) and `/p/{token}` (photo card), one 12-character code per registration, no login. They work only while the registration is approved. The photo card line is left out when the event has no design.
- **Photo card**: made in the visitor's browser on a canvas; nothing is uploaded. If the design has a see-through window the photo goes behind it, otherwise it lies on top and can be moved, resized and made round.
- Members see their status and links on the event page.
- Teams: only the leader gets the message and cards.

## Approaches

- Photo place: admin draws a box, or the design's own see-through window is found automatically. **Automatic** (user: admin only uploads).
- Picture made on the server or in the browser. **Browser**: no upload, no extra server load, and people see exactly what they get.

Deploy: backend and migrate first (needs `FRONTEND_URL`), then site and admin.
