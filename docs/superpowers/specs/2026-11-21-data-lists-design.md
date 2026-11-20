# Data lists: committees, teachers, batch-wise ex-students, list builder

Date: 2026-11-21. Source: client item 20 and Mostafiz's workbook
`D:\Download\Event Registration for alumni & ex-students & Others.xlsx` (one sheet per list).

## Intent

The client wants the association's records in the admin panel rather than in loose Excel sheets: committees,
teachers, every ex-student of each batch (including those who died or are ill), service contacts (hospitals,
ambulances, blood banks), and school records (running students, school info, logistics, lab equipment,
library). A few are public: the Organising Committee and sub-committees, and the teachers list. Mostafiz will
supply the data; the admins type it in.

Client note, verbatim intent: admin needs "Batch Wise Student List (died, sickness, past), Event Card, Souvenir
Personal Details, Hospital Service Details, Ambulance Services, Running Students of School, Teachers List, Other
School Information, Blood Bank"; for general (public): "Admit Card, Teachers List, Sub-Committee, Organising
Committee".

## Goals

- Every admin list: **search** and **Excel export** (export applies the list's current filters), like the 18
  existing exports.
- Every list is **shown separately**: its own admin sidebar link and page, and on the public site its own tab
  with its own URL.
- Public pages for the 10 committees and Teachers & Staff.
- Admins can add or change columns of the "stand-alone" lists without a developer (Mostafiz's sheets are drafts).

## Non-goals

- **Event Card and Souvenir details** — left out; a separate small project afterwards (they need new
  event-registration fields: photo, email, permanent address, workplace).
- Admit Card, scholarship application form, Certificate of Scholarship — already built (2026-11-16).
- Importing the sheets' data from Excel (export only, user decision 2026-11-12). The sheets are empty templates
  anyway.
- Public pages for list-builder lists.
- Role-based access: the three super-admin accounts see everything.

## Anti-goals

- Marking a person deceased must **never** touch a member account (login, public members page, SMS). Health and
  alive/dead live only on ex-student rows.
- Teachers' private data (parents, addresses, phone, health, remarks) must never reach the public API.
- No new committee data must change Executive/Advisory rosters, self-declarations or certificate signers.

## Approaches considered

- **A. One table + screens per list (17 lists).** Strongest typing, but ~17× the model/migration/controller/
  page/tests, and every column change by Mostafiz needs a deploy.
- **B. One generic list builder for everything.** Least code, client-editable, but no link to members or
  committee terms, so the batch-wise list and committees lose their structure.
- **C. Hybrid (chosen by the user).** List builder for stand-alone lists; real tables where data connects to
  existing records: committees (terms), teachers (public page with a privacy split), batch-wise list (member
  profiles).

## Navigation

**Admin sidebar** becomes collapsible groups (it is a flat list in `alumni-admin/src/components/Sidebar.tsx`
today). Every list keeps its own link and page:

```
▸ Committees   Committee Terms · Executive · Advisory · Founding Convening ·
               Organising · Education, Technology & Research · Sports ·
               Health & Treatment · Career & Employment · Member Registration ·
               Tax, VAT, Bank & Economic · International · Women · Social Welfare
▸ Services     Hospitals · Ambulances · Blood Banks          (list builder)
▸ School       Teachers & Staff · Running Students · Other School Info ·
               Logistics · Lab Equipment · Library           (Teachers real; rest builder)
▸ Lists        Batch-wise Student List
```

Existing top-level links stay; only committee-related ones move into the Committees group. List-builder lists
are loaded from the API and appear in the group they are assigned to (a new group name creates a new group).
A "Manage lists" link sits at the bottom of the builder groups.

**Public header** (`alumni-frontend/src/components/Header.tsx`): a new **Committees** dropdown holding
Executive Members, Advisory Body, Founding Convening Committee (moved out of About, same URLs kept so links
don't break), **Sub-Committees**, and **Teachers & Staff**. About keeps the rest.

## Part 1 — Organising Committee and 9 sub-committees

**What the user decided:** a standing committee per term (Organising too, not per event); one shared table;
listed separately.

- **Committees (fixed in code, enum `App\Enums\SubCommittee`):** Organising; Education, Technology & Research
  Affairs; Sports Affairs; Health & Treatment Affairs; Career & Employment Affairs; Member Registration Affairs;
  Tax, VAT, Bank & Economic Affairs; International Affairs; Women Affairs; Social Welfare Affairs. Each case has a
  URL slug and a display name. Adding an 11th is a small code change (deliberate: the constitution names them).
- **Table `sub_committee_members`:** `committee_term_id` (required, FK), `committee` (enum), `name`, `photo`,
  `ssc_batch` (year, nullable), `village`, `designation` (free text, e.g. "Convener", "Member Secretary"),
  `mobile_number`, `duties` (long text), `occupation` (occupation with institute/workplace), `remarks`,
  `sort_order`. Typed by hand; no link to member accounts (same as Advisory Body). A person may appear in
  several committees and in Executive — separate rows.
- **Public fields:** everything except `remarks` (admin only). Mobile is public, consistent with the user's
  2026-11-15 decision for Advisory/Convening.
- **Terms:** uses existing `committee_terms`. "Copy from previous term" in `CommitteeTermController::copyCommittees`
  gains a "copy sub-committees" option (all 10 committees, photos duplicated like Advisory). Term delete also
  removes these rows' photo files.
- **Admin page** (one component, route per committee, e.g. `/committees/sports`): term picker (defaults to
  current), search (name, mobile, village, designation), Excel export of the shown term+committee, add/edit/delete,
  drag reorder, photo upload.
- **Public:** `/committees/sub-committees/<slug>` — one page with a tab per committee (each tab its own URL,
  shareable), current term by default with the same past-term picker the Executive page uses.
- **API:** public `GET /api/sub-committees?committee=&term_id=`; super-admin CRUD, reorder, export.

## Part 2 — Teachers & Staff

**What the user decided:** public with a privacy split; deceased teachers shown under "Former teachers".

- **Table `teachers`:** `name`, `name_bangla`, `photo`, `post` (free text: Head Teacher, Assistant Teacher,
  Office Assistant…), `class_teacher_of`, `department`, `highest_educational_degree`, `father_name`,
  `mother_name`, `gender`, `present_address`, `permanent_address`, `email`, `mobile_number`, `t_shirt_size`,
  `blood_group` (existing enums), `membership_status` (free text, as in the sheet "Membership No or Status"),
  `health_condition`, `is_current` (bool), `is_deceased` (bool), `remarks`, `sort_order`.
- **Public fields only:** photo, name, name_bangla, post, class_teacher_of, department,
  highest_educational_degree, is_deceased (for the "late" marker). The public resource must be a separate,
  allowlisted resource class.
- **Public page** `/committees/teachers` (under the Committees menu as "Teachers & Staff"): current staff first;
  "Former teachers" section below with retired staff and deceased ones (marked "Late").
- **Admin:** full sheet; filters current/former and alive/deceased; search (name, Bangla name, mobile,
  department); export; reorder; photo upload.

## Part 3 — Batch-wise Student List

**What the user decided:** every ex-student, with an optional link to a member; health/alive/remarks only on
ex-student rows; never mark a member deceased.

- **Members appear automatically** in their batch (batch = profile `ssc_year`, else `jsc_year` — the existing
  rule), with live profile data: photo, name, Bangla name, parents, gender, degree, addresses, email, phone,
  profession, designation, workplace, T-shirt, blood group, member ID. No health/alive/remarks on these rows.
- **Table `ex_students`** (non-members typed by admins): the sheet's columns — `name`, `name_bangla`, `photo`,
  `father_name`, `mother_name`, `gender`, `ssc_year`, `jsc_year` (at least one required; batch = `ssc_year`, else
  `jsc_year` — the same rule as members, user decision 2026-11-21, so JSC-only leavers can be recorded),
  `highest_educational_degree`,
  `present_address`, `permanent_address`, `email`, `mobile_number`, `profession`, `designation`, `institute_name`,
  `t_shirt_size`, `blood_group`, `health_condition`, `is_deceased`, `remarks`, plus `user_id` (nullable, unique,
  FK users).
- **Linking:** an admin links an ex-student row to a member. The row then shows the member's live details
  (typed personal fields are ignored for display, kept in the DB), keeps its own health/deceased/remarks, and the
  member does not appear a second time. Unlinking restores the typed details. Linking never changes the member.
- **Possible-match hint:** an unlinked row shows "possible match: <member ID>" when a member in the same batch has
  the same normalised name, or any member has the same mobile number. The admin confirms; nothing links
  automatically.
- **Admin page:** batch picker (or all), search (name, Bangla name, phone, member ID), filters member /
  non-member / linked, alive / deceased (deceased and health filters apply to ex-student rows only), export of
  exactly the shown rows with a "Source" column (Member / Ex-student / Linked).
- **Admin only.** Nothing public.

## Part 4 — List builder

**What the user decided:** generic lists for Hospitals, Ambulances, Blood Banks, Running Students, Other School
Info, Logistics, Lab Equipment, Library; admin-only; search + export.

- **Tables:** `data_lists` (name, slug, group, sort_order), `data_list_columns` (data_list_id, stable `key`
  generated at creation, label, type, options JSON for dropdown choices, required, section label, sort_order),
  `data_list_rows` (data_list_id, `values` jsonb keyed by column key, sort_order).
- **Column types:** text, long text, number, phone, email, date, photo, dropdown. A column's type can't change
  once created (delete and re-add); renaming is free because values are stored by key. Deleting a column warns
  that its data (and photo files) are deleted.
- **Sections:** optional per column; the row form groups columns by section. Used for Lab Equipment (General,
  Chemistry, Chemical raw materials, Physics, Biology, Biology raw materials, Safety, Extra needed).
- **Every list:** search across text-like columns, Excel export (columns in order, photos as links like the
  existing exports), add/edit/delete rows, drag reorder. Tables show the first several columns; the full row
  opens in a form. Export has every column.
- **Manage lists page:** create / rename / delete list, choose group, edit columns.
- **Pre-created lists (data migration, so production gets them on `migrate`):** the 8 lists with the sheets'
  columns, typos fixed, "Serial" dropped (row order is the serial). Groups: Services = Hospitals, Ambulances,
  Blood Banks; School = Running Students, Other School Info, Logistics, Lab Equipment, Library. Count-like columns
  (Logistics items, Lab items, Library categories, SSC/GPA-5 results) are type number; photos are type photo.
- Lab Equipment column/section mapping comes from the sheet's merged header (row 1 = section, row 2 = item;
  "Science Lab Name" and "Remarks" have no section).

## Build order

Each part is planned, built, tested and merged before the next: 1 Committees → 2 Teachers & Staff → 3 Batch-wise
list → 4 List builder. Parts 1 and 2 touch the public header together; Part 1 adds the Committees dropdown.

## Constraints

- Follow existing patterns: `AdminListExport` for exports; inline `isSuperAdmin()` check + `super_admin` route
  group; every new signed-in route covered by `tests/Feature/AdminRouteMiddlewareTest.php`; `Store*/Update*Request`
  + `*Resource`; files on the public disk with `Storage::disk('public')->url()`.
- Frontend API changes go through `client.ts`, `endpoints.ts`, `types/api.ts` in both apps.
- Photos replaced or deleted must remove the old file (as existing committee pages do).
- Local DB is a production copy with real PII; back it up before migrating.
- Deploy per part: backend migrate first, then admin + frontend together.

## Calls made without the user (correct if wrong)

- Executive/Advisory/Convening links move from About into the new Committees dropdown (URLs unchanged).
- Sub-committee `remarks` admin-only; mobile public.
- Teachers' public fields listed in Part 2; `post` field added (the sheet has no job-title column).
- No `signature` column or fixed "Convener" marker on committee rows yet; the deferred Event Card project adds
  them (it is signed by the Organising Committee Convener, Secretary General and President).
- Disabled member accounts still appear in the batch list, with a "disabled" badge.
- List-builder column types fixed after creation; pre-created lists shipped as a migration.

## Left to the builder

- How the batch list query combines members and ex-students for pagination (SQL `UNION` or a view).
- How search over `values` jsonb is done (e.g. a maintained `search_text` column).
- Exact public page styling, consistent with the existing committee pages.
