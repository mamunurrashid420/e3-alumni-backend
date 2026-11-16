# Scholarship Exam Admit Card Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Exam scholarships collect candidate data, every approved application gets a global roll number, a super admin downloads a one-page A4 admit card PDF, marks winners with a grade and downloads their scholarship certificate, and the public site lists scholarship holders by year.

**Architecture:** Backend adds exam columns on `scholarships`, candidate columns + `roll_number` on `scholarship_applications`, conditional validation, roll assignment on approve, and an admin-only photo route. The public forms (alumni-frontend) show the candidate fields for exam scholarships. The admin app (alumni-admin) edits exam details and renders the card in the browser with html2pdf.js so Bangla shapes correctly.

**Tech Stack:** Laravel 12 / PHP 8.3 / PostgreSQL / Pest 4; React 19 + TS (alumni-frontend Tailwind v4, alumni-admin Tailwind v3); html2pdf.js ^0.14.0.

**Spec:** `alumni-backend/docs/superpowers/specs/2026-11-16-admit-card-design.md` — read it; it holds the card layout, default subjects/instructions and footer copy.

## Global Constraints

- Three separate git repos (`alumni-backend`, `alumni-frontend`, `alumni-admin`), each on `master`; work on a branch `feature/admit-card` in each. No `Co-Authored-By` trailers in commits.
- Backend: curly braces always, explicit return types, PHPDoc over inline comments, `vendor/bin/pint --dirty` before each backend commit; tests via `php artisan test --compact <file>` (needs the `alumni_test` PG database).
- New signed-in routes go in the `super_admin` middleware group and start with the inline `isSuperAdmin()` abort(403) check.
- Gender values are `App\Enums\Gender` (`MALE`/`FEMALE`/`OTHER`), same as membership.
- Roll numbers: one counter across ALL scholarships, never reset; display zero-padded to 4 (`str_pad`/`padStart(4,'0')`), wider numbers print unpadded.
- New candidate fields + `school_name` + `class_or_grade` are required only when the chosen scholarship has `has_admit_card = true`.
- Name-field hint text, verbatim: `in English, as in school records`.
- Admin note under the exam switch, verbatim: `Create a new scholarship for each year's exam.`
- PDF filenames: `JSSAA_Admit_Card_<roll padded>.pdf`, `JSSAA_Scholarship_Certificate_<serial padded>.pdf`. Each must fit one A4 portrait page.
- Certificate serial: second global counter, assigned on first winner mark, kept on removal, never reused. Registration No. = `<roll padded>/<exam_year>`.
- Public holders list shows only scholarships whose `results_published_on` is set and ≤ today; never photos, phones or parents' names.
- Print "SECONDARY" (the client certificate file misspells it "SECONDARAY").
- Both React apps: API changes go in `src/api/endpoints.ts`, `src/api/client.ts`, `src/types/api.ts` together. Run `npm run lint` and `npm run build` before committing.

## Review Focus

1. A scholarship with `has_admit_card` switched OFF after applications exist — the card button must hide; existing data stays. (Task 8: button hidden when `scholarship.has_admit_card` false — manual check step.)
2. Applying to an exam scholarship with an invalid `scholarship_id` / deleted scholarship — validation must fail on `scholarship_id`, not throw a 500 from the conditional rule. (Task 2 test `rejects unknown scholarship without a server error`.)
3. Approving an already-approved application must not assign a second roll number (existing 422 guard). (Task 3 test `does not change roll number when approve is repeated`.)
4. Long Bangla/English names and long school names must wrap inside the card, not push it to a second page. (Task 8 manual check with a 60-character name.)
5. Application without a photo — photo route returns 404 and the card shows the "Photo" placeholder instead of failing. (Task 3 test + Task 8 manual check.)
6. Results date set in the future — holders must not appear publicly yet. (Task 4 test `hides holders until results are published`.)
7. Winner mark removed then re-added — keeps its original certificate serial. (Task 4 test `keeps the certificate serial when re-marked`.)

---

### Task 1: Scholarship exam details (backend)

**Files:**
- Create: `database/migrations/2026_11_16_100000_add_exam_fields_to_scholarships_table.php`
- Modify: `app/Models/Scholarship.php`, `app/Http/Requests/Api/StoreScholarshipRequest.php`, `app/Http/Requests/Api/UpdateScholarshipRequest.php`, `app/Http/Resources/Api/ScholarshipResource.php`, `app/Exports/ScholarshipsExport.php`
- Test: `tests/Feature/ScholarshipAdmitCardTest.php` (new file, used by Tasks 1–3)

**Interfaces:**
- Produces: columns `has_admit_card` (bool, default false), `exam_title` (string null), `exam_centre` (string null), `exam_subjects` (json null, cast `array`), `exam_instructions` (text null), `exam_year` (unsigned smallint null), `results_published_on` (date null, cast `date`, resource `Y-m-d`); same keys in `ScholarshipResource`; model casts `has_admit_card => boolean`, `exam_subjects => array`.

- [ ] **Step 1: Write failing tests** in `tests/Feature/ScholarshipAdmitCardTest.php` (`uses(RefreshDatabase::class)`, `Storage::fake('public')` in `beforeEach`, super admin via `User::factory()->superAdmin()`):
  - `it('stores exam details on a scholarship')`: POST `/api/scholarships` with `title`, `has_admit_card: true`, `exam_title: 'SPECIAL SCHOLARSHIP EXAMINATION-2027'`, `exam_centre: 'Jahapur Secondary School'`, `exam_subjects: ['Bangla','English']`, `exam_instructions: "Mandatory: Bring the card."` → 201; `assertJsonPath('data.has_admit_card', true)`, `assertJsonPath('data.exam_subjects', ['Bangla','English'])`.
  - `it('requires exam details when admit card is on')`: POST with `has_admit_card: true` only → 422 with errors on `exam_title`, `exam_centre`, `exam_subjects`, `exam_instructions`.
  - `it('does not require exam details when admit card is off')`: POST title only → 201, `data.has_admit_card` false.
  - `it('exposes has_admit_card on the public list')`: create active scholarship with `has_admit_card` true via model; GET `/api/scholarships` unauthenticated → `data.0.has_admit_card` true.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/ScholarshipAdmitCardTest.php` — Expected: FAIL (unknown columns / missing keys).
- [ ] **Step 3: Implement.** Migration adds the five columns after `sort_order`; `down()` drops them. Request rules (Store; Update identical but `has_admit_card` uses `sometimes`):
  - `has_admit_card` `['nullable','boolean']`
  - `exam_title` `['required_if_accepted:has_admit_card','nullable','string','max:255']`; same for `exam_centre`
  - `exam_subjects` `['required_if_accepted:has_admit_card','nullable','array','min:1']`, `exam_subjects.*` `['required','string','max:100']`
  - `exam_instructions` `['required_if_accepted:has_admit_card','nullable','string','max:5000']`
  - `exam_year` `['required_if_accepted:has_admit_card','nullable','integer','between:2000,2100']`
  - `results_published_on` `['nullable','date']`
  Add fillable + casts + resource keys. `ScholarshipsExport` gets columns `Has Admit Card`, `Exam Title`, `Exam Centre`, `Exam Year`, `Exam Subjects` (comma-joined), `Exam Instructions`, `Results Published On`. Include `exam_year: 2027` in the "stores exam details" test and add `exam_year` to the "requires exam details" error list.
- [ ] **Step 4: Run** the same test file plus `tests/Feature/ScholarshipTest.php` — Expected: PASS.
- [ ] **Step 5: Commit** (`vendor/bin/pint --dirty` first): `feat: exam details on scholarships`

### Task 2: Candidate fields and conditional validation (backend)

**Files:**
- Create: `database/migrations/2026_11_16_100001_add_candidate_fields_to_scholarship_applications_table.php`
- Modify: `app/Models/ScholarshipApplication.php`, `app/Http/Requests/Api/StoreScholarshipApplicationRequest.php`, `app/Http/Controllers/Api/ScholarshipApplicationController.php` (`store`), `app/Http/Resources/Api/ScholarshipApplicationResource.php`, `app/Exports/ScholarshipApplicationsExport.php`, `database/factories/ScholarshipApplicationFactory.php`
- Test: `tests/Feature/ScholarshipAdmitCardTest.php`

**Interfaces:**
- Consumes: `Scholarship::has_admit_card` (Task 1).
- Produces: columns `eiin`, `father_name`, `mother_name` (string null), `date_of_birth` (date null, cast `date`), `gender` (string null, cast `App\Enums\Gender`), `photo` (string null, public-disk path under `scholarship-applications/`), `roll_number` (unsigned int null, **unique**). Resource keys: same names; `date_of_birth` as `Y-m-d`; `gender` as enum value; `photo` as public URL or null; `roll_number` as int or null. Factory state `forExam()` filling all six candidate fields (photo stays null).

- [ ] **Step 1: Write failing tests:**
  - `it('requires candidate fields for an exam scholarship')`: exam scholarship; POST `/api/scholarship-applications` with name, phone, signature (`UploadedFile::fake()->image('s.png')`) only → 422 errors on `eiin`, `father_name`, `mother_name`, `date_of_birth`, `gender`, `photo`, `school_name`, `class_or_grade`.
  - `it('accepts a complete exam application and stores the photo')`: all fields, `eiin: '102030'`, `date_of_birth: '2014-05-01'`, `gender: 'FEMALE'`, `photo: UploadedFile::fake()->image('p.jpg')` → 201; `data.eiin` `'102030'`, `data.gender` `'FEMALE'`; `Storage::disk('public')->assertExists($application->photo)`; `data.roll_number` null.
  - `it('keeps candidate fields optional for a non-exam scholarship')`: non-exam scholarship, name/phone/signature only → 201.
  - `it('rejects an invalid eiin and a future birth date')`: `eiin: '12AB'`, `date_of_birth` tomorrow → 422 on both.
  - `it('rejects unknown scholarship without a server error')`: exam fields omitted, `scholarship_id: 99999` → 422 on `scholarship_id` (not 500).
- [ ] **Step 2: Run** the test file — Expected: new tests FAIL.
- [ ] **Step 3: Implement.** Migration adds the seven columns + `unique('roll_number')`. In the request, resolve `$isExam = Scholarship::whereKey($this->input('scholarship_id'))->value('has_admit_card') === true` once (a private method), then `$need = $isExam ? 'required' : 'nullable'` for: `eiin` `[$need,'digits:6']`, `father_name`/`mother_name` `[$need,'string','max:255']`, `date_of_birth` `[$need,'date','before:today']`, `gender` `[$need, Rule::enum(Gender::class)]`, `photo` `[$need,'image','mimes:jpg,jpeg,png','max:5120']`, `school_name`/`class_or_grade` `[$need,'string','max:255']`. Controller `store` saves `photo` like the other files (`'photo_'.Str::random(20)`). Export: add `Roll No`, `EIIN`, `Father`, `Mother`, `Date of Birth`, `Gender`, `Photo` (via `fileUrl`) after `Parent/Guardian`.
- [ ] **Step 4: Run** this file and `tests/Feature/ScholarshipTest.php` — Expected: PASS.
- [ ] **Step 5: Commit:** `feat: candidate fields on scholarship applications`

### Task 3: Roll numbers and the photo route (backend)

**Files:**
- Create: `database/migrations/2026_11_16_100002_backfill_scholarship_application_roll_numbers.php`
- Modify: `app/Models/ScholarshipApplication.php`, `app/Http/Controllers/Api/ScholarshipApplicationController.php` (`approve`, new `photo`), `routes/api.php` (super_admin group, next to the other scholarship-application routes)
- Test: `tests/Feature/ScholarshipAdmitCardTest.php`

**Interfaces:**
- Produces: `ScholarshipApplication::assignNextRollNumber(): void` (sets and saves `roll_number` when null); route `GET /api/scholarship-applications/{scholarshipApplication}/photo` → streamed file (`Storage::disk('public')->response($path)`), 404 when no photo or file missing.

- [ ] **Step 1: Write failing tests:**
  - `it('assigns roll numbers from one counter across scholarships')`: two scholarships A, B, three pending apps (A, B, A); approve in that order → roll numbers 1, 2, 3.
  - `it('does not change roll number when approve is repeated')`: approve once (roll 1), approve again → 422, roll still 1.
  - `it('does not give rejected applications a roll number')`: reject → `roll_number` null.
  - `it('backfills roll numbers for already approved applications')`: create approved apps with `approved_at` t2, t1 and a pending app, all `roll_number` null; run `(require database_path('migrations/2026_11_16_100002_backfill_scholarship_application_roll_numbers.php'))->up()` → the t1 app gets 1, t2 app gets 2, pending stays null.
  - `it('streams the photo to super admins only')`: app with stored fake photo → super admin GET `.../photo` 200 with image content type; member (`User::factory()->create()`) → 403; guest → 401.
  - `it('returns 404 when there is no photo')`.
- [ ] **Step 2: Run** — Expected: FAIL.
- [ ] **Step 3: Implement.** `assignNextRollNumber()` runs in `DB::transaction`: `DB::select('select pg_advisory_xact_lock(?)', [hashed constant e.g. 7301])`, then `max('roll_number') + 1` over the whole table, save. `approve` updates status and calls it inside the same transaction. Backfill migration: approved rows with null roll, ordered `approved_at`, `id`, numbered from current max + 1; `down()` is a no-op. `photo()` action: inline super admin check, abort 404 unless `photo` set and exists on public disk.
- [ ] **Step 4: Run** this file, `tests/Feature/ScholarshipTest.php`, `tests/Feature/AdminRouteMiddlewareTest.php` — Expected: PASS.
- [ ] **Step 5: Commit:** `feat: global roll numbers and admin photo route for scholarship applications`

### Task 4: Winners, grades and public holders API (backend)

**Files:**
- Create: `database/migrations/2026_11_16_100003_add_winner_fields_to_scholarship_applications_table.php`, `app/Http/Requests/Api/MarkScholarshipWinnerRequest.php`, `app/Http/Controllers/Api/ScholarshipHolderController.php`
- Modify: `app/Models/ScholarshipApplication.php`, `app/Http/Controllers/Api/ScholarshipApplicationController.php` (`markWinner`, `unmarkWinner`, `grades`), `app/Http/Resources/Api/ScholarshipApplicationResource.php`, `app/Exports/ScholarshipApplicationsExport.php`, `routes/api.php`
- Test: `tests/Feature/ScholarshipWinnerTest.php`

**Interfaces:**
- Consumes: `exam_year`, `results_published_on`, `has_admit_card` (Task 1); `roll_number` (Task 3).
- Produces: columns `scholarship_grade` (string null), `certificate_serial` (unsigned int null, unique); resource keys of the same names. `ScholarshipApplication::assignCertificateSerialIfMissing(): void` (advisory lock key distinct from rolls, e.g. 7302). Routes (super_admin group): `PUT /api/scholarship-applications/{scholarshipApplication}/winner` body `{ scholarship_grade: string (required, max 100) }` → `{ message, data: ScholarshipApplicationResource }`; `DELETE` same path → same shape with grade null; `GET /api/scholarship-grades` → `{ data: string[] }` (distinct non-null grades, sorted). Public: `GET /api/scholarship-holders` → `{ data: [{ year: int, holders: [{ name, school_name, class_or_grade, scholarship_title, scholarship_grade }] }] }`.

- [ ] **Step 1: Write failing tests** in `tests/Feature/ScholarshipWinnerTest.php` (helper creating an exam scholarship with `exam_year` 2026 and an approved application with roll):
  - `it('marks an approved exam application as winner and assigns a certificate serial')` → grade saved, `certificate_serial` 1; a second winner gets 2.
  - `it('keeps the certificate serial when re-marked')`: mark (serial 1), DELETE (grade null, serial still 1), mark again → serial 1.
  - `it('refuses to mark pending, rejected or non-exam applications')` → 422 each.
  - `it('lists distinct grades for suggestions')`: grades "Talent Pool", "General", "Talent Pool" → `data` `['General','Talent Pool']`.
  - `it('lists public holders grouped by year, newest first')`: winners in a 2026 and a 2025 scholarship (both `results_published_on` past) → `data.0.year` 2026, `data.1.year` 2025; holder keys exactly `name, school_name, class_or_grade, scholarship_title, scholarship_grade`.
  - `it('hides holders until results are published')`: results date null → absent; results date tomorrow → absent.
  - `it('includes holders of inactive scholarships')`.
  - `it('protects winner routes')`: member → 403, guest → 401.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/ScholarshipWinnerTest.php` — Expected: FAIL.
- [ ] **Step 3: Implement.** Migration adds the two columns + unique on `certificate_serial`. `markWinner` (inline super admin check) returns 422 `Only approved exam applications with a roll number can be marked as winners.` unless status Approved, `roll_number` set and scholarship `has_admit_card`; sets grade and calls `assignCertificateSerialIfMissing()` in one transaction. `unmarkWinner` nulls the grade only. Holders query: `whereNotNull('scholarship_grade')` joined to scholarships with `results_published_on <= today()`, grouped by `exam_year` desc, ordered by scholarship title, grade, roll. Route `scholarship-grades` sits before any `{scholarshipApplication}` wildcard conflict (it's a different prefix, so none). Export adds `Grade`, `Certificate Serial`.
- [ ] **Step 4: Run** this file, `tests/Feature/ScholarshipAdmitCardTest.php`, `tests/Feature/AdminRouteMiddlewareTest.php` — Expected: PASS.
- [ ] **Step 5: Commit:** `feat: scholarship winners, certificate serials and public holders list API`

### Task 5: Public form candidate fields (alumni-frontend)

**Files:**
- Create: `src/components/scholarship/ScholarshipExamFields.tsx`
- Modify: `src/types/api.ts` (`Scholarship`: `has_admit_card: boolean`, `exam_title`, `exam_centre`, `exam_subjects: string[] | null`, `exam_instructions`), `src/components/ScholarshipApplicationModal.tsx`, `src/components/ScholarshipApplicationFormPage.tsx`

**Interfaces:**
- Produces: `export interface ExamFieldValues { eiin: string; father_name: string; mother_name: string; date_of_birth: string; gender: '' | 'MALE' | 'FEMALE' | 'OTHER'; photo: File | null }`, `export const emptyExamFields: ExamFieldValues`, `export function ScholarshipExamFields(props: { value: ExamFieldValues; onChange: (v: ExamFieldValues) => void }): JSX.Element`, `export function appendExamFields(fd: FormData, v: ExamFieldValues): void`, `export function missingExamFields(v: ExamFieldValues): string[]` (labels of empty required fields).

- [ ] **Step 1: Implement `ScholarshipExamFields`** using the same input/label/Select components the modal already uses: EIIN (numeric, maxLength 6), Father's name, Mother's name (both with hint `in English, as in school records`), Date of birth (`type="date"`, `max` = today), Gender (Male/Female/Other), Photo (`accept="image/jpeg,image/png"`, preview thumbnail).
- [ ] **Step 2: Wire both forms.** Derive `selected = scholarships.find(s => String(s.id) === form.scholarship_id)`; when `selected?.has_admit_card`: render `ScholarshipExamFields`, mark School name and Class required, block submit with a toast listing `missingExamFields` + missing school/class, and call `appendExamFields`. Add the name hint to the applicant name field too. Remove the Parent/guardian input and its `fd.append`. Reset exam fields on success.
- [ ] **Step 3: Verify:** `npm run lint` and `npm run build` pass; with backend running, submit the modal for an exam scholarship (fields appear, server accepts) and for a non-exam one (fields hidden).
- [ ] **Step 4: Commit:** `feat: candidate fields on scholarship forms for exam scholarships`

### Task 6: Public scholarship holders section (alumni-frontend)

**Files:**
- Create: `src/components/scholarship/ScholarshipHolders.tsx`
- Modify: `src/api/endpoints.ts` (`scholarshipHolders: '/api/scholarship-holders'`), `src/api/client.ts` (`getScholarshipHolders(): Promise<ScholarshipHoldersResponse>`), `src/types/api.ts` (`ScholarshipHolder`, `ScholarshipHolderYear { year: number; holders: ScholarshipHolder[] }`, `ScholarshipHoldersResponse { data: ScholarshipHolderYear[] }`), `src/components/Scholarship.tsx`

**Interfaces:**
- Consumes: `GET /api/scholarship-holders` (Task 4).

- [ ] **Step 1: Build `ScholarshipHolders`**: fetch on mount; render nothing when empty or on error; heading "Scholarship Holders"; newest year expanded, older years as collapsible rows below (follow how past committees are shown on the About pages); per year a responsive table Name / School / Class / Scholarship / Grade (stacked cards on mobile).
- [ ] **Step 2: Place it** on `/scholarship` after the "Scholarship Categories" section, matching the page's section styling.
- [ ] **Step 3: Verify:** `npm run lint`, `npm run build`; with a published winner in the local DB the section shows; with none it's hidden.
- [ ] **Step 4: Commit:** `feat: public scholarship holders list by year`

### Task 7: Admin scholarship exam settings and application details (alumni-admin)

**Files:**
- Modify: `src/types/api.ts` (`Scholarship` + exam fields incl. `exam_year: number | null`, `results_published_on: string | null`; `ScholarshipApplication` + `eiin`, `father_name`, `mother_name`, `date_of_birth`, `gender`, `photo`, `roll_number: number | null`, `scholarship_grade: string | null`, `certificate_serial: number | null`), `src/api/client.ts` (`createScholarship`/`updateScholarship` data types gain the exam fields), `src/pages/ScholarshipsListPage.tsx`, `src/pages/ScholarshipApplicationDetailPage.tsx`, `src/pages/ScholarshipApplicationsListPage.tsx`
- Create: `src/lib/admitCardDefaults.ts`

**Interfaces:**
- Produces: `export const DEFAULT_EXAM_SUBJECTS: string[]` (Bangla, English, Mathematics, Science & ICT, General Knowledge), `export const DEFAULT_EXAM_INSTRUCTIONS: string` (the seven lines verbatim from the spec), `export function formatRollNumber(n: number): string` (`String(n).padStart(4, '0')`).

- [ ] **Step 1: Scholarship dialog.** Add a "Has exam / admit card" switch with the note `Create a new scholarship for each year's exam.`; when on, show Exam title, Exam year (defaults to current year), Exam centre, Subjects (list with add, remove, move up/down), Instructions (textarea, one per line), Results published on (date, optional). Turning it on for a scholarship with empty subjects/instructions pre-fills the defaults. Send the fields in create/update; show 422 errors via `lib/errorHandler.ts`.
- [ ] **Step 2: Application detail + list.** Detail shows Roll No. (formatted, or "—"), EIIN, Father's name, Mother's name, Date of birth (dd/mm/yyyy), Gender, Photo thumbnail link; keeps Parent/guardian when present. List gets Roll No. and Grade columns.
- [ ] **Step 3: Verify:** `npm run lint`, `npm run build`; create an exam scholarship in the UI and see defaults pre-filled and saved.
- [ ] **Step 4: Commit:** `feat: exam settings on scholarships and candidate details in admin`

### Task 8: Admit card PDF (alumni-admin)

**Files:**
- Create: `src/components/admitCard/AdmitCard.tsx`, `src/lib/admitCardGenerator.ts`, `src/assets/logo.jpg` (copy of `alumni-frontend/src/assets/alumni/logo.jpg`)
- Modify: `package.json` (`html2pdf.js` `^0.14.0`), `src/api/endpoints.ts` (`scholarshipApplicationPhoto: (id: number) => \`/api/scholarship-applications/${id}/photo\``), `src/api/client.ts`, `src/pages/ScholarshipApplicationDetailPage.tsx`

**Interfaces:**
- Consumes: types and `formatRollNumber` from Task 7; photo route from Task 3.
- Produces: `apiClient.getScholarshipApplicationPhotoDataUrl(id: number): Promise<string | null>` (blob → data URL via `FileReader`; returns null on 404); `export function AdmitCard(props: { application: ScholarshipApplication; scholarship: Scholarship; photoDataUrl: string | null }): JSX.Element` (root `id="admit-card"`, 210mm × 297mm, inline styles/hex colours only); `export async function generateAdmitCard(application: ScholarshipApplication, scholarship: Scholarship): Promise<void>`.

- [ ] **Step 1: Install** `npm i html2pdf.js@^0.14.0` in alumni-admin (approved dependency per spec).
- [ ] **Step 2: Build `AdmitCard`** following the spec's layout list exactly (logo, gold title block with `scholarship.exam_title`, photo box or "Photo" placeholder, Exam Centre line, Candidate Details with Roll No. first, subjects row from `exam_subjects`, candidate signature line, instructions from `exam_instructions` split on newlines with text before the first `:` bold, three authorization columns with blank lines, blue "ORGANISED BY…" line, fixed footer address/contact, diagonal light-grey "JSSAA" watermark). Empty values render a bottom-bordered blank span. Long values wrap.
- [ ] **Step 3: Build `generateAdmitCard`** modeled on `alumni-frontend/src/lib/certificateGenerator.ts`: off-screen container, `createRoot` render, wait for images, html2pdf with `margin: 0`, `html2canvas: { scale: 2, useCORS: true, backgroundColor: '#ffffff' }`, `jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }`, `pagebreak: { mode: ['avoid-all'] }`, filename `JSSAA_Admit_Card_${formatRollNumber(roll)}.pdf`; always unmount and remove the container. Throw if `roll_number` is null.
- [ ] **Step 4: Detail page button** "Download admit card", shown only when `status === 'APPROVED'`, `scholarship.has_admit_card` and `roll_number` present; loading state while generating; `toast.error` on failure.
- [ ] **Step 5: Verify manually** (backend + admin running): approve an exam application with a photo → PDF downloads as one page, roll shows `0001`, photo appears. Repeat with: a 60-character name and a Bangla name (`মোঃ আব্দুল করিম`) → wraps, conjuncts render correctly, still one page; an application with no photo → "Photo" placeholder; switch the scholarship's exam off → button disappears. `npm run lint`, `npm run build` pass.
- [ ] **Step 6: Commit:** `feat: admit card PDF download for approved exam applications`

### Task 9: Winner marking and scholarship certificate PDF (alumni-admin)

**Files:**
- Create: `src/components/scholarshipCertificate/ScholarshipCertificate.tsx`, `src/lib/scholarshipCertificateGenerator.ts`, `src/lib/pdfFromElement.ts` (shared html2pdf helper extracted from Task 8's generator), `src/components/scholarship/MarkWinnerDialog.tsx`
- Modify: `src/lib/admitCardGenerator.ts` (use the shared helper), `src/api/endpoints.ts`, `src/api/client.ts`, `src/pages/ScholarshipApplicationDetailPage.tsx`

**Interfaces:**
- Consumes: Task 4 routes; Task 7 types and `formatRollNumber`; Task 8 generator.
- Produces: `renderToPdf(element: React.ReactElement, rootId: string, filename: string): Promise<void>` in `pdfFromElement.ts` (off-screen render, image wait, A4 portrait html2pdf, cleanup); client methods `markScholarshipWinner(id: number, grade: string)`, `unmarkScholarshipWinner(id: number)`, `getScholarshipGrades(): Promise<string[]>`; `generateScholarshipCertificate(application: ScholarshipApplication, scholarship: Scholarship): Promise<void>`; pure helpers exported from `ScholarshipCertificate.tsx`: `relationText(gender: string | null): 'son of' | 'daughter of' | 'son/daughter of'`, `pronounText(gender: string | null): 'him' | 'her' | 'him/her'`, `withHonorific(prefix: 'Mr.' | 'Mrs.', name: string): string` (returns name unchanged when it starts, case-insensitively, with Md, Md., Mr, Mr., Mohammad for Mr.; Mst, Mst., Most., Mrs, Mrs., Mosammat for Mrs.; else `${prefix} ${name}`).

- [ ] **Step 1: Extract `renderToPdf`** from Task 8's generator; `generateAdmitCard` calls it; re-check one admit card still downloads.
- [ ] **Step 2: `MarkWinnerDialog`**: grade input with `<datalist>` from `getScholarshipGrades()`, Save calls `markScholarshipWinner`, updates the page's application state. Detail page shows, for approved exam applications with a roll: **Mark as winner**, or for winners the grade + `Sl. No. <serial>` with **Change grade** and **Remove winner** (confirm dialog).
- [ ] **Step 3: Build `ScholarshipCertificate`** following the spec's Part 2 sketch: logo, "JAHAPUR SECONDARY SCHOOL ALUMNI ASSOCIATION", "JAHAPUR, BABUGANJ, BARISAL", "ESTD-2025", `exam_title`, "CERTIFICATE", Sl. No. (`formatRollNumber(certificate_serial)`) left and `Registration No.: <roll>/<exam_year>` right, body paragraph using the helpers, "We wish <pronoun> ever success in life.", three signature columns (Convenor / Sub-committee of JSSAA, Secretary General / JSSAA, President / JSSAA) with blank lines above, `Date of publication of Results: <dd/mm/yyyy>`; blanks as underlined spaces.
- [ ] **Step 4: Download button** "Download certificate" on winners only; filename `JSSAA_Scholarship_Certificate_${formatRollNumber(serial)}.pdf`; loading state, `toast.error` on failure.
- [ ] **Step 5: Verify manually:** mark a male winner whose father is "Md. Karim" → certificate reads "son of Md. Karim" (no "Mr."), "him"; a female winner → "daughter of", "her"; no results date → blank line; Bangla name renders; one page. Remove winner → buttons revert; re-mark → same Sl. No. `npm run lint`, `npm run build` pass.
- [ ] **Step 6: Commit:** `feat: mark scholarship winners and download their certificate`

### Task 10: Wrap-up

- [ ] **Step 1:** Full backend suite `php artisan test --compact` — Expected: all pass.
- [ ] **Step 2:** Update the memory note: prod needs `php artisan migrate` (4 migrations) and all three apps deployed together.
- [ ] **Step 3:** Merge `feature/admit-card` into `master` in each repo only when the user asks; do not push.
