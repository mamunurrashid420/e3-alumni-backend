# Committees by term — design

Date: 2026-11-15. Apps: alumni-backend, alumni-admin, alumni-frontend.
Source: client meeting items 14–16 and "EC members Serial" sheet in `Meeting agenda & Decisions.xlsx`, the 2026-11-01 client call and the 2026-11-08 call with the PM, and decisions the user made on 2026-11-15.

## Intent

The association elects a new executive committee (and names a new advisory body) every few years (the client said leadership changes "after 3 years"). The site should show the committee in office now and keep every earlier committee viewable as an archive, year by year ("who was there in 2027"). Each term, members who hold a post file a fresh self-declaration, and the admin's approval puts them on that term's committee. The admin adds anyone without a member account by hand, and can edit any entry. Nothing changes automatically when a term ends. A "copy from previous term" option saves retyping when most people carry over.

The client (2026-11-15): when a committee's term ends, members must file a new self-declaration at the start of the next committee. The old one becomes past and has no effect, but stays saved as data.

Membership certificates are signed by the President and Secretary General. Each certificate must carry the names, and later the signatures, of the people who held those posts on the certificate's date, not today's leadership.

## Goals

- Executive committee and advisory body are grouped into **terms**. Each term has a label, a start date and an end date.
- The public Executive Committee and Advisory Body pages show the **current term**. Below it, a "Previous committees" section links to each past term's page.
- The admin creates terms, builds each term's executive committee and advisory body, and can copy either from any earlier term.
- The certificate prints the President and Secretary General in office on its issued-on date.
- "Convening Committee" is renamed "Founding Convening Committee".
- The post list matches the client's sheet.

## Non-goals

- Founding Convening Committee gets no terms. It stays a single list, and only its name changes.
- The Honor Board stays as it is (typed separately, with a free-text duration). Deriving it from terms may come later.
- No automatic roll-over when a term ends. The admin creates the next term.
- Admins still can't edit the post list (`member_types`). It stays seeded in code.
- Signature images from the client aren't available yet. This work adds the upload slot, not the images.

## Anti-goals

- A member's certificate must not change after it is issued, for example after an election. Signers are chosen from the issued-on date, never the download date.
- Copying a term must not leave two terms sharing one photo file, where deleting a row in one term breaks the other.
- No self-declaration is ever deleted or rewritten when a term ends. Past declarations stay viewable in admin with their term.
- A declaration from an earlier term must never put anyone on a later term's committee.

## Decisions (user, 2026-11-15)

1. **The admin controls each term's executive committee.** Entries come from two places: approving a member's self-declaration (below), and the admin adding or editing entries by hand (needed for the ~14 people on the sheet without an account).
2. **Self-declarations belong to the current term only.** The member doesn't pick a term: the form shows the current term and files into it, never a past or upcoming term. One per member per term. Approving it **adds the member to that term's executive committee with the declared post.** When the term ends, its declarations become past records with no effect. They are kept, never deleted. Approval stops setting `users.secondary_member_type_id`.
3. **Every post may repeat within a term**, President and Secretary General included.
4. **A term's end date is required.**
5. **Each executive committee entry has its own served-from / served-to dates.** They default to the term's dates and handle someone replaced mid-term.
6. **The current term's public page shows only people serving today.** Someone replaced mid-term is not shown there, with no "until …" note.
7. **Replaced people and the archive:** an entry whose served-to date is before its term's end date has a **"Show in archive"** switch (default on). If it is off, that person is left out of the term's archive page. People who served the full term always appear. The certificate uses replaced people for the dates they served, whatever the switch says.
8. **Certificate date = the issued-on date** already printed on the certificate (the member's approval date, currently `user.created_at`). If two people hold the post on that date, the one listed first wins. If nobody holds it on that date, the certificate uses the holder whose served dates are nearest that date, searching every term. This also covers a term that has nobody in that post. If nobody has ever held the post, only the post title is printed.
9. **Advisory body stays typed by hand** (name, mobile, designation, occupation, photo). Each term has its own list. Only 1 of the 26 current advisors matches a member account.
10. **Founding Convening Committee stays a single list.** The client's 2026-11-08 explanation says item 14 is only a rename for it.
11. **Post names follow the client's sheet:** rename "Co-Treasurer" to "Associate Treasurer" (nobody holds it today) and add "Executive Member". Small spelling differences between the sheet and the existing list stay as they are.
12. **Approach A** (below).
13. **A member's post elsewhere in the apps comes from the current term.** The member dashboard profile card, the admin members list, the admin member detail page and the members Excel export show the member's post(s) in the current term's committee, serving today, instead of the old `secondary_member_type`. *(My call, not contradicted by the user.)*

## Approaches considered

- **A — chosen.** A new `committee_terms` table, a new `executive_committee_members` table, and a term column on the existing `advisory_body_members` table. Each table holds one kind of thing. The advisory admin page, form and Excel export are reused with a term picker added.
- **B — one combined `committee_members` table** for both bodies with a "body" column. Fewer tables, but half the columns sit empty on every row, validation branches on the body, and the advisory admin is rebuilt. Rejected.
- **C — a term label on each row, no terms table.** Rejected: the certificate lookup and the required end date need real dates per term.

## Data

**`committee_terms`**: `id`, `label` (string, e.g. "2026–2029"), `starts_on` (date), `ends_on` (date, required, ≥ `starts_on`), timestamps.
- Terms may not overlap. Validation rejects a term whose dates intersect another's. This keeps "current term" and the certificate lookup unambiguous. *(Builder's call, made here: if overlap is ever needed it is an easy rule to drop.)*
- **Current term** = the term whose dates contain today. If none does (a gap between terms), it is the most recent term that has started.
- **Past terms** = terms that ended before today, newest first.
- A term that starts in the future is hidden from the public until its start date. The admin sees all terms.

**`executive_committee_members`**: `id`, `committee_term_id` (FK, cascade delete), `user_id` (nullable FK to users, null on delete), `member_type_id` (FK, the post), `name` / `photo` / `profession` / `institute` (nullable, used when there is no linked account), `served_from` (date), `served_to` (date), `show_in_archive` (bool, default true), `signature` (nullable image path), `sort_order` (int), timestamps.
- **Linked to a member account** (`user_id` set): name, photo, member ID, profession and institute come from the account and its profile at read time. If `name` is filled on a linked entry, it overrides the account name wherever the entry is displayed and on certificates. This handles titles such as "Major (Rtd.)" that the account spells differently.
- **Typed** (no account): name is required, and photo, profession and institute are optional. *Why both:* the client's sheet lists 45 executive members and roughly 14 of them have no member account (e.g. Md. Afgan Hossain, Hafsa, Md. Khokon Sardar).
- `served_from` / `served_to` default to the term's dates and must fall inside them, with `served_from` ≤ `served_to`.
- A signature upload is accepted only when the post is President or Secretary General.
- A member may appear more than once in a term. Posts may repeat.

**`advisory_body_members`**: add `committee_term_id` (FK, cascade delete). Existing rows move to the first term. No other changes.

**`member_types`**: rename "Co-Treasurer" to "Associate Treasurer" and add "Executive Member" in a migration (not just the seeder, so production gets it), and update `MemberTypeSeeder` to match.

**`self_declarations`**: add `committee_term_id` (FK, restrict delete: a term holding declarations can't be deleted, see Backend API). Existing rows are backfilled to the first term. The column is required for new rows.
- **Filing (`store`):** takes no term from the member. The server files the declaration into the term whose dates contain today. If no term contains today (a gap between terms, or the next term hasn't started yet), filing is refused with "Self-declarations for the next committee are not open yet." *(My call: in a gap, the "current term" fallback used by the public pages is a term that has already ended, and filing into it would contradict "the old one becomes past".)* The "you already have a secondary member type" block is replaced by: refuse if the member already has a **pending or approved** declaration for that term. After a rejection they may file again in the same term.
- **Approving:** sets the declaration approved as now, and adds a linked entry to the declaration's term: `user_id` = the member, `member_type_id` = the declared post, served dates = the term's dates, `sort_order` = after the last entry. It no longer writes `users.secondary_member_type_id`. If the member already has an entry with that post in that term (e.g. the admin added them by hand, or copied them from the previous term), no second entry is made. If the term has already ended, the entry still goes into that term. A late approval records history, it never reaches the next term. *(My calls: served dates default to the full term, and the admin edits them for a mid-term replacement.)*
- **Afterwards** the entry belongs to the committee. Editing or deleting it doesn't touch the declaration, and the declaration is never un-approved.
- Existing `secondary_member_type_id` values are left in place, untouched. Nothing reads them any more except the old register endpoint's optional field, which stays.

## Migration of existing data

- Create the first term: label "2026–2029", starts 2026-01-07 (the Honor Board's "07/01/2026-"), ends 2029-01-06. The admin can edit the end date. *(My call: the client said terms run about 3 years. The exact end date is unknown.)*
- Move all 26 advisory rows into it, keeping their order.
- Copy the 18 members who currently hold a post (`secondary_member_type_id`) into the first term's executive committee as linked entries, with served dates equal to the term's dates. Use the order of the post list (President first) until the admin re-orders them.
- Also add the **President**, Major Md. Rustom Ali (user id 28, LT-1974-0026). He has no `secondary_member_type_id` and appears only on the Honor Board, so the step above would miss him. Add him as a linked President entry at the top. Give him and the Secretary General a printed-name override equal to today's certificate wording ("Major (Rtd.) Md. Rustom Ali", "Md. Mostafijur Rahman Nanna"), so existing certificates read exactly as before. *(My call, from the review.)*
- Set `committee_term_id` on all 21 existing self-declarations (18 approved, 3 rejected, filed Jan–Apr 2026) to the first term. The 18 approved ones are the same 18 people migrated above, so the backfill creates no new entries.
- *Not migrated:* the other ~27 people on the client's sheet. The admin adds them after deploy, using the sheet's order (it is the organogram order Mostafij provided). An importer for one sheet isn't worth building.

## Backend API

Public:
- `GET /api/committee-terms`: terms visible to the public (started), each with `id`, `label`, `starts_on`, `ends_on`, `is_current`.
- `GET /api/about/executive-committee?term={id}`: entries of that term. With no `term`, returns the current term, filtered to people serving today. With `term` given for a past term, returns that term's entries minus replaced people whose `show_in_archive` is false. Each entry carries name, photo, post, member ID (if linked), profession and institute. The response includes the term.
- `GET /api/about/advisory-body?term={id}`: same pattern. No `term` means the current term. The admin advisory page uses this route, so it gets `OptionalSanctumAuth`: a super admin sees future terms too.
- The existing `has_secondary_type` filter on `/about/members` stays (harmless), but the frontend stops using it for the executive page.

Signed-in member:
- `GET /api/user/certificate-signatories`: the President and Secretary General for the signed-in member's issued-on date (name plus signature URL or null). It is computed on the server from the member's own record, so it needs no date parameter and doesn't make signature images browsable by date. Add it to `MEMBER_ROUTES` in `AdminRouteMiddlewareTest`.
- `GET /api/user/self-declaration`: the term open for filing (the one containing today, or null) and the signed-in member's latest declaration for that term (status, post, rejected reason) or null. The member form uses it to decide what to show. Add it to `MEMBER_ROUTES`.
- `UserResource` (used by `/api/user`, login, and the admin member endpoints) gains `current_posts`: the post names of the member's entries in the current term that are serving today, in committee order. It is empty when there are none.

Super admin (all in the `super_admin` group, with the usual inline check):
- `committee-terms` CRUD. `POST` accepts `copy_from_term_id` with `copy_executive` / `copy_advisory` flags. Copying **duplicates photo and signature files** under new names, and sets the copied executive entries' served dates to the new term's dates. Only executive entries still serving at the end of the source term (`served_to` = the term's `ends_on`) are copied, so a replaced person and their replacement aren't both carried into the new term. *(My call, from the review.)*
- Deleting a term asks for confirmation in admin and deletes its entries and their files. A term that has self-declarations can't be deleted (422 with a message), so declarations are never lost.
- Self-declarations list and export gain a `term` filter, and each row carries its term. The approve response says which term's committee the member was added to, or that they were already on it.
- `executive-committee` CRUD (multipart, `_method=PUT` for updates), list filtered by `term`, plus `export?term=`.
- The advisory body admin endpoints gain a required `committee_term_id` on create and a `term` filter on list and export.

## Admin (alumni-admin)

- **Sidebar:** add "Committee Terms" and "Executive Committee". Rename "Convening Committee" to "Founding Convening Committee". Advisory Body stays.
- **Committee Terms page:** a table of terms (label, dates, a "current" badge). New/Edit dialog: label, start date, end date (required), and on create, "Copy from [term ▾]" with ☑ Executive committee ☑ Advisory body.
- **Executive Committee page:** a term selector at the top (defaults to the current term). A table shows order, photo, name, post, served dates and a linked/typed badge.
  - The Add/Edit form has a "Member account" search (by name or member ID, reusing the members list search). Picking an account fills the name, photo and profile details. Clearing it switches to typed fields.
  - The form also has the post (from `member_types`), served from / to, order and signature (shown only for President / Secretary General).
  - "Show in archive" appears only when served-to is before the term's end.
- **Advisory Body page:** the same table and form as today, plus the term selector, and new rows go to the selected term.
- Order uses the existing `sort_order` number field, as the other About-us pages do.
- **Self Declarations pages:** a term column and term filter on the list (defaults to the current term), the term on the detail page, and an approve confirmation that reads "This adds [name] to the [term] executive committee as [post]."
- **Members list and member detail:** the post column/field shows `current_posts` instead of `secondary_member_type`. The members Excel export's "Secondary Type" column becomes "Current Post".

## Public site (alumni-frontend)

- **Header menu:** "Executive Members" stays as it is. "Convening Committee" becomes "Founding Convening Committee". The URLs stay as they are.
- **Executive Committee page** (`/about/executive-members`):
  - The heading shows the term label.
  - The President and Secretary General are shown first and larger. Everyone else follows in the admin's order. The client wants President and SG on top, then organogram order.
  - Below that is a "Previous committees" section that lists past terms (label + years), each linking to `/about/executive-members?term={id}`. On a past term's page the heading names that term, and a link goes back to the current committee.
- **Advisory Body page:** the same current-term and previous-committees pattern.
- **Founding Convening Committee page:** title change only.
- **Self-declaration form** (`SelfDeclaration.tsx`): stops checking `user.secondary_member_type_id` and calls `GET /api/user/self-declaration` instead. The form shows the current term's label as read-only text (no picker). No term containing today → "Self-declarations for the next committee are not open yet." A pending or approved declaration for the current term → its status and post, no form. Otherwise, including after a rejection → the form.
- **Dashboard profile card:** shows `current_posts` instead of `secondary_member_type`.
- **Certificate:** `MembershipCertificate` fetches `certificate-signatories` and prints those names instead of the hard-coded ones. When a signature URL is present it shows the image above the line, otherwise the plain line as now. If both signatures are present, remove the footer "does not require a physical signature". While loading, generation waits. If the fetch fails, it shows an error rather than wrong names.

## Edge cases

- **Gap between terms:** the current term falls back to the most recent started term, and its "serving today" filter would show nobody. So when today is after the term's end, show the full roster of that term.
- **No terms at all:** public pages show the empty state, and the certificate shows the post titles without names.
- **Linked member later disabled or deleted:** disabled accounts still show (it is a historical record). If an account is deleted, `user_id` becomes null and the entry would lose its name. Because a filled `name` on a linked entry means "override", the name can't simply be copied in at link time. Instead, when a user is deleted, copy their name (and profile profession/institute) into their entries' empty typed fields first, so the entries become typed entries. *(My call: replaces the earlier "copy on link" note, which clashed with the override rule.)*
- **Approving a declaration filed for a term that later changed dates:** the entry's served dates are clamped to the term's current dates.
- **Certificate signature images:** `html2pdf`/html2canvas needs the images to be same-origin or CORS-enabled, so check that storage URLs load into the PDF (the logo is bundled, so this is new ground).

## Left to the builder

- Exact component structure, the look of the "Previous committees" list, and the empty states.
- Validation messages, the Excel column layout for the executive export, and the paths for signature storage.
- Test layout (Pest feature tests for each endpoint, the migration of existing data, the copy behaviour including file duplication, the certificate signatory rules: dates, ties, nearest-term fallback, and archive visibility; self-declaration filing per term, approval adding the entry, no duplicate entry, late approval into an ended term).
