# Souvenir Personal Details Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Optional email + workplace on event registration, Address → Permanent address, and the client's 8 souvenir fields as a per-event Excel and a per-registration PDF in admin.

**Architecture:** Two nullable columns on `event_registrations`, filled from the member profile when blank (like the other fields). Souvenir Excel is a new `AdminListExport` subclass on a new export route. Souvenir PDF is built in the admin browser from the registration row already loaded on the event page (`renderToPdf`, like the Event Card), so no new data endpoint.

**Tech Stack:** Laravel 12 + Pest 4 + maatwebsite/excel; React 19 (frontend Tailwind v4, admin Tailwind v3); html2pdf via admin `lib/pdfFromElement.ts`.

**Spec:** `alumni-backend/docs/superpowers/specs/2026-11-21-souvenir-details-design.md`

**Branch:** `feature/souvenir` in all three repos (already created; spec committed in backend `5b3d5be`).

## Global Constraints

- Email and workplace are optional everywhere (`nullable`); `email` validated as email, both max 255.
- Address column is NOT renamed in the database; only labels and the member prefill source change (`permanent_address`, was `present_address`). Existing rows are not touched.
- Competition events clear `workplace` (like `occupation`); `email` is kept on both kinds.
- Souvenir columns, exactly and in order: `Name`, `Father's Name`, `SSC Batch`, `Permanent Address`, `E-mail`, `Mobile number`, `Occupation`, `Institute / Workplace Name`.
- Souvenir page title, exactly: `Souvenir Personal Information Details`. Blank values print `—`.
- PDF file name: `JSSAA_Souvenir_<event id>_<reg no>.pdf`, reg no = `formatRegistrationNo(id)` (4-digit zero pad).
- Backend: curly braces, explicit return types, PHPDoc; `vendor/bin/pint --dirty`; tests with `--compact`.
- No Co-Authored-By trailer on commits (user's global rule).

## Review Focus

- **Old registrations (no email column value):** souvenir/full export and admin dialog fall back to the linked user's email, then blank — never `null` text. Pinned in Task 2.
- **Member whose profile has no institute / no permanent address:** stored as null, form submits fine. Pinned in Task 1.
- **Long institute name from the profile (>255):** cut to 255 like occupation, not a DB error. Pinned in Task 1.
- **Invalid email typed by a guest:** 422 on `email`, nothing stored. Pinned in Task 1.
- **Bangla text in souvenir PDF:** renders (font stack copied from `EventCard`). Checked in Task 4's e2e.

---

### Task 1: Backend — store email and workplace

**Files:**
- Create: `alumni-backend/database/migrations/2026_11_26_100000_add_souvenir_fields_to_event_registrations_table.php`
- Modify: `alumni-backend/app/Models/EventRegistration.php` (fillable), `app/Http/Requests/Api/ValidatesEventRegistration.php` (rules + attribute names), `app/Http/Controllers/Api/EventController.php` (`register`, `registerGuest`, `storeRegistration`), `app/Http/Resources/Api/EventRegistrationResource.php`
- Test: `alumni-backend/tests/Feature/EventRegistrationFeeTest.php`

**Interfaces:**
- Produces: columns `event_registrations.email` and `.workplace` (string 255, nullable, after `address`); resource keys `email`, `workplace` (string|null).

- [ ] **Step 1: Write failing tests** (in `EventRegistrationFeeTest.php`, reuse `picnic()`, `guestForm()`, `memberWithProfile()`):
  - `it('stores email and workplace from a guest')`: guestForm + `email => 'rahim@example.com'`, `workplace => 'Jahapur School'` → stored values equal those.
  - `it('rejects an invalid email')`: `email => 'not-an-email'` → `assertJsonValidationErrors('email')`, `EventRegistration::count() === 0`.
  - `it('drops workplace on competition events')`: Sports event, guestForm with `ssc_jsc => null`, `workplace => 'X'`, `email => 'a@b.com'` → `workplace` null, `email` `'a@b.com'`.
  - Update `it('fills member details from the profile')`: profile gets `permanent_address => 'Village Home'`, `present_address => 'Dhaka Flat'`; member user `email => 'member@example.com'` → `address === 'Village Home'`, `email === 'member@example.com'`, `workplace === 'BUET'`, `occupation === 'Engineer'` (no institute).
  - `it('leaves workplace and address empty when the profile has none')`: profile only `ssc_year => 2005` → `address`, `workplace` null; 201.
  - Update `it('cuts a long occupation from the profile to fit')`: also assert `mb_strlen(workplace) === 255` (institute is 200 chars there — raise it to `str_repeat('i', 300)`).
  - `it('returns email and workplace to the admin')`: after a guest registration with both, super admin `GET /api/events/{id}/registrations` → `data.0.email`, `data.0.workplace` match.

- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/EventRegistrationFeeTest.php` — Expected: the new/updated tests FAIL.

- [ ] **Step 3: Implement**
  - Migration adds both columns (nullable string) with a `down()` dropping them.
  - Rules: `'email' => ['nullable', 'email', 'max:255']`, `'workplace' => ['nullable', 'string', 'max:255']`; attribute name `'workplace' => 'institute / workplace'`.
  - `register`: `address` ← `$data['address'] ?? $profile?->permanent_address`; `email` ← `$data['email'] ?? $user->email`; `workplace` ← `$data['workplace'] ?? Str::limit($profile->institute_name, 255, '')` when filled, else null; `$profileOccupation` built from profession + designation only.
  - `registerGuest`: `email`/`workplace` ← `$data[...] ?? null`.
  - `storeRegistration`: in the competition branch also `$attributes['workplace'] = null`; update its PHPDoc.
  - Resource: add `'email' => $this->email`, `'workplace' => $this->workplace` after `address`.

- [ ] **Step 4: Run** `php artisan test --compact tests/Feature/EventRegistrationFeeTest.php tests/Feature/EventTest.php tests/Feature/EventCardTest.php` — Expected: PASS.

- [ ] **Step 5: Commit** — `vendor/bin/pint --dirty`, then `git commit -m "feat: email and workplace on event registrations"`.

### Task 2: Backend — souvenir Excel + full export columns

**Files:**
- Create: `alumni-backend/app/Exports/EventSouvenirExport.php`
- Modify: `app/Exports/EventRegistrationsExport.php`, `app/Http/Controllers/Api/EventController.php` (new `exportSouvenir`), `routes/api.php` (export group, line ~57)
- Test: `alumni-backend/tests/Feature/ExcelExportTest.php`

**Interfaces:**
- Consumes: Task 1 columns.
- Produces: `GET /api/events/{event}/registrations/souvenir-export` → download named `event-<id>-souvenir-<Y-m-d>.xlsx`; `EventController::exportSouvenir(Request $request, Event $event): BinaryFileResponse`; `class EventSouvenirExport extends AdminListExport` with `columns(): array<string, Closure(EventRegistration): mixed>`.

- [ ] **Step 1: Write failing tests** (`ExcelExportTest.php`, `Excel::fake()` + `exportRows()` like the existing registration tests):
  - `it('exports the souvenir columns in the client order')`: guest registration via `register-guest` with name, father, `SSC 2005`, address, email, phone, occupation, workplace → `array_keys($rows[0]) === ['Name', "Father's Name", 'SSC Batch', 'Permanent Address', 'E-mail', 'Mobile number', 'Occupation', 'Institute / Workplace Name']` and values match.
  - `it('falls back to the member account on old souvenir rows')`: `EventRegistration::create` with `user_id` of a member (email `old@example.com`, phone `01722222222`), `name` null, `email` null, `phone` null → row has the user's name, email and phone.
  - `it("exports only the selected event's souvenir rows, oldest first")`: two registrations on the event (registered_at yesterday / today) + one on another event → 2 rows, yesterday's first.
  - `it('blocks the souvenir export for members')`: member → 403.
  - Extend `it('exports one count column per fee row')`: post `email`/`workplace`; assert `$rows[0]['Email']` is the registration email, `$rows[0]['Workplace']` the workplace, and key `'Permanent Address'` exists while `'Address'` does not.

- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/ExcelExportTest.php` — Expected: new tests FAIL (404 / missing keys).

- [ ] **Step 3: Implement**
  - `EventSouvenirExport` columns per Global Constraints: Name `$r->name ?? $r->user?->name`, E-mail `$r->email ?? $r->user?->email`, Mobile `$r->phone ?? $r->user?->phone`, others straight from the row (`ssc_jsc`, `address`, `occupation`, `workplace`, `father_name`).
  - `EventRegistrationsExport`: `'Email'` → `$r->email ?? $r->user?->email`; rename `'Address'` → `'Permanent Address'`; add `'Workplace'` after `'Occupation'`.
  - `exportSouvenir`: inline super-admin check, query `where event_id`, `with('user')`, `orderBy('registered_at')->orderBy('id')`.
  - Route in the export group right after the registrations export.

- [ ] **Step 4: Run** `php artisan test --compact tests/Feature/ExcelExportTest.php tests/Feature/AdminRouteMiddlewareTest.php` — Expected: PASS.

- [ ] **Step 5: Commit** — pint, `git commit -m "feat: souvenir Excel export for event registrations"`.

### Task 3: Frontend — registration form fields

**Files:**
- Modify: `alumni-frontend/src/components/events/EventRegistrationForm.tsx`, `src/types/api.ts` (`EventRegistrationPayload` ~line 481, and the registration type that has `occupation` if it mirrors the resource), `src/api/client.ts` (FormData field list line 60)

**Interfaces:**
- Consumes: API fields `email`, `workplace` (Task 1).

- [ ] **Step 1: Implement**
  - State `email`, `workplace`. Member prefill: `setAddress(profile.permanent_address ?? '')`, `setEmail(user.email ?? '')`, `setWorkplace(profile.institute_name ?? '')`, occupation from `[profile.profession, profile.designation]` only.
  - Address label `Permanent address` (placeholder `Permanent address`), still `required={guestRequired}`.
  - `Email` input `type="email"`, optional, shown on both kinds (after Mobile).
  - Gathering branch: label `Occupation` (was "Occupation with institute name"), then new optional `Institute / Workplace` input.
  - Payload: `email`, `workplace: isCompetition ? undefined : workplace`; add both to the client's FormData key list.

- [ ] **Step 2: Verify** `npm run lint` and `npm run build` in `alumni-frontend` — Expected: no errors. `npm test` still passes.

- [ ] **Step 3: Commit** — `git commit -m "feat: email, workplace and permanent address on event registration form"`.

### Task 4: Admin — labels, souvenir Excel button, souvenir PDF

**Files:**
- Create: `alumni-admin/src/components/souvenir/SouvenirDetails.tsx`, `alumni-admin/src/lib/souvenirGenerator.ts`
- Modify: `src/types/api.ts` (`EventRegistration`: `email: string | null; workplace: string | null`), `src/api/endpoints.ts` (`exports.eventSouvenir`), `src/pages/EventDetailPage.tsx`

**Interfaces:**
- Consumes: resource keys from Task 1; route from Task 2; `renderToPdf(element, rootId, fileName)` and `A4_WIDTH_PX/A4_HEIGHT_PX` from `lib/pdfFromElement.ts`; `formatRegistrationNo` from `lib/eventCard.ts`.
- Produces: `endpoints.exports.eventSouvenir(eventId: number): string`; `SOUVENIR_ROOT_ID = 'souvenir-details'`; `SouvenirDetails({ reg, eventTitle }: { reg: EventRegistration; eventTitle: string })`; `generateSouvenir(eventId: number, eventTitle: string, reg: EventRegistration): Promise<void>`.

- [ ] **Step 1: Implement**
  - `SouvenirDetails`: A4 page styled like `EventCard` (same font stack, logo + association header, watermark via `PrintBits`), event title line, heading `Souvenir Personal Information Details`, 8 label/value rows in the Global Constraints order with the same fallbacks as the souvenir export (name/email/phone fall back to `reg.user`), `—` for blanks. All styles inline.
  - `generateSouvenir` renders it with file name `JSSAA_Souvenir_${eventId}_${formatRegistrationNo(reg.id)}.pdf`.
  - `EventDetailPage`: second `ExportExcelButton` "Souvenir Excel" (`endpoint={endpoints.exports.eventSouvenir(event.id)}`, `filePrefix={`event-${event.id}-souvenir`}`) beside the existing one — add an optional `label` prop to `ExportExcelButton` (default unchanged). Per-row Souvenir icon button next to the card button (`BookOpen` icon, own `downloadingSouvenirId` state, toast on error like `downloadEventCard`), and a "Souvenir" button in the dialog footer. Table header and dialog: `Address` → `Permanent address`; dialog Email = `reg.email ?? reg.user?.email`; occupation label `Occupation`; add `Institute / Workplace` row (hidden on competitions unless set, like occupation).

- [ ] **Step 2: Verify** `npm run lint` and `npm run build` in `alumni-admin` — Expected: no errors.

- [ ] **Step 3: End-to-end check** — new `C:\Users\Tushar\playwright-scripts\souvenir-e2e.mjs` (helpers from `alumni-e2e-lib.mjs`; API on 8001 behind `proxy2.mjs` on 8000): register a guest with a Bangla name + email + workplace on an open gathering event in the site; as admin open the event, check the row/dialog show Permanent address, Email, Workplace; download Souvenir Excel and one Souvenir PDF (assert both downloads, PDF > 10 KB); screenshot the rendered souvenir page for a visual check of Bangla text.

- [ ] **Step 4: Commit** — `git commit -m "feat: souvenir PDF and Excel in admin event registrations"`.

### Task 5: Wrap-up

- [ ] Run the full backend suite: `php artisan test --compact` — Expected: all pass.
- [ ] Migrate local `alumni_prod` after a backup (`db-backups/alumni_prod-before-souvenir-<stamp>.dump`) (it is a sanitized prod copy).
- [ ] Final report: deploy = backend migrate (`2026_11_26_100000`), then frontend + admin together; branch left unmerged for the user's call.
