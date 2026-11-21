# Souvenir personal details — design (short)

Date: 2026-11-21 · Size: small change · Apps: backend, frontend, admin

## Intent

The client wants each event registrant's personal details collected for the event souvenir (the printed
booklet, স্মরণিকা). Their only spec is the sheet "Souvinr Personal Details" in
`D:\Download\Event Registration for alumni & ex-students & Others.xlsx`: title "Souvenir Personal
Information Details" and 8 fields, all "Auto Fill from Event Registration":

1. Name · 2. Father's Name · 3. SSC/Matric Batch · 4. Permanent Address · 5. E-mail · 6. Mobile number ·
7. Occupation · 8. Institute / Workplace Name

Registration already collects 1, 2, 3, 6 and 7, and an "Address". Email and workplace are missing. No
visual design was given; the sheet is a one-person label/value layout like the Event Card sheet.

## Goals

- Optional **Email** and **Institute / Workplace** on event registration; **Address** becomes
  **Permanent address**.
- Admin gets the 8 fields two ways (user chose both, 2026-11-21): a per-event **Souvenir Excel** and a
  one-page **Souvenir PDF** per registration.

## Non-goals

- No bulk PDF of all registrants, no participant self-download.
- Nothing for the people listed in `guest_details` (souvenir is the registrant only).
- No photo (not in the client's sheet).
- No rewriting of existing registrations' addresses (members' old rows were filled from the present
  address; they stay as typed).

## Decisions (user, 2026-11-21)

- Email and workplace are **optional**.
- Address is **renamed** to Permanent address (same column, label change + prefill source change).
- Souvenir output: **both** Excel and per-person PDF.

## Approaches considered

1. **Existing patterns (chosen)**: Excel through `maatwebsite/excel` like the 18 admin exports; PDF built
   in the admin browser with html2pdf like the Event Card / admit card. The admin's registration list
   already carries every field, so the PDF needs no new endpoint.
2. Server-side PDF (dompdf etc.): new dependency, known Bangla font problems, nothing gained.
3. Excel only / PDF only: user wants both.

## Design

**Backend**
- Migration: nullable `event_registrations.email` (string 255) and `event_registrations.workplace`
  (string 255). Model fillable, `EventRegistrationResource` returns both.
- `ValidatesEventRegistration`: `email` nullable|email|max:255; `workplace` nullable|string|max:255.
- `EventController` register: logged-in member blanks fall back to the profile —
  `address` ← `permanent_address` (was `present_address`), `email` ← user's email,
  `workplace` ← `member_profiles.institute_name`; the occupation fallback drops the institute
  (profession + designation only). Guests: values as sent.
- Competition events: `workplace` is cleared like `occupation` (competition form has team/institute name).
  `email` is kept on both kinds.
- `EventRegistrationsExport` gains Email and Workplace columns; its Address heading becomes
  "Permanent address".
- New `EventSouvenirExport` + `GET /api/events/{event}/registrations/souvenir-export` (registered with
  the other exports, before public `{event}` routes; super_admin + inline check). Columns in the sheet's
  order: Name, Father's Name, SSC Batch, Permanent Address, E-mail, Mobile number, Occupation,
  Institute / Workplace Name. One row per registration, oldest first. Batch prints as stored
  (`SSC 2005`).
- Pest tests: new fields saved (guest + member), member fallbacks (permanent address, email, workplace,
  occupation without institute), competition clears workplace, email validation, souvenir export columns
  + 403 for members, full export has the new columns. Admin middleware test passes.

**Frontend (public site)**
- `EventRegistrationForm.tsx`: Address label → "Permanent address" (still required for guests);
  new optional Email (type=email) on both kinds; new optional "Institute / Workplace" on gathering forms.
  Prefill for logged-in members: permanent address, account email, institute; occupation =
  profession + designation. API client/types updated.

**Admin**
- Types + `apiClient` method + endpoint for the souvenir export.
- Event detail: "Souvenir Excel" button beside the existing registrations export; "Souvenir" action per
  row and in the registration dialog; dialog shows Email and Workplace, address label "Permanent address";
  table address header renamed.
- `SouvenirDetails` component (A4, same header/footer styling as `EventCard`): association header, event
  name, title "Souvenir Personal Information Details", the 8 fields as label/value rows, "—" for blanks.
  `lib/souvenirGenerator.ts` via `pdfFromElement`. File name
  `JSSAA_Souvenir_<event id>_<reg no>.pdf` (reg no zero-padded to 4 like the card).

## Left to the builder

- Exact spacing/typography of the souvenir page (no client design; follow the Event Card look).
- Revisit the page once the client sends a design.
