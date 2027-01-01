# Souvenir book (স্মরণিকা) — design (short)

Date: 2027-01-01 · Apps: backend, admin

## Intent

The client collects eight details per event registration for the printed souvenir (see 2026-11-21-souvenir-details).
Until now the admin only got an Excel file and one page per person. This makes the whole book from data already in
the system, ready for the print shop. Super admin only: members and the public never see it.

## Decisions (user, 2027-01-01)

- A printed book, not a certificate or a keepsake members download.
- No notice about the book on the registration form.
- Only approved registrations are in the book.
- All eight details and the photo are printed; tick boxes leave out mobile, email or address for everyone.
- No ads, articles or poems yet: the print shop can add those pages.

## Approaches

1. **Print page in the admin browser (chosen)**: sharp text, correct Bangla, page breaks by the browser, no package.
2. Word file: editable, but plain, and needs a package.
3. html2pdf like the event card: every page is a picture, so a long book is slow, heavy and less sharp.

## Design

- `GET /api/events/{event}/souvenir-book` (super admin): `App\Services\SouvenirBook`. Returns the event, the leadership
  messages from Site Settings, the executive and organising committees of the term covering the event date (the current
  term when none does), participants in groups, event photos, and how many registrations are still pending.
- Groups: one per batch, oldest first ("SSC 2003", "SSC-2003" and "2003" are one batch), then people without a batch by
  what they registered as, guests last. Names in alphabetical order.
- Name, email and mobile fall back to the member account, and the photo to the profile photo, as in the Excel file.
- Admin: `/events/:id/souvenir-book`, outside the admin layout, opened from the event page. A4 pages: cover, messages,
  committees, participants (six to a page), photos, back cover. Printing waits until every photo has loaded.
