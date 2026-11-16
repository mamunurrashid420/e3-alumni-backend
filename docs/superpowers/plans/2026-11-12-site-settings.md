# Site Settings Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let super admins edit the leadership messages, homepage program cards, notice ticker speed, batch year range, payment details, sponsor line and social links from the admin, and make the public site read them from the API.

**Architecture:** The backend stores settings as key/value rows behind one `SiteSettings` service (defaults, validation, cache, change log) and exposes one public `GET /api/site-settings`. Programs are a normal table with CRUD + reorder, also returned in `GET /api/homepage`. The admin gets a Site Settings page (one Save per section, TipTap for the two messages) and a Programs page; the frontend loads settings once into a Zustand store.

**Tech Stack:** Laravel 12, PHP 8.3, PostgreSQL, Pest 4, `symfony/html-sanitizer`; admin React 19 + Tailwind v3 + React Router + TipTap v3; frontend React 19 + Tailwind v4 + TanStack Router + Zustand + `dompurify` + `html-react-parser`.

**Spec:** `alumni-backend/docs/superpowers/specs/2026-11-12-site-settings-design.md`

## Global Constraints

- Three separate git repos: `alumni-backend`, `alumni-admin`, `alumni-frontend` (paths below are relative to `D:\Documents\GitHub\alumni`). Commit inside the repo you changed, on its current branch.
- Commit messages: short, lowercase, no `Co-Authored-By` or "Generated with Claude Code" lines.
- Files use CRLF in the working tree; keep each file's existing line endings. New files: match a sibling.
- Backend: every change gets Pest tests; run `php artisan test --compact <file>`; run `vendor/bin/pint --dirty` before committing. Follow sibling files (curly braces, explicit return types, PHPDoc). Do not add new top-level folders under `app/`; services go in `app/Services/`.
- Every new signed-in admin route goes in the `super_admin` route group AND keeps the inline `if (! $request->user() || ! $request->user()->isSuperAdmin()) { abort(403, 'Unauthorized action.'); }` check. `tests/Feature/AdminRouteMiddlewareTest.php` must keep passing.
- Never run composer with security blocking bypassed.
- The local DB `alumni_prod` holds real member data: never copy it into fixtures, commits, or screenshots that leave the machine. Do not start a queue worker.
- React apps have no test suite: run `npm run build` (type-check + build) and `npm run lint` on changed files; behaviour is verified in Task 12 with Playwright (global; scripts live in `C:\Users\Tushar\playwright-scripts\`, never add Playwright to a project).
- API conventions: paths in `src/api/endpoints.ts`, one typed method per endpoint in `src/api/client.ts`, response types in `src/types/api.ts`. Multipart updates are sent as `POST` with `_method=PUT`.
- Image uploads: `jpg,jpeg,png,webp`, max 5 MB (`max:5120`), stored on the `public` disk.

## Review Focus

1. **Settings request fails or is slow on a payment form** → no bKash/bank numbers appear from anywhere but the API; the box says "Payment details could not be loaded. Please refresh the page before sending money." (Task 12, Playwright with `/api/site-settings` aborted.)
2. **Admin pastes from Word/Google Docs** (`<span style>`, `class`, `<font>`, `<script>`, `onclick`, `javascript:` links, `<img>`) → stored HTML keeps only the allowlist; text survives. (Task 2 test `it strips disallowed html from messages`.)
3. **Only one year bound is sent and it crosses the stored other bound** (e.g. stored latest 2040, send earliest 2050) → 422 on `batch_years.earliest`, nothing saved. (Task 2 test `it rejects an earliest year after the stored latest year`.)
4. **Two admins reorder programs at once / stale list** → a reorder whose `ids` is not exactly the full set of program ids returns 422 and leaves order unchanged. (Task 4 test `it rejects a reorder that does not list every program exactly once`.)
5. **Admin clears both the bKash number and the bank account** → payment forms show "Online payment details are not available right now. Please contact the association." and the submit button is disabled, instead of letting someone submit with no usable method. (Task 9 + Task 12.)

---

### Task 1: Settings storage, defaults and public read (backend)

**Files:**
- Create: `alumni-backend/database/migrations/2026_11_13_000001_create_site_settings_tables.php`
- Create: `alumni-backend/app/Models/SiteSetting.php`, `alumni-backend/app/Models/SiteSettingChange.php`
- Create: `alumni-backend/app/Services/SiteSettings.php`
- Create: `alumni-backend/app/Http/Controllers/Api/SiteSettingController.php` (method `show` only in this task)
- Modify: `alumni-backend/routes/api.php` (public route)
- Test: `alumni-backend/tests/Feature/SiteSettingsTest.php`

**Interfaces:**
- Produces:
  - Tables: `site_settings(id, key string unique, value json nullable, timestamps)`; `site_setting_changes(id, key string indexed, old_value json nullable, new_value json nullable, user_id foreignId nullable → users nullOnDelete, created_at)`.
  - `App\Services\SiteSettings`:
    - `public static function definitions(): array` → `array<string, array{default: mixed, kind: 'text'|'html'|'image'|'integer'|'url', rules: list<mixed>}>`, keys exactly as in the table below.
    - `public function all(): array` → flat `key => value` (stored values over defaults), cached with `Cache::rememberForever('site_settings', ...)`.
    - `public function get(string $key): mixed`
    - `public function toPublicArray(): array` → nested groups (split keys on `.`); every `kind=image` key `x.photo` is output as `x.photo_url` (`Storage::disk('public')->url($path)` or `null`).
    - `public function forgetCache(): void`
  - `GET /api/site-settings` (public, no auth) → `{ "data": <toPublicArray()> }`.

Keys, kinds and defaults (rules column is what Task 2 validates against):

| Key | Kind | Default | Rules |
|---|---|---|---|
| `leadership.president.name` | text | `Major (Rtd.) Md. Rustom Ali` | nullable, string, max:120 |
| `leadership.president.title` | text | `President` | nullable, string, max:120 |
| `leadership.president.closing` | text | `With best wishes,` | nullable, string, max:120 |
| `leadership.president.message_html` | html | the five paragraphs of `alumni-frontend/src/components/MessageFromPresident.tsx` (lines 12–26), copied verbatim, each wrapped in `<p>…</p>` | nullable, string, max:20000 |
| `leadership.president.photo` | image | `null` | nullable, file, mimes:jpg,jpeg,png,webp, max:5120 |
| `leadership.secretary_general.name` | text | `null` | as president |
| `leadership.secretary_general.title` | text | `Secretary General` | as president |
| `leadership.secretary_general.closing` | text | `With best wishes,` | as president |
| `leadership.secretary_general.message_html` | html | `null` | as president |
| `leadership.secretary_general.photo` | image | `null` | as president |
| `notice_ticker.speed` | integer | `80` | integer, min:20, max:200 |
| `batch_years.earliest` | integer | `1969` | integer, min:1900, max:2100 |
| `batch_years.latest` | integer | `2040` | integer, min:1900, max:2100 |
| `payment.bkash_number` | text | `01686787972` | nullable, string, max:20 |
| `payment.bank_name` | text | `Sonali Bank PLC` | nullable, string, max:120 |
| `payment.bank_branch` | text | `Barisal Corporate Branch, Barisal` | nullable, string, max:120 |
| `payment.bank_account_name` | text | `Jahapur Secondary School Alumni Association` | nullable, string, max:120 |
| `payment.bank_account_number` | text | `0304602002059` | nullable, string, max:120 |
| `footer.sponsor_line` | text | `null` | nullable, string, max:200 |
| `social.facebook_url` / `social.linkedin_url` / `social.youtube_url` / `social.twitter_url` | url | `null` | nullable, url:http,https, max:255 |

- [ ] **Step 1: Write the failing tests** in `tests/Feature/SiteSettingsTest.php` (`uses(RefreshDatabase::class)`):
  - `it returns defaults when nothing is stored`: `getJson('/api/site-settings')` → 200; `data.notice_ticker.speed` = 80, `data.batch_years.earliest` = 1969, `data.batch_years.latest` = 2040, `data.payment.bkash_number` = `'01686787972'`, `data.payment.bank_account_number` = `'0304602002059'`, `data.leadership.president.name` = `'Major (Rtd.) Md. Rustom Ali'`, `data.leadership.president.message_html` starts with `'<p>It is my great honor'`, `data.leadership.secretary_general.message_html` = null, `data.leadership.president.photo_url` = null, `data.social.facebook_url` = null.
  - `it returns stored values over defaults`: `SiteSetting::create(['key' => 'payment.bkash_number', 'value' => '01700000000'])` then `app(SiteSettings::class)->forgetCache()`; response `data.payment.bkash_number` = `'01700000000'`, `data.payment.bank_name` still `'Sonali Bank PLC'`.
  - `it is public`: request with no auth → 200.
  - `it outputs photo urls instead of paths`: store `leadership.president.photo` = `'site-settings/p.jpg'`; `data.leadership.president.photo_url` ends with `/storage/site-settings/p.jpg` and `data.leadership.president` has no `photo` key.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/SiteSettingsTest.php` — expect FAIL (route/table missing).
- [ ] **Step 3: Implement** the migration, both models (`SiteSetting`: fillable `key, value`, cast `value` → `array`-compatible JSON that also holds scalars: use `'value' => 'json'`; `SiteSettingChange`: `UPDATED_AT = null`, casts `old_value`/`new_value` → `json`, `belongsTo(User::class)`), the service, `SiteSettingController::show(): JsonResponse`, and `Route::get('/site-settings', [SiteSettingController::class, 'show']);` in the public section of `routes/api.php`.
- [ ] **Step 4: Run** the test file — expect PASS. Then `php artisan migrate` on the local DB.
- [ ] **Step 5: Commit** (`alumni-backend`): `site settings storage and public read`

### Task 2: Settings update, HTML sanitizing, photos and change log (backend)

**Files:**
- Modify: `alumni-backend/composer.json`, `composer.lock` (`composer require symfony/html-sanitizer`)
- Create: `alumni-backend/app/Services/MessageHtmlSanitizer.php`
- Create: `alumni-backend/app/Http/Requests/Api/UpdateSiteSettingsRequest.php`
- Modify: `alumni-backend/app/Services/SiteSettings.php` (add `update`)
- Modify: `alumni-backend/app/Http/Controllers/Api/SiteSettingController.php` (add `update`, `changes`)
- Modify: `alumni-backend/routes/api.php` (inside the `super_admin` group)
- Test: `alumni-backend/tests/Feature/SiteSettingsTest.php`

**Interfaces:**
- Consumes: Task 1 service and tables.
- Produces:
  - `MessageHtmlSanitizer::clean(?string $html): ?string` — Symfony `HtmlSanitizerConfig`: allow elements `p, br, strong, b, em, i, u, h2, h3, ul, ol, li, blockquote`; `a` with `href` only; `allowLinkSchemes(['http', 'https', 'mailto'])`; force `rel="noopener noreferrer"` and `target="_blank"` on `a`; `withMaxInputLength(20000)`. Returns `null` when the cleaned result has no visible text (e.g. `<p></p>`).
  - `SiteSettings::update(array $values, User $by): list<string>` — `$values` is flat `key => value`; cast `integer` kinds to `int`; write only keys whose value differs from `all()`; one `site_setting_changes` row per changed key (`old_value`, `new_value`, `user_id`); `forgetCache()`; return the changed keys.
  - `Route::match(['put', 'post'], '/site-settings', [SiteSettingController::class, 'update'])` → `{ "data": <toPublicArray()>, "changed": [keys] }`.
  - `Route::get('/site-settings/changes', [SiteSettingController::class, 'changes'])` with query `prefix` (e.g. `payment.`) → paginated 20/page, newest first: `data[]` = `{ id, key, old_value, new_value, changed_by: { id, name } | null, created_at }` plus Laravel `meta`/`links`.
  - Request field names are nested inputs matching the keys, e.g. `payment[bkash_number]`, `leadership[president][message_html]`; photo files at `leadership[president][photo]`; removal flags `leadership[president][remove_photo]=1`.

- [ ] **Step 1: Write the failing tests** (append to `SiteSettingsTest.php`; `Storage::fake('public')` in `beforeEach`):
  - `it lets a super admin update one section`: PUT `payment` = `['bkash_number' => '01711111111']` → 200, `data.payment.bkash_number` = `'01711111111'`, `changed` = `['payment.bkash_number']`; a following public GET shows the new value (cache cleared).
  - `it rejects members and guests`: member → 403, guest → 401 for both `PUT /api/site-settings` and `GET /api/site-settings/changes`.
  - `it validates fields`: `social.facebook_url` = `'not a url'` → 422 on `social.facebook_url`; `social.facebook_url` = `'javascript:alert(1)'` → 422; `notice_ticker.speed` = 500 → 422; `footer.sponsor_line` of 201 chars → 422; a `.pdf` for `leadership.president.photo` → 422.
  - `it rejects an earliest year after the stored latest year`: send only `batch_years.earliest` = 2050 → 422 on `batch_years.earliest`; stored values unchanged. Also `earliest` 2000 + `latest` 1990 in one request → 422.
  - `it strips disallowed html from messages`: send `<p style="color:red" class="x">Hello <span>there</span><script>alert(1)</script> <a href="javascript:alert(1)" onclick="x()">bad</a> <a href="https://example.com">ok</a><img src=x></p>` → stored `message_html` contains `Hello there`, contains `<a href="https://example.com" rel="noopener noreferrer" target="_blank">ok</a>`, and contains none of `script`, `style=`, `class=`, `onclick`, `javascript:`, `<img`, `<span`.
  - `it stores an empty message as null`: send `<p></p>` → `data.leadership.secretary_general.message_html` = null.
  - `it replaces and removes photos`: upload a jpg → `photo_url` set and the file exists; upload a second → first file deleted, second exists; send `remove_photo=1` → `photo_url` null and the file deleted; `remove_photo=1` when there is no photo → 200.
  - `it logs only changed keys with old and new values`: two keys sent, one equal to the current value → exactly one `site_setting_changes` row with `old_value`, `new_value` and the admin's `user_id`.
  - `it lists changes for a prefix newest first`: after two payment edits and one social edit, `GET /api/site-settings/changes?prefix=payment.` → 2 rows, newest first, `changed_by.name` set.
- [ ] **Step 2: Run** the file — expect the new tests to FAIL.
- [ ] **Step 3: Implement.** `UpdateSiteSettingsRequest::rules()` is built from `SiteSettings::definitions()` (each key → `['sometimes', ...rules]`; image keys add `remove_photo` → `['sometimes', 'boolean']`); its `after()` hook compares the merged earliest/latest (request value or stored) and adds an error on the field that was sent. Controller `update`: inline super-admin check; collect validated values flattened with `Arr::dot`; for each html key run `MessageHtmlSanitizer::clean`; for each image key store the upload as `site-settings/<key-with-underscores>_<Str::random(20)>.<ext>` and delete the replaced file, or delete and set `null` on `remove_photo`; call `SiteSettings::update`. Delete old files only after `update` succeeds.
- [ ] **Step 4: Run** `php artisan test --compact tests/Feature/SiteSettingsTest.php tests/Feature/AdminRouteMiddlewareTest.php` — expect PASS.
- [ ] **Step 5: Commit** (`alumni-backend`): `site settings update with html sanitizing, photos and change log`

### Task 3: Batch year range on the public membership form (backend)

**Files:**
- Modify: `alumni-backend/app/Http/Requests/Api/StoreMembershipApplicationRequest.php:54-55`
- Modify: `alumni-backend/app/Http/Requests/Api/UpdateMembershipApplicationRequest.php:33-34`
- Modify: `alumni-backend/app/Http/Requests/Api/UpdateMemberProfileRequest.php:34-35`
- Test: `alumni-backend/tests/Feature/MembershipApplicationTest.php`, `alumni-backend/tests/Feature/UserProfileTest.php`

**Interfaces:**
- Consumes: `SiteSettings::get('batch_years.earliest')`, `get('batch_years.latest')`.

- [ ] **Step 1: Write the failing tests:**
  - `it accepts batch years up to the configured latest year`: `validApplicationPayload(['ssc_year' => 2040])` → success (today fails, max is the current year).
  - `it rejects batch years outside the configured range`: `ssc_year` 1968 → 422; `jsc_year` 2041 → 422; after `SiteSettings::update(['batch_years.latest' => 2030], $admin)`, `ssc_year` 2031 → 422.
  - `it lets an admin keep a wide year range when editing`: admin PUT `/api/members/{user}/profile` with `ssc_year` 1955 → success; PUT `/api/membership-applications/{id}` with `ssc_year` 2050 → success; 1899 → 422 on both.
- [ ] **Step 2: Run** both files — expect FAIL.
- [ ] **Step 3: Implement.** Store request: `['nullable', 'integer', 'min:'.$earliest, 'max:'.$latest]` read from `SiteSettings`. Both admin requests: `['nullable', 'integer', 'min:1900', 'max:2100']`.
- [ ] **Step 4: Run** the full suite `php artisan test --compact` — expect all PASS.
- [ ] **Step 5: Commit** (`alumni-backend`): `batch year range from site settings on the membership form`

### Task 4: Programs API (backend)

**Files:**
- Create: `alumni-backend/database/migrations/2026_11_13_000002_create_programs_table.php`
- Create: `alumni-backend/app/Enums/ProgramIcon.php`, `app/Models/Program.php`, `database/factories/ProgramFactory.php`
- Create: `app/Http/Requests/Api/StoreProgramRequest.php`, `UpdateProgramRequest.php`, `ReorderProgramsRequest.php`
- Create: `app/Http/Resources/Api/ProgramResource.php`, `app/Http/Controllers/Api/ProgramController.php`
- Modify: `routes/api.php`, `app/Http/Controllers/Api/HomepageController.php`
- Test: `tests/Feature/ProgramTest.php`, `tests/Feature/HomepageApiTest.php`

**Interfaces:**
- Produces:
  - `programs(id, title string(60), description string(200), icon string(30), photo string nullable, is_visible boolean default true, sort_order unsignedInteger default 0, timestamps)`.
  - `ProgramIcon` string enum (TitleCase cases): `GraduationCap='graduation-cap'`, `APlus='a-plus'`, `Heart='heart'`, `BookOpen='book-open'`, `Phone='phone'`, `Trophy='trophy'`, `Users='users'`, `Laptop='laptop'`.
  - `ProgramResource`: `{ id, title, description, icon, photo_url, is_visible, sort_order }`.
  - Routes: public `GET /api/programs` with `OptionalSanctumAuth` (visible only, ordered by `sort_order, id`; a super admin also gets hidden ones) → `{ data: Program[] }`. In the `super_admin` group, registered in this order: `POST /programs/reorder` (`{ ids: int[] }`), `POST /programs`, `Route::match(['put','post'], '/programs/{program}')`, `DELETE /programs/{program}`.
  - `GET /api/homepage` gains `programs: { data: Program[] }` (visible only).
  - The migration inserts five rows (sort_order 1–5, visible, photo null):

| Title | Icon | Description |
|---|---|---|
| Academic Coaching | graduation-cap | Free coaching sessions that help current students prepare for their board exams. |
| Model Tests | a-plus | Regular model tests so students can check their progress before the SSC exam. |
| Special Care | heart | Extra guidance and support for students who need more help with their studies. |
| Training & Courses | book-open | Workshops and short courses on practical skills, run by alumni volunteers. |
| Relevant Contacts | phone | Useful contacts for students and alumni, from teachers to alumni mentors. |

- [ ] **Step 1: Write the failing tests** (`ProgramTest.php`, `Storage::fake('public')`):
  - `it seeds the five starting programs`: after migrations, `Program::orderBy('sort_order')->pluck('title')` equals the five titles above.
  - `it lists only visible programs publicly`: one hidden → guest GET returns the visible ones in `sort_order`; super admin GET includes the hidden one.
  - `it creates a program with a photo`: POST `title, description, icon=trophy, photo` → 201; `sort_order` = current max + 1; `photo_url` set.
  - `it validates programs`: missing title → 422; 61-char title → 422; 201-char description → 422; `icon=rocket` → 422.
  - `it updates and replaces the photo`: POST with `_method=PUT` and a new photo → old file deleted.
  - `it deletes a program and its photo`.
  - `it reorders programs`: `ids` reversed → `sort_order` follows array positions (1-based).
  - `it rejects a reorder that does not list every program exactly once`: missing an id → 422; duplicated id → 422; unknown id → 422; order unchanged in each case.
  - `it forbids members from writing programs`: member POST/PUT/DELETE/reorder → 403.
  - In `HomepageApiTest.php`: `it includes visible programs on the homepage`.
- [ ] **Step 2: Run** — expect FAIL.
- [ ] **Step 3: Implement**, following `GalleryPhotoController` for upload/replace/delete (`programs/program_<Str::random(20)>.<ext>`). Reorder: validate `ids` → `required, array`, `ids.*` → `integer, distinct, exists:programs,id`, plus `after()` check `count(ids) === Program::count()`; update in a DB transaction.
- [ ] **Step 4: Run** `php artisan test --compact` — all PASS.
- [ ] **Step 5: Commit** (`alumni-backend`): `programs api with reorder, shown on the homepage`

### Task 5: Admin Site Settings page: ticker, years, payment, footer & social

**Files:**
- Modify: `alumni-admin/src/types/api.ts`, `src/api/endpoints.ts`, `src/api/client.ts`
- Create: `alumni-admin/src/hooks/useSiteSettings.ts`
- Create: `alumni-admin/src/pages/SiteSettingsPage.tsx`
- Create: `alumni-admin/src/components/settings/NoticeTickerSection.tsx`, `BatchYearsSection.tsx`, `PaymentSection.tsx`, `FooterSocialSection.tsx`, `SettingsChangeLog.tsx`
- Modify: `alumni-admin/src/App.tsx` (route `settings`), `src/components/Sidebar.tsx` ("Site Settings", lucide `Settings` icon)

**Interfaces:**
- Consumes: Task 1/2 endpoints and response shapes.
- Produces:
  - `SiteSettings` type mirroring `toPublicArray()` (`leadership.{president,secretary_general}.{name,title,closing,message_html,photo_url}`, `notice_ticker.speed`, `batch_years.{earliest,latest}`, `payment.{bkash_number,bank_name,bank_branch,bank_account_name,bank_account_number}`, `footer.sponsor_line`, `social.{facebook_url,linkedin_url,youtube_url,twitter_url}`), all strings `string | null`.
  - `SiteSettingChange` type `{ id, key, old_value, new_value, changed_by: { id: number; name: string } | null, created_at }`.
  - `apiClient.getSiteSettings(): Promise<{ data: SiteSettings }>`; `apiClient.updateSiteSettings(form: FormData): Promise<{ data: SiteSettings; changed: string[] }>` (POST, appends `_method=PUT`); `apiClient.getSiteSettingChanges(prefix: string, page?: number): Promise<PaginatedResponse<SiteSettingChange>>`.
  - `useSiteSettings(): { settings: SiteSettings | null; loading: boolean; error: string | null; save(form: FormData): Promise<void>; reload(): Promise<void> }`.
  - Each section component takes `{ settings: SiteSettings; onSave(form: FormData): Promise<void> }` and owns its own form state and Save button. On 422, show each `errors[key]` under its field (keys arrive dotted, e.g. `payment.bkash_number`).

- [ ] **Step 1:** Add types, endpoints, client methods and the hook.
- [ ] **Step 2:** Build the four sections:
  - Notice ticker: native `<input type="range" min=20 max=200 step=5>` labelled Slow…Fast, plus a preview strip animating sample text at the chosen px/s (same CSS keyframes and duration formula as Task 8).
  - Batch years: two number inputs; client-side check earliest ≤ latest before saving.
  - Payment: five text inputs, then `SettingsChangeLog prefix="payment."` showing "Last changed by <name> on <date>" and the 10 most recent rows (key label, old → new).
  - Footer & social: sponsor line input with a 200-character counter; four URL inputs.
  - Clearing a field sends an empty string (backend stores `null`).
- [ ] **Step 3:** Wire the page (sections stacked as cards) into `App.tsx` and the sidebar.
- [ ] **Step 4: Run** `npm run build` and `npx eslint` on the new/changed files — no new errors (the build already has 21 pre-existing TypeScript errors; the count must not rise).
- [ ] **Step 5: Commit** (`alumni-admin`): `site settings page: ticker, batch years, payment, footer and social`

### Task 6: Admin leadership messages with the rich text editor

**Files:**
- Modify: `alumni-admin/package.json`, lockfile (`npm i @tiptap/react @tiptap/pm @tiptap/starter-kit`; v3's StarterKit already includes Link and Underline — check with `npm view @tiptap/starter-kit version` and add `@tiptap/extension-link`/`@tiptap/extension-underline` only if the installed major is 2)
- Create: `alumni-admin/src/components/RichTextEditor.tsx`
- Create: `alumni-admin/src/components/settings/LeadershipSection.tsx`
- Modify: `alumni-admin/src/pages/SiteSettingsPage.tsx` (Leadership section first)

**Interfaces:**
- Consumes: Task 5 hook/section contract.
- Produces: `RichTextEditor({ value: string; onChange(html: string): void; placeholder?: string })`. StarterKit configured with `heading: { levels: [2, 3] }`, `code: false`, `codeBlock: false`, `horizontalRule: false`, `strike: false`, link `{ openOnClick: false, protocols: ['http', 'https', 'mailto'] }`. Toolbar: bold, italic, underline, H2, H3, bulleted list, numbered list, blockquote, link (prompt for URL; empty removes), undo, redo. No alignment.
- `LeadershipSection` renders two blocks (President, Secretary General): name, title, closing, photo (preview, replace, "Remove photo" → `remove_photo=1`), editor. One Save button per block, sending only that block's fields.

- [ ] **Step 1:** Install packages; build `RichTextEditor` styled with Tailwind v3 (border, toolbar buttons with active state, `prose`-like spacing via plain classes; do not add `@tailwindcss/typography`).
- [ ] **Step 2:** Build `LeadershipSection` and add it to the page.
- [ ] **Step 3: Run** `npm run build` (error count not above 21) and eslint on new files.
- [ ] **Step 4: Commit** (`alumni-admin`): `leadership messages with rich text editor`

### Task 7: Admin Programs page

**Files:**
- Modify: `alumni-admin/src/types/api.ts`, `src/api/endpoints.ts`, `src/api/client.ts`
- Create: `alumni-admin/src/hooks/usePrograms.ts`, `alumni-admin/src/pages/ProgramsListPage.tsx`, `alumni-admin/src/lib/programIcons.tsx`
- Modify: `alumni-admin/src/App.tsx` (route `programs`), `src/components/Sidebar.tsx` ("Programs", lucide `LayoutGrid`)

**Interfaces:**
- Consumes: Task 4 routes and `ProgramResource`.
- Produces: `Program` type; `apiClient.getPrograms()`, `createProgram(form)`, `updateProgram(id, form)` (POST + `_method=PUT`), `deleteProgram(id)`, `reorderPrograms(ids: number[])`; `PROGRAM_ICONS: Record<ProgramIconKey, { label: string; Icon: ComponentType }>` mapping the eight enum values to lucide icons (`a-plus` renders the text "A+").

- [ ] **Step 1:** Types, endpoints, client methods, hook (follow `useGalleryPhotos.ts`).
- [ ] **Step 2:** Page modelled on `GalleryListPage.tsx`: table of thumbnail, icon, title, description (truncated), visible checkbox (saves immediately), up/down buttons (disabled at the ends; each click sends the full reordered id list), edit, delete (confirm). Add/edit dialog: title (60 counter), description textarea (200 counter), icon select with icon previews, photo upload with preview, visible checkbox. After a 422 on reorder, toast the message and reload the list.
- [ ] **Step 3: Run** `npm run build` (≤ 21 errors) and eslint on new files.
- [ ] **Step 4: Commit** (`alumni-admin`): `programs admin page with reorder`

### Task 8: Frontend settings store, footer, hero, ticker speed, year range

**Files:**
- Modify: `alumni-frontend/src/types/api.ts`, `src/api/endpoints.ts`, `src/api/client.ts`
- Create: `alumni-frontend/src/stores/siteSettingsStore.ts`
- Modify: `src/components/Footer.tsx`, `src/components/ui/homepage/HeroSection.tsx`, `src/components/ui/homepage/NoticeBar.tsx`, `src/components/Registration.tsx` (lines 23, 963, 1004)

**Interfaces:**
- Produces:
  - `SiteSettings` type (same shape as Task 5) and `apiClient.getSiteSettings()`.
  - `useSiteSettingsStore` (Zustand, not persisted): `{ settings: SiteSettings | null; status: 'idle' | 'loading' | 'loaded' | 'error'; load(): Promise<void> }`; `load` is a no-op unless `status` is `idle` or `error`.
  - `useSiteSettings(): { settings: SiteSettings | null; status }` — calls `load()` in an effect.
  - `SETTINGS_DISPLAY_FALLBACK = { noticeTickerSpeed: 80, batchYears: { earliest: 1969, latest: 2040 } }` — the only frontend fallbacks allowed.
- Behaviour:
  - Footer: sponsor line paragraph only when non-empty; social icons only for non-empty URLs (none while loading or on error). Hero: same for its icons.
  - NoticeBar: duration (s) = `scrollWidth of the wrap / 2 / speed`, recomputed with a `ResizeObserver` and when notices change; applied as inline `animationDuration`.
  - Registration: SSC and JSC year options run from `latest` down to `earliest`; remove `MIN_PASSING_YEAR`.

- [ ] **Step 1:** Types, client, store, hook.
- [ ] **Step 2:** Footer, Hero, NoticeBar, Registration year lists.
- [ ] **Step 3: Run** `npm run build` and `npm run lint` — no new errors.
- [ ] **Step 4: Commit** (`alumni-frontend`): `site settings store; footer, hero, ticker speed and batch years from settings`

### Task 9: Frontend payment details from settings

**Files:**
- Modify: `alumni-frontend/src/components/PaymentMethodInstructions.tsx`, `src/components/Registration.tsx` (~line 1496–1501), `src/components/MakePayment.tsx` (~line 680–690)

**Interfaces:**
- Consumes: `useSiteSettings()` (Task 8).
- Produces: exported `availablePaymentMethods(payment: SiteSettings['payment'] | null): Array<'BKASH' | 'BANK_TRANSFER'>` — `BKASH` when `bkash_number` is non-empty; `BANK_TRANSFER` when `bank_name` and `bank_account_number` are non-empty.
- Behaviour:
  - Remove `BKASH_NUMBER` and `BANK_ACCOUNT` constants entirely.
  - Instructions: loading → "Loading payment details…"; error → "Payment details could not be loaded. Please refresh the page before sending money."; bank box shows only filled rows.
  - Both forms: the method `Select` lists only `availablePaymentMethods(...)`; if the selected method becomes unavailable, clear it. When settings are loaded and the list is empty, show "Online payment details are not available right now. Please contact the association." and disable the submit button. While loading or on error, disable the submit button.

- [ ] **Step 1:** Implement the helper and instructions changes.
- [ ] **Step 2:** Wire both forms.
- [ ] **Step 3: Run** `npm run build` and `npm run lint`.
- [ ] **Step 4: Commit** (`alumni-frontend`): `payment details and methods from site settings`

### Task 10: Frontend leadership messages page

**Files:**
- Modify: `alumni-frontend/package.json`, lockfile (`npm i dompurify html-react-parser`)
- Create: `alumni-frontend/src/components/SafeHtml.tsx`
- Modify: `alumni-frontend/src/components/MessageFromPresident.tsx`, `src/components/Header.tsx:34`

**Interfaces:**
- Produces: `SafeHtml({ html: string; className?: string })` — `DOMPurify.sanitize(html, { ALLOWED_TAGS: ['p','br','strong','b','em','i','u','h2','h3','ul','ol','li','blockquote','a'], ALLOWED_ATTR: ['href','target','rel'] })`, then `html-react-parser`; wrapper styles via Tailwind v4 arbitrary variants (paragraph spacing, `list-disc`/`list-decimal` with padding, link colour + underline, h2/h3 sizes, blockquote border).
- Behaviour: page heading "Messages from the President & Secretary General"; one block per role with non-empty `message_html`, President first: photo (if any), message, closing, name, title, "Jahapur Secondary School Alumni Association"; loading state; on error "Could not load this page, please try again" with a Retry button calling `load()`. Header nav label → "Messages from the President & Secretary General" (URL unchanged).

- [ ] **Step 1:** Install, build `SafeHtml`, rewrite the page, update the nav label.
- [ ] **Step 2: Run** `npm run build` and `npm run lint`.
- [ ] **Step 3: Commit** (`alumni-frontend`): `leadership messages page from site settings`

### Task 11: Frontend programs section from the homepage response

**Files:**
- Modify: `alumni-frontend/src/types/api.ts` (`HomepageResponse.programs`), `src/components/Homepage.tsx`, `src/components/ui/homepage/ProgramsSection.tsx`

**Interfaces:**
- Consumes: `GET /api/homepage` → `programs.data: Program[]` (Task 4).
- Behaviour: `ProgramsSection` takes `{ programs: Program[]; loading: boolean }`; maps `icon` to lucide icons (same eight as Task 7; `a-plus` renders "A+"); photo = `photo_url` or the first image of the existing `alumniImages` array (no random picks); section hidden when the list is empty after loading.

- [ ] **Step 1:** Implement.
- [ ] **Step 2: Run** `npm run build` and `npm run lint`.
- [ ] **Step 3: Commit** (`alumni-frontend`): `homepage programs from the api`

### Task 12: End-to-end check in the browser, docs

**Files:**
- Create: `C:\Users\Tushar\playwright-scripts\alumni-settings-check.mjs`
- Modify: `D:\Documents\GitHub\alumni\CLAUDE.md` (not a git repo)

- [ ] **Step 1:** With API (8000), frontend (5173) and admin (5174) running, write the script (login retry loop like `alumni-export-check.mjs`; credentials from env) to:
  1. In the admin, change the bKash number, ticker speed (to 200), latest year (to 2035), sponsor line, Facebook URL, President name and message (bold + a list), add a Secretary General message, add a program with a photo, move it to the top, hide another.
  2. On the public site, confirm each change: Make Payment shows the new number; the year dropdown's first option is 2035; footer shows the sponsor line and only the Facebook icon; `/about/president` shows both blocks with bold and list rendered; homepage programs start with the new card and omit the hidden one; the ticker's computed `animation-duration` is shorter than at speed 80.
  3. Clear bKash and bank fields → Make Payment shows the "not available" message with submit disabled.
  4. With `page.route('**/api/site-settings', r => r.abort())`, Make Payment shows the "could not be loaded" message and no account number anywhere on the page.
  5. Restore every setting to its previous value and delete the test program (leave the local DB as found).
- [ ] **Step 2:** Run it; fix anything it finds in the owning task's repo with its own commit.
- [ ] **Step 3:** Update `CLAUDE.md`: add `SiteSettings` service (`app/Services/SiteSettings.php`, key list in `definitions()`, change log) and the Programs feature to Backend Architecture; note the frontend `siteSettingsStore` and that payment details must never be hard-coded.
- [ ] **Step 4:** Final `php artisan test --compact` (all pass), `npm run build` in both React apps.
