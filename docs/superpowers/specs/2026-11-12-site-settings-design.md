# Site Settings: design

Date: 2026-11-12. Spans all three apps: `alumni-backend` (API), `alumni-admin` (where it is edited), `alumni-frontend` (where it shows).

## Why

The client (Jahapur Secondary School Alumni Association) asked in the November 2026 review meetings to change a number of things on the public site without a developer: the leadership messages (the President and Secretary General change every 3 years), the "Our Programs" cards (photos and text change as new model tests and coaching sessions start), the notice ticker speed, the SSC/JSC batch year range on the membership form (up to 2040), the social media links, a website sponsor line, and the bKash and bank details applicants pay to. Today every one of these is hard-coded in the React frontend, so each change needs a code change and a deploy.

Who edits: the three super-admin accounts. Most edits are rare (a leadership handover every 3 years, a new bank account), but program cards and the ticker may be touched more often.

## Goals

1. A **Site Settings** page in the admin where a super admin edits every item below and saves.
2. A **Programs** page in the admin to add, edit, delete, show/hide and reorder the homepage program cards.
3. The public site reads all of these from the API, with no hard-coded copies left except as fallbacks.
4. Leadership messages are written in a formatting (rich text) editor and shown as formatted text.

## Non-goals

- Rich text anywhere else (news, notices, program descriptions stay as they are). Program descriptions are plain text by decision.
- Versioning with one-click restore, scheduled changes, drafts/preview-before-publish. (A read-only change log is in scope; see "Change log".)
- Email/SMS alerts when payment details change (SMTP is not set up yet; possible later).
- The membership certificate. Its President/Secretary General names stay hard-coded for now (decided 2026-11-12). Certificates are generated on every download, so reading live names from settings would put new officers on old members' certificates. The correct version (officers in office when the member was approved) belongs to the deferred committees-by-term work, which will record who held each role in each term; the client's signature images attach there too.
- Bangla/English translations of settings.
- Committees by term, payment purposes, the abroad phone number field. These are separate, deferred items.
- An Excel export for programs or settings.

## Anti-goals (failure even if it "works")

- Any admin input that lets script or arbitrary markup run on the public site (XSS).
- The public site going blank or erroring if the settings request fails or a setting is empty.
- An admin edit that breaks the layout: very long text in cards or the footer, oversized images.
- A payment detail shown wrongly or half-filled on the payment forms, so an applicant sends money to the wrong place.

## The settings

All settings are optional unless stated.

**Defaults and empty values (decided after review).** The backend settings class is the only source of defaults, and the defaults are today's real values (current President name and message, bKash number, Sonali Bank account, 1969 to 2040, and so on), so the site looks the same as now until someone edits. Once an admin saves a field as empty, it is really empty and its block is hidden; an empty value never falls back to an old one. The frontend keeps no copies of these values, with one narrow exception: non-sensitive display settings (ticker speed, year range) use the same numeric defaults while the request is loading or if it fails. Nothing payment-related or personal is ever shown from a frontend fallback.

### 1. Leadership messages (President, Secretary General)

Two identical blocks, one per role. Each has:

| Field | Type | Notes |
|---|---|---|
| Name | text, max 120 | e.g. "Major (Rtd.) Md. Rustom Ali" |
| Title | text, max 120 | defaults "President" / "Secretary General" |
| Photo | image upload (jpg/png/webp, max 5 MB) | can be removed |
| Message | rich text (HTML) | see "Rich text" below |
| Closing line | text, max 120 | defaults "With best wishes," |

Public site: the existing page `/about/president` shows both messages, President first, each with photo, message, closing line, name, title, and "Jahapur Secondary School Alumni Association". A block whose message is empty is not shown. The header nav label changes from "Message from the President" to "Messages from the President & Secretary General" (my call; the URL stays). Backend defaults: the President block holds today's hard-coded name and five paragraphs (as HTML paragraphs); the Secretary General block is empty, so it is hidden until filled. While loading, the page shows a loading state; if the request fails, it shows "Could not load this page, please try again" with a retry button.

### 2. Notice ticker speed

- Stored as a speed in **pixels per second**, integer 20 to 200, default 80. (Today's fixed 40 s per loop makes speed depend on how many notices there are; a speed in px/s keeps it constant. Default 80 is faster than today for a typical 3 to 5 notices, as the client asked.)
- Admin: a slider from "Slow" to "Fast" with a live preview strip of sample ticker text moving at the chosen speed.
- Public: `NoticeBar` measures the width of one copy of the notice list and sets the animation duration to `width / speed` seconds, recalculating on resize. Hover still pauses.

### 3. SSC/JSC batch year range

- Two integers: **earliest year** (default 1969) and **latest year** (default 2040). Valid range 1900 to 2100; earliest must be ≤ latest.
- Public: the SSC and JSC year dropdowns on the membership form (`Registration.tsx`) list years from latest down to earliest. (`Profile.tsx` has no year fields: members cannot change SSC/JSC, because the member ID is built from it. That stays as is.)
- Backend: `StoreMembershipApplicationRequest` (the public form) validates `ssc_year`/`jsc_year` against the two settings instead of today's `1900..date('Y')`.
- Admin edits keep a wide sanity bound, 1900 to 2100 (my call): `UpdateMembershipApplicationRequest` (today `1900..date('Y')`) and `UpdateMemberProfileRequest` (today `1950..2100`, used only by the admin's `MemberDetailPage`, which sends both years on every save). This keeps existing records with unusual years editable and lets admins correct data outside the public range.

### 4. Payment details

- **bKash number** (text, max 20) and **bank account**: bank name, branch, account name, account number (text, each max 120).
- Public: `PaymentMethodInstructions` (used by the membership form and Make Payment) shows these instead of its constants, which are removed. The bank box shows only if at least bank name and account number are filled, and then shows only the filled rows.
- Payment-method options (my call, to avoid "sent money to the wrong place"): on the Registration and Make Payment forms the **bKash** option is offered only when a bKash number is set, and **Bank transfer** only when bank name and account number are set. Other methods (e.g. cash) are unaffected.
- Loading and failure: while settings load, the instruction box shows a small loading line; if the request failed, it shows "Payment details could not be loaded. Please refresh the page before sending money." and never old values.

### 5. Footer and social links

- **Sponsor line**: plain text, max 200, shown in the footer (all pages using `HomepageLayout`). Hidden when empty. No fallback (there is no sponsor line today).
- **Social links**: Facebook, LinkedIn, YouTube, Twitter/X URLs. Must be `http(s)://` URLs, max 255. The footer and the homepage hero show an icon only for links that are filled in, opening in a new tab. Fallback: no icons. (Today they point at bare facebook.com etc., which is wrong; they disappear until real links are entered.)

## Programs (homepage "Our Programs" cards)

A managed list replacing the hard-coded five cards in `ProgramsSection.tsx`.

| Field | Type | Notes |
|---|---|---|
| Title | text, required, max 60 | |
| Description | plain text, required, max 200 | keeps cards the same size |
| Photo | image upload (jpg/png/webp, max 5 MB) | optional |
| Icon | one of a fixed set | graduation cap, "A+" badge, heart, book, phone, plus a few more lucide icons fitting school programs (builder picks ~8) |
| Visible | boolean, default on | hidden cards are kept but not shown |
| Order | integer | set by the reorder controls |

- Admin: a "Programs" page in the sidebar listing cards in order with photo thumbnail, title, visible toggle, edit, delete, and up/down buttons to move a card. Add/edit opens a form dialog like the other admin list pages.
- Public: the existing carousel shows visible cards in order. A card with no photo uses one fixed default image from the existing `alumniImages` set (no more random picks on each render).
- Initial data: a migration (or seeder run by the migration) creates today's five cards with their current titles and icons, visible, with an empty-safe short description: the builder writes one neutral sentence per card since the current text is Lorem Ipsum. The client will replace them.

## Rich text (leadership messages only)

- **Admin editor**: TipTap (`@tiptap/react`, `@tiptap/starter-kit`, `@tiptap/extension-link`, `@tiptap/extension-underline`, plus `@tiptap/pm` as required). Toolbar: bold, italic, underline, heading (H2, H3), bulleted list, numbered list, blockquote, link (http/https/mailto only), undo/redo. Text alignment is **dropped** from what was discussed: it needs inline `style` attributes, which the sanitizer would have to allow; plain left-aligned paragraphs are safer and match the current page.
- **Backend sanitizing on save**: `symfony/html-sanitizer` with an allowlist: `p, br, strong, b, em, i, u, h2, h3, ul, ol, li, blockquote, a[href]`. Links get `rel="noopener noreferrer"` and `target="_blank"` forced; only `http`, `https`, `mailto` schemes. Everything else is stripped, including all `style`, `class` and event attributes. Max stored length 20,000 characters after sanitizing. The sanitized HTML is what is stored and returned.
- **Public rendering**: `dompurify` cleans again with the same allowlist, then `html-react-parser` turns it into React elements, styled with the site's typography (paragraph spacing, list bullets, link colour). Never `dangerouslySetInnerHTML` on unsanitized input.

## Change log

Payment details decide where applicants send money, and three admin accounts can change them, so every settings change is recorded (added after review, agreed 2026-11-12).

- A `site_setting_changes` table: setting key, old value, new value (JSON), the admin user who saved it, timestamp. One row per changed key per save; unchanged keys are not logged. For photo fields, log the old and new file path. For the HTML messages, log the full old and new HTML.
- Rows are never edited or deleted by the app.
- Admin: the **Payment details** section shows "Last changed by <name> on <date>" and a short list of its recent changes with old → new values, so a wrong edit can be spotted and the old number copied back. Other sections may show just the "last changed" line (builder's choice).
- API: `GET /api/site-settings/changes?keys[]=...` (super admin) returns recent changes, newest first, paginated.

## API

- `GET /api/site-settings` (public): all settings in one JSON object, photos as full URLs (`Storage::disk('public')->url`). Cached server-side; the cache is cleared on save.
- `POST /api/site-settings` with `_method=PUT` (super admin, `super_admin` route middleware plus the inline check, per CLAUDE.md): multipart, partial updates allowed (only sent keys change). Photo fields accept a file, or a `remove_<field>` flag to delete. Validates every field as above, sanitizes the HTML, stores uploads under `site-settings/` on the public disk and deletes replaced files.
- `GET /api/programs` (public, `OptionalSanctumAuth`, the same pattern as `GET /api/notices`): visible programs in order; a signed-in super admin also gets hidden ones. The homepage response (`GET /api/homepage`) also includes the visible programs, so the homepage stays one request.
- Admin writes (super admin): `POST /api/programs`, `PUT /api/programs/{program}` (POST + `_method=PUT` for files), `DELETE /api/programs/{program}`, `POST /api/programs/reorder` with `{ ids: [...] }` setting order to the array position.
- New signed-in routes must be added under `super_admin` so `tests/Feature/AdminRouteMiddlewareTest.php` keeps passing.

## Storage

- Settings: a `site_settings` key/value table (`key` unique string, `value` JSON) with one PHP class that declares every key, its default, and its validation rules. Adding a setting later means adding one entry there, no migration. (My call: a single-row table with one column per setting was the alternative; key/value was chosen because the list is expected to grow, e.g. the deferred items.)
- Programs: a `programs` table with the fields above plus timestamps; model, factory, FormRequests and an API Resource following sibling files.

## Frontend wiring

- One `useSiteSettings` hook (or small Zustand store, matching the app's existing patterns) loads `/api/site-settings` once per page load and shares it; every consumer merges it over the fallbacks, so a failed or slow request shows today's content.
- Consumers: `Footer` (sponsor line, social icons), `HeroSection` (social icons), `NoticeBar` (speed), `Registration` (year range, payment-method options), Make Payment (payment-method options), `PaymentMethodInstructions` (bKash/bank), `MessageFromPresident` (messages), `ProgramsSection` (programs from the homepage response). Social icons and the sponsor line simply don't show until settings load.

## Admin wiring

- Sidebar: "Site Settings" and "Programs" entries.
- Site Settings page: sections (or tabs) **Leadership messages**, **Notice ticker**, **Membership form**, **Payment details**, **Footer & social**, each with its own Save button so a mistake in one section does not block saving another. Show validation errors next to fields, toast on success.
- Types, endpoints and client methods added in `src/types/api.ts`, `src/api/endpoints.ts`, `src/api/client.ts` per the existing convention.

## Testing

- Pest feature tests: public read of settings (defaults when nothing stored), admin update, partial update, change log rows written only for changed keys with old/new values and the admin's id, member 403 / guest 401, validation (bad URL, earliest > latest, too-long text, bad image), HTML sanitizing (script, `onclick`, `style`, `javascript:` links stripped; allowed tags kept), photo replace and remove deletes the old file, membership/profile year validation follows the settings, programs CRUD, visibility, reorder, and the homepage including programs.
- `AdminRouteMiddlewareTest` covers the new admin routes automatically.
- The React apps have no test suite: verify in the browser with Playwright (scripts in `C:\Users\Tushar\playwright-scripts\`): edit each section in the admin, then confirm the public page shows it, including the ticker speed and an empty-settings fallback.

## Constraints

- Laravel 12 / PHP 8.3 / PostgreSQL; admin is React 19 + Tailwind v3 + React Router; frontend is React 19 + Tailwind v4 + TanStack Router. No React Query in the admin.
- New dependencies: backend `symfony/html-sanitizer`; admin TipTap packages; frontend `dompurify` and `html-react-parser`. Approved by the user on 2026-11-12. Composer must not be run with security blocking bypassed.
- Files use CRLF in the working tree (git autocrlf); keep each file's line endings. Run `vendor/bin/pint --dirty`.
- The local database `alumni_prod` is a copy of production with real member data: never put its data in fixtures, commits or screenshots shared outside.
- Commit separately per logical step on the current branches. No Claude attribution lines in commits.

## Left to the builder

- Exact component structure, section layout and styling in the admin and frontend.
- Which extra icons go in the program icon set.
- The neutral starter descriptions for the five seeded programs.
- Cache mechanism details and the shape of the settings JSON, as long as the API is one object with nested groups.
