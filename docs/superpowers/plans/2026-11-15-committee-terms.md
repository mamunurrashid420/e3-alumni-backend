# Committees by Term Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Executive committee and advisory body are grouped into dated terms with a public archive. Self-declarations belong to the current term, and approving one adds the member to that term's committee. Certificates print the President and Secretary General in office on the issued-on date.

**Architecture:** Backend: a new `committee_terms` table and `CommitteeTerm` model hold the "current term" and "open for declarations" rules. A new `executive_committee_members` table holds each term's roster, either linked to an account or typed by hand. `advisory_body_members` and `self_declarations` gain a term column. A small `CertificateSignatories` service answers "who held this post on this date". One data migration moves today's data into the first term. Admin gets two new pages (Committee Terms, Executive Committee) and term pickers on two existing pages. The public site shows the current term with a "Previous committees" list, and the certificate fetches its signatories.

**Tech Stack:** Laravel 12, PHP 8.3, Pest 4, PostgreSQL, maatwebsite/excel; React 19 + TypeScript: alumni-frontend (TanStack Router, code-based, Tailwind v4) and alumni-admin (React Router 7, hand-written hooks, Tailwind v3).

**Spec:** `alumni-backend/docs/superpowers/specs/2026-11-15-committee-terms-design.md`

## Global Constraints

- Three separate git repos: `alumni-backend/`, `alumni-admin/`, `alumni-frontend/`, all on `master`. Before Task 1, create branch `committee-terms` in each repo (`git checkout -b committee-terms`). Commit inside the repo you changed. **No `Co-Authored-By` trailer** (user's global rule). Don't push.
- Backend conventions: curly braces always, explicit return types, constructor promotion, PHPDoc over inline comments, enum cases TitleCase. Run `vendor/bin/pint --dirty` before every backend commit. Run tests with `php artisan test --compact <file>`.
- Every new signed-in route is either in a `super_admin` group or listed in `MEMBER_ROUTES` in `tests/Feature/AdminRouteMiddlewareTest.php`. Every admin action also starts with `if (! $request->user() || ! $request->user()->isSuperAdmin()) { abort(403, 'Forbidden.'); }`.
- Export routes go in the top `['auth:sanctum', 'super_admin']` group in `routes/api.php` (lines 31–50) so `export` isn't captured by a `{model}` route.
- Uploaded files use `Storage::disk('public')`, named `'<prefix>_'.Str::random(20).'.'.$ext` like the sibling controllers. Resources turn paths into URLs with `Storage::disk('public')->url()`.
- **"Today"** on the backend is `today()` in the app timezone (UTC). One exception: the certificate date is the member's `created_at` converted to `Asia/Dhaka`, because that is the date the browser prints.
- **Post names** are matched by exact `member_types.name`: `'President'` and `'Secretary General'`.
- Copy that the spec pins, used verbatim:
  - Filing refused when no term contains today: `Self-declarations for the next committee are not open yet.`
  - Term deletion refused: `This term has self-declarations and can't be deleted.`
  - Signature on the wrong post: `A signature can only be added for the President or Secretary General.`
  - Admin approve confirmation: `This adds {name} to the {term} executive committee as {post}.`
- Both React apps: when adding an endpoint, update `src/api/endpoints.ts`, `src/api/client.ts` and `src/types/api.ts` together. Multipart updates POST `FormData` with `_method=PUT`. Neither app has tests. Verify with `npm run lint` and `npm run build`, and both must pass with no new errors.
- No payment details or leadership names hard-coded in the frontend. The certificate's two hard-coded names are removed in Task 15.

## Review Focus

1. **Certificate date across midnight in Dhaka.** A member approved at 02:00 Dhaka time has a UTC `created_at` on the previous day. The printed date and the signatory lookup must use the same (Dhaka) date. Test in Task 8.
2. **Editing a term's dates.** Entries that ran the full term must follow the new dates, and the rest are clamped inside them. Otherwise one date change leaves 45 entries outside their term. Test in Task 2.
3. **A non-admin asking for an upcoming term by id** (`?term=` on either public roster) gets 404, so a committee can't be seen before its start date. Test in Task 4.
4. **Signature images never reach public responses.** The public roster omits `signature`. Only the signed-in member's own certificate endpoint returns signatures. Test in Task 4.
5. **Deleting the member account of a past President** must keep the certificate name for members issued in his term. Test in Task 7.

---

### Task 1: Schema, models and term rules

**Files:**
- Create: `database/migrations/2026_11_15_100000_create_committee_terms_table.php`
- Create: `database/migrations/2026_11_15_100001_update_member_types_for_committee_terms.php`
- Create: `database/migrations/2026_11_15_100002_create_executive_committee_members_table.php`
- Create: `database/migrations/2026_11_15_100003_add_committee_term_id_to_advisory_body_members_and_self_declarations.php`
- Create: `app/Models/CommitteeTerm.php`, `app/Models/ExecutiveCommitteeMember.php`
- Create: `database/factories/CommitteeTermFactory.php`, `database/factories/ExecutiveCommitteeMemberFactory.php`
- Modify: `app/Models/AdvisoryBodyMember.php`, `app/Models/SelfDeclaration.php`, `app/Models/MemberType.php`, `app/Models/User.php`, `database/factories/AdvisoryBodyMemberFactory.php`, `database/seeders/MemberTypeSeeder.php`
- Test: `tests/Feature/CommitteeTermModelTest.php`

**Interfaces:**
- Produces:
  - Table `committee_terms`: `id`, `label` string(100), `starts_on` date, `ends_on` date, timestamps. Index on `starts_on`.
  - Table `executive_committee_members`: `id`, `committee_term_id` FK cascadeOnDelete, `user_id` nullable FK nullOnDelete, `member_type_id` FK restrictOnDelete, `name` / `profession` / `institute` nullable string, `photo` nullable string, `served_from` date, `served_to` date, `show_in_archive` boolean default true, `signature` nullable string, `sort_order` unsignedInteger default 0, timestamps. Index on (`committee_term_id`, `sort_order`).
  - `advisory_body_members.committee_term_id`: **nullable** FK cascadeOnDelete. `self_declarations.committee_term_id`: **nullable** FK restrictOnDelete. *(Ruling: nullable in the database so the Task 9 data migration can be tested against rows that exist before it runs. Code requires the column on every new row.)*
  - Member types migration: `UPDATE name 'Co-Treasurer' → 'Associate Treasurer'` and insert `'Executive Member'` if missing. `down()` reverses both, deleting 'Executive Member' only if no `executive_committee_members` or `self_declarations` row uses it. `MemberTypeSeeder`: same two changes, with 'Executive Member' last.
  - `MemberType::PRESIDENT = 'President'`, `MemberType::SECRETARY_GENERAL = 'Secretary General'`, `MemberType::isSignatoryPost(): bool`.
  - `CommitteeTerm`: fillable `label`, `starts_on`, `ends_on`; casts both dates `date`. Relations: `executiveMembers(): HasMany` (ordered `sort_order`, `id`), `advisoryMembers(): HasMany`, `selfDeclarations(): HasMany`. Methods:
    - `static current(): ?self`: the term containing today, else the started term with the latest `starts_on`, else null.
    - `static openForDeclarations(): ?self`: the term containing today, else null.
    - `scopeStarted(Builder $q): void`: `starts_on <= today`.
    - `static overlapping(string $startsOn, string $endsOn, ?int $ignoreId = null): ?self`: the first term whose range intersects [startsOn, endsOn] inclusive.
    - `containsToday(): bool`, `hasEnded(): bool` (`ends_on < today`), `hasStarted(): bool`.
  - `ExecutiveCommitteeMember`: fillable = every column above except id/timestamps. Casts `served_from` / `served_to` `date`, `show_in_archive` `boolean`. Relations `term(): BelongsTo` (`committee_term_id`), `user(): BelongsTo`, `memberType(): BelongsTo`. Display rules (a typed value wins when filled, else the account):
    - `displayName(): ?string` = `name ?? user?->name`
    - `displayProfession(): ?string` = `profession ?? user?->memberProfile?->profession`
    - `displayInstitute(): ?string` = `institute ?? user?->memberProfile?->institute_name`
    - `displayPhotoPath(): ?string` = `photo ?? user?->memberProfile?->photo`
    - Scopes: `scopeServingOn(Builder $q, string $date): void` (`served_from <= date <= served_to`), `scopeShownInArchive(Builder $q): void` (`show_in_archive = true` OR `served_to >= ` its term's `ends_on`, via `whereColumn` on a join or subquery), `scopeOrdered(Builder $q): void` (`sort_order`, `id`).
    - `static nextSortOrder(int $termId): int` = max `sort_order` in the term + 1 (0 when empty).
  - `AdvisoryBodyMember` / `SelfDeclaration`: add `committee_term_id` to fillable, plus `term(): BelongsTo`.
  - `User::executiveCommitteeEntries(): HasMany`.
  - `CommitteeTermFactory`: default label `'2026–2029'`, a current range (starts one year ago, ends two years ahead). States `past()` (ended last month, began three years before that), `upcoming()` (starts next month, runs three years). Labels are `'{startYear}–{endYear}'`.
  - `ExecutiveCommitteeMemberFactory`: `committee_term_id` → `CommitteeTerm::factory()`, `member_type_id` → `MemberType::factory()`, `name` → `fake()->name()`, `served_from` / `served_to` → the term's dates (closure attributes reading the term), `sort_order` 0. State `linkedTo(User $user)` sets `user_id` and `name` null.
  - `AdvisoryBodyMemberFactory`: add `committee_term_id` → `CommitteeTerm::factory()`.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/CommitteeTermModelTest.php` (`uses(RefreshDatabase::class)`; freeze time with `$this->travelTo('2027-06-15')` in `beforeEach`)

```php
it('picks the term containing today as current and open', function () {
    CommitteeTerm::factory()->create(['starts_on' => '2023-01-01', 'ends_on' => '2025-12-31']);
    $now = CommitteeTerm::factory()->create(['starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);

    expect(CommitteeTerm::current()->id)->toBe($now->id)
        ->and(CommitteeTerm::openForDeclarations()->id)->toBe($now->id);
});

it('falls back to the latest started term in a gap but is not open for declarations', function () {
    $last = CommitteeTerm::factory()->create(['starts_on' => '2024-01-01', 'ends_on' => '2027-01-01']);
    CommitteeTerm::factory()->create(['starts_on' => '2027-09-01', 'ends_on' => '2030-08-31']);

    expect(CommitteeTerm::current()->id)->toBe($last->id)
        ->and(CommitteeTerm::openForDeclarations())->toBeNull();
});

it('has no current term when none has started', function () {
    CommitteeTerm::factory()->create(['starts_on' => '2028-01-01', 'ends_on' => '2030-12-31']);

    expect(CommitteeTerm::current())->toBeNull();
});

it('finds overlapping terms inclusively and can ignore one', function () {
    $t = CommitteeTerm::factory()->create(['starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);

    expect(CommitteeTerm::overlapping('2029-01-06', '2032-01-05')?->id)->toBe($t->id)
        ->and(CommitteeTerm::overlapping('2029-01-07', '2032-01-06'))->toBeNull()
        ->and(CommitteeTerm::overlapping('2026-01-07', '2029-01-06', $t->id))->toBeNull();
});

it('reads display fields from the account unless typed values are filled', function () {
    $user = User::factory()->member()->create(['name' => 'Account Name']);
    MemberProfile::create(['user_id' => $user->id, 'profession' => 'Engineer', 'institute_name' => 'BUET']);
    $entry = ExecutiveCommitteeMember::factory()->linkedTo($user)->create();

    expect($entry->displayName())->toBe('Account Name')
        ->and($entry->displayProfession())->toBe('Engineer')
        ->and($entry->displayInstitute())->toBe('BUET');

    $entry->update(['name' => 'Major (Rtd.) Printed']);
    expect($entry->fresh()->displayName())->toBe('Major (Rtd.) Printed');
});

it('hides replaced entries from the archive only when the switch is off', function () {
    $term = CommitteeTerm::factory()->create(['starts_on' => '2023-01-01', 'ends_on' => '2025-12-31']);
    $full = ExecutiveCommitteeMember::factory()->for($term, 'term')->create(['show_in_archive' => false]);
    $hidden = ExecutiveCommitteeMember::factory()->for($term, 'term')->create(['served_to' => '2024-06-30', 'show_in_archive' => false]);
    $shown = ExecutiveCommitteeMember::factory()->for($term, 'term')->create(['served_to' => '2024-06-30', 'show_in_archive' => true]);

    expect(ExecutiveCommitteeMember::shownInArchive()->pluck('id')->all())
        ->toEqualCanonicalizing([$full->id, $shown->id]);
});

it('renames Co-Treasurer and adds Executive Member', function () {
    $this->seed(MemberTypeSeeder::class);

    expect(MemberType::where('name', 'Associate Treasurer')->exists())->toBeTrue()
        ->and(MemberType::where('name', 'Co-Treasurer')->exists())->toBeFalse()
        ->and(MemberType::where('name', 'Executive Member')->exists())->toBeTrue();
});
```

(If `MemberProfile::create` needs more required columns, fill them the way `tests/Feature/UserProfileTest.php` does.)

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/CommitteeTermModelTest.php`
Expected: FAIL with `Class "App\Models\CommitteeTerm" not found`

- [ ] **Step 3: Write the four migrations, two models, two factories, and the model, factory and seeder changes listed in Interfaces**

- [ ] **Step 4: Run tests to verify they pass, then the whole suite**

Run: `php artisan test --compact tests/Feature/CommitteeTermModelTest.php`, then `php artisan test --compact`
Expected: PASS. Existing suite still green. The factory now gives each advisory row its own term, and no existing test reads terms yet.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty
git add database/migrations/2026_11_15_1000*.php app/Models database/factories database/seeders/MemberTypeSeeder.php tests/Feature/CommitteeTermModelTest.php
git commit -m "committee terms: tables, models and current-term rules"
```

---

### Task 2: Committee terms endpoints (list, create, edit, delete)

**Files:**
- Create: `app/Http/Controllers/Api/CommitteeTermController.php`, `app/Http/Requests/Api/StoreCommitteeTermRequest.php`, `app/Http/Requests/Api/UpdateCommitteeTermRequest.php`, `app/Http/Resources/Api/CommitteeTermResource.php`
- Modify: `routes/api.php`
- Test: `tests/Feature/CommitteeTermTest.php`

**Interfaces:**
- Consumes: `CommitteeTerm` (Task 1).
- Produces:
  - `CommitteeTermResource`: `id`, `label`, `starts_on` (Y-m-d), `ends_on` (Y-m-d), `is_current` (bool: id equals `CommitteeTerm::current()?->id`. Compute it once per request, e.g. a static memo reset per request, or pass it in from the controller).
  - `GET /api/committee-terms` (public, `OptionalSanctumAuth`): `{ data: CommitteeTermResource[] }`, newest `starts_on` first. Super admin sees all terms. Everyone else sees only `started()` terms.
  - `POST /api/committee-terms` (super_admin): body `label` (required, string, max 100), `starts_on` (required date), `ends_on` (required date, `after_or_equal:starts_on`), plus `copy_from_term_id`, `copy_executive`, `copy_advisory`, validated here but used in Task 5 (`nullable|integer|exists:committee_terms,id`, `boolean`, `boolean`). An overlap gives 422 on `starts_on`: `These dates overlap the {label} term.` Returns 201 with the resource.
  - `PUT /api/committee-terms/{committeeTerm}` (super_admin): `label`, `starts_on`, `ends_on` as `sometimes`, with the same rules and an overlap check that ignores itself. In one transaction it updates the term and moves its executive entries:
    - an entry whose `served_from` equalled the old `starts_on` gets the new `starts_on`;
    - an entry whose `served_to` equalled the old `ends_on` gets the new `ends_on`;
    - then every entry is clamped into [new start, new end], with `served_from ≤ served_to`. *(Ruling: the spec requires served dates inside the term but doesn't say what happens when the term moves. Full-term entries follow the term, and the rest are clamped.)*
  - `DELETE /api/committee-terms/{committeeTerm}` (super_admin): 422 `This term has self-declarations and can't be deleted.` if any exist. Otherwise it deletes the photo and signature files of its executive entries and the photos of its advisory rows, then the term (rows cascade). Returns 204.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/CommitteeTermTest.php` (`RefreshDatabase`, `Storage::fake('public')`, `travelTo('2027-06-15')`)

```php
it('lists only started terms to the public, newest first, with is_current', function () {
    $past = CommitteeTerm::factory()->create(['label' => '2023–2025', 'starts_on' => '2023-01-01', 'ends_on' => '2025-12-31']);
    $now = CommitteeTerm::factory()->create(['label' => '2026–2029', 'starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
    CommitteeTerm::factory()->create(['label' => '2029–2032', 'starts_on' => '2029-01-07', 'ends_on' => '2032-01-06']);

    $this->getJson('/api/committee-terms')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.label', '2026–2029')->assertJsonPath('data.0.is_current', true)
        ->assertJsonPath('data.1.is_current', false);
});

it('lists upcoming terms to super admins', function () {
    CommitteeTerm::factory()->upcoming()->create();
    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->getJson('/api/committee-terms')->assertJsonCount(1, 'data');
});

it('creates a term and rejects overlapping or reversed dates', function () {
    $admin = User::factory()->superAdmin()->create();
    CommitteeTerm::factory()->create(['label' => '2026–2029', 'starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);

    $this->actingAs($admin, 'sanctum')->postJson('/api/committee-terms', ['label' => 'X', 'starts_on' => '2029-01-01', 'ends_on' => '2031-12-31'])
        ->assertUnprocessable()->assertJsonValidationErrors(['starts_on' => 'These dates overlap the 2026–2029 term.']);
    $this->actingAs($admin, 'sanctum')->postJson('/api/committee-terms', ['label' => 'X', 'starts_on' => '2032-01-01', 'ends_on' => '2031-01-01'])
        ->assertUnprocessable()->assertJsonValidationErrors(['ends_on']);
    $this->actingAs($admin, 'sanctum')->postJson('/api/committee-terms', ['label' => '2029–2032', 'starts_on' => '2029-01-07', 'ends_on' => '2032-01-06'])
        ->assertCreated()->assertJsonPath('data.label', '2029–2032');
});

it('moves full-term entries with the term and clamps the rest', function () {
    $term = CommitteeTerm::factory()->create(['starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
    $full = ExecutiveCommitteeMember::factory()->for($term, 'term')->create();
    $early = ExecutiveCommitteeMember::factory()->for($term, 'term')->create(['served_to' => '2027-03-31']);
    $late = ExecutiveCommitteeMember::factory()->for($term, 'term')->create(['served_from' => '2028-10-01']);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->putJson("/api/committee-terms/{$term->id}", ['ends_on' => '2028-06-30'])->assertOk();

    expect($full->fresh()->served_to->toDateString())->toBe('2028-06-30')
        ->and($early->fresh()->served_to->toDateString())->toBe('2027-03-31')
        ->and($late->fresh()->served_from->toDateString())->toBe('2028-06-30')
        ->and($late->fresh()->served_to->toDateString())->toBe('2028-06-30');
});

it('refuses to delete a term that has self-declarations', function () {
    $term = CommitteeTerm::factory()->create();
    SelfDeclaration::factory()->create(['committee_term_id' => $term->id]);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->deleteJson("/api/committee-terms/{$term->id}")
        ->assertUnprocessable()->assertJsonPath('message', "This term has self-declarations and can't be deleted.");
});

it('deletes a term with its entries and their files', function () {
    $term = CommitteeTerm::factory()->create();
    Storage::disk('public')->put('about-us/executive-committee/p.jpg', 'x');
    Storage::disk('public')->put('about-us/advisory-body/a.jpg', 'x');
    ExecutiveCommitteeMember::factory()->for($term, 'term')->create(['photo' => 'about-us/executive-committee/p.jpg']);
    AdvisoryBodyMember::factory()->create(['committee_term_id' => $term->id, 'photo' => 'about-us/advisory-body/a.jpg']);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->deleteJson("/api/committee-terms/{$term->id}")->assertNoContent();

    Storage::disk('public')->assertMissing(['about-us/executive-committee/p.jpg', 'about-us/advisory-body/a.jpg']);
    expect(ExecutiveCommitteeMember::count())->toBe(0)->and(AdvisoryBodyMember::count())->toBe(0);
});

it('forbids members from managing terms', function () {
    $this->actingAs(User::factory()->member()->create(), 'sanctum')
        ->postJson('/api/committee-terms', ['label' => 'X', 'starts_on' => '2030-01-01', 'ends_on' => '2031-01-01'])
        ->assertForbidden();
});
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/CommitteeTermTest.php`
Expected: FAIL (404 on `/api/committee-terms`)

- [ ] **Step 3: Implement the controller, requests, resource and routes.** `GET /committee-terms` goes next to the other public About routes with `OptionalSanctumAuth::class`. POST, PUT and DELETE go in the inner `super_admin` group. Put the overlap check in each request's `after()` hook.

- [ ] **Step 4: Run tests to verify they pass, plus the route middleware test**

Run: `php artisan test --compact tests/Feature/CommitteeTermTest.php tests/Feature/AdminRouteMiddlewareTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty
git add app/Http routes/api.php tests/Feature/CommitteeTermTest.php
git commit -m "committee terms: public list and admin create, edit, delete"
```

---

### Task 3: Executive committee admin CRUD and export

**Files:**
- Create: `app/Http/Controllers/Api/ExecutiveCommitteeMemberController.php`, `app/Http/Requests/Api/StoreExecutiveCommitteeMemberRequest.php`, `app/Http/Requests/Api/UpdateExecutiveCommitteeMemberRequest.php`, `app/Http/Resources/Api/ExecutiveCommitteeMemberResource.php`, `app/Exports/ExecutiveCommitteeMembersExport.php`
- Modify: `routes/api.php`, `tests/Feature/ExcelExportTest.php` (add dataset row `'executive committee' => ['/api/executive-committee/export', 'executive-committee']`)
- Test: `tests/Feature/ExecutiveCommitteeAdminTest.php`

**Interfaces:**
- Consumes: Task 1 models and display rules, `MemberType::isSignatoryPost()`.
- Produces:
  - `ExecutiveCommitteeMemberResource` (always): `id`, `committee_term_id`, `user_id`, `name` (display), `photo` (display URL or null), `post` `{id, name}`, `member_id` (from the linked user or null), `profession` (display), `institute` (display), `served_from`, `served_to` (Y-m-d), `show_in_archive`, `sort_order`. **Only when the request user is a super admin**, it also has `typed_name`, `typed_profession`, `typed_institute` (raw columns), `typed_photo` (raw column URL or null) and `signature` (URL or null). It never includes a signature otherwise.
  - Admin routes (inner `super_admin` group): `GET /api/executive-committee?term={id}` (`term` required, returns `{ data: [...] }` with the `ordered()` scope, eager-loading `user.memberProfile` and `memberType`), `POST /api/executive-committee`, `GET /api/executive-committee/{executiveCommitteeMember}`, `PUT|POST /api/executive-committee/{executiveCommitteeMember}` (`Route::match(['put','post'])` like programs), `DELETE /api/executive-committee/{executiveCommitteeMember}`. Export (top exports group): `GET /api/executive-committee/export?term={id}`.
  - Store rules:
    - `committee_term_id` required exists.
    - `user_id` nullable integer, `Rule::exists('users','id')->where('role', UserRole::Member->value)`.
    - `member_type_id` required exists.
    - `name` `required_without:user_id|nullable|string|max:255`. `profession`, `institute` nullable string max 255.
    - `photo` nullable image `mimes:jpg,jpeg,png` max 5120. `signature` nullable image `mimes:jpg,jpeg,png` max 2048.
    - `served_from`, `served_to` nullable date. `show_in_archive` boolean. `sort_order` nullable integer min 0.
    - `after()`: served dates (after defaults) lie inside the term with from ≤ to, else 422 on `served_from` / `served_to`. A signature on a non-signatory post gives 422 on `signature` with the Global Constraints copy.
  - Store defaults: served dates = term dates; `sort_order` = `ExecutiveCommitteeMember::nextSortOrder($termId)`; `show_in_archive` true.
  - Update: the same rules as `sometimes` (`committee_term_id` can't change, so it's not accepted), plus `remove_photo` and `remove_signature` booleans. If the post changes to a non-signatory post, the stored signature file is deleted and the column nulled. Replacing or removing a file deletes the old file.
  - Files: photos in `about-us/executive-committee` (`photo_` prefix), signatures in `about-us/executive-committee/signatures` (`signature_` prefix).
  - Destroy: deletes the photo and signature files, returns 204.
  - Export columns: `ID`, `Sort Order`, `Term`, `Post`, `Name`, `Member ID`, `Profession`, `Institute`, `Served From`, `Served To`, `Show In Archive`, `Linked Account` (Yes/No), `Photo` (URL), `Signature` (URL). Filtered by `term` when given, ordered by term then `ordered()`. Filename prefix `executive-committee`.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/ExecutiveCommitteeAdminTest.php` (`RefreshDatabase`, `Storage::fake('public')`, `travelTo('2027-06-15')`, an `$admin` super admin and a current `$term` in `beforeEach`)

```php
it('adds a typed entry with term dates and next sort order by default', function () {
    $post = MemberType::factory()->create(['name' => 'Executive Member']);
    ExecutiveCommitteeMember::factory()->for($this->term, 'term')->create(['sort_order' => 4]);

    $this->actingAs($this->admin, 'sanctum')->postJson('/api/executive-committee', [
        'committee_term_id' => $this->term->id, 'member_type_id' => $post->id, 'name' => 'Hafsa',
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Hafsa')
        ->assertJsonPath('data.served_from', $this->term->starts_on->toDateString())
        ->assertJsonPath('data.sort_order', 5);
});

it('requires a name for typed entries but not for linked ones', function () {
    $post = MemberType::factory()->create();
    $member = User::factory()->member()->create(['name' => 'Linked Person']);

    $this->actingAs($this->admin, 'sanctum')->postJson('/api/executive-committee', ['committee_term_id' => $this->term->id, 'member_type_id' => $post->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['name']);
    $this->actingAs($this->admin, 'sanctum')->postJson('/api/executive-committee', ['committee_term_id' => $this->term->id, 'member_type_id' => $post->id, 'user_id' => $member->id])
        ->assertCreated()->assertJsonPath('data.name', 'Linked Person')->assertJsonPath('data.typed_name', null);
});

it('rejects served dates outside the term', function () {
    $post = MemberType::factory()->create();
    $this->actingAs($this->admin, 'sanctum')->postJson('/api/executive-committee', [
        'committee_term_id' => $this->term->id, 'member_type_id' => $post->id, 'name' => 'X',
        'served_from' => $this->term->starts_on->copy()->subDay()->toDateString(),
    ])->assertUnprocessable()->assertJsonValidationErrors(['served_from']);
});

it('accepts a signature only for President or Secretary General', function () {
    $treasurer = MemberType::factory()->create(['name' => 'Treasurer']);
    $president = MemberType::factory()->create(['name' => 'President']);
    $sig = fn () => UploadedFile::fake()->image('s.png');

    $this->actingAs($this->admin, 'sanctum')->post('/api/executive-committee', ['committee_term_id' => $this->term->id, 'member_type_id' => $treasurer->id, 'name' => 'T', 'signature' => $sig()], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['signature' => 'A signature can only be added for the President or Secretary General.']);
    $this->actingAs($this->admin, 'sanctum')->post('/api/executive-committee', ['committee_term_id' => $this->term->id, 'member_type_id' => $president->id, 'name' => 'P', 'signature' => $sig()], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.signature', fn ($url) => str_contains($url, 'about-us/executive-committee/signatures/'));
});

it('drops the signature file when the post changes away from President', function () {
    $president = MemberType::factory()->create(['name' => 'President']);
    $other = MemberType::factory()->create(['name' => 'Treasurer']);
    Storage::disk('public')->put('about-us/executive-committee/signatures/s.png', 'x');
    $entry = ExecutiveCommitteeMember::factory()->for($this->term, 'term')->create(['member_type_id' => $president->id, 'signature' => 'about-us/executive-committee/signatures/s.png']);

    $this->actingAs($this->admin, 'sanctum')->post("/api/executive-committee/{$entry->id}", ['_method' => 'PUT', 'member_type_id' => $other->id], ['Accept' => 'application/json'])->assertOk();

    Storage::disk('public')->assertMissing('about-us/executive-committee/signatures/s.png');
    expect($entry->fresh()->signature)->toBeNull();
});

it('lists one term in order and deletes an entry with its files', function () {
    $b = ExecutiveCommitteeMember::factory()->for($this->term, 'term')->create(['sort_order' => 2]);
    $a = ExecutiveCommitteeMember::factory()->for($this->term, 'term')->create(['sort_order' => 1]);
    ExecutiveCommitteeMember::factory()->create(); // other term

    $this->actingAs($this->admin, 'sanctum')->getJson("/api/executive-committee?term={$this->term->id}")
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $a->id);

    $this->actingAs($this->admin, 'sanctum')->deleteJson("/api/executive-committee/{$a->id}")->assertNoContent();
});

it('forbids members', function () {
    $this->actingAs(User::factory()->member()->create(), 'sanctum')
        ->getJson("/api/executive-committee?term={$this->term->id}")->assertForbidden();
});
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/ExecutiveCommitteeAdminTest.php`
Expected: FAIL (404)

- [ ] **Step 3: Implement the controller, requests, resource, export, routes and the ExcelExportTest dataset row**

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/ExecutiveCommitteeAdminTest.php tests/Feature/ExcelExportTest.php tests/Feature/AdminRouteMiddlewareTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty
git add app routes/api.php tests/Feature
git commit -m "executive committee: admin entries per term, signatures, export"
```

---

### Task 4: Public rosters by term (executive committee + advisory body)

**Files:**
- Create: `app/Http/Controllers/Api/PublicExecutiveCommitteeController.php`
- Modify: `app/Http/Controllers/Api/AdvisoryBodyMemberController.php`, `app/Http/Requests/Api/StoreAdvisoryBodyMemberRequest.php`, `app/Http/Requests/Api/UpdateAdvisoryBodyMemberRequest.php`, `app/Http/Resources/Api/AdvisoryBodyMemberResource.php` (add `committee_term_id`), `app/Exports/AdvisoryBodyMembersExport.php` (add a `Term` column), `routes/api.php`, `tests/Feature/AboutUsTest.php` (advisory tests now create a current term and put rows in it)
- Test: `tests/Feature/CommitteeRosterTest.php`

**Interfaces:**
- Consumes: `CommitteeTerm::current()`, scopes from Task 1, `ExecutiveCommitteeMemberResource`, `CommitteeTermResource`.
- Produces:
  - Shared roster rule, as a private method or a `CommitteeTerm` method: `rosterFilter(CommitteeTerm $term)`. If the term contains today → `servingOn(today)`. If it has ended → `shownInArchive()`. If it's upcoming (admins only) → all entries. *(This also covers the spec's gap case: the current term has ended, so it shows its full archive roster.)*
  - Term resolution for both endpoints: `?term={id}` → that term, or 404 if missing or (for non-super-admins) not started. With no `term` → `CommitteeTerm::current()`. With no terms at all → `{ term: null, data: [] }`.
  - `GET /api/about/executive-committee?term=` (public, `OptionalSanctumAuth`): `{ term: CommitteeTermResource|null, data: ExecutiveCommitteeMemberResource[] }`, ordered, with `user.memberProfile` and `memberType` eager-loaded.
  - `GET /api/about/advisory-body?term=` (now with `OptionalSanctumAuth`): `{ term: CommitteeTermResource|null, data: AdvisoryBodyMemberResource[] }`, ordered by `sort_order`. Advisory rows have no served dates, so a term's advisory list is always all its rows.
  - Advisory admin: store requires `committee_term_id` (`required|exists:committee_terms,id`). Update accepts it as `sometimes`. Export accepts `?term=`.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/CommitteeRosterTest.php` (`travelTo('2027-06-15')`). Set up a past term (2023-01-01 → 2025-12-31), a current term (2026-01-07 → 2029-01-06) and an upcoming term (2029-01-07 → 2032-01-06) in `beforeEach`.

```php
it('shows only people serving today on the current committee', function () {
    $serving = ExecutiveCommitteeMember::factory()->for($this->current, 'term')->create(['name' => 'Now']);
    ExecutiveCommitteeMember::factory()->for($this->current, 'term')->create(['name' => 'Replaced', 'served_to' => '2027-03-31']);

    $this->getJson('/api/about/executive-committee')->assertOk()
        ->assertJsonPath('term.id', $this->current->id)
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Now');
});

it('shows a past committee without replaced people who are hidden from the archive', function () {
    ExecutiveCommitteeMember::factory()->for($this->past, 'term')->create(['name' => 'Full']);
    ExecutiveCommitteeMember::factory()->for($this->past, 'term')->create(['name' => 'Hidden', 'served_to' => '2024-01-01', 'show_in_archive' => false]);
    ExecutiveCommitteeMember::factory()->for($this->past, 'term')->create(['name' => 'Shown', 'served_to' => '2024-01-01']);

    $names = collect($this->getJson("/api/about/executive-committee?term={$this->past->id}")->json('data'))->pluck('name');
    expect($names->all())->toEqualCanonicalizing(['Full', 'Shown']);
});

it('hides upcoming terms from the public but not from super admins', function () {
    $this->getJson("/api/about/executive-committee?term={$this->upcoming->id}")->assertNotFound();
    $this->getJson("/api/about/advisory-body?term={$this->upcoming->id}")->assertNotFound();
    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->getJson("/api/about/advisory-body?term={$this->upcoming->id}")->assertOk();
});

it('never exposes signatures publicly', function () {
    $president = MemberType::factory()->create(['name' => 'President']);
    ExecutiveCommitteeMember::factory()->for($this->current, 'term')->create(['member_type_id' => $president->id, 'signature' => 'about-us/executive-committee/signatures/s.png']);

    $entry = $this->getJson('/api/about/executive-committee')->json('data.0');
    expect($entry)->not->toHaveKey('signature')->not->toHaveKey('typed_name');
});

it('shows the full roster of the last term during a gap', function () {
    $this->travelTo('2032-06-01');
    ExecutiveCommitteeMember::factory()->for($this->upcoming, 'term')->create(['name' => 'Last']);

    $this->getJson('/api/about/executive-committee')->assertJsonPath('term.id', $this->upcoming->id)->assertJsonCount(1, 'data');
});

it('returns the current advisory body by default and a past one by term', function () {
    AdvisoryBodyMember::factory()->create(['committee_term_id' => $this->current->id, 'name' => 'Current Advisor']);
    AdvisoryBodyMember::factory()->create(['committee_term_id' => $this->past->id, 'name' => 'Old Advisor']);

    $this->getJson('/api/about/advisory-body')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Current Advisor');
    $this->getJson("/api/about/advisory-body?term={$this->past->id}")->assertJsonPath('data.0.name', 'Old Advisor');
});

it('requires a term when adding an advisor', function () {
    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->postJson('/api/about/advisory-body', ['name' => 'Jane'])
        ->assertUnprocessable()->assertJsonValidationErrors(['committee_term_id']);
});

it('returns an empty roster when there are no terms', function () {
    CommitteeTerm::query()->delete();
    $this->getJson('/api/about/executive-committee')->assertOk()->assertJsonPath('term', null)->assertJsonCount(0, 'data');
});
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/CommitteeRosterTest.php`
Expected: FAIL (404 on `/api/about/executive-committee`, and advisory returns rows from every term)

- [ ] **Step 3: Implement it.** Add the new controller and route, change the advisory index, store, update and export, and update the three advisory tests in `AboutUsTest.php`: create one current term, put the rows in it, and send `committee_term_id` on store.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/CommitteeRosterTest.php tests/Feature/AboutUsTest.php tests/Feature/ExcelExportTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty
git add app routes/api.php tests/Feature
git commit -m "public executive committee and advisory body by term"
```

---

### Task 5: Copy a term's committees into a new term

**Files:**
- Modify: `app/Http/Controllers/Api/CommitteeTermController.php` (`store`)
- Test: `tests/Feature/CommitteeTermCopyTest.php`

**Interfaces:**
- Consumes: the `POST /api/committee-terms` fields from Task 2.
- Produces: after the new term is created, in the same transaction:
  - if `copy_from_term_id` and `copy_executive` are set → copy each source executive entry with `served_to` equal to the source term's `ends_on`. Keep post, user, typed fields, `sort_order` and `show_in_archive`. Set served dates to the new term's dates. Duplicate the photo and signature files.
  - if `copy_advisory` is set → copy every source advisory row, with its photo file duplicated.
  - Duplicated files use `Storage::disk('public')->copy($old, $dir.'/'.$prefix.'_'.Str::random(20).'.'.$ext)` in the source file's directory. A missing source file copies as null instead of failing.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/CommitteeTermCopyTest.php`

```php
it('copies only entries serving at the end of the source term, with new dates and own photo files', function () {
    $this->travelTo('2028-12-01');
    Storage::fake('public');
    $source = CommitteeTerm::factory()->create(['starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
    Storage::disk('public')->put('about-us/executive-committee/photo_a.jpg', 'img');
    ExecutiveCommitteeMember::factory()->for($source, 'term')->create(['name' => 'Stays', 'photo' => 'about-us/executive-committee/photo_a.jpg', 'sort_order' => 3]);
    ExecutiveCommitteeMember::factory()->for($source, 'term')->create(['name' => 'Replaced', 'served_to' => '2027-01-01']);
    AdvisoryBodyMember::factory()->create(['committee_term_id' => $source->id, 'name' => 'Advisor']);

    $id = $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->postJson('/api/committee-terms', [
        'label' => '2029–2032', 'starts_on' => '2029-01-07', 'ends_on' => '2032-01-06',
        'copy_from_term_id' => $source->id, 'copy_executive' => true, 'copy_advisory' => true,
    ])->assertCreated()->json('data.id');

    $copied = ExecutiveCommitteeMember::where('committee_term_id', $id)->get();
    expect($copied)->toHaveCount(1)
        ->and($copied[0]->name)->toBe('Stays')
        ->and($copied[0]->sort_order)->toBe(3)
        ->and($copied[0]->served_from->toDateString())->toBe('2029-01-07')
        ->and($copied[0]->photo)->not->toBe('about-us/executive-committee/photo_a.jpg');
    Storage::disk('public')->assertExists($copied[0]->photo);
    expect(AdvisoryBodyMember::where('committee_term_id', $id)->pluck('name')->all())->toBe(['Advisor']);
});

it('keeps the copy photo when the source term is deleted', function () {
    // same setup as above with copy_executive only, then DELETE the source term
    // assert Storage::disk('public')->assertExists($copied->photo)
});

it('copies nothing when no copy flags are set', function () {
    // create with copy_from_term_id only → no entries in the new term
});
```

Write the last two bodies out in full, following the first test's setup.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/CommitteeTermCopyTest.php`
Expected: FAIL (`toHaveCount(1)` gets 0)

- [ ] **Step 3: Implement the copy in `CommitteeTermController::store`** (a private `copyCommittees(CommitteeTerm $from, CommitteeTerm $to, bool $executive, bool $advisory): void`, plus `duplicateFile(?string $path, string $prefix): ?string`)

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/CommitteeTermCopyTest.php tests/Feature/CommitteeTermTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty
git add app tests/Feature/CommitteeTermCopyTest.php
git commit -m "committee terms: copy executive committee and advisory body from a term"
```

---

### Task 6: Self-declarations per term; approval adds to the committee

**Files:**
- Modify: `app/Http/Controllers/Api/SelfDeclarationController.php`, `app/Http/Resources/Api/SelfDeclarationResource.php`, `app/Exports/SelfDeclarationsExport.php`, `database/factories/SelfDeclarationFactory.php` (add `committee_term_id` → `CommitteeTerm::factory()`), `routes/api.php`, `tests/Feature/AdminRouteMiddlewareTest.php` (add `'GET api/user/self-declaration'` to `MEMBER_ROUTES`), `tests/Feature/SelfDeclarationTest.php` (the two store tests now need an open term)
- Test: `tests/Feature/SelfDeclarationTermTest.php`

**Interfaces:**
- Consumes: `CommitteeTerm::openForDeclarations()`, `ExecutiveCommitteeMember::nextSortOrder()`, `CommitteeTermResource`.
- Produces:
  - `store`: the term is `openForDeclarations()`, or 422 `Self-declarations for the next committee are not open yet.` The "secondary member type" block is removed. A **pending** declaration for that term gives 422 `You already have a pending self-declaration.` (existing copy). An **approved** one for that term gives 422 `Your self-declaration for this committee term is already approved.` Saves `committee_term_id`.
  - `approve`, in `DB::transaction`:
    - mark it approved (as now) without touching `users.secondary_member_type_id`;
    - if no entry exists with (`committee_term_id`, `user_id`, `member_type_id`) → create a linked entry with served dates = the term's dates and `sort_order` = `nextSortOrder`.
    - Response: `{ message, self_declaration, added_to_committee: bool }`. Message is `Self-declaration approved. {user name} was added to the {label} executive committee as {post}.` or `Self-declaration approved. {user name} is already on the {label} executive committee as {post}.`
  - `SelfDeclarationResource` adds `committee_term` (`{id, label}`, when `term` is loaded). `index`, `show`, `approve`, `reject` and `export` eager-load `term`. `applyListFilters` adds `term` → `where('committee_term_id', ...)`. The export adds a `Term` column.
  - `GET /api/user/self-declaration` (member route, `SelfDeclarationController::mine`): `{ term: CommitteeTermResource|null, declaration: SelfDeclarationResource|null }`. `term` = `openForDeclarations()`. `declaration` = the member's latest declaration in that term, with `secondaryMemberType` loaded.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/SelfDeclarationTermTest.php` (`Storage::fake('public')`, `travelTo('2027-06-15')`, a current `$term` 2026-01-07 → 2029-01-06, `$post = MemberType::factory()->create(['name' => 'Treasurer'])`, and `$file()` returning a fake jpg)

```php
function declare(User $user, int $postId) {
    return test()->actingAs($user, 'sanctum')->post('/api/self-declarations', [
        'name' => 'Me', 'signature_file' => UploadedFile::fake()->create('s.jpg', 100, 'image/jpeg'),
        'secondary_member_type_id' => $postId, 'date' => '2027-06-15',
    ], ['Accept' => 'application/json']);
}

it('files into the term containing today', function () {
    $member = User::factory()->member()->create();
    declare($member, $this->post->id)->assertCreated();
    expect(SelfDeclaration::first()->committee_term_id)->toBe($this->term->id);
});

it('refuses filing between terms', function () {
    $this->travelTo('2029-02-01');
    declare(User::factory()->member()->create(), $this->post->id)
        ->assertUnprocessable()->assertJsonPath('message', 'Self-declarations for the next committee are not open yet.');
});

it('lets a member who already has a secondary type file for this term', function () {
    $member = User::factory()->member()->create(['secondary_member_type_id' => $this->post->id]);
    declare($member, $this->post->id)->assertCreated();
});

it('refuses a second declaration once one is approved in the same term', function () {
    $member = User::factory()->member()->create();
    SelfDeclaration::factory()->approved()->create(['user_id' => $member->id, 'committee_term_id' => $this->term->id]);
    declare($member, $this->post->id)->assertUnprocessable()
        ->assertJsonPath('message', 'Your self-declaration for this committee term is already approved.');
});

it('allows filing again in a new term after an approved one in the old term', function () {
    $member = User::factory()->member()->create();
    SelfDeclaration::factory()->approved()->create(['user_id' => $member->id, 'committee_term_id' => $this->term->id]);
    CommitteeTerm::factory()->create(['starts_on' => '2029-01-07', 'ends_on' => '2032-01-06']);
    $this->travelTo('2029-02-01');
    declare($member, $this->post->id)->assertCreated();
});

it('adds the member to the term committee on approval and does not set the secondary type', function () {
    $member = User::factory()->member()->create(['name' => 'Arif']);
    $decl = SelfDeclaration::factory()->create(['user_id' => $member->id, 'committee_term_id' => $this->term->id, 'secondary_member_type_id' => $this->post->id]);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->postJson("/api/self-declarations/{$decl->id}/approve")
        ->assertOk()->assertJsonPath('added_to_committee', true)
        ->assertJsonPath('message', 'Self-declaration approved. Arif was added to the 2026–2029 executive committee as Treasurer.');

    $entry = ExecutiveCommitteeMember::sole();
    expect($entry->user_id)->toBe($member->id)
        ->and($entry->served_from->toDateString())->toBe('2026-01-07')
        ->and($entry->served_to->toDateString())->toBe('2029-01-06')
        ->and($member->fresh()->secondary_member_type_id)->toBeNull();
});

it('does not add a second entry when the member already holds that post in the term', function () {
    $member = User::factory()->member()->create();
    ExecutiveCommitteeMember::factory()->for($this->term, 'term')->linkedTo($member)->create(['member_type_id' => $this->post->id]);
    $decl = SelfDeclaration::factory()->create(['user_id' => $member->id, 'committee_term_id' => $this->term->id, 'secondary_member_type_id' => $this->post->id]);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->postJson("/api/self-declarations/{$decl->id}/approve")
        ->assertJsonPath('added_to_committee', false);
    expect(ExecutiveCommitteeMember::count())->toBe(1);
});

it('puts a late approval into the declaration term, not the current one', function () {
    $member = User::factory()->member()->create();
    $decl = SelfDeclaration::factory()->create(['user_id' => $member->id, 'committee_term_id' => $this->term->id, 'secondary_member_type_id' => $this->post->id]);
    $next = CommitteeTerm::factory()->create(['starts_on' => '2029-01-07', 'ends_on' => '2032-01-06']);
    $this->travelTo('2029-03-01');

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->postJson("/api/self-declarations/{$decl->id}/approve")->assertOk();
    expect(ExecutiveCommitteeMember::sole()->committee_term_id)->toBe($this->term->id);
});

it('tells the member the open term and their declaration in it', function () {
    $member = User::factory()->member()->create();
    SelfDeclaration::factory()->rejected()->create(['user_id' => $member->id, 'committee_term_id' => $this->term->id, 'rejected_reason' => 'Blurry']);

    $this->actingAs($member, 'sanctum')->getJson('/api/user/self-declaration')->assertOk()
        ->assertJsonPath('term.label', '2026–2029')
        ->assertJsonPath('declaration.status', 'REJECTED')
        ->assertJsonPath('declaration.rejected_reason', 'Blurry');
});

it('filters the admin list by term', function () {
    $old = CommitteeTerm::factory()->past()->create();
    SelfDeclaration::factory()->create(['committee_term_id' => $old->id]);
    SelfDeclaration::factory()->create(['committee_term_id' => $this->term->id]);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->getJson("/api/self-declarations?term={$this->term->id}")
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.committee_term.label', '2026–2029');
});
```

(`declare` is a Pest file-level helper; rename it if it clashes with a PHP keyword in this PHP version, e.g. `fileDeclaration`.)

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/SelfDeclarationTermTest.php`
Expected: FAIL (declarations have a null `committee_term_id`, and approval sets `secondary_member_type_id`)

- [ ] **Step 3: Implement the controller, resource, export, factory and route changes.** Update `MEMBER_ROUTES`. In `SelfDeclarationTest.php`, add a current term in `beforeEach` (with `travelTo` inside it) so the two store tests still pass.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/SelfDeclarationTermTest.php tests/Feature/SelfDeclarationTest.php tests/Feature/AdminRouteMiddlewareTest.php tests/Feature/ExcelExportTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty
git add app database/factories routes/api.php tests/Feature
git commit -m "self-declarations belong to the current term; approval adds to the committee"
```

---

### Task 7: Member's current post, and keeping names when an account is deleted

**Files:**
- Modify: `app/Models/User.php`, `app/Http/Resources/Api/UserResource.php`, `app/Http/Controllers/Api/UserController.php` (eager loads at lines 94, 118, 141, 165, 188, 249, 268, 286, 320), `app/Http/Controllers/Api/AuthController.php` (eager load at line 63), `app/Exports/MembersExport.php`
- Test: `tests/Feature/MemberCurrentPostTest.php`

**Interfaces:**
- Consumes: `CommitteeTerm::current()`, the `servingOn` and `ordered` scopes.
- Produces:
  - `User::currentCommitteeEntries(): HasMany`: entries whose `committee_term_id` = `CommitteeTerm::current()?->id` (`whereRaw('1 = 0')` when null), `servingOn(today)`, ordered, `with('memberType')`.
  - `UserResource.current_posts`: `whenLoaded('currentCommitteeEntries')` → a list of post names (strings), in order. Every load list above adds `'currentCommitteeEntries'`.
  - `MembersExport`: the `'Secondary Type'` column becomes `'Current Post'`: post names joined with `', '`. The export query eager-loads `currentCommitteeEntries`.
  - `User::booted()` adds `static::deleting(...)`: for each of the user's executive entries, fill the null `name` with the user's name, null `profession` with the profile's profession, and null `institute` with the profile's `institute_name`, then save. The FK then nulls `user_id`. *(Ruling: the photo isn't copied, because the profile, which owns that file, is deleted with the user.)*

- [ ] **Step 1: Write the failing tests** in `tests/Feature/MemberCurrentPostTest.php` (`travelTo('2027-06-15')`, a current term)

```php
it('returns the member current posts on /api/user', function () {
    $member = User::factory()->member()->create();
    $post = MemberType::factory()->create(['name' => 'Treasurer']);
    ExecutiveCommitteeMember::factory()->for($this->term, 'term')->linkedTo($member)->create(['member_type_id' => $post->id]);
    ExecutiveCommitteeMember::factory()->for($this->term, 'term')->linkedTo($member)->create(['served_to' => '2027-01-01']); // replaced

    $this->actingAs($member, 'sanctum')->getJson('/api/user')->assertJsonPath('current_posts', ['Treasurer']);
});

it('returns current posts on the admin members list', function () {
    $member = User::factory()->member()->create(['member_id' => 'G-2000-0001']);
    $post = MemberType::factory()->create(['name' => 'Sports Secretary']);
    ExecutiveCommitteeMember::factory()->for($this->term, 'term')->linkedTo($member)->create(['member_type_id' => $post->id]);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->getJson('/api/members')
        ->assertJsonPath('data.0.current_posts', ['Sports Secretary']);
});

it('keeps the entry name when the linked account is deleted', function () {
    $member = User::factory()->member()->create(['name' => 'Major Md. Rustom Ali (Retd)']);
    $entry = ExecutiveCommitteeMember::factory()->for($this->term, 'term')->linkedTo($member)->create();

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->deleteJson("/api/members/{$member->id}")->assertOk();

    expect($entry->fresh()->user_id)->toBeNull()->and($entry->fresh()->displayName())->toBe('Major Md. Rustom Ali (Retd)');
});

it('keeps a printed-name override when the account is deleted', function () {
    $member = User::factory()->member()->create(['name' => 'Account']);
    $entry = ExecutiveCommitteeMember::factory()->for($this->term, 'term')->linkedTo($member)->create(['name' => 'Printed']);
    $member->delete();
    expect($entry->fresh()->name)->toBe('Printed');
});
```

Also update the members-export expectation in `tests/Feature/ExcelExportTest.php` if it asserts the `Secondary Type` heading (grep for it).

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/MemberCurrentPostTest.php`
Expected: FAIL (`current_posts` missing)

- [ ] **Step 3: Implement the relation, resource field, eager loads, export column and deleting hook**

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/MemberCurrentPostTest.php tests/Feature/MemberManagementTest.php tests/Feature/UserProfileTest.php tests/Feature/ExcelExportTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty
git add app tests/Feature
git commit -m "members: current committee post; keep committee names when an account is deleted"
```

---

### Task 8: Certificate signatories endpoint

**Files:**
- Create: `app/Services/CertificateSignatories.php`, `app/Http/Controllers/Api/CertificateSignatoryController.php`
- Modify: `routes/api.php`, `tests/Feature/AdminRouteMiddlewareTest.php` (add `'GET api/user/certificate-signatories'` to `MEMBER_ROUTES`)
- Test: `tests/Feature/CertificateSignatoriesTest.php`

**Interfaces:**
- Consumes: `ExecutiveCommitteeMember` display rules, `MemberType::PRESIDENT` / `SECRETARY_GENERAL`.
- Produces:
  - `CertificateSignatories::holderOn(string $postName, string $date): ?ExecutiveCommitteeMember`, using this algorithm:
    1. Entries of that post with `served_from ≤ date ≤ served_to`, ordered by `sort_order`, `id` → first.
    2. Otherwise, of all entries of that post (any term), the one with the smallest distance in days: `served_from − date` if the date is before it, else `date − served_to`. On a tie, take the one that ended earlier (the holder before the date).
    3. Otherwise null.
  - `CertificateSignatories::forDate(string $date): array` → `['president' => Signatory, 'secretary_general' => Signatory]`, where Signatory = `['name' => ?string (displayName), 'signature' => ?string]`.
  - **`signature` is a data URL** (`data:{mime};base64,...` read from the public disk), or null when there's no file. *(Ruling: the spec's edge case notes html2canvas needs same-origin or CORS images. Storage files are served by the web server outside Laravel's CORS config, so a data URL avoids the problem and keeps signature files off any browsable URL.)*
  - `GET /api/user/certificate-signatories` (auth:sanctum, member route): `{ date: 'Y-m-d', president: Signatory, secretary_general: Signatory }`. `date` = `$user->created_at->copy()->timezone('Asia/Dhaka')->toDateString()`.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/CertificateSignatoriesTest.php` (`Storage::fake('public')`. `beforeEach` creates posts President and Secretary General, `$t1` 2023-01-01 → 2025-12-31 and `$t2` 2026-01-07 → 2029-01-06)

```php
it('returns the President and Secretary General in office on the member issued-on date', function () {
    ExecutiveCommitteeMember::factory()->for($this->t1, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'Old President']);
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'Major (Rtd.) Md. Rustom Ali']);
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->sg->id, 'name' => 'Md. Mostafijur Rahman Nanna']);
    $member = User::factory()->member()->create(['created_at' => '2026-03-01 10:00:00']);

    $this->actingAs($member, 'sanctum')->getJson('/api/user/certificate-signatories')->assertOk()
        ->assertJsonPath('date', '2026-03-01')
        ->assertJsonPath('president.name', 'Major (Rtd.) Md. Rustom Ali')
        ->assertJsonPath('secretary_general.name', 'Md. Mostafijur Rahman Nanna')
        ->assertJsonPath('president.signature', null);
});

it('uses the Dhaka date of created_at', function () {
    ExecutiveCommitteeMember::factory()->for($this->t1, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'Old']);
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'New']);
    // 2026-01-06 20:00 UTC is 2026-01-07 02:00 in Dhaka: the first day of $t2
    $member = User::factory()->member()->create(['created_at' => '2026-01-06 20:00:00']);

    $this->actingAs($member, 'sanctum')->getJson('/api/user/certificate-signatories')
        ->assertJsonPath('date', '2026-01-07')->assertJsonPath('president.name', 'New');
});

it('picks the replacement for dates after a mid-term change, whatever the archive switch says', function () {
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'First', 'served_to' => '2027-03-31', 'show_in_archive' => false]);
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'Second', 'served_from' => '2027-04-01']);

    expect(app(CertificateSignatories::class)->holderOn('President', '2027-03-31')->name)->toBe('First')
        ->and(app(CertificateSignatories::class)->holderOn('President', '2027-04-01')->name)->toBe('Second');
});

it('takes the first listed holder when two hold the post on the date', function () {
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'B', 'sort_order' => 2]);
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'A', 'sort_order' => 1]);
    expect(app(CertificateSignatories::class)->holderOn('President', '2027-01-01')->name)->toBe('A');
});

it('falls back to the nearest holder, and to nobody when the post was never held', function () {
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'Only']);
    $service = app(CertificateSignatories::class);

    expect($service->holderOn('President', '2020-05-05')->name)->toBe('Only')
        ->and($service->holderOn('Secretary General', '2027-01-01'))->toBeNull();
});

it('returns a signature as a data url', function () {
    Storage::disk('public')->put('about-us/executive-committee/signatures/s.png', 'PNGDATA');
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'signature' => 'about-us/executive-committee/signatures/s.png']);
    $member = User::factory()->member()->create(['created_at' => '2027-01-01 10:00:00']);

    $sig = $this->actingAs($member, 'sanctum')->getJson('/api/user/certificate-signatories')->json('president.signature');
    expect($sig)->toStartWith('data:image/png;base64,')->toContain(base64_encode('PNGDATA'));
});

it('keeps a deleted President name on the certificate', function () {
    $pres = User::factory()->member()->create(['name' => 'Gone President']);
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->linkedTo($pres)->create(['member_type_id' => $this->president->id]);
    $pres->delete();
    $member = User::factory()->member()->create(['created_at' => '2027-01-01 10:00:00']);

    $this->actingAs($member, 'sanctum')->getJson('/api/user/certificate-signatories')->assertJsonPath('president.name', 'Gone President');
});
```

(The PNG test file's MIME type comes from `Storage::mimeType()`. If the fake disk guesses `text/plain` for fake bytes, put a real 1×1 PNG from `UploadedFile::fake()->image('s.png')` instead.)

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/CertificateSignatoriesTest.php`
Expected: FAIL (404 / class not found)

- [ ] **Step 3: Implement the service, controller and route** (in the `auth:sanctum` member group next to `/self-declarations`), and update `MEMBER_ROUTES`.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/CertificateSignatoriesTest.php tests/Feature/AdminRouteMiddlewareTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty
git add app routes/api.php tests/Feature
git commit -m "certificate signatories from the committee in office on the issued-on date"
```

---

### Task 9: Move existing data into the first term

**Files:**
- Create: `database/migrations/2026_11_15_100004_move_existing_committees_into_first_term.php`
- Test: `tests/Feature/CommitteeDataMigrationTest.php`

**Interfaces:**
- Consumes: the tables from Task 1. The migration uses the query builder or the models, but not the factories.
- Produces: `up()` does nothing if any `committee_terms` row exists (idempotent), or if there is nothing to move (no advisory rows, no users with `secondary_member_type_id`, no self-declarations, no user with `member_id = 'LT-1974-0026'`). Otherwise, in one transaction:
  1. Create the term `label '2026–2029'`, `starts_on 2026-01-07`, `ends_on 2029-01-06`.
  2. Set `committee_term_id` on every advisory row (order unchanged).
  3. If the user `member_id = 'LT-1974-0026'` exists and the post 'President' exists → a linked entry with `name 'Major (Rtd.) Md. Rustom Ali'` and `sort_order 0`. *(Looked up by member ID, not by id 28, so it's safe on any database.)*
  4. For each user with `secondary_member_type_id`, ordered by `secondary_member_type_id` then user id → a linked entry with that post. `sort_order` counts on from 1 in that order. The user `member_id = 'LT-2003-0001'` gets `name 'Md. Mostafijur Rahman Nanna'`, everyone else `name null`. Served dates = the term's dates. The users' `secondary_member_type_id` is left untouched.
  5. Set `committee_term_id` on every self-declaration.
  - `down()`: no-op (data migration; the schema `down()`s drop the tables).

- [ ] **Step 1: Write the failing tests** in `tests/Feature/CommitteeDataMigrationTest.php`. Run the migration with `(require database_path('migrations/2026_11_15_100004_move_existing_committees_into_first_term.php'))->up();`

```php
beforeEach(function () {
    $this->seed(MemberTypeSeeder::class);
    $this->post = fn (string $n) => MemberType::where('name', $n)->value('id');
});

it('moves advisors, post holders, the President and declarations into 2026–2029', function () {
    $president = User::factory()->member()->create(['member_id' => 'LT-1974-0026', 'name' => 'Major Md. Rustom Ali (Retd)']);
    $sg = User::factory()->member()->create(['member_id' => 'LT-2003-0001', 'secondary_member_type_id' => ($this->post)('Secretary General')]);
    $svp = User::factory()->member()->create(['member_id' => 'LT-2004-0004', 'secondary_member_type_id' => ($this->post)('Senior Vice President')]);
    DB::table('advisory_body_members')->insert(['name' => 'Advisor', 'sort_order' => 3, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('self_declarations')->insert(['user_id' => $sg->id, 'name' => 'x', 'secondary_member_type_id' => ($this->post)('Secretary General'), 'date' => '2026-02-01', 'status' => 'APPROVED', 'created_at' => now(), 'updated_at' => now()]);

    (require database_path('migrations/2026_11_15_100004_move_existing_committees_into_first_term.php'))->up();

    $term = CommitteeTerm::sole();
    expect($term->label)->toBe('2026–2029')
        ->and($term->starts_on->toDateString())->toBe('2026-01-07')
        ->and($term->ends_on->toDateString())->toBe('2029-01-06')
        ->and(DB::table('advisory_body_members')->value('committee_term_id'))->toBe($term->id)
        ->and(DB::table('self_declarations')->value('committee_term_id'))->toBe($term->id);

    $entries = ExecutiveCommitteeMember::ordered()->get();
    expect($entries->pluck('user_id')->all())->toBe([$president->id, $svp->id, $sg->id])
        ->and($entries[0]->name)->toBe('Major (Rtd.) Md. Rustom Ali')
        ->and($entries[2]->name)->toBe('Md. Mostafijur Rahman Nanna')
        ->and($entries[1]->name)->toBeNull()
        ->and(ExecutiveCommitteeMember::count())->toBe(3);
});

it('does nothing on an empty database or when terms already exist', function () {
    $m = require database_path('migrations/2026_11_15_100004_move_existing_committees_into_first_term.php');
    $m->up();
    expect(CommitteeTerm::count())->toBe(0);

    CommitteeTerm::factory()->create();
    DB::table('advisory_body_members')->insert(['name' => 'A', 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $m->up();
    expect(CommitteeTerm::count())->toBe(1);
});
```

(Fill any other NOT NULL columns of `self_declarations` that the insert needs, e.g. `signature_file`, following the table's migration.)

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/CommitteeDataMigrationTest.php`
Expected: FAIL (migration file not found)

- [ ] **Step 3: Write the migration**

- [ ] **Step 4: Run tests to verify they pass, then dry-run against the local prod copy**

Run: `php artisan test --compact tests/Feature/CommitteeDataMigrationTest.php`
Expected: PASS

Run: `php artisan migrate --pretend` (shows the SQL only, changes nothing). The local DB `alumni_prod` is a prod copy, so **don't run the real migrate without asking the user.**
Expected: the five `2026_11_15_1000*` migrations listed.

- [ ] **Step 5: Run the whole backend suite, then commit**

Run: `php artisan test --compact`
Expected: all green

```bash
vendor/bin/pint --dirty
git add database/migrations/2026_11_15_100004_move_existing_committees_into_first_term.php tests/Feature/CommitteeDataMigrationTest.php
git commit -m "move existing advisory body, post holders and declarations into the 2026-2029 term"
```

---

### Task 10: Admin – API layer, Committee Terms page, sidebar

**Files (alumni-admin):**
- Modify: `src/api/endpoints.ts`, `src/api/client.ts`, `src/types/api.ts`, `src/App.tsx` (routes near lines 83–85), `src/components/Sidebar.tsx` (lines 158–174)
- Create: `src/hooks/useCommitteeTerms.ts`, `src/components/TermSelect.tsx`, `src/pages/CommitteeTermsListPage.tsx`

**Interfaces:**
- Consumes: the backend contracts from Tasks 2–8.
- Produces (types in `src/types/api.ts`):
  - `CommitteeTerm { id: number; label: string; starts_on: string; ends_on: string; is_current: boolean }`
  - `ExecutiveCommitteeEntry { id; committee_term_id; user_id: number | null; name: string | null; photo: string | null; post: { id: number; name: string }; member_id: string | null; profession: string | null; institute: string | null; served_from: string; served_to: string; show_in_archive: boolean; sort_order: number; typed_name: string | null; typed_profession: string | null; typed_institute: string | null; typed_photo: string | null; signature: string | null }`
  - `TermRoster<T> { term: CommitteeTerm | null; data: T[] }`
  - `Member.current_posts?: string[]`, `SelfDeclaration.committee_term?: { id: number; label: string }`, `AdvisoryBodyMember.committee_term_id: number`
  - Endpoints: `committeeTerms`, `committeeTerm(id)`, `executiveCommittee`, `executiveCommitteeMember(id)`, `exports.executiveCommittee`.
  - Client methods: `getCommitteeTerms(): Promise<{ data: CommitteeTerm[] }>`, `createCommitteeTerm(data: { label; starts_on; ends_on; copy_from_term_id?: number; copy_executive?: boolean; copy_advisory?: boolean })`, `updateCommitteeTerm(id, data)`, `deleteCommitteeTerm(id)`, `getExecutiveCommittee(termId: number)`, `createExecutiveCommitteeMember(data: FormData)`, `updateExecutiveCommitteeMember(id, data: FormData)` (POST with `_method=PUT` appended), `deleteExecutiveCommitteeMember(id)`. `getAdvisoryBody(termId?: number): Promise<TermRoster<AdvisoryBodyMember>>` sends `term` when given.
  - `useCommitteeTerms()` → `{ terms, currentTerm, loading, error, refetch }`, where `currentTerm` = the term with `is_current`, else `terms[0]`.
  - `<TermSelect terms value onChange />`: a select of `label` (+ " (current)" when `is_current`). Upcoming terms are labelled " (upcoming)" (`starts_on` > today).
  - `CommitteeTermsListPage` at route `about/committee-terms`:
    - A table of label, start, end and a "Current" badge, with Edit and Delete.
    - The New/Edit dialog has label, start date and end date, all required. On create only, it adds "Copy from" (a term select with a "Don't copy" option) and two checkboxes, "Executive committee" and "Advisory body", both checked by default once a term is chosen.
    - Delete uses a confirm dialog naming the term and saying its executive committee and advisory body entries will be deleted. A 422 shows the server message in a toast.
  - Sidebar: in the About block, before Convening, add "Committee Terms" (`/about/committee-terms`, `CalendarRange` icon) and "Executive Committee" (`/about/executive-committee`, `Users` icon). Rename "Convening Committee" to "Founding Convening Committee". The Executive Committee route itself is added in Task 11.

- [ ] **Step 1: Add the types, endpoints and client methods**
- [ ] **Step 2: Add `useCommitteeTerms`, `TermSelect`, `CommitteeTermsListPage`, the route and the sidebar entries.** Follow `ProgramsListPage.tsx` for the table and dialog structure and `lib/errorHandler.ts` for errors.
- [ ] **Step 3: Verify**

Run: `npm run lint` and `npm run build` in `alumni-admin/`
Expected: both succeed with no new errors

- [ ] **Step 4: Commit (in alumni-admin)**

```bash
git add src
git commit -m "committee terms page and term picker"
```

---

### Task 11: Admin – Executive Committee page

**Files (alumni-admin):**
- Create: `src/hooks/useExecutiveCommittee.ts`, `src/pages/ExecutiveCommitteeListPage.tsx`
- Modify: `src/App.tsx` (route `about/executive-committee`)

**Interfaces:**
- Consumes: Task 10's types, client methods, `useCommitteeTerms`, `TermSelect`, and the existing `apiClient.getMembers(search, undefined, 1, 10)` for the account search.
- Produces:
  - `useExecutiveCommittee(termId: number | null)` → `{ items, loading, error, refetch }`. It skips loading when `termId` is null.
  - When the selected term has ended (`ends_on` < today), an amber notice above the table reads exactly: `Past terms are used for members' certificates. Edit only to fix mistakes.` *(User decision 2026-11-15: certificates stay rebuilt from the records, and admins are warned instead.)*
  - The page has `TermSelect` at the top (defaults to `currentTerm`) and `ExportExcelButton` with `endpoint={endpoints.exports.executiveCommittee}`, `filePrefix="executive-committee"` and `params={{ term: termId }}`.
  - Table columns: Order, Photo, Name, Post, Served (from – to), and "Linked"/"Typed" badge, with Edit and Delete.
  - Add/Edit dialog:
    - **Member account**: a debounced (400 ms) search box listing name + member ID. Picking one sets `user_id` and shows the account name. A "Clear" button unsets it.
    - **Name**: required when there's no account. With an account, the field is labelled "Printed name (optional, overrides the account name)" and maps to `name`/`typed_name`.
    - **Profession** and **Institute**: optional typed values.
    - **Post**: a select from `getMemberTypes()`.
    - **Served from / to**: date inputs, prefilled with the term's dates.
    - **Show in archive**: a checkbox, shown only when served-to is before the term's end.
    - **Order**: a number.
    - **Photo**: a file input with the current-photo preview and a "Remove" button (`remove_photo`).
    - **Signature**: a file input, shown only when the chosen post's name is `President` or `Secretary General`, with a preview and "Remove" (`remove_signature`).
  - Submit sends `FormData` with `committee_term_id` on create. Server 422 field errors show under their fields.

- [ ] **Step 1: Build the hook and page and add the route**
- [ ] **Step 2: Verify**

Run: `npm run lint` and `npm run build` in `alumni-admin/`
Expected: both succeed

- [ ] **Step 3: Commit (in alumni-admin)**

```bash
git add src
git commit -m "executive committee admin page per term"
```

---

### Task 12: Admin – advisory term picker, self-declarations, members' current post

**Files (alumni-admin):**
- Modify: `src/hooks/useAdvisoryBody.ts`, `src/pages/AdvisoryBodyListPage.tsx`, `src/hooks/useSelfDeclarations.ts`, `src/pages/SelfDeclarationsListPage.tsx`, `src/pages/SelfDeclarationDetailPage.tsx`, `src/pages/MembersListPage.tsx` (lines 318–319), `src/pages/MemberDetailPage.tsx` (lines 606–623), `src/api/client.ts` (self-declarations list `term` param)

**Interfaces:**
- Consumes: `useCommitteeTerms`, `TermSelect`, `getAdvisoryBody(termId)`, `Member.current_posts`, `SelfDeclaration.committee_term`.
- Produces:
  - `useAdvisoryBody(termId: number | null)`. The page gets `TermSelect` (default current). New rows send `committee_term_id = termId`. Export passes `params={{ term: termId }}`.
  - Self-declarations list: a `TermSelect` filter (default current, plus an "All terms" option that sends no `term`), and a "Term" column showing `committee_term.label`. The export passes the same `term`.
  - Self-declaration detail: shows "Term: {label}". The Approve button opens a confirm dialog with the exact text `This adds {user name} to the {term label} executive committee as {post name}.` After approval it toasts the server `message`.
  - Members list column and detail field: label "Current Post", value `current_posts.join(', ')`, or "—"/"N/A" when empty. Nothing else on these pages reads `secondary_member_type` any more.

- [ ] **Step 1: Make the changes**
- [ ] **Step 2: Verify**

Run: `npm run lint`, `npm run build`, and `grep -rn "secondary_member_type\b" src/pages` in `alumni-admin/`
Expected: lint and build succeed. The grep shows only SelfDeclaration pages, where it's the declared post, which is correct.

- [ ] **Step 3: Commit (in alumni-admin)**

```bash
git add src
git commit -m "advisory body by term, self-declaration term and approve confirmation, member current post"
```

---

### Task 13: Public site – executive committee and advisory body by term, archive links, renames

**Files (alumni-frontend):**
- Modify: `src/api/endpoints.ts`, `src/api/client.ts`, `src/types/api.ts`, `src/router.tsx` (routes at lines 109–140), `src/components/ExecutiveMembers.tsx`, `src/components/AdvisoryBody.tsx`, `src/components/ConveningCommittee.tsx` (title lines 25–27), `src/components/Header.tsx` (line 36)
- Create: `src/components/PreviousCommittees.tsx`

**Interfaces:**
- Consumes: `GET /api/committee-terms`, `/api/about/executive-committee?term=`, `/api/about/advisory-body?term=`.
- Produces:
  - Types `CommitteeTerm`, `ExecutiveCommitteeEntry` (the public fields only: no `typed_*`, no `signature`), `TermRoster<T>`. Client: `getCommitteeTerms()`, `getExecutiveCommittee(term?: number): Promise<TermRoster<ExecutiveCommitteeEntry>>`, and `getAdvisoryBody(term?: number): Promise<TermRoster<AdvisoryBodyMember>>` (replaces the old `AboutListResponse` return).
  - Routes `/about/executive-members` and `/about/advisory-body` get `validateSearch: (s: Record<string, unknown>) => ({ term: s.term ? Number(s.term) : undefined })`. The components read it with `useSearch`.
  - `ExecutiveMembers`:
    - The heading is "Executive Committee {term.label}", replacing the "Members with Secondary Type" subtitle.
    - Entries whose `post.name` is `President` or `Secretary General` are shown first in a larger two-card row (President left), then everyone else in API order, in the existing card grid.
    - Each card shows photo, name, post, member ID (if any), profession and institute.
    - On a past term's page a "← Current committee" link goes to the page without `term`.
  - `AdvisoryBody`: the same term heading, archive section and back link, with the existing card layout.
  - `<PreviousCommittees terms basePath shownTermId />`: lists every term from `getCommitteeTerms()` except the one being shown, newest first (the public API returns only started terms), each linking to `{basePath}?term={id}` with text `{label}` + "({start year} – {end year})". Heading "Previous committees". Hidden when the list is empty.
  - `ConveningCommittee` heading becomes "Founding Convening Committee" (and the subtitle "Founding Convening Committee members"). The Header menu label becomes "Founding Convening Committee". URLs stay the same.
  - Empty state when `term` is null: "No committee to display."

- [ ] **Step 1: API layer and types**
- [ ] **Step 2: Routes, components, renames**
- [ ] **Step 3: Verify**

Run: `npm run lint` and `npm run build` in `alumni-frontend/`
Expected: both succeed

- [ ] **Step 4: Commit (in alumni-frontend)**

```bash
git add src
git commit -m "executive committee and advisory body by term with previous committees; founding convening committee"
```

---

### Task 14: Public site – self-declaration form for the current term, profile card post

**Files (alumni-frontend):**
- Modify: `src/components/SelfDeclaration.tsx` (gating at lines 164–296 and the heading near line 319), `src/components/dashboard/ProfileCard.tsx` (lines 27, 126–127), `src/api/endpoints.ts`, `src/api/client.ts`, `src/types/api.ts`

**Interfaces:**
- Consumes: `GET /api/user/self-declaration` → `{ term: CommitteeTerm | null; declaration: SelfDeclaration | null }`, and `User.current_posts: string[]`.
- Produces:
  - Client `getMySelfDeclaration(): Promise<SelfDeclarationStatus>`. Type `SelfDeclarationStatus`. `User.current_posts?: string[]`.
  - `SelfDeclaration.tsx` stops reading `user.secondary_member_type_id` (removes the toast effect, the submit guard and the "already has secondary type" screen). On mount it loads the status (reloading after a successful submit) and shows a spinner while loading. Then:
    - `term === null` → a yellow notice: heading `স্ব-ঘোষণাপত্র এখনো চালু হয়নি`, text `পরবর্তী কমিটির স্ব-ঘোষণাপত্র এখনো চালু হয়নি।` *(Ruling: the form is in Bangla. This is the Bangla for the spec's "Self-declarations for the next committee are not open yet.", which stays the English server message.)*
    - `declaration.status === 'PENDING'` → the existing pending screen.
    - `declaration.status === 'APPROVED'` → a green notice: heading `স্ব-ঘোষণাপত্র অনুমোদিত`, text `{term.label} কমিটির জন্য আপনার স্ব-ঘোষণাপত্র অনুমোদিত হয়েছে। পদবী: {post name}`.
    - Otherwise (none, or rejected, which keeps the existing rejected-reason display) → the form, with a read-only line under the title: `কমিটির মেয়াদ: {term.label}`.
  - `ProfileCard` shows `user.current_posts.join(', ')` where it showed `secondary_member_type.name`, and nothing when the list is empty.

- [ ] **Step 1: Make the changes**
- [ ] **Step 2: Verify**

Run: `npm run lint`, `npm run build`, and `grep -rn "secondary_member_type_id" src/components/SelfDeclaration.tsx` in `alumni-frontend/`
Expected: lint and build succeed. The grep shows only the form field for the declared post (schema, `watch`, `setValue`, submit payload), not any gate.

- [ ] **Step 3: Commit (in alumni-frontend)**

```bash
git add src
git commit -m "self-declaration form for the current term; profile card shows current post"
```

---

### Task 15: Public site – certificate signatories

**Files (alumni-frontend):**
- Modify: `src/components/Certificate.tsx`, `src/components/certificate/MembershipCertificate.tsx` (signature blocks at lines ~300–400, footer line 425), `src/lib/certificateGenerator.ts` (signature at line 13, render at line 37), `src/api/endpoints.ts`, `src/api/client.ts`, `src/types/api.ts`

**Interfaces:**
- Consumes: `GET /api/user/certificate-signatories` → `{ date: string; president: Signatory; secretary_general: Signatory }`, where `Signatory { name: string | null; signature: string | null }`. `signature` is a data URL.
- Produces:
  - Types `Signatory`, `CertificateSignatories`. Client `getCertificateSignatories(): Promise<CertificateSignatories>`.
  - `MembershipCertificate({ user, signatories }: { user: User; signatories: CertificateSignatories })`. Each signature block:
    - shows `<img src={signature}>` (max height 18 mm, centred) above the line when `signature` is set;
    - prints `name` in bold when set, and leaves out the name line when null (the post title still prints);
    - prints the post titles "Secretary General" (left) and "President" (right) as now.
  - The footer line `This is an auto-generated certificate and does not require a physical signature.` renders only when either signature is missing.
  - `generateCertificate(user: User, signatories: CertificateSignatories)` passes both props.
  - `Certificate.tsx` loads signatories on mount. While loading: the certificate preview and Download button are replaced by a spinner (the button is disabled). On failure: a red message `Could not load the certificate signatories. Please refresh the page.` and no certificate, never the old hard-coded names.
  - The hard-coded strings `Md. Mostafijur Rahman Nanna` and `Major (Rtd.) Md. Rustom Ali` no longer appear in `src/`.

- [ ] **Step 1: Make the changes**
- [ ] **Step 2: Verify**

Run: `npm run lint`, `npm run build`, and `grep -rn "Rustom\|Mostafijur" src` in `alumni-frontend/`
Expected: lint and build succeed. The grep finds nothing.

- [ ] **Step 3: Commit (in alumni-frontend)**

```bash
git add src
git commit -m "certificate prints the signatories in office on the issued-on date"
```

---

### Task 16: End-to-end check in the running apps

**Files:** a throwaway script in `C:\Users\Tushar\playwright-scripts\committee-terms-smoke.mjs` (not committed)

- [ ] **Step 1: Back up the local DB, then migrate it.** Ask the user first: `alumni_prod` is a prod copy and this writes to it. Once they agree, run `php artisan migrate` and check `CommitteeTerm::count() === 1`, `ExecutiveCommitteeMember::count() === 19` and `AdvisoryBodyMember::whereNull('committee_term_id')->count() === 0` via `php artisan tinker --execute`.
- [ ] **Step 2: Start the API, frontend (5173) and admin (5174)** as background tasks, then run a Playwright script with real Chrome (`channel: 'chrome'`) that:
  - opens `/about/executive-members` and asserts "2026–2029" and the President card;
  - opens `/about/advisory-body` and asserts 26 cards;
  - logs into admin and opens Committee Terms, Executive Committee and Advisory Body, asserting each table loads.

  Signing in as a member to load the certificate needs a member password. Ask the user before resetting any password on the prod copy.
- [ ] **Step 3: Report the results**, with screenshots saved to the scratchpad.

---

## Self-review notes

- Spec coverage:
  - terms table and rules → T1–T2;
  - executive entries, linked or typed, overrides, signatures → T1, T3;
  - advisory per term → T1, T4, T12;
  - member types → T1;
  - self-declarations per term and approve-adds → T6, T12, T14;
  - migration → T9;
  - public API → T2, T4;
  - signatories → T8, T15;
  - current posts → T7, T12, T14;
  - copy → T5;
  - deletion rules → T2;
  - account deletion → T7;
  - admin pages → T10–T12;
  - public pages and renames → T13;
  - gap and no-terms edge cases → T4 tests;
  - certificate image CORS → T8 ruling (data URL).
- Rulings made in this plan, beyond the spec:
  - the term column is nullable in the database (T1);
  - full-term entries follow term date edits and the rest are clamped (T2);
  - signatures are returned as data URLs (T8);
  - the nearest-holder tie goes to the earlier holder (T8);
  - the user-delete hook doesn't copy the photo (T7);
  - Bangla copy on the member form (T14);
  - the Previous committees list shows every term except the one displayed (T13);
  - the President is looked up by member ID, not user id (T9).
