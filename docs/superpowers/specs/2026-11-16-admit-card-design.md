# Scholarship Exam Admit Card — Design

Date: 2026-11-16. Client design: `D:\Download\Admit card design.pdf` (and `.docx`).

## Intent

JSSAA runs written exams for some scholarships (e.g. "Special Scholarship Examination-2027", "Talent Hunt (Class V)").
Approved candidates need an admit card to sit the exam. A super admin prints each card, or downloads it as a PDF
and shares it with the student themselves (WhatsApp etc.). The card follows the client's design, plus a roll number.

## Goals

- Per-scholarship exam setup: admins mark which scholarships have an exam and enter its details.
- The public scholarship form collects the data the card needs when the chosen scholarship has an exam.
- Every approved application gets a roll number.
- A "Download admit card" button on an approved application's admin detail page produces an A4 PDF matching the
  client's design, with Bangla text rendering correctly.

## Non-goals

- "Download all cards" / bulk PDF (user declined).
- Students downloading their own card; sending cards by SMS/email.
- Printed signature images (blank lines for pen signatures now; images can come with committees-by-term later).
- Admin editing of application data.

## Anti-goals

- Bangla names coming out garbled (the reason for client-side generation).
- Hard-coding the exam title/centre/subjects/instructions so next year's exam needs a code change.
- Making the new fields required for scholarships that have no exam (e.g. the GPA-5 merit scholarship).

## Approaches considered

1. **Server PDF with dompdf** (as `MoneyReceiptService`): consistent output, no new dependency, easy bulk. dompdf does
   not shape Bangla conjuncts, so Bangla names garble.
2. **Client-side PDF in the admin app with html2pdf.js** (as `alumni-frontend/src/lib/certificateGenerator.ts`) —
   **chosen by the user**. The browser shapes Bangla correctly. Costs: adds `html2pdf.js` to `alumni-admin`, and the
   student photo must be fetched in a way that does not taint the canvas (see Photo below).
3. **Admin print page (print CSS, no PDF)**: simplest, but sharing one card means "Save as PDF" by hand every time.

## Design

### Data (backend migration(s))

`scholarships`, new columns:
- `has_admit_card` boolean, default false
- `exam_title` string nullable (e.g. "SPECIAL SCHOLARSHIP EXAMINATION-2027")
- `exam_centre` string nullable (e.g. "Jahapur Secondary School, Jahapur, Jahangir Nagar, Babuganj, Barisal")
- `exam_subjects` json nullable: ordered list of subject names
- `exam_instructions` text nullable: one instruction per line

`scholarship_applications`, new columns (all nullable — old rows lack them):
- `eiin` string, `father_name` string, `mother_name` string, `date_of_birth` date, `gender` string (`App\Enums\Gender`,
  values MALE/FEMALE/OTHER, same as membership), `photo` string (public-disk path)
- `roll_number` unsigned integer, unique across the whole table (one counter for all exams, see Roll number)

`parent_or_guardian_name` stays (old data, shown in admin and export); the form stops asking for it.

### Scholarship admin (alumni-admin `ScholarshipsListPage.tsx` create/edit form)

A "Has exam / admit card" switch. When on, show: exam title, exam centre, subjects (add/remove/reorder list), and
instructions (textarea). New scholarships with the switch on start with the client's seven instructions pre-filled:

```
Mandatory: Candidates must bring the admit card and show it to the invigilator(s) on duty.
Stationery: Bring two Black Ballpoint Pens; Pencils are only allowed for geometry and drawing.
Electronics: Mobile phones, calculators, and digital watches are strictly prohibited.
Visibility: Keep your ears completely visible at all times during the examination.
Conduct: Any candidate adopting unfair means will be expelled immediately.
Entry/Exit: Entry is barred 30 minutes after the start; exit is barred 15 minutes before the end.
Gate Closure: The main gate shall be closed at 10:00 AM sharp.
```

**One scholarship = one exam.** Next year's exam is a new scholarship (admins already put the year in titles, e.g.
"Talent Hunt Scholarship-2026"). Editing an old scholarship's exam details would change what its old cards print, so
the form shows a short note under the switch: "Create a new scholarship for each year's exam." No exam-edition entity.
One subject list per scholarship; an exam with different subjects per class is set up as one scholarship per class.

Default subjects for a new exam: Bangla, English, Mathematics, Science & ICT, General Knowledge.
Validation when `has_admit_card` is true: title, centre, at least one subject, and instructions are required.
`ScholarshipResource` exposes the new fields (the public `GET /scholarships` needs `has_admit_card` for the form).

### Public form (alumni-frontend `ScholarshipApplicationModal.tsx` and `ScholarshipApplicationFormPage.tsx`)

Both forms (modal on public pages, page in member dashboard) get: EIIN, Father's name, Mother's name, Date of birth,
Gender, Photo. The "Parent/guardian name" field is replaced by Father's name and Mother's name, which show for
every scholarship (optional without an exam). The other four fields show only when the selected scholarship has
`has_admit_card`. All six are required for exam scholarships. Name fields carry the hint "in English, as in school
records" (Bangla still works).

The existing School name and Class fields also become required for exam scholarships, since the card prints them.

`StoreScholarshipApplicationRequest`: the six new fields plus `school_name` and `class_or_grade` are `required` when
the chosen scholarship has `has_admit_card`, otherwise `nullable`. Rules: `eiin` 6 digits; names string max 255; `date_of_birth` date before today; `gender` in
MALE/FEMALE/OTHER; `photo` image jpg/jpeg/png max 5 MB (same limit as membership photo).

### Roll number

**One counter across all scholarships**, so no two cards ever share a number, even when two exams are held in the same
hall on the same day (Talent Hunt and Annual are both planned at Jahapur Secondary School in December 2026). Numbers
never repeat or reset; a single scholarship's rolls will not be consecutive.

Assigned in `ScholarshipApplicationController::approve` for every approved application (not only exam ones; harmless
and avoids a gap if the exam switch is turned on later): next = max `roll_number` in the table + 1, inside a
transaction holding a transaction-scoped PostgreSQL advisory lock (`pg_advisory_xact_lock`), so concurrent approvals
cannot collide; the unique index is the backstop. Printed zero-padded to 4 digits (`0001`; wider numbers print as
is). The migration backfills roll numbers for applications already approved (none in the local prod copy), ordered by
`approved_at` then `id`. Pending/rejected applications have none.

### Photo for the PDF

Uploaded files are served from `/storage/...` by the web server without CORS headers, and the admin app is on another
origin, so html2canvas would taint the canvas. Add a super-admin route `GET /api/scholarship-applications/{id}/photo`
that streams the stored photo (Laravel's CORS handling covers `api/*`). The admin fetches it with the auth token as a
blob, converts it to a data URL, and puts that in the card. No photo: the box shows "Photo" as in the design.

### The card (alumni-admin)

- Button "Download admit card" on `ScholarshipApplicationDetailPage.tsx`, shown only when the application is
  approved and its scholarship has `has_admit_card`.
- A React component renders an A4 portrait card off-screen; a generator (modeled on
  `alumni-frontend/src/lib/certificateGenerator.ts`, including its `oklch` workaround) saves it with html2pdf.js as
  `JSSAA_Admit_Card_<roll>.pdf`.
- Add `html2pdf.js` (same version as alumni-frontend, `^0.14.0`) to alumni-admin. Copy
  `alumni-frontend/src/assets/alumni/logo.jpg` into alumni-admin assets.
- Layout, top to bottom, following the client PDF:
  - logo top-left; centred orange-gold title block: "JAHAPUR SECONDARY SCHOOL ALUMNI ASSOCIATION(JSSAA)",
    "ADMIT CARD", the exam title; photo box top-right (passport proportions)
  - "Exam Centre:" line
  - CANDIDATE DETAILS list: **Roll No.** (added, first), School Name, EIIN, Class, Name of Student, Father's Name,
    Mother's Name, Date of Birth + Gender on one line. Empty values print as a blank underline to fill by hand.
    Date format dd/mm/yyyy.
  - EXAMINATION SUBJECTS: one bordered table row of numbered subject cells with empty space below each
  - "Candidate's Signature" dotted line
  - INSTRUCTIONS TO THE CANDIDATES: bulleted, one per line; text before the first `:` is bold
  - OFFICIAL AUTHORIZATION: three columns with blank signature lines — "Convener / Sub-Committee of Education,
    Technology & Research Affairs (JSSAA)", "Secretary General / Jahapur Secondary School Alumni Association",
    "President / Jahapur Secondary School Alumni Association"
  - blue "ORGANISED BY JAHAPUR SECONDARY SCHOOL ALUMNI ASSOCIATION(JSSAA)"
  - footer: "Address: Jahapur Secondary School Campus, Jahapur, Babuganj, Barishal. Contact: 01686787972,
    01832133397, 01707-431497" / "Web: www.jssalumni.org, Email: jssaa2025@gmail.com" (fixed text, as in the design)
  - large diagonal light-grey "JSSAA" watermark behind the content
- Must fit on one A4 page.

### Elsewhere

- Admin application detail page shows the new fields, the photo and the roll number; list page shows roll number.
- `ScholarshipApplicationsExport` and `ScholarshipsExport` include the new columns.
- Types/endpoints/client updated in both React apps per the API-layer convention.
- Pest tests: conditional validation (exam vs non-exam scholarship), roll number assignment and the shared sequence
  across scholarships, backfill, photo route (super admin only; 404 without photo), scholarship exam-field validation. The new
  photo route is under `super_admin` middleware (so `AdminRouteMiddlewareTest` passes).

## Part 2: Winners, scholarship certificate, public holders list (added 2026-11-16)

Client inputs: `D:\Download\Certificate of Scholarship.docx` (certificate design) and the client call
(`D:\Download\alumni-portal-meeting-transcript.txt`, item 18): a public list of scholarship holders (name, school,
year, class, scholarship name) arranged by year like the committees, past years kept; certificates fill themselves
from the application. User chose to record winners in the system once so the certificate and the public list both
come from the same data.

### Data

`scholarships`, new columns:
- `exam_year` unsigned smallint nullable; required (2000–2100) when `has_admit_card` is on; admin form defaults it to
  the current year. Used for the Registration No. suffix and the public list's year grouping.
  (Claude's call: deriving the year from approval or results dates would split one exam across two years when
  approvals or results cross 31 December.)
- `results_published_on` date nullable.

`scholarship_applications`, new columns:
- `scholarship_grade` string nullable (max 100), e.g. "Talent Pool", "General". Non-null = winner.
- `certificate_serial` unsigned int nullable, unique. One counter across all scholarships, assigned the first time
  an application is marked a winner (same advisory-lock pattern as roll numbers, separate lock key). Kept if the
  winner mark is removed and reused if re-marked, so serials never repeat or get reused.

### Admin

- Application detail page (approved, has roll number, scholarship has exam): **Mark as winner** opens a dialog with
  a grade input that suggests grades already used (`GET /api/scholarship-grades`, super admin, distinct non-null
  grades sorted). Winners show their grade + serial with **Change grade** and **Remove winner**.
- API: `PUT /api/scholarship-applications/{id}/winner` `{ scholarship_grade }` (422 unless approved with a roll
  number and an exam scholarship); `DELETE /api/scholarship-applications/{id}/winner` clears the grade. Both super
  admin.
- Scholarship dialog exam section adds Exam year and Results published on.
- Applications list: Grade column; export adds Grade and Certificate Serial; scholarships export adds Exam Year and
  Results Published On.

### Certificate PDF (alumni-admin, same html2pdf approach as the admit card)

**Download certificate** button on winners' detail pages. A4 portrait, following the client file:

```
[logo]  JAHAPUR SECONDARY SCHOOL ALUMNI ASSOCIATION
        JAHAPUR, BABUGANJ, BARISAL · ESTD-2025
        <exam_title>
                     CERTIFICATE
Sl. No. <serial 0007>             Registration No.: <roll 0001>/<exam_year>
                 This is to certify that
                    <applicant_name>
son of Mr. <father_name> and Mrs. <mother_name>, student of <school_name> bearing
Reg. No. <roll>/<exam_year> class: <class_or_grade> has come out successfully
achieving <scholarship_grade> Scholarship organized and awarded by
JAHAPUR SECONDARY SCHOOL ALUMNI ASSOCIATION.
We wish him ever success in life.
Convenor                 Secretary General       President
Sub-committee of JSSAA   JSSAA                   JSSAA
Date of publication of Results: <results_published_on dd/mm/yyyy>
```

- "son of"/"daughter of" and "him"/"her" from gender; missing gender prints "son/daughter of" and "him/her".
- "Mr." is omitted when the father's name already starts with Md/Md./Mr/Mr./Mohammad (case-insensitive); "Mrs." is
  omitted when the mother's name starts with Mst/Mst./Most./Mrs/Mrs./Mosammat.
- Missing values (e.g. no results date) print as blank lines. Signatures: blank lines for pen signatures.
- "SECONDARAY" in the client file is corrected to "SECONDARY".
- Filename `JSSAA_Scholarship_Certificate_<serial padded>.pdf`. One page.

### Public holders list (alumni-frontend)

- `GET /api/scholarship-holders` (public): winners whose scholarship has `results_published_on` set and not in the
  future (so names don't appear before results are announced), regardless of the scholarship's `is_active`.
  Response `{ data: [{ year: number, holders: [{ name, school_name, class_or_grade, scholarship_title,
  scholarship_grade }] }] }`, years descending; within a year ordered by scholarship title, then grade, then roll
  number. No photos, phone numbers or parents' names.
- A "Scholarship Holders" section on the public `/scholarship` page: newest year first and expanded, older years
  collapsible below (like past committees); a table per year with Name, School, Class, Scholarship, Grade. Hidden when
  the list is empty.

## Left to the builder

Exact spacing, font sizes and colours of the card (match the PDF by eye); component/file names; how the subjects
list editor looks; whether exam fields live in the existing scholarship dialog or a section of it.

## Decided by the user after the review (2026-11-16)

- One roll counter across all scholarships (never repeats).
- One scholarship per year's exam; no exam-edition entity.
- Record winners (grade + results date) in the system; certificate auto-filled from it; public holders list built
  now from the same data.

## Calls made by Claude (not explicitly decided by the user)

- Roll numbers for all approved applications (not only exam ones), 4-digit padded, backfilled.
- School name and Class required for exam scholarships; one subject list per scholarship.
- Exam details stored as columns on `scholarships`; client's subjects and instructions as defaults for new exams.
- New form fields required only for exam scholarships; parent/guardian field removed from the form, column kept.
- Photo served through an admin API route to avoid canvas tainting.
- Footer contact/address text fixed in code, as in the client design.

## Changes on 2026-12-28 (user request)

- Replaces the "students downloading their own card / sending by SMS" non-goal: approval of an exam application texts
  the applicant their roll number and a private link (`/admit-card/<token>` on the public site) where they download
  the same PDF. Admins can resend. No SMS for rejections or scholarships without an exam.
- Replaces blank signature lines: convener name + signature image are set per scholarship; President and Secretary
  General come from the Executive Committee holder on the approval date (name only when no image is uploaded).
- The card also prints Scholarship Name and Year. It shrinks slightly when a phone's wider font would overflow the page.

### Scholarship certificate redesign (2026-12-28, user request)

- Replaces the A4 portrait certificate in Part 2 with the client's `JSSAA_Scholarship_Certificate_2026_Enhanced` file:
  A4 landscape, green and gold frame, cream panel. The design's font (DejaVu Serif, Latin only) is bundled in
  alumni-admin because Windows and phones do not have it.
- New optional `scholarships.exam_date`, set in the scholarship dialog and printed after "held on".
- The exam name in the sentence comes from `exam_title` without its year or class; the class comes from the application.
- The saved signatures print on it (`GET /api/scholarship-applications/{id}/certificate-signatories`): the scholarship's
  convener, and the President / Secretary General in office on the results date (approval date when there is none). No
  image leaves a blank line. The middle post reads "Secretary General" (user's choice; the client's file says "General
  Secretary").
