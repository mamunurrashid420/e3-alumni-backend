# Event Kinds and Fee List Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Each event gets an admin-chosen kind (gathering or competition form) and a fee list (Member + Guest always, plus free-text extra rows); registrants enter a count per row, the server computes the total and keeps a price snapshot per registration.

**Architecture:** Backend adds `events.kind`, `event_fees`, `event_registration_fees` and participant columns, moves the old `events.fee` into Member/Guest rows, and prices registrations in one service used by both register endpoints. The admin app edits kind + fee list and shows the breakdown; the public app replaces three copies of the registration form with one shared component.

**Tech Stack:** Laravel 12 / PHP 8.3 / PostgreSQL / Pest 4 / maatwebsite/excel; React 19 + TS (alumni-frontend Tailwind v4 + node:test, alumni-admin Tailwind v3).

**Spec:** `alumni-backend/docs/superpowers/specs/2026-11-19-event-fee-list-design.md` — read it first; it holds the field table, the fee rules and the migration rules.

## Global Constraints

- Three git repos (`alumni-backend`, `alumni-frontend`, `alumni-admin`), each on `master`; work on branch `feature/event-fees` in each. No `Co-Authored-By` trailers, no "Generated with" lines.
- Backend: curly braces always, explicit return types, PHPDoc over inline comments, enum cases TitleCase; `vendor/bin/pint --dirty` before each backend commit; tests with `php artisan test --compact <file>` (needs PG database `alumni_test`).
- No new routes. Existing endpoints only: `POST /events`, `PUT /events/{event}` (admin sends FormData with `_method=PUT`), `POST /events/{event}/register`, `POST /events/{event}/register-guest`, `GET /events/{event}/registrations`, exports.
- Fee types: `member` | `guest` | `extra`. Member and Guest rows are named exactly `Member` and `Guest`, exist once per event, cannot be deleted.
- Counts: integer 0–50 per row. Non-logged-in Guest count ≥ 1 (includes the registrant). A member's Member count is always 1, whatever the request says.
- Total = Σ count × amount, computed on the server only. `participant_fee`, `total_fees`, `guest_count` sent by a browser are never read.
- Money math in integer poisha (`(int) round($amount * 100)`), stored as `decimal(10,2)`.
- Batch value format `SSC 2005` / `JSC 2003`, years `StoreMembershipApplicationRequest::EARLIEST_BATCH_YEAR`–`LATEST_BATCH_YEAR` (1969–2040); required for everyone on gathering events, never on competitions.
- Gender values `App\Enums\Gender` (`MALE`/`FEMALE`/`OTHER`).
- UI copy, verbatim: `SSC/JSC batch`, `Member (you)`, `Guest (including you)`, `Member? Log in to register`, `Total`, `Team / Institute name`, `Total team members`, `Occupation with institute name`. Currency prefix `৳`.
- Payment document stays optional (unchanged).
- Both React apps: API changes go in `src/api/endpoints.ts` (if paths change — they don't here), `src/api/client.ts`, `src/types/api.ts` together; run `npm run lint` and `npm run build` before committing.

## Review Focus

1. Decimal amounts such as ৳333.33 × 3 must total exactly 999.99, not 999.9899. → Task 4 test `adds decimal amounts without drift`.
2. An admin deletes an extra row while someone has the form open; their submit carries a dead fee id and must get a 422 that says to reload, not a 500. → Task 4 test `rejects a deleted fee row with a reload message`.
3. A cleared count box arrives in FormData as an empty string and must count as 0, not fail as "must be an integer". → Task 4 test `treats an empty count as zero`.
4. Event 8 on prod is open with no old fee; after migrating it charges ৳0 until the admin sets prices. → Task 2 test `gives events without a fee zero amounts` + Task 10 step to set its fees right after migrating.
5. An admin changes an event from gathering to competition after people registered; the stored batch/occupation must still show in the admin list and export. → Task 5 test `keeps stored fields after the event kind changes`.

---

### Task 1: Kinds, fee tables and models (backend)

**Files:**
- Create: `app/Enums/EventKind.php`, `app/Enums/EventFeeType.php`, `app/Models/EventFee.php`, `app/Models/EventRegistrationFee.php`
- Create: `database/migrations/2026_11_19_100000_add_kind_to_events_table.php`, `..._100001_create_event_fees_table.php`, `..._100002_create_event_registration_fees_table.php`, `..._100003_add_participant_fields_to_event_registrations_table.php`
- Modify: `app/Models/Event.php`, `app/Models/EventRegistration.php`, `database/factories/EventFactory.php`
- Test: `tests/Feature/EventFeeTest.php` (new; Tasks 1 and 3)

**Interfaces:**
- Produces: `EventKind` cases `Reunion='reunion'`, `GetTogether='get_together'`, `Picnic='picnic'`, `StudyTour='study_tour'`, `OtherGathering='other_gathering'`, `Sports='sports'`, `Debate='debate'`, `Fair='fair'`, `OtherCompetition='other_competition'`; `isCompetition(): bool` (true for the last four); `label(): string` = `Reunion`, `Get-together`, `Picnic`, `Study tour`, `Other gathering`, `Sports competition`, `Debate competition`, `Fair`, `Other competition`.
- Produces: `EventFeeType` cases `Member='member'`, `Guest='guest'`, `Extra='extra'`.
- Produces: `event_fees(id, event_id fk cascade, type string, name string(100), amount decimal(10,2), sort_order unsigned int default 0, timestamps)`; `event_registration_fees(id, event_registration_id fk cascade, event_fee_id fk nullable nullOnDelete, name string(100), amount decimal(10,2), count unsigned smallint, subtotal decimal(10,2), timestamps)`; `events.kind string default 'other_gathering'`; `event_registrations.father_name`, `gender`, `occupation`, `team_name` (nullable strings 255) and `team_member_count` (nullable unsigned int).
- Produces: `Event::fees(): HasMany` ordered by `sort_order` then `id`; `Event::$with = ['fees']`; `Event` cast `kind => EventKind::class`; `Event::booted()` `created` hook inserts Member (sort 0) and Guest (sort 1) rows at amount 0 when the event has none. `EventFee` casts `type => EventFeeType::class`, `amount => 'decimal:2'`. `EventRegistration::feeLines(): HasMany` (EventRegistrationFee, ordered by id); fillable gains the five participant columns. `EventFactory` default `kind => EventKind::OtherGathering`; state `withFees(float $member = 500, float $guest = 1000, array $extras = [])` (`$extras` = `['Ex-student' => 800]`, created via `afterCreating`, sort_order after Guest).

- [ ] **Step 1: Write failing tests** in `tests/Feature/EventFeeTest.php` (`uses(RefreshDatabase::class)`):
  - `it('creates member and guest fee rows for a new event')`: `Event::factory()->create()` → `$event->fees` has 2 rows; types `[member, guest]`, names `['Member','Guest']`, amounts `'0.00'`, sort_order `[0,1]`.
  - `it('groups event kinds into gathering and competition forms')`: `EventKind::Sports->isCompetition()` true, `EventKind::Picnic->isCompetition()` false, `EventKind::GetTogether->label()` `'Get-together'`.
  - `it('builds fee rows with the factory state')`: `Event::factory()->withFees(500, 1000, ['Ex-student' => 800])->create()` → amounts `['500.00','1000.00','800.00']`, third row type `extra`.
  - `it('deletes fee rows and registration lines with the event')`: event + registration + one line; `$event->delete()` → `EventFee::count()` 0, `EventRegistrationFee::count()` 0.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/EventFeeTest.php` — Expected: FAIL (class `EventKind` not found).
- [ ] **Step 3: Implement** the enums, four migrations (each `down()` reverses), models, relations, hook and factory state above. Leave `events.fee` alone (Task 2 removes it).
- [ ] **Step 4: Run** `php artisan test --compact tests/Feature/EventFeeTest.php tests/Feature/EventTest.php` — Expected: PASS.
- [ ] **Step 5: Commit** — `git checkout -b feature/event-fees` first; `vendor/bin/pint --dirty`; `git commit -m "feat: event kinds, fee rows and registration fee lines"`.

### Task 2: Move the old fee into fee rows (backend)

**Files:**
- Create: `database/migrations/2026_11_19_100004_move_event_fee_into_event_fees_table.php`
- Modify: `app/Models/Event.php` (drop `fee` from fillable/casts), `app/Http/Requests/Api/StoreEventRequest.php`, `UpdateEventRequest.php` (drop `fee` rule), `app/Http/Controllers/Api/EventController.php` (drop the `fee` block in `update`, lines ~245–249), `app/Http/Resources/Api/EventResource.php`, `EventListResource.php` (drop `fee`), `app/Exports/EventsExport.php` (replace `Fee` with `Member Fee` and `Guest Fee` from the fee rows)
- Test: `tests/Feature/EventFeeMigrationTest.php` (new); fix `tests/Feature/EventTest.php` and `tests/Feature/ExcelExportTest.php` where they set or assert `fee`

**Interfaces:**
- Consumes: Task 1 tables.
- Produces: no `events.fee` column. Migration `up()` uses `DB::table()` only (no models, no hook):
  1. For each event without fee rows: insert Member (sort 0) and Guest (sort 1) with `amount = coalesce(fee, 0)`.
  2. For each registration with non-null `participant_fee`: `user_id` set → lines Member ×1 and, if `guest_count > 0`, Guest × `guest_count`; `user_id` null → Guest × (1 + `guest_count`). `amount = participant_fee`, `subtotal = amount × count`, `event_fee_id` = that event's row. `total_fees` untouched.
  3. Drop `events.fee`.
  `down()`: add `fee decimal(10,2) nullable`, fill it from each event's Member row amount.

- [ ] **Step 1: Write failing tests** in `tests/Feature/EventFeeMigrationTest.php`. Pattern: `$migration = require database_path('migrations/2026_11_19_100004_move_event_fee_into_event_fees_table.php'); $migration->down();` then seed old-style rows with `DB::table()` (events inserted via `DB::table('events')->insertGetId()` so no fee rows exist), then `$migration->up();`.
  - `it('moves the old fee into member and guest rows')`: event fee 500 → Member and Guest rows `'500.00'`; `Schema::hasColumn('events','fee')` false.
  - `it('gives events without a fee zero amounts')`: event fee null → both rows `'0.00'`.
  - `it('backfills lines for member and guest registrations')`: member registration (user_id set, participant_fee 500, guest_count 2, total_fees 1500) → lines Member ×1 subtotal `'500.00'` + Guest ×2 subtotal `'1000.00'`; guest registration (user_id null, participant_fee 500, guest_count 1) → one line Guest ×2 subtotal `'1000.00'`; registration with null participant_fee → no lines; total_fees unchanged.
  - `it('restores the fee column on rollback')`: after `up()`, set Member amount 700, `down()` → `events.fee` = `'700.00'`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/EventFeeMigrationTest.php` — Expected: FAIL (migration file missing).
- [ ] **Step 3: Implement** the migration and remove every `fee` reference listed under Files (`grep -rn "'fee'\|->fee\b" app tests` must return only fee-row code).
- [ ] **Step 4: Run** `php artisan test --compact tests/Feature/EventFeeMigrationTest.php tests/Feature/EventTest.php tests/Feature/ExcelExportTest.php` — Expected: PASS.
- [ ] **Step 5: Commit** — pint; `git commit -m "feat: move event fee into member and guest fee rows"`.

### Task 3: Kind and fee list on event create/update (backend)

**Files:**
- Create: `app/Http/Resources/Api/EventFeeResource.php`
- Modify: `app/Http/Requests/Api/StoreEventRequest.php`, `UpdateEventRequest.php`, `app/Http/Controllers/Api/EventController.php` (`store`, `update`, new private `syncFees`), `app/Http/Resources/Api/EventResource.php`, `EventListResource.php`, `app/Exports/EventsExport.php` (add `Kind` column = label)
- Test: `tests/Feature/EventFeeTest.php`; update store/update payloads in `tests/Feature/EventTest.php`

**Interfaces:**
- Produces request shape (FormData or JSON): `kind` (EventKind value), `fees[i][type]`, `fees[i][name]`, `fees[i][amount]`, `fees[i][id]` (existing extra rows only). Store: `kind` required, `fees` required. Update: both `sometimes`; absent `fees` leaves the list untouched.
- Rules: `fees` array min 2 max 20; `fees.*.type` required `Rule::enum(EventFeeType::class)`; `fees.*.name` `required_if:fees.*.type,extra`, nullable string max 100; `fees.*.amount` required numeric min 0 max 1000000; `fees.*.id` nullable integer. `after()` hook: exactly one `member` and one `guest` (error key `fees`, message `The fee list needs exactly one Member and one Guest row.`); extra names unique after `trim` + `mb_strtolower` (key `fees`, message `Fee row names must be different.`).
- `private function syncFees(Event $event, array $fees): void` — sort_order = position in the submitted list; Member/Guest matched by type (name forced to `Member`/`Guest`); extra with `id` must be an extra row of this event, else `ValidationException` on `fees.{i}.id` (`This fee row does not belong to the event.`); extras missing from the list are deleted. `store`/`update` run in `DB::transaction`, then `$event->load('fees')`.
- Resource keys added to both event resources: `kind`, `kind_label`, `is_competition`, `fees` (`EventFeeResource`: `id`, `type`, `name`, `amount` as float).

- [ ] **Step 1: Write failing tests** (super admin via the factory state `EventTest.php` already uses):
  - `it('stores an event with kind and fee list')`: POST `/api/events` with `kind: 'picnic'`, fees member 500, guest 1000, extra `Ex-student` 800, extra `Child (under 3)` 0 → 201; `data.kind` `picnic`, `data.kind_label` `Picnic`, `data.is_competition` false, `data.fees` count 4, `data.fees.2.name` `Ex-student`, `data.fees.3.amount` 0.
  - `it('requires kind and fees when storing an event')`: no `kind`/`fees` → 422 on both.
  - `it('requires exactly one member and one guest fee')`: fees without guest → 422 `fees`.
  - `it('rejects duplicate extra fee names')`: `Ex-student` and ` ex-student ` → 422 `fees`.
  - `it('updates, reorders and deletes extra fee rows')`: `withFees(500, 1000, ['A' => 10, 'B' => 20])`; PUT fees `[member 600, guest 1100, {id: B, name: 'B', amount: 25}, {extra 'C', 5}]` → `A` gone, `B` sort_order 2 amount `'25.00'`, `C` sort_order 3, Member `'600.00'`.
  - `it('keeps the fee list when an update sends no fees')`: PUT `status: closed` only → fees unchanged.
  - `it('rejects a fee id from another event')`: extra with another event's fee id → 422 `fees.2.id`.
  - `it('shows kind and fees on the public event list')`: GET `/api/events` → `data.0.fees.0.type` `member`, `data.0.kind` present.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/EventFeeTest.php` — Expected: FAIL.
- [ ] **Step 3: Implement** the rules, `syncFees`, resources and the `Kind` export column; add `kind` + fees to the existing store/update tests in `EventTest.php`.
- [ ] **Step 4: Run** `php artisan test --compact tests/Feature/EventFeeTest.php tests/Feature/EventTest.php tests/Feature/ExcelExportTest.php` — Expected: PASS.
- [ ] **Step 5: Commit** — pint; `git commit -m "feat: admin sets event kind and fee list"`.

### Task 4: Registration counts, participant fields and server totals (backend)

**Files:**
- Create: `app/Services/EventRegistrationPricing.php`, `app/Http/Resources/Api/EventRegistrationFeeResource.php`
- Modify: `app/Http/Requests/Api/StoreEventRegistrationRequest.php`, `StoreEventGuestRegistrationRequest.php`, `app/Http/Controllers/Api/EventController.php` (`register`, `registerGuest`, `registrations` eager-loads `feeLines`), `app/Http/Resources/Api/EventRegistrationResource.php`
- Test: `tests/Feature/EventRegistrationFeeTest.php` (new); update fee assertions in `tests/Feature/EventTest.php` (lines ~106–136)

**Interfaces:**
- Produces `EventRegistrationPricing::price(Event $event, array $counts, bool $asMember): array` returning `['lines' => list<array{event_fee_id:int,name:string,amount:string,count:int,subtotal:string}>, 'total' => string, 'own_amount' => string, 'people' => int]`, throwing `ValidationException`:
  - key not an id of `$event->fees` → `counts`: `This event's fees have changed. Please reload the page and try again.`
  - Member row: `$asMember` → count 1 regardless of input; otherwise count > 0 → `counts.{id}`: `Log in as a member to use the Member fee.`
  - Guest row: `$asMember` → default 0; otherwise default 1 when absent/null, < 1 → `counts.{id}`: `At least one guest (you) is required.`
  - null/empty count = 0. Lines only for count > 0, in fee order. `own_amount` = Member amount (member) or Guest amount (non-member). Poisha integer math.
- Request rules (both): `counts` nullable array; `counts.*` nullable integer min 0 max 50; `father_name`, `occupation`, `team_name` nullable string max 255; `gender` nullable `Rule::enum(Gender::class)`; `team_member_count` nullable integer min 1 max 500; `ssc_jsc` nullable string `regex:/^(SSC|JSC) \d{4}$/` plus year within the batch constants (`after()` hook, message `Choose an SSC/JSC batch between 1969 and 2040.`). Guest request: `ssc_jsc` `Rule::requiredIf(fn (): bool => ! $this->route('event')->kind->isCompetition())`. Remove `participant_fee`, `total_fees`, `guest_count`. Keep `name`/`phone`/`address` rules as today.
- Controller: price first (before storing the upload). Member fallbacks from `memberProfile`: `ssc_jsc` → `SSC {ssc_year}` else `JSC {jsc_year}`; `father_name`, `gender`; `occupation` → `profession`, `designation`, `institute_name` joined with `, ` (non-empty only). Gathering with no batch after fallback → `ValidationException` `ssc_jsc`: `The SSC/JSC batch is required.` Competition: store `ssc_jsc`/`occupation` null; gathering: store `team_name`/`team_member_count` null. Create registration with `participant_fee = own_amount`, `total_fees = total`, `guest_count = people - 1`, then `feeLines()->createMany($lines)` inside `DB::transaction`.
- `EventRegistrationResource` adds `father_name`, `gender`, `occupation`, `team_name`, `team_member_count`, `fees` (`EventRegistrationFeeResource`: `name`, `amount` float, `count`, `subtotal` float).

- [ ] **Step 1: Write failing tests** in `tests/Feature/EventRegistrationFeeTest.php`. Fixture: picnic event `withFees(500, 1000, ['Ex-student' => 800, 'Child (under 3)' => 0])`; member = user with `member_id` and a `MemberProfile` (`ssc_year` 2005). Gathering payloads include `ssc_jsc: 'SSC 2005'` unless the test is about it.
  - `it('charges a member their fee plus the people they bring')`: counts `{guest: 2, child: 1}` + `total_fees: 1` + `participant_fee: 1` → 201; registration `total_fees '2500.00'`, `participant_fee '500.00'`, `guest_count 3`; lines Member×1, Guest×2, Child (under 3)×1 subtotal `'0.00'`.
  - `it('ignores a member count sent by a member')`: counts `{member: 5}` → Member line count 1, total `'500.00'`.
  - `it('charges a non-member the guest fee for themselves')`: guest endpoint, no counts → one line Guest×1, total `'1000.00'`.
  - `it('counts the registrant inside the guest count')`: counts `{guest: 3, ex-student: 1}` → total `'3800.00'`.
  - `it('rejects a guest count below one for non-members')`: `{guest: 0}` → 422 `counts.{guestId}`.
  - `it('rejects the member fee for non-members')`: `{member: 1}` → 422 `counts.{memberId}`.
  - `it('rejects a deleted fee row with a reload message')`: counts for a deleted extra id → 422 `counts`, message contains `reload`.
  - `it('rejects counts above 50')` → 422 `counts.{id}`.
  - `it('treats an empty count as zero')`: multipart `counts[{exId}] = ''` → 201, no Ex-student line.
  - `it('adds decimal amounts without drift')`: guest fee 333.33, guest count 3 → total `'999.99'`.
  - `it('keeps the charged price after the admin edits or deletes a fee row')`: register, then change Guest amount and delete Ex-student → line amount/name unchanged; deleted row's line has `event_fee_id` null.
  - `it('requires an SSC/JSC batch on gathering events')`: guest endpoint without `ssc_jsc` → 422 `ssc_jsc`; `'JSC 2003'` → 201; `'SSC 1950'` and `'2005'` → 422.
  - `it('does not require a batch on competition events')`: `kind: sports`, no `ssc_jsc`, `team_name: 'Jahapur XI'`, `team_member_count: 11`, `occupation: 'x'` → 201; stored `occupation` null, `team_name` `Jahapur XI`.
  - `it('fills a member batch from the profile')`: profile `ssc_year` null, `jsc_year` 2003, no `ssc_jsc` sent → stored `JSC 2003`.
  - `it('requires a member without a batch on the profile to choose one')`: both years null → 422 `ssc_jsc`.
  - `it('does not store the payment file when the registration is rejected')`: `Storage::fake('public')`, invalid counts + `payment_document` → 422, `Storage::disk('public')->allFiles()` empty.
  - `it('returns the fee breakdown to the admin')`: GET `/api/events/{id}/registrations` as super admin → `data.0.fees.0.name` `Member`, `data.0.father_name` present.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/EventRegistrationFeeTest.php` — Expected: FAIL.
- [ ] **Step 3: Implement** the service, requests, controller changes and resources; update the existing fee assertions in `EventTest.php` to the new computed values.
- [ ] **Step 4: Run** `php artisan test --compact tests/Feature/EventRegistrationFeeTest.php tests/Feature/EventTest.php tests/Feature/AdminRouteMiddlewareTest.php` — Expected: PASS.
- [ ] **Step 5: Commit** — pint; `git commit -m "feat: price event registrations from the fee list on the server"`.

### Task 5: Registrations export (backend)

**Files:**
- Modify: `app/Exports/EventRegistrationsExport.php`, `app/Http/Controllers/Api/EventController.php` (`exportRegistrations` passes the event and eager-loads `feeLines`)
- Test: `tests/Feature/ExcelExportTest.php`

**Interfaces:**
- Produces: `new EventRegistrationsExport(Builder $query, Event $event)` (promoted `protected Event $event`, calls `parent::__construct($query)`). Columns in order: `ID`, `Name`, `Member ID`, `Email`, `Phone`, `Father's Name`, `Gender`, `Address`, `SSC/JSC Batch`, `Occupation`, `Team / Institute`, `Team Members`, one `"{fee name} count"` column per current fee row of the event (sum of that registration's line counts with that `event_fee_id`), `Fee Breakdown` (all lines as `Member ×1 @ 500.00; Guest ×2 @ 1000.00`), `Total Fees`, `Guest Details`, `Payment Document`, `Notes`, `Registered At`. Old `Guests` and `Fee` columns removed.

- [ ] **Step 1: Write failing tests** following the file's `Excel::fake()` / `Excel::assertDownloaded` pattern:
  - `it('exports one count column per fee row')`: event with Ex-student row, one registration with Guest×2 → headings include `Guest count`, `Ex-student count`, `Fee Breakdown`; mapped row has `2` under `Guest count`.
  - `it('keeps stored fields after the event kind changes')`: register on a picnic with `SSC 2005`, change event kind to `sports` → export row still has `SSC 2005`; `GET /registrations` still returns `ssc_jsc`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/ExcelExportTest.php` — Expected: FAIL.
- [ ] **Step 3: Implement** the constructor and columns.
- [ ] **Step 4: Run** `php artisan test --compact` (whole suite) — Expected: PASS.
- [ ] **Step 5: Commit** — pint; `git commit -m "feat: fee counts and participant fields in the registrations export"`.

### Task 6: Event form kind and fee list editor (alumni-admin)

**Files:**
- Create: `src/components/events/EventFeeListEditor.tsx`
- Modify: `src/types/api.ts`, `src/api/client.ts` (`createEvent`, `updateEvent`), `src/lib/constants.ts`, `src/pages/CreateEventPage.tsx`, `src/pages/EditEventPage.tsx`

**Interfaces:**
- Consumes: Task 3 API.
- Produces types: `EventKind` (the nine values), `EventFeeType = 'member' | 'guest' | 'extra'`, `EventFee { id: number; type: EventFeeType; name: string; amount: number }`, `EventFeeInput { id?: number; type: EventFeeType; name: string; amount: string }`; `Event` gains `kind`, `kind_label`, `is_competition`, `fees: EventFee[]`, loses `fee`. `EVENT_KINDS: { value: EventKind; label: string; group: 'Gathering' | 'Competition' }[]` in `constants.ts` (labels as the backend enum).
- `createEvent`/`updateEvent` take `kind?: EventKind` and `fees?: EventFeeInput[]`, appended as `fees[i][type|name|amount]` and `fees[i][id]` when set; `fee` removed. Close-event and add-photos calls keep sending no `fees`.
- `EventFeeListEditor` props `{ value: EventFeeInput[]; onChange: (next: EventFeeInput[]) => void }`: Member and Guest rows show a fixed name and an amount input, no delete; extra rows have name + amount inputs, delete, move up/down; button `Add fee row`. New events start with `[{type:'member',name:'Member',amount:''},{type:'guest',name:'Guest',amount:''}]`.
- Pages: required `Event kind` select with `<optgroup>` Gathering / Competition; submit blocked with an inline message when an amount is empty/negative or an extra name is empty; server 422 messages shown via `lib/errorHandler.ts`.

- [ ] **Step 1:** Implement types, client, constants, editor and both pages.
- [ ] **Step 2: Run** `npm run lint` and `npm run build` in `alumni-admin` — Expected: no errors.
- [ ] **Step 3: Manual check** (backend + admin dev servers): create a Picnic with Member 500, Guest 1000, `Ex-student` 800; edit it, reorder and delete the extra row, save; close the event from the detail page and confirm the fee list is unchanged.
- [ ] **Step 4: Commit** — `git checkout -b feature/event-fees` first; `git commit -m "feat: event kind and fee list editor"`.

### Task 7: Registration breakdown in event detail (alumni-admin)

**Files:**
- Modify: `src/types/api.ts` (`EventRegistration` gains `father_name`, `gender`, `occupation`, `team_name`, `team_member_count`, `fees: { name: string; amount: number; count: number; subtotal: number }[]`), `src/pages/EventDetailPage.tsx`

**Interfaces:**
- Registrations table shows a `Fees` column like `Member ×1, Guest ×2` and `Total` as `৳2,500`; the row detail shows father's name, gender, SSC/JSC batch and occupation for gathering events, or team / institute name and team members for competitions (by `event.is_competition`), and every non-null stored field regardless of kind. The kind label appears in the event header.

- [ ] **Step 1:** Implement.
- [ ] **Step 2: Run** `npm run lint` and `npm run build` — Expected: no errors.
- [ ] **Step 3: Manual check:** a registration from Task 9's flow shows its breakdown and total; Export button downloads the new columns.
- [ ] **Step 4: Commit** — `git commit -m "feat: show registration fee breakdown and participant details"`.

### Task 8: Fee preview and batch helpers (alumni-frontend)

**Files:**
- Create: `src/lib/eventRegistration.ts`, `tests/eventRegistration.test.ts`
- Modify: `src/types/api.ts` (`EventKind`, `EventFeeType`, `EventFee` as in Task 6; `Event` gains `kind`, `kind_label`, `is_competition`, `fees`, loses `fee`)

**Interfaces:**
- Produces in `eventRegistration.ts`:
  - `visibleFees(fees: EventFee[], asMember: boolean): EventFee[]` — drops the Member row when `!asMember`.
  - `initialCounts(fees: EventFee[], asMember: boolean): Record<number, number>` — Member 1 (member only), Guest `asMember ? 0 : 1`, extras 0.
  - `feeTotal(fees: EventFee[], counts: Record<number, number>, asMember: boolean): number` — same rules as the server (member forced 1, member ignored for non-members); computes in poisha.
  - `formatBatch(exam: 'SSC' | 'JSC', year: number): string` → `'SSC 2005'`.
  - `batchFromProfile(profile: { ssc_year: number | null; jsc_year: number | null } | null | undefined): { exam: 'SSC' | 'JSC'; year: number } | null` — SSC first, else JSC.
  - `formatTaka(amount: number): string` → `'৳2,500'` (no decimals when whole, else 2).

- [ ] **Step 1: Write failing tests** (`node:test`, import from `'../src/lib/eventRegistration.ts'`), fees `[member 500, guest 1000, Ex-student 800, Child (under 3) 0]`:
  - member: `feeTotal(fees, {member:9, guest:2, child:1}, true)` = 2500; `initialCounts` member → `{member:1, guest:0, ex:0, child:0}`.
  - non-member: `feeTotal(fees, {guest:3, ex:1}, false)` = 3800; `feeTotal(fees, {member:1, guest:1}, false)` = 1000; `visibleFees(fees, false)` has no member row.
  - drift: guest 333.33 × 3 = 999.99.
  - `batchFromProfile({ssc_year:null, jsc_year:2003})` → `{exam:'JSC', year:2003}`; both null → `null`; `formatBatch('SSC', 2005)` → `'SSC 2005'`; `formatTaka(2500)` → `'৳2,500'`, `formatTaka(999.99)` → `'৳999.99'`.
- [ ] **Step 2: Run** `npm test` in `alumni-frontend` — Expected: FAIL (module missing).
- [ ] **Step 3: Implement** `eventRegistration.ts` and the type changes.
- [ ] **Step 4: Run** `npm test` — Expected: PASS.
- [ ] **Step 5: Commit** — `git checkout -b feature/event-fees` first; `git commit -m "feat: event fee preview and batch helpers"`.

### Task 9: Shared registration form (alumni-frontend)

**Files:**
- Create: `src/components/events/EventRegistrationForm.tsx`
- Modify: `src/api/client.ts` (`registerForEvent`, `registerGuestForEvent`), `src/components/EventDetail.tsx`, `src/components/ui/homepage/GetTogetherSection.tsx`, `src/components/ui/homepage/UpcomingEventsSection.tsx`

**Interfaces:**
- Consumes: Task 8 helpers; `BATCH_YEAR_OPTIONS` from `src/lib/siteSettings.ts`; `useAuthStore` user/profile.
- Client payload (both methods) `EventRegistrationPayload { counts: Record<number, number>; name?; phone?; address?; father_name?; gender?: 'MALE'|'FEMALE'|'OTHER'; ssc_jsc?; occupation?; team_name?; team_member_count?: number; guest_details?; notes?; payment_document?: File | null }`; always sent as FormData with `counts[<id>]`; `participant_fee`, `total_fees`, `guest_count` removed.
- `EventRegistrationForm` props `{ event: Event; mode: 'member' | 'guest'; onRegistered: () => void; onCancel: () => void }`. Renders the spec's field table for `event.is_competition`; member mode pre-fills from the profile (batch via `batchFromProfile`, occupation from profession/designation/institute_name) and keeps fields editable; fee table: member row `Member (you)` fixed `1 × ৳500`, guest row labelled `Guest (including you)` in guest mode (min 1) and `Guest` in member mode (min 0), extras min 0, all max 50; `Total` via `feeTotal` + `formatTaka`. SSC/JSC batch is two selects (exam, year), required on gatherings. Guest mode shows `Member? Log in to register` linking to the same login target `EventDetail.tsx` uses today for members. Server 422 messages (e.g. the reload message) shown via `toast.error`.
- `EventDetail.tsx` and both homepage modals render this component instead of their own fields and fee state (delete the duplicated state and fee maths).

- [ ] **Step 1:** Implement client, component and the three call sites.
- [ ] **Step 2: Run** `npm run lint`, `npm run build`, `npm test` — Expected: no errors, tests pass.
- [ ] **Step 3: Manual check** (backend + frontend dev servers, Task 6's picnic): logged out → Guest starts at 1, cannot go to 0, total updates, missing batch blocks submit; logged in member → Member (you) fixed, fields pre-filled; a Sports event shows team fields and no batch; homepage modals show the same form.
- [ ] **Step 4: Commit** — `git commit -m "feat: shared event registration form with fee counts"`.

### Task 10: End-to-end on the local prod copy and wrap-up

- [ ] **Step 1: Back up** `alumni_prod`: `pg_dump -Fc` to `D:\Documents\GitHub\alumni\db-backups\alumni_prod-before-event-fees-<yyyymmdd-hhmm>.dump`.
- [ ] **Step 2: Migrate** (`php artisan migrate` in alumni-backend against alumni_prod). Expected: event 9 Member/Guest `500.00`; event 8 (open, old fee null) `0.00`; the 2 existing registrations have backfilled lines.
- [ ] **Step 3: Set event 8's fees** in the admin (Review Focus 4): kind Picnic, Member 500, Guest 1000, extra `Child (under 3)` 0.
- [ ] **Step 4: Browser run** with a new script `C:\Users\Tushar\playwright-scripts\event-fees-e2e.mjs` (real Chrome, `channel: 'chrome'`; log in the way `admit-card-e2e.mjs` does): public non-member registers on event 8 with Guest 3 + Child 1 → success; admin event 8 shows `Guest ×3, Child (under 3) ×1` and `৳3,000`; export downloads with `Guest count` 3; member registration (if a member login is available locally) shows `Member ×1`.
- [ ] **Step 5: Full checks:** `php artisan test --compact`, `vendor/bin/pint --dirty`; `npm run lint && npm run build` in both apps; `npm test` in alumni-frontend.
- [ ] **Step 6: Docs:** in root `CLAUDE.md` add one line under Backend Architecture: events have `kind` (`App\Enums\EventKind`) and a fee list (`event_fees`, Member + Guest mandatory); registrations are priced on the server by `EventRegistrationPricing` with snapshot lines in `event_registration_fees`. Root `CLAUDE.md` is outside the three repos, so it is saved, not committed.
- [ ] **Step 7: Merge** `feature/event-fees` into local `master` in all three repos (`git merge --no-ff`); do not push. Report: prod needs `php artisan migrate` (5 migrations `2026_11_19_1000*`), backend deployed first, then admin and frontend together, and event 8's fees set straight after.
