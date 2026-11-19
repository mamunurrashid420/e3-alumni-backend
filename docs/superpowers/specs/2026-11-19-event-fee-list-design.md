# Event registration: kinds and fee list — design

Date: 2026-11-19
Source: client sheet `D:\Download\Event Registration for alumni & ex-students & Others.xlsx`
(sheets "Event registration type-1" and "Event registration type-2"), reshaped by the user's
decisions in conversation.

## Intent

The client wants the event registration form to follow their sheet: two forms (gatherings and
competitions), more participant details, and a fee that is worked out automatically from prices
the admin sets beforehand. The sheet's four fixed "packages" (Alumni single / with guest,
Ex-student single / with guest) are replaced by the user's proposal: **a fee list per event**,
where **Member** and **Guest** always exist and the admin may add more rows (e.g. "Ex-student",
"Child (under 3)").

## Goals

- Admin picks an event **kind** when creating/editing an event; the kind decides which form
  registrants see.
- Admin maintains a **fee list** per event: Member and Guest are mandatory, extra rows are
  free-text name + amount.
- Registrant says how many people of each row they are bringing; the **server** computes the
  total.
- Registration stores the participant details from the sheet (father's name, gender, occupation,
  team/institute name, team members).
- Admin sees the breakdown per registration and in the Excel export.

## Non-goals

- Event card (sheet "Event Card", admin-downloadable card per registration) — separate later work.
- Making the payment document required, or adding payment approval for event registrations.
  The payment document stays **optional**, exactly as today.
- Letting a member register at member price without logging in (no "type your member ID").
- Admin-managed list of event kinds.

## Anti-goals

- Trusting any fee or total sent by the browser. Today `register` and `registerGuest` store
  `participant_fee` / `total_fees` from the request as-is; after this change they are ignored.
- Rewriting past registrations when the admin later edits a price or renames/deletes a row.
- Hard-coding age rules (3+, under 3) anywhere. Ages only appear in the admin's row names.

## How it works today (relevant parts)

- `events.fee` (nullable decimal). If set, total = `fee × (1 + guest_count)`; if null, the
  registrant **types** their own fee and total.
- Members register logged in (`POST /events/{event}/register`, requires `member_id`, one
  registration per user); anyone else uses the public `POST /events/{event}/register-guest`
  (name, phone, address required).
- `event_registrations` columns: name, phone, address, ssc_jsc, notes, guest_count,
  guest_details, participant_fee, total_fees, payment_document_path, registered_at, user_id.
- Registration forms exist in **three** frontend places: `components/EventDetail.tsx` (member
  form + guest form), `components/ui/homepage/GetTogetherSection.tsx` and
  `components/ui/homepage/UpcomingEventsSection.tsx` (guest modals). Each repeats the fee maths.
- Admin: `CreateEventPage.tsx` / `EditEventPage.tsx` have a single fee input;
  `EventDetailPage.tsx` lists registrations; `EventRegistrationsExport` builds the .xlsx.

## Approaches considered

- **A. Two small tables (chosen by the user).** `event_fees` holds the admin's list;
  `event_registration_fees` holds one line per row a registrant used, copying name and amount at
  registration time. More files, but per-row counts/sums are plain queries, the export can have
  one column per row, Laravel validates each row, and price snapshots keep history correct.
- **B. JSON columns.** `member_fee` / `guest_fee` columns plus JSON for extras and a JSON
  breakdown per registration. Fewer files, but every list/sum/export unpacks JSON by hand and rows
  are matched by name, so a rename breaks the link. Rejected.

## Design

### Event kind

New enum `App\Enums\EventKind` (TitleCase cases, string values), stored in `events.kind`
(not null, default `other_gathering`):

| Form | Kinds |
|---|---|
| Gathering | `reunion`, `get_together`, `picnic`, `study_tour`, `other_gathering` |
| Competition | `sports`, `debate`, `fair`, `other_competition` |

The enum exposes `isCompetition(): bool` and a label. Existing events become `other_gathering`.
Admin chooses the kind in a select on create/edit (required).

### Fee list (`event_fees`)

Columns: `id`, `event_id` (cascade delete), `type` (`member` | `guest` | `extra`), `name`,
`amount` (decimal 10,2, ≥ 0), `sort_order`, timestamps.

- Every event has exactly one `member` row and one `guest` row; they cannot be deleted. Their
  names are fixed ("Member", "Guest"); only the amount is editable.
- `extra` rows: admin types a free-text name (max 100) and an amount. Any number of them,
  ordered by `sort_order`. Names unique within an event (case-insensitive).
- A new event starts with only Member and Guest.
- Amounts may be 0.
- Admin sends the full list on create/update (`fees[]` with `type`, `name`, `amount`, and `id`
  for existing rows). Rows missing from an update are deleted (except member/guest). Reordering
  is the order of the submitted list.

### Registration lines (`event_registration_fees`)

Columns: `id`, `event_registration_id` (cascade delete), `event_fee_id` (nullable,
null on delete), `name`, `amount` (snapshot), `count` (unsigned int), `subtotal`, timestamps.
Only rows with `count > 0` are stored.

### Registration rules

The registrant submits `counts`: a map of `event_fee_id → count` (0–50 each).

- **Logged-in member** (`POST /events/{event}/register`): the Member row is added automatically
  with count **1** and is not taken from the request. Guest and extra rows: count 0–50.
- **Not logged in** (`POST /events/{event}/register-guest`): no Member row (a count for it is a
  422). Guest count is **at least 1** (it includes the registrant). Extra rows 0–50.
- Extra rows always mean people the registrant brings, never the registrant.
- A fee id that does not belong to the event is a 422.
- **Total = Σ count × amount** over all lines, computed on the server from `event_fees` at
  submit time. `participant_fee` / `total_fees` from the request are no longer accepted.
- `event_registrations.total_fees` keeps the computed total; `participant_fee` is set to the
  registrant's own row amount (Member, or Guest for non-members) so old screens/exports keep
  meaning. `guest_count` is set to (total people − 1) for the same reason.

### Participant fields

New nullable columns on `event_registrations`: `father_name`, `gender` (`MALE|FEMALE|OTHER`, as
membership applications), `occupation` (occupation with institute name), `team_name` (team /
institute name), `team_member_count` (unsigned int).

| Field | Gathering form | Competition form |
|---|---|---|
| Name* | ✔ | ✔ |
| Father's name | ✔ | ✔ |
| Gender | ✔ | ✔ |
| Mobile* | ✔ | ✔ |
| Address* | ✔ | ✔ |
| SSC/JSC batch* | ✔ | — |
| Occupation with institute name | ✔ | — |
| Team / Institute name | — | ✔ (information only) |
| Total team members | — | ✔ (information only) |
| Fee counts + total | ✔ | ✔ |
| Guest details (free text) | ✔ | ✔ |
| Payment document (optional) | ✔ | ✔ |
| Notes (optional) | ✔ | ✔ |

Starred fields are required for non-logged-in registrants (as today). For a logged-in member the
form pre-fills name, father's name, gender, mobile, SSC/JSC batch, address and occupation
(profession + designation/organisation) from `MemberProfile`; the member can edit them and the
server falls back to the profile for anything left blank (as `register` does today for
name/phone/address/ssc_jsc). Fields that don't belong to the event's kind are ignored by the
server.

**SSC/JSC batch** (label "SSC/JSC batch", stored in the existing `ssc_jsc` column) is
**required for everyone on gathering events**, with no "not a student" option — the user's
decision, matching the sheet's star. It is two selects: exam (SSC / JSC) and year from
`BATCH_YEARS` (1969–2040, `alumni-frontend/src/lib/siteSettings.ts`), stored as e.g.
`"SSC 2005"` (the format `register` already uses). Members get it pre-filled from the profile
(`ssc_year`, else `jsc_year`, the same batch rule as the member ID and certificate); a member
whose profile has neither must choose one. The server validates the `SSC|JSC YYYY` format and
the year range of `StoreMembershipApplicationRequest`. Not shown or required on competition
events.

### API changes

- `EventResource` / `EventListResource`: drop `fee`; add `kind`, `kind_label`, `is_competition`,
  and `fees: [{id, type, name, amount}]` in order.
- `EventRegistrationResource`: add the new participant fields and
  `fees: [{name, amount, count, subtotal}]`.
- `StoreEventRequest` / `UpdateEventRequest`: `kind` required (enum); `fees` array validated as
  above; `fee` removed.
- `StoreEventRegistrationRequest` / `StoreEventGuestRegistrationRequest`: add `counts`
  (array of int keyed by fee id) and the new fields; remove `participant_fee`, `total_fees`,
  `guest_count`.
- Endpoints and routes are unchanged, so `AdminRouteMiddlewareTest` needs no new entries.

### Frontend (alumni-frontend)

- One shared registration form component used by `EventDetail.tsx` and both homepage modals
  (replacing three copies of the fee maths). It renders the fee table:

  ```
  Logged in:                          Not logged in:
    Member (you)   1 × ৳500             Guest (including you) [1] × ৳1000   (min 1)
    Guest        [0] × ৳1000            Ex-student            [0] × ৳800
    Ex-student   [0] × ৳800             Child (under 3)       [0] × ৳0
    Total: ৳500                         Total: ৳1000
  ```

  The total shown is a preview; the server's number is what's stored.
- Shows gathering or competition fields from `event.is_competition`.
- Non-logged-in form shows a "Member? Log in to register" link (existing `?register=1` flow).
- Types and client methods updated in `types/api.ts`, `api/client.ts`.

### Admin (alumni-admin)

- Create/Edit event: kind select; fee list editor (Member and Guest rows with amount only and no
  delete; "Add fee row" for extras with name + amount, delete and reorder).
- Event detail registrations table: new participant fields and a breakdown such as
  "Member ×1, Guest ×2 — ৳2,500".
- `EventRegistrationsExport`: add Father's name, Gender, Occupation, Team / Institute, Team
  members, one **count column per fee row of that event** (from the registration lines, matched
  by `event_fee_id`, with lines from deleted rows in a "Fee breakdown" text column), and Total.

### Migration of existing data

- `events.kind` = `other_gathering` for all rows.
- For each event, create Member and Guest rows with amount = old `fee`, or **0 when `fee` was
  null** (those events let the registrant type their own fee; the admin should set real prices
  before reopening them).
- Backfill lines for existing registrations from stored values: a member registration gets
  Member ×1 + Guest × `guest_count` at `participant_fee`; a guest registration gets
  Guest × (1 + `guest_count`) at `participant_fee`. Registrations with null `participant_fee`
  get no lines. `total_fees` is left as stored.
- `events.fee` column is dropped after the copy (down migration restores it from the Member
  row).

## Deploy

Backend first (`php artisan migrate`), then admin and frontend together — the API drops `fee`,
which both apps read today. Take a DB backup before migrating (local `alumni_prod` too).

## Tests (Pest)

Fee maths for member and non-member; member count forced to 1; non-member Guest ≥ 1; Member row
rejected for non-members; foreign fee id rejected; browser-sent totals ignored; snapshot survives
a later price edit and a row delete; admin fee-list create/update/delete rules (member/guest
undeletable, unique extra names); kind validation and competition-only fields; resource shape;
export columns; data migration on a seeded old-style event.

## Decisions made by the user

- Fee list with mandatory Member and Guest, admin-added free-text extra rows.
- Guest fee is per accompanying person; non-members pay the Guest fee for themselves.
- Member price only when logged in.
- Admin sets the event kind; kind decides the form.
- Fees are per person for every event; teams don't change the price. Team/Institute name and
  team member count are information-only fields on competition events.
- Children under 3 are not a fixed field — the admin adds a fee row if wanted.
- No registrant/companion setting on rows: extras count only companions; non-logged-in Guest
  count includes the registrant (min 1); member's own row fixed at 1.
- Payment document stays optional.
- "SSC/JSC batch" (renamed from SSC batch) is required for everyone on gathering events, with no
  opt-out for outsiders.
- Storage approach A (tables with snapshots).

## Left to the builder (my calls, open to correction)

- Exact enum values/labels for kinds; fee name max length 100; counts capped at 50 each.
- SSC/JSC batch input is exam select + year select, stored as `"SSC 2005"` / `"JSC 2003"`.
- Null old `fee` migrates to 0.
- Old `participant_fee` / `guest_count` columns are kept and filled for compatibility, not
  dropped.
- Component structure of the shared frontend form.
- `kind` and `fees` are optional on update; when `fees` is absent the list is left unchanged
  (the admin's "Close event" and "Add gallery photos" actions send only status/photos).
- `EventsExport` loses its `Fee` column with `events.fee`; it is replaced by Member fee and Guest
  fee columns.
- Occupation pre-fill for members uses `MemberProfile.profession`, `designation` and
  `institute_name`.
- Member price requires only a `member_id`, as today; membership expiry is not checked.
- On the local prod copy, event 8 is **open** with a null fee (closes 2026-12-31). After
  migrating, its Member and Guest fees are ৳0 until the admin sets them, so the admin should set
  them right after deploy.
