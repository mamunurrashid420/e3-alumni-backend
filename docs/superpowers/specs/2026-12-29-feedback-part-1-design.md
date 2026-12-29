# Client feedback Dec 29 2026, part 1: names, newest first, jobs, bKash QR

Approved in chat 2026-12-29. Parts 2-5 (event registration, event approval and cards, student list import, member ID card with QR) are separate jobs.

## Design

- **Scholarship & Competition**: menus, page headings, apply buttons and the admin pages. Printed admit cards, certificates, the winners list and the policy text keep "Scholarship".
- **Make Payment / Donate / Sponsor**: the buttons in the logged-in member area only. The public header stays as it is.
- **Discover More**: removed from the homepage health section (it did nothing).
- **Newest first**: downloads, gallery, jobs and scholarships sort by `created_at` then `id`, both descending, in the public API, the homepage, admin lists and Excel. "Sort order" leaves those four admin forms and exports. The column and the optional API field stay, so an older admin build keeps working. News (`published_at`) and events (`event_at`) were already newest first.
- **Jobs**: homepage shows 3 plus "More", which opens the new `/jobs` page.
- **bKash QR**: image setting `payment.bkash_qr`, returned as `payment.bkash_qr_url`; uploaded in admin Site Settings and shown beside the bKash number on both payment forms. No upload, no QR. Never a frontend fallback.
- Out of scope: Announcement / Notice / Download names (user: already done).

## Approaches

- Order: hand-set order as an override (old numbers would break the new order) or date only. **Date only.**
- QR: image in the code (a release per change) or a site setting. **Site setting.**

## Plan

1. Backend: tests, then ordering in the four controllers and `HomepageController`, exports, `SiteSettings` key.
2. Site: `JobCard` shared by the homepage and `/jobs`, QR in `PaymentMethodInstructions`, names, Discover More.
3. Admin: remove sort order from four pages and the API client, QR upload in `PaymentSection`, names.
4. Check: Pest, Pint, both builds and lint, browser run (menu width at 1280px, phone width, QR upload and removal).

Deploy: no migration. Backend first, then site and admin.
