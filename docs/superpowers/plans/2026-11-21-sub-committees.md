# Organising Committee & Sub-Committees Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Admins manage the Organising Committee and 9 sub-committees per committee term; the public sees each
committee on its own tab under a new "Committees" header menu.

**Architecture:** One table `sub_committee_members` keyed by `committee_term_id` + `committee` (a fixed enum).
One public index endpoint (OptionalSanctumAuth) serves both the public site and admin; `remarks` is included only
for super admins. Admin gets one page component routed per committee and a grouped sidebar; term copy/delete in
`CommitteeTermController` learns about the new rows.

**Tech Stack:** Laravel 12 / PHP 8.3 / PostgreSQL / Pest 4 / maatwebsite-excel; React 19 + React Router 7
(admin, Tailwind v3); React 19 + TanStack Router (frontend, Tailwind v4).

**Spec:** `alumni-backend/docs/superpowers/specs/2026-11-21-data-lists-design.md` — Part 1 and the Navigation
section only.

## Global Constraints

- Branch `feature/sub-committees` in each of `alumni-backend`, `alumni-admin`, `alumni-frontend` (separate git
  repos). Commit messages carry **no** `Co-Authored-By` trailer (user's global rule).
- Backend conventions: curly braces, explicit return types, PHPDoc over inline comments, enum cases TitleCase,
  inline `isSuperAdmin()` check at the top of every admin action **and** the route inside the `super_admin` group,
  FormRequests `authorize()` return `true`, `vendor/bin/pint --dirty` before each backend commit.
- Tests: `php artisan test --compact <file>` against the `alumni_test` DB.
- Frontend API changes always touch `src/api/client.ts`, `src/api/endpoints.ts`, `src/types/api.ts`.
- Multipart updates are POSTed with `_method=PUT`.
- Photos: `jpg,jpeg,png`, max 5120 KB, stored on the public disk under `committees/sub-committees/`; replacing or
  deleting a row deletes its old file.
- `remarks` is admin-only; mobile number is public.
- The site theme redefines Tailwind `gray-*` as near-white in alumni-frontend: use explicit black/hex for text.
- Local DB `alumni_prod` is a production copy with real PII: back it up before migrating.
- Reorder UI is up/down arrows like `ProgramsListPage` (the spec says "drag reorder"; arrows are the existing
  admin pattern and need no new dependency).

## Review Focus

1. **`POST /api/sub-committees/reorder` swallowed by the update route** (`match(['put','post'], '/sub-committees/{subCommitteeMember}')`) — reorder must reach `reorder`. Test in Task 2.
2. **Remarks leaking to the public** — an anonymous or member request must not have a `remarks` key at all. Test in Task 1.
3. **Stale reorder list** (a row added in another tab, or ids from a different committee/term) — 422, order untouched. Test in Task 2.
4. **Unknown committee slug** — API 422; admin and public pages fall back to the Organising Committee instead of a blank page. Test in Task 1 (API); Tasks 5 and 7 handle the UI.
5. **No terms, or today in a gap between terms** — API returns `{ term: null, data: [] }` (or the latest started term per `CommitteeTerm::current()`); admin "Add" disabled when no term. Test in Task 1.

---

### Task 1: Enum, table, model, public index

**Files:**
- Create: `alumni-backend/app/Enums/SubCommittee.php`
- Create: `alumni-backend/database/migrations/2026_11_21_100000_create_sub_committee_members_table.php`
- Create: `alumni-backend/app/Models/SubCommitteeMember.php`
- Create: `alumni-backend/database/factories/SubCommitteeMemberFactory.php`
- Create: `alumni-backend/app/Http/Resources/Api/SubCommitteeMemberResource.php`
- Create: `alumni-backend/app/Http/Requests/Api/IndexSubCommitteeMembersRequest.php`
- Create: `alumni-backend/app/Http/Controllers/Api/SubCommitteeMemberController.php` (`index` only in this task)
- Modify: `alumni-backend/app/Models/CommitteeTerm.php` (add relation)
- Modify: `alumni-backend/routes/api.php` (public route next to `/about/advisory-body`)
- Test: `alumni-backend/tests/Feature/SubCommitteeTest.php`

**Interfaces:**
- Produces: `enum App\Enums\SubCommittee: string` with these cases/values/labels (label via `label(): string`):

  | Case | Value (URL slug) | `label()` |
  |---|---|---|
  | `Organising` | `organising` | Organising Committee |
  | `EducationTechnologyResearch` | `education-technology-research` | Education, Technology & Research Affairs Sub-Committee |
  | `Sports` | `sports` | Sports Affairs Sub-Committee |
  | `HealthTreatment` | `health-treatment` | Health & Treatment Affairs Sub-Committee |
  | `CareerEmployment` | `career-employment` | Career & Employment Affairs Sub-Committee |
  | `MemberRegistration` | `member-registration` | Member Registration Affairs Sub-Committee |
  | `TaxVatBankEconomic` | `tax-vat-bank-economic` | Tax, VAT, Bank & Economic Affairs Sub-Committee |
  | `International` | `international` | International Affairs Sub-Committee |
  | `Women` | `women` | Women Affairs Sub-Committee |
  | `SocialWelfare` | `social-welfare` | Social Welfare Affairs Sub-Committee |

- Produces: table `sub_committee_members`: `id`, `committee_term_id` (FK `committee_terms`, cascadeOnDelete),
  `committee` string(50), `name` string, `photo` string nullable, `ssc_batch` unsignedSmallInteger nullable,
  `village` string nullable, `designation` string nullable, `mobile_number` string(20) nullable, `duties` text
  nullable, `occupation` string nullable, `remarks` text nullable, `sort_order` unsignedInteger default 0,
  timestamps; index `(committee_term_id, committee, sort_order)`.
- Produces: `SubCommitteeMember` model, `committee` cast to `SubCommittee`, `term(): BelongsTo` (FK
  `committee_term_id`); `CommitteeTerm::subCommitteeMembers(): HasMany`.
- Produces: `GET /api/sub-committees?committee=<slug>&term=<id>&search=<text>` (OptionalSanctumAuth) →
  `{ term: CommitteeTermResource|null, data: SubCommitteeMemberResource[] }`, rows ordered `sort_order, id`.
  `committee` required (`Rule::enum(SubCommittee::class)`), `term` nullable integer, `search` nullable string max 100.
  Term resolved with `CommitteeTerm::forRoster($term, isSuperAdmin)` exactly like `AdvisoryBodyMemberController::index`.
  `search` matches name, mobile_number, village, designation case-insensitively (`LOWER(col) LIKE`).
- Produces: `SubCommitteeMemberResource` keys: `id, committee_term_id, committee, name, photo` (URL or null)`,
  ssc_batch, village, designation, mobile_number, duties, occupation, sort_order, created_at, updated_at`, plus
  `remarks` only when `$request->user()?->isSuperAdmin()` (use `$this->when(...)` so the key is absent otherwise).

- [ ] **Step 1: Create branches**

```bash
cd alumni-backend && git checkout -b feature/sub-committees
cd ../alumni-admin && git checkout -b feature/sub-committees
cd ../alumni-frontend && git checkout -b feature/sub-committees
```

- [ ] **Step 2: Write the failing tests** in `tests/Feature/SubCommitteeTest.php` (`uses(RefreshDatabase::class)`;
  `beforeEach`: `travelTo('2027-06-01')`, a current term 2026-01-07→2029-01-06, a past term 2023-01-07→2026-01-06,
  an upcoming term 2029-01-07→2032-01-06):
  - `it('lists the current term of one committee in sort order')` — rows: Sports/current "B" sort 2, Sports/current "A" sort 1, Women/current "W", Sports/past "Old". `GET /api/sub-committees?committee=sports` → `term.id` = current, `data.*.name` = `['A','B']`.
  - `it('lists a past term by id and hides upcoming terms from the public')` — `?committee=sports&term={past}` → `['Old']`; `term={upcoming}` → 404 anonymous, 200 for super admin.
  - `it('hides remarks from the public and members but shows them to super admins')` — row with `remarks => 'internal'`; anonymous and member responses: `assertJsonMissingPath('data.0.remarks')`; super admin: `assertJsonPath('data.0.remarks', 'internal')`.
  - `it('rejects a missing or unknown committee')` — no `committee` → 422 `committee`; `committee=nope` → 422.
  - `it('searches name, mobile, village and designation')` — rows name "Rahim", village "Jahapur", mobile "01711", designation "Convener"; `search=JAHA` → only the Jahapur row; `search=conv` → only the Convener row.
  - `it('returns no term when none has started')` — delete all terms; `?committee=sports` → `term` null, `data` `[]`.

- [ ] **Step 3: Run to verify failure**

Run: `php artisan test --compact tests/Feature/SubCommitteeTest.php`
Expected: FAIL (route/table missing).

- [ ] **Step 4: Implement enum, migration, model, factory, relation, resource, index request, controller `index(IndexSubCommitteeMembersRequest $request): JsonResponse`, route**

Factory default: `committee_term_id => CommitteeTerm::factory()`, `committee => SubCommittee::Sports`, `name`,
optional `designation`, `village`, `mobile_number => numerify('01#########')`, `sort_order` 0–100.
Route: `Route::get('/sub-committees', [SubCommitteeMemberController::class, 'index'])->middleware(OptionalSanctumAuth::class);`

- [ ] **Step 5: Run to verify pass**

Run: `php artisan test --compact tests/Feature/SubCommitteeTest.php`
Expected: PASS (6 tests).

- [ ] **Step 6: Pint and commit**

```bash
vendor/bin/pint --dirty
git add app/Enums/SubCommittee.php app/Models database routes/api.php app/Http tests/Feature/SubCommitteeTest.php
git commit -m "feat: sub-committee members table and public roster endpoint"
```

---

### Task 2: Admin create / update / delete / reorder / export

**Files:**
- Create: `alumni-backend/app/Http/Requests/Api/StoreSubCommitteeMemberRequest.php`
- Create: `alumni-backend/app/Http/Requests/Api/UpdateSubCommitteeMemberRequest.php`
- Create: `alumni-backend/app/Http/Requests/Api/ReorderSubCommitteeMembersRequest.php`
- Create: `alumni-backend/app/Exports/SubCommitteeMembersExport.php`
- Modify: `alumni-backend/app/Http/Controllers/Api/SubCommitteeMemberController.php`
- Modify: `alumni-backend/routes/api.php`
- Modify: `alumni-backend/tests/Feature/ExcelExportTest.php` (dataset row)
- Test: `alumni-backend/tests/Feature/SubCommitteeTest.php`

**Interfaces:**
- Consumes: Task 1 model, enum, resource, the index's search/term filtering (extract a private
  `filteredQuery(SubCommittee $committee, ?int $termId, ?string $search): Builder` shared by `index` and `export`).
- Produces (all in the `super_admin` group, plus inline check):
  - `POST /api/sub-committees` (multipart) — rules: `committee_term_id` required exists; `committee` required enum;
    `name` required string max 255; `designation`, `village`, `occupation` nullable string max 255;
    `mobile_number` nullable string max 20; `ssc_batch` nullable integer between 1900 and 2100; `duties`, `remarks`
    nullable string max 5000; `photo` nullable file mimes jpg,jpeg,png max 5120. New row's `sort_order` = current max
    for that term+committee + 1. 201 with resource.
  - `PUT|POST /api/sub-committees/{subCommitteeMember}` — same rules as store minus `committee_term_id` and
    `committee` (a row never moves; extra input is ignored because only validated data is used). New photo deletes
    the old file. Route constrained `->whereNumber('subCommitteeMember')`.
  - `DELETE /api/sub-committees/{subCommitteeMember}` — deletes photo file, 204. `whereNumber` too.
  - `POST /api/sub-committees/reorder` — body `{ committee_term_id, committee, ids: int[] }`; `after()` hook: ids must
    be exactly the set of row ids of that term+committee (same idea as `ReorderProgramsRequest::after`), else 422 on
    `ids`. Sets `sort_order = index + 1` in a transaction; returns `{ data: resource[] }` in new order.
  - `GET /api/sub-committees/export?committee=&term=&search=` in the top "Admin Excel exports" group; `committee`
    optional here (absent = all committees, ordered by term, committee, sort_order). File
    `sub-committees-YYYY-MM-DD.xlsx`. Columns: ID, Term, Committee (label), Sort Order, Name, Designation, SSC Batch,
    Village, Mobile, Occupation, Duties, Remarks, Photo (via `fileUrl`).

- [ ] **Step 1: Write the failing tests** (append to `SubCommitteeTest.php`):
  - `it('lets a super admin add a member with a photo at the end of the list')` — `Storage::fake('public')`, existing Sports/current row sort 4; POST with `UploadedFile::fake()->image('p.jpg')` → 201, `sort_order` 5, file exists under `committees/sub-committees/`.
  - `it('forbids members from changing sub-committees')` — member POST → 403.
  - `it('validates the ssc batch range and the committee')` — `ssc_batch` 1899 → 422; `committee` `nope` → 422.
  - `it('updates a member, replaces the photo and never moves the row')` — PUT via POST `_method=PUT` with `committee=women`, new photo → old file gone, `committee` still `sports`.
  - `it('deletes a member and its photo')`.
  - `it('reorders one committee of one term')` — three rows; `POST /api/sub-committees/reorder` with reversed ids → 200, `data.*.id` reversed, DB sort_order 1..3.
  - `it('rejects a stale or foreign reorder list')` — ids missing one row → 422; ids including a Women row → 422; order unchanged.
  - `it('exports the shown committee and term with remarks')` — `Excel::fake()`; GET export with `committee=sports&term={current}` as super admin; `Excel::assertDownloaded(...)` and with `exportRows()` assert names are only the current Sports rows and `Remarks` column present.
  - In `ExcelExportTest.php` dataset add `'sub-committees' => ['/api/sub-committees/export', 'sub-committees'],`.

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test --compact tests/Feature/SubCommitteeTest.php tests/Feature/ExcelExportTest.php`
Expected: new tests FAIL (404/405).

- [ ] **Step 3: Implement requests, controller actions `store`, `update`, `destroy`, `reorder`, `export`, export class, routes**

Photo storing follows `AdvisoryBodyMemberController` (`'photo_'.Str::random(20).'.'.ext` via `storeAs`). Register
`reorder` before the `{subCommitteeMember}` routes and keep `whereNumber` on them.

- [ ] **Step 4: Run to verify pass, including the route guard test**

Run: `php artisan test --compact tests/Feature/SubCommitteeTest.php tests/Feature/ExcelExportTest.php tests/Feature/AdminRouteMiddlewareTest.php`
Expected: PASS.

- [ ] **Step 5: Pint and commit**

```bash
vendor/bin/pint --dirty
git add app routes tests
git commit -m "feat: admin CRUD, reorder and Excel export for sub-committees"
```

---

### Task 3: Term copy and term delete include sub-committees

**Files:**
- Modify: `alumni-backend/app/Http/Controllers/Api/CommitteeTermController.php` (`store`, `copyCommittees`, `destroy`)
- Modify: `alumni-backend/app/Http/Requests/Api/StoreCommitteeTermRequest.php`
- Test: `alumni-backend/tests/Feature/CommitteeTermCopyTest.php`, `alumni-backend/tests/Feature/CommitteeTermTest.php`

**Interfaces:**
- Consumes: `CommitteeTerm::subCommitteeMembers()`.
- Produces: request flag `copy_sub_committees` (`sometimes|boolean`); `copyCommittees(CommitteeTerm $from, CommitteeTerm $to, bool $executive, bool $advisory, bool $subCommittees): void` copies every sub-committee row (all 10 committees, same `committee`, `sort_order`, text fields) with its photo duplicated via `duplicateFile(..., 'photo')`. `destroy` adds the term's sub-committee photos to `$files`.

- [ ] **Step 1: Write the failing tests**
  - `CommitteeTermCopyTest`: `it('copies sub-committees with their own photo files')` — source has Sports row with photo `committees/sub-committees/photo_s.jpg` and a Women row; new term with `copy_sub_committees => true` → 2 rows in the new term, committees preserved, photo path differs and both files exist.
  - `CommitteeTermCopyTest`: `it('copies no sub-committees unless asked')` — flag omitted → 0 rows.
  - `CommitteeTermTest`: `it('deletes sub-committee photos with the term')` — term without self-declarations, Sports row with a stored photo; DELETE term → 204, row gone (cascade), file gone.

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test --compact tests/Feature/CommitteeTermCopyTest.php tests/Feature/CommitteeTermTest.php`
Expected: the 3 new tests FAIL.

- [ ] **Step 3: Implement** the flag, the copy branch and the delete file list.

- [ ] **Step 4: Run the whole backend suite**

Run: `php artisan test --compact`
Expected: PASS.

- [ ] **Step 5: Pint and commit**

```bash
vendor/bin/pint --dirty
git add app tests
git commit -m "feat: copy and clean up sub-committees with committee terms"
```

- [ ] **Step 6: Back up and migrate the local production copy**

```bash
pg_dump -Fc -h 127.0.0.1 -U postgres alumni_prod -f ../db-backups/alumni_prod-before-sub-committees-$(date +%Y%m%d-%H%M).dump
php artisan migrate
```
Expected: one migration `2026_11_21_100000_create_sub_committee_members_table` ran.

---

### Task 4: Admin — API layer and grouped sidebar

**Files:**
- Modify: `alumni-admin/src/types/api.ts`, `alumni-admin/src/api/endpoints.ts`, `alumni-admin/src/api/client.ts`
- Create: `alumni-admin/src/lib/subCommittees.ts`
- Modify: `alumni-admin/src/components/Sidebar.tsx`

**Interfaces:**
- Produces (types): `type SubCommitteeSlug = 'organising' | 'education-technology-research' | 'sports' | 'health-treatment' | 'career-employment' | 'member-registration' | 'tax-vat-bank-economic' | 'international' | 'women' | 'social-welfare'`; `interface SubCommitteeMember { id; committee_term_id; committee: SubCommitteeSlug; name; photo: string|null; ssc_batch: number|null; village; designation; mobile_number; duties; occupation; remarks?: string|null; sort_order; created_at; updated_at }`; `CommitteeTermInput` gains `copy_sub_committees?: boolean`.
- Produces (lib): `SUB_COMMITTEES: ReadonlyArray<{ slug: SubCommitteeSlug; label: string; shortLabel: string }>` in the enum order with Task 1's labels; `shortLabel` drops " Sub-Committee"/" Affairs" for the sidebar (e.g. "Sports", "Organising Committee"); `findSubCommittee(slug: string | undefined)` returns the entry or `undefined`.
- Produces (endpoints): `subCommittees`, `subCommitteeMember(id)`, `subCommitteesReorder`, `exports.subCommittees`.
- Produces (client): `getSubCommittee(committee: SubCommitteeSlug, termId: number, search?: string): Promise<TermRoster<SubCommitteeMember>>`, `createSubCommitteeMember(data: FormData)`, `updateSubCommitteeMember(id: number, data: FormData)` (sets `_method=PUT`), `deleteSubCommitteeMember(id: number)`, `reorderSubCommitteeMembers(termId: number, committee: SubCommitteeSlug, ids: number[]): Promise<{ data: SubCommitteeMember[] }>`.
- Sidebar: the existing bordered "about" block becomes a collapsible **Committees** group (button with chevron;
  open by default when the current path starts with `/about/committee-terms`, `/about/executive-committee`,
  `/about/convening-committee`, `/about/advisory-body` or `/committees/`; otherwise remembers toggle state for the
  session in component state). Contents in order: Committee Terms, Executive Committee, Advisory Body, Founding
  Convening Committee, then one link per `SUB_COMMITTEES` entry to `/committees/<slug>` (`shortLabel`). Honor Board,
  Batch Representatives, Programs, Constitution, Site Settings stay as ungrouped links after the group.

- [ ] **Step 1: Implement types, endpoints, client methods, `lib/subCommittees.ts`, sidebar group**

- [ ] **Step 2: Verify**

Run: `cd alumni-admin && npm run lint && npm run build`
Expected: no errors.

- [ ] **Step 3: Commit**

```bash
git add src && git commit -m "feat: sub-committee API client and grouped committees sidebar"
```

---

### Task 5: Admin — sub-committee page and term-copy checkbox

**Files:**
- Create: `alumni-admin/src/hooks/useSubCommittee.ts`
- Create: `alumni-admin/src/pages/SubCommitteeListPage.tsx`
- Modify: `alumni-admin/src/App.tsx` (route `committees/:committee`)
- Modify: `alumni-admin/src/pages/CommitteeTermsListPage.tsx`

**Interfaces:**
- Consumes: Task 4 client, `SUB_COMMITTEES`, `findSubCommittee`, existing `useCommitteeTerms`, `TermSelect`, `ExportExcelButton`.
- Produces: `useSubCommittee(committee: SubCommitteeSlug, termId: number | null, search: string): { items, loading, error, refetch }` — same shape and empty-term behaviour as `useAdvisoryBody`.

Page behaviour (model the layout on `AdvisoryBodyListPage.tsx`):
- Unknown `:committee` → `<Navigate to="/committees/organising" replace />`.
- Header: committee label, `TermSelect` (default current term), search input (300 ms debounce), `ExportExcelButton` with `endpoint={endpoints.exports.subCommittees}`, `filePrefix="sub-committees"`, `params={{ committee, term: termId ?? undefined, search: search || undefined }}`, Add button disabled when `termId == null`.
- Table columns: S/I (position), Photo, Name, Designation, SSC Batch, Village, Mobile, Actions (up/down arrows like `ProgramsListPage`, Edit, Delete). Arrows are disabled while a search is active (reorder needs the full list).
- Dialog fields: Name*, Designation, SSC Batch (number), Village, Mobile, Occupation with institute/workplace, Duties & responsibilities (textarea), Remarks (textarea, hint "Admin only — not shown on the website"), Photo with preview. Sends `FormData`; create also sends `committee_term_id` and `committee`.
- Term dialog in `CommitteeTermsListPage`: add a third "Copy sub-committees" checkbox (default checked) next to the executive/advisory ones and send `copy_sub_committees`.

- [ ] **Step 1: Implement hook, page, route, checkbox**

- [ ] **Step 2: Verify**

Run: `npm run lint && npm run build`
Expected: no errors.

- [ ] **Step 3: Manual check against the local API** (`php artisan serve`, `npm run dev`): open `/committees/sports`, add a member with a small photo, edit, move up/down, search, export, open `/committees/nope` (redirects to Organising).

- [ ] **Step 4: Commit**

```bash
git add src && git commit -m "feat: admin pages for the organising committee and sub-committees"
```

---

### Task 6: Public site — API layer and Committees header menu

**Files:**
- Modify: `alumni-frontend/src/types/api.ts`, `alumni-frontend/src/api/endpoints.ts`, `alumni-frontend/src/api/client.ts`
- Create: `alumni-frontend/src/lib/subCommittees.ts`
- Create: `alumni-frontend/tests/subCommittees.test.ts`
- Modify: `alumni-frontend/src/components/Header.tsx`

**Interfaces:**
- Produces: same `SubCommitteeSlug`, `SubCommitteeMember` (without `remarks`) types and `SUB_COMMITTEES` / `findSubCommittee` as Task 4 (copy the list; labels and slugs identical); `getSubCommittee(committee: SubCommitteeSlug, term?: number): Promise<TermRoster<SubCommitteeMember>>`.
- Header: replace `hasDropdown: true` + the single `aboutMenuItems` with a `menu` array per nav item (desktop and mobile render whichever item has `menu`). New item **Committees** placed right after About, menu: Executive Members `/about/executive-members`, Advisory Body `/about/advisory-body`, Founding Convening Committee `/about/convening-committee`, Sub-Committees `/committees/sub-committees/organising`. Those three About entries are removed from About; their URLs do not change.

- [ ] **Step 1: Write the failing test** `tests/subCommittees.test.ts` (node:test):
  - `findSubCommittee('sports')?.label === 'Sports Affairs Sub-Committee'`
  - `findSubCommittee('nope') === undefined` and `findSubCommittee(undefined) === undefined`
  - `SUB_COMMITTEES.length === 10`, first slug `organising`, slugs unique.

- [ ] **Step 2: Run to verify failure**

Run: `cd alumni-frontend && npm test`
Expected: FAIL (module not found).

- [ ] **Step 3: Implement lib, types, endpoint, client method, header menu**

- [ ] **Step 4: Verify**

Run: `npm test && npm run lint && npm run build`
Expected: PASS / no errors.

- [ ] **Step 5: Commit**

```bash
git add src tests && git commit -m "feat: committees header menu and sub-committee API client"
```

---

### Task 7: Public site — Sub-Committees page with tabs

**Files:**
- Create: `alumni-frontend/src/components/SubCommittees.tsx`
- Modify: `alumni-frontend/src/components/PreviousCommittees.tsx`
- Modify: `alumni-frontend/src/router.tsx`

**Interfaces:**
- Consumes: Task 6 client/lib, `PreviousCommittees`.
- Routes: `/committees/sub-committees/$committee` with `validateSearch` `{ term?: number }` (same parsing as `advisoryBodyRoute`); `/committees/sub-committees` and unknown slugs redirect to `/committees/sub-committees/organising` (TanStack `redirect` in `beforeLoad`).
- `PreviousCommittees` gains an optional way to link to a parameterised route: replace `basePath` union with props `to: string` + optional `params?: Record<string, string>` (update the two existing call sites; links keep `search={{ term: t.id }}`).
- Component `SubCommittees({ committee, term }: { committee: SubCommitteeSlug; term?: number })`:
  - Same loading / stale-response / error / empty / no-term handling as `AdvisoryBody.tsx`.
  - Tab bar of all 10 committees as `<Link>`s (`shortLabel`), active tab highlighted, horizontally scrollable on phones, switching tab keeps no `term` (shows current).
  - Title: committee label + term label; "← Current committee" link on past terms.
  - Cards like `AdvisoryBody`: photo/initial, name, designation, "SSC <batch>" when set, village, occupation, mobile (`tel:` link), duties (whitespace preserved, `text-sm`).
  - `PreviousCommittees` at the bottom linking to the same committee for other terms.

- [ ] **Step 1: Implement route, component, `PreviousCommittees` change**

- [ ] **Step 2: Verify**

Run: `npm test && npm run lint && npm run build`
Expected: PASS / no errors.

- [ ] **Step 3: Commit**

```bash
git add src && git commit -m "feat: public sub-committees page with a tab per committee"
```

---

### Task 8: End-to-end check

**Files:**
- Create: `C:\Users\Tushar\playwright-scripts\sub-committees-e2e.mjs`

- [ ] **Step 1: Write the script** (real Chrome, `channel: 'chrome'`; backend `php artisan serve`, admin and frontend dev servers): log into admin as a super admin, open `/committees/sports`, add "E2E Convener" (designation Convener, SSC batch 2005, village Jahapur, remarks "secret", photo < 60 KB — local `php artisan serve` stalls larger responses), move it to the top, export (download completes); on the public site open the header **Committees → Sub-Committees**, click the **Sports** tab, assert "E2E Convener", "SSC 2005" visible and "secret" absent; open `/committees/sub-committees/nope` and assert it lands on Organising; then delete the row in admin.

- [ ] **Step 2: Run it**

Run: `cd C:\Users\Tushar\playwright-scripts && node sub-committees-e2e.mjs`
Expected: every step prints OK, exit code 0.

- [ ] **Step 3: Final full backend run**

Run: `cd alumni-backend && php artisan test --compact`
Expected: PASS.

- [ ] **Step 4: Commit the spec and plan on the backend branch**

```bash
git add docs/superpowers/specs/2026-11-21-data-lists-design.md docs/superpowers/plans/2026-11-21-sub-committees.md
git commit -m "docs: data lists design and sub-committees plan"
```

Deploy note for the final report: backend first (`php artisan migrate` — 1 migration), then admin and frontend
together (the header menu and new routes depend on the new endpoint).
