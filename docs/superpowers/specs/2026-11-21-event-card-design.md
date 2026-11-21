# Event Card — design (short)

Date: 2026-11-21 · Size: small change · Apps: backend, admin

## Intent

The client wants an admin-printable **Event Card** for each event registration, in the format of
`D:\Download\Event card.pdf` (JSSAA logo, "EVENT CARD", event name, venue, registration no + date,
participant details, three signature blocks, organiser footer). Admins download one card at a time.

## Goals

- "Event Card" download on each registration in the admin event detail page.
- Card fields: event card title, venue, registration no, registration date, participant name,
  membership no, SSC batch, father's name, gender, photo, signatures of Convener (Event Organizing
  Committee), Secretary General and President.

## Non-goals

- **Souvenir personal details** (email, workplace, permanent address, souvenir export): separate job.
- No new registration-form fields; no bulk download; no participant self-download.
- No linking of guest registrations to members (see decisions).

## Decisions (user, 2026-11-21)

- **Photo**: the linked member's profile photo (`member_profiles.photo`). Guest registrations have no
  photo; the photo box is left out / empty.
- **Membership No**: the linked user's `member_id`; guests print **"Guest"**.
- **Members who register logged out** are guests (`user_id` null) and get a Guest card. Accepted;
  members are told to log in before registering. No admin linking, no phone-match blocking.
- **Signatures**: blank lines with the signer's name printed under each post for now. Printed signature
  images will be added when the client sends them.
- **Approach**: PDF built in the admin's browser with html2pdf (`lib/pdfFromElement.ts`), like the admit
  card, scholarship certificate and membership form.

## Approaches considered

1. **Admin-browser PDF (chosen)**: reuses the existing html2pdf helper and component pattern, Bangla
   renders, no new dependency.
2. Server-side PDF (dompdf etc.): new dependency, known Bangla font problems, nothing gained.
3. Printable HTML + browser Print: varies by browser/paper settings, no file to save or send.

## Design

**Backend**
- Migration: nullable `events.card_title` (string, max 100). Store/Update event requests accept it;
  `EventResource` returns it. Card heading = `card_title`, else `title`.
- `GET /api/events/{event}/registrations/{registration}/card` (super_admin group + inline check;
  404 if the registration belongs to another event). Returns:
  - registration: id, name, father_name, gender, ssc_jsc, registered_at
  - member_id (or null for guests), photo as a data URL (or null)
  - event: card heading, location, event_at
  - signatories `{ convener, secretary_general, president }`, each `{ name, signature }`:
    - President / Secretary General: `CertificateSignatories::holderOn(...)` on the **event date**
      (`signature` already a data URL when the executive entry has one).
    - Convener: the Organising Committee (`sub_committee_members`, committee `organising`) row in the
      committee term covering the event date whose designation is exactly "Convener" (ignoring case and
      surrounding spaces; "Joint Convener" does not count), first by sort order; `signature` null for now (sub-committee rows have no signature column).
      Name null when none → blank line.
- Pest feature tests: member card (member id + photo), guest card ("Guest" handled client-side; API
  returns null member_id and photo), wrong-event 404, non-admin 403, signer selection by event date,
  convener match/none; `card_title` saves. Add the route to the admin middleware test if needed.

**Admin**
- `EventCard` component (A4, client layout, same header/footer styling and hard-coded organiser
  address/contact/web/email as `AdmitCard`), `lib/eventCardGenerator.ts`, `apiClient` method + endpoint
  + types.
- Event detail registrations table: "Event Card" action per row (and in the registration detail dialog).
- Create/Edit event form: optional "Card title" field (helper: "Short name on the event card, e.g.
  REUNION -2027").
- Registration no on the card: id zero-padded to 4 digits (`0042`). Date: registration date (dd/mm/yyyy).
  SSC batch: `ssc_jsc` as stored (e.g. "SSC 2005"); competition registrations without it print blank.

## Left to the builder

- Exact spacing/typography matching the client PDF. Built with the same diagonal JSSAA watermark as the
  admit card, since the client's sample shows it.
- File name: `JSSAA_Event_Card_<event id>_<reg no>.pdf`.

## Later (not this change)

- Signature images: add `signature` to Organising Committee rows (or a per-term setting) and render all
  three images when the client supplies them.
