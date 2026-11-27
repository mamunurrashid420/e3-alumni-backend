# Program Details Page Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give each homepage program an optional rich-text `details` text, edited in admin, shown on a public `/programs/<id>` page reached by a "Read more" link on the card.

**Architecture:** One nullable `programs.details` column cleaned by the existing `MessageHtmlSanitizer`; a new public `GET /api/programs/{program}`. Admin reuses `RichTextEditor`; the public site reuses `SafeHtml` and the `NoticeDetail` fetch pattern.

**Tech Stack:** Laravel 12 / Pest 4 (backend), React 19 + React Router 7 + TipTap (alumni-admin), React 19 + TanStack Router (alumni-frontend).

**Spec:** `alumni-backend/docs/superpowers/specs/2026-11-27-program-details-design.md`

## Global Constraints

- Card `description` is unchanged: required, plain text, max 200. `title` max 60.
- `details`: nullable, max 20000 characters (`MessageHtmlSanitizer::MAX_LENGTH`), cleaned with `MessageHtmlSanitizer::clean()`; empty editor content is stored as `null`.
- Public site shows "Read more" only when `details` is non-null.
- Hidden program: `GET /api/programs/{id}` is 404 except for a super admin.
- Use explicit hex colours on the public site (`#7166F5`, `#211F38`, `#737092`); the theme redefines `gray-*`.
- Each app is its own git repo on `master`; commit only with the user's go-ahead, no Claude co-author trailer.

## Review Focus

1. A partial update that omits `details` (the admin's Visible checkbox sends only `is_visible`) must leave details untouched → test in Task 1.
2. Clearing the editor of an existing program (sends `<p></p>`) must store `null` so the Read more link disappears → test in Task 1.
3. Long Bangla details (multi-byte) must be stored whole, not truncated → test in Task 1.
4. `/programs/abc` or an unknown id must show "Program not found", not a crash or endless spinner → check in Task 4, Step 6.
5. A program with details but no photo must show the same default image as its card → check in Task 4, Step 6.

---

### Task 1: Backend — `details` field

**Files:**
- Create: `alumni-backend/database/migrations/2026_11_27_000001_add_details_to_programs_table.php`
- Modify: `app/Models/Program.php`, `app/Http/Requests/Api/StoreProgramRequest.php`, `app/Http/Requests/Api/UpdateProgramRequest.php`, `app/Http/Controllers/Api/ProgramController.php` (store, update), `app/Http/Resources/Api/ProgramResource.php`, `app/Services/MessageHtmlSanitizer.php` (class docblock only)
- Test: `alumni-backend/tests/Feature/ProgramTest.php`

**Interfaces:**
- Produces: `ProgramResource` key `details: string|null` (cleaned HTML) on every program response.

- [ ] **Step 1: Write failing tests in `ProgramTest.php`**
  - `it('stores cleaned details')`: POST create with `details => '<p>Hi <strong>there</strong></p><script>x</script><a href="https://x.org">l</a>'` → `data.details` contains `<strong>there</strong>`, contains `href="https://x.org"`, does not contain `<script`.
  - `it('stores an empty editor as no details')`: PUT existing program (factory with `details => '<p>Old</p>'`) with `details => '<p></p>'` → `data.details` is `null`, DB `details` null.
  - `it('keeps details when an update leaves them out')`: program with `details => '<p>Keep</p>'`, PUT `['is_visible' => false]` → `data.details` is `'<p>Keep</p>'`.
  - `it('keeps long Bangla details whole')`: `details => '<p>'.str_repeat('বাংলা', 3000).'</p>'` (15000 chars) → stored value equals input.
  - Dataset row in `validates programs`: `'long details' => [['details' => str_repeat('a', 20001)], 'details']`.
  - Add `'details'` to the `assertJsonStructure` list in `lists only visible programs publicly`.

- [ ] **Step 2: Run and see them fail**
  Run: `php artisan test --compact tests/Feature/ProgramTest.php` (in `alumni-backend/`)
  Expected: the new tests FAIL (unknown column / missing key).

- [ ] **Step 3: Implement**
  - Migration: `$table->text('details')->nullable()->after('description');` (down drops it).
  - `Program::$fillable` gains `'details'`.
  - Both requests: `'details' => ['nullable', 'string', 'max:'.MessageHtmlSanitizer::MAX_LENGTH]`.
  - Controller store and update: when `array_key_exists('details', $data)`, set `$data['details'] = MessageHtmlSanitizer::clean($data['details'])`.
  - Resource: `'details' => $this->details` after `description`.
  - Sanitizer docblock: "rich text (leadership messages, program details)".

- [ ] **Step 4: Run tests, then format**
  Run: `php artisan test --compact tests/Feature/ProgramTest.php tests/Feature/HomepageApiTest.php` → all PASS. Then `vendor/bin/pint --dirty`.

- [ ] **Step 5: Commit** (backend repo) `feat: rich-text details for programs`

### Task 2: Backend — single program endpoint

**Files:**
- Modify: `alumni-backend/routes/api.php` (beside the public `GET /programs` line ~120), `app/Http/Controllers/Api/ProgramController.php`
- Test: `alumni-backend/tests/Feature/ProgramTest.php`

**Interfaces:**
- Produces: `GET /api/programs/{program}` → `200 { data: ProgramResource }`, 404 for hidden (non–super admin) and unknown ids. Controller method `show(Request $request, Program $program): JsonResponse`.

- [ ] **Step 1: Write failing tests**
  - `it('shows a visible program')`: factory program with `details => '<p>More</p>'`, `getJson("/api/programs/{id}")` → 200, `data.title`, `data.details` = `'<p>More</p>'`.
  - `it('hides a hidden program except from a super admin')`: hidden program → guest 404; `User::factory()->create()` (member) acting via sanctum → 404; super admin → 200.
  - `it('returns 404 for an unknown program')`: `/api/programs/999999` → 404.

- [ ] **Step 2: Run, expect FAIL** (405/404 route mismatch). `php artisan test --compact --filter="program"`

- [ ] **Step 3: Implement**
  Route: `Route::get('/programs/{program}', [ProgramController::class, 'show'])->middleware(OptionalSanctumAuth::class);` placed directly after the public list route. `show` aborts 404 when `! $program->is_visible && ! $request->user()?->isSuperAdmin()`, else returns `['data' => new ProgramResource($program)]`.

- [ ] **Step 4: Run** `php artisan test --compact tests/Feature/ProgramTest.php tests/Feature/AdminRouteMiddlewareTest.php` → PASS; `vendor/bin/pint --dirty`.

- [ ] **Step 5: Commit** `feat: public single program endpoint`

### Task 3: Admin — details editor

**Files:**
- Modify: `alumni-admin/src/types/api.ts` (`Program`), `alumni-admin/src/pages/ProgramsListPage.tsx`

**Interfaces:**
- Consumes: `details: string | null` from Task 1.

- [ ] **Step 1: Types** — `Program` gains `details: string | null;`.
- [ ] **Step 2: Form** — `FormState.details: string` (empty form `''`, edit fills `row.details ?? ''`); `handleSubmit` appends `details` always on add/edit (not in `toggleVisible`).
- [ ] **Step 3: Editor** — under Description: label "Details (shown on the program page)", `<RichTextEditor id="program-details" key={editing?.id ?? 'new'} value={form.details} onChange={(html) => setForm((f) => ({ ...f, details: html }))} placeholder="Write the full program details…" />`, hint "Leave empty to show the card without a Read more link.", `<FieldError messages={errors.details} />`. `DialogContent` gets `max-w-3xl`.
- [ ] **Step 4: Table marker** — under the description cell text, when `row.details` is set show a small muted "+ details page" line.
- [ ] **Step 5: Verify** — `npm run lint && npm run build` in `alumni-admin/` → no errors.
- [ ] **Step 6: Commit** (admin repo) `feat: edit program details`

### Task 4: Public site — Read more and program page

**Files:**
- Create: `alumni-frontend/src/components/ProgramDetail.tsx`, `alumni-frontend/src/components/ui/homepage/programImages.ts`
- Modify: `src/types/api.ts` (`Program`), `src/api/endpoints.ts`, `src/api/client.ts`, `src/components/ui/homepage/ProgramsSection.tsx`, `src/router.tsx`

**Interfaces:**
- Consumes: `GET /api/programs` and `GET /api/programs/{id}` from Task 2.
- Produces: `endpoints.programs`, `endpoints.program(id: number)`, `apiClient.getPrograms(): Promise<{ data: Program[] }>`, `apiClient.getProgram(id: number): Promise<{ data: Program }>`, `DEFAULT_PROGRAM_IMAGE: string` exported from `programImages.ts`.

- [ ] **Step 1: API layer** — `Program.details: string | null`; endpoints and client methods above (pattern of `getNotice`).
- [ ] **Step 2: Default image** — move `DEFAULT_PROGRAM_IMAGE` (= `event1` import) into `programImages.ts`; `ProgramsSection` imports it (keep its own `alumniImages` list only if still used; otherwise remove the unused imports).
- [ ] **Step 3: Card** — `ProgramCard` takes `id` and `hasDetails`. When `hasDetails`: title wrapped in `<Link to="/programs/$id" params={{ id: String(id) }}>`, and a "Read more →" link (`#7166F5`, bold, text-sm) placed under the 3-line description, inside the card, clear of the bottom-right decorative corner. Check the description + link still fit the `lg:h-[393px]` card and the mobile `min-h` heights; reduce the description to `line-clamp-2` on cards with a link only if it overflows.
- [ ] **Step 4: Page** — `ProgramDetail` follows `NoticeDetail` (params id, `Number.isFinite` guard, loading spinner, "Program not found" + Back to Home). Fetches `getProgram(id)` and `getPrograms()` in parallel; programs failure only hides "Other programs". Layout: Back to Home link; photo banner (`photo_url ?? DEFAULT_PROGRAM_IMAGE`, rounded, `object-cover`, max height ~360px); icon badge (`ProgramIcon`, `#7166F5` background) + `h1` title (`#211F38`); description as lead paragraph (`#737092`); `<SafeHtml html={details} className="text-[#211F38]" />` when present; "Other programs" list of the other visible programs as links (title + icon) to their pages.
- [ ] **Step 5: Route** — `programDetailRoute` path `/programs/$id` with `HomepageLayout`, added to `routeTree`.
- [ ] **Step 6: Verify** — `npm run lint && npm run build && npm test` in `alumni-frontend/` → no errors. With backend + frontend dev servers running, in Chrome (Playwright script in `C:\Users\Tushar\playwright-scripts\`): give one program details via the API/admin, then check homepage card shows Read more (desktop 1280px and mobile 390px), the page renders details formatted, a program without photo shows the default image, `/programs/abc` and `/programs/999999` show "Program not found", and a card without details has no link.
- [ ] **Step 7: Commit** (frontend repo) `feat: program details page`

### Task 5: Docs

- [ ] Update root `CLAUDE.md` "Programs" bullet: programs have optional rich-text `details` (cleaned by `MessageHtmlSanitizer`), public `GET /api/programs/{program}`, public page `/programs/$id`.
