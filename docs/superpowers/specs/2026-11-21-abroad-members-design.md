# Members living abroad — email only (short design)

Date: 2026-11-21. Client item: "phone/abroad alternate number" (deferred from the Nov meetings).

## Intent

Members who live outside Bangladesh cannot reliably receive local SMS, and the BD number they give is
often a relative's phone, so texting them a password can hand it to someone else. They should hear from
the association by email only, and the association should be able to record their foreign number.

## Decisions (user, 2026-11-21)

- The 11-digit BD mobile number stays **required and unique for everyone** (login, member lookup, admin
  lists unchanged). An abroad applicant without one puts in a relative's number.
- The membership form gets a **"I live abroad"** tick box. Ticked, it shows an optional **foreign number**
  (contact only: not a login, not unique) and makes **email required**.
- Abroad members get **no SMS at all**; everything they would have got by SMS goes by email.

## Approaches

1. **Chosen — one rule in one place.** `lives_abroad` + `foreign_phone` stored on the application and on
   the user (copied on approval). `SmsChannel` and the applicant messenger skip SMS for abroad people, and
   each member message gets an email version. Future SMS features inherit the rule.
2. Check at every send site — same result, five places today, the next one easily forgets.
3. SMS to the BD number as well as email — rejected: user said email only, and the number may be a relative's.

## Design

- **Data**: `membership_applications.lives_abroad` (bool, default false), `.foreign_phone` (nullable,
  max 30); same two columns on `users` (phone already lives there; the SMS rule needs no join). Approval
  copies both. Existing rows default to not abroad.
- **Validation** (public form, admin application edit, admin member edit, member self-edit of contact
  details): `lives_abroad` boolean; `foreign_phone` optional, digits/space/+/-/() 6–30 chars, cleared when
  not abroad; `email` required when abroad.
- **Messages for abroad people**
  - Approval: already emails credentials when there's an email; the SMS is skipped.
  - Admin "Resend credentials": emails the new password instead of SMS; if the email fails, the password is
    not changed and the admin sees an error.
  - Payment approved: SMS skipped when the payment's member lives abroad; a payment-approved email goes to
    the member instead (sent right away, since prod has no queue worker).
  - Forgot password: the 6-digit code goes by email, same per-account limits. The reply text says
    "registered phone or email".
  - Applicant info/reject messages: SMS recorded as Skipped, email as usual.
- **Admin**: abroad flag + foreign number shown and editable on application and member pages, shown in
  both Excel exports. The resend button says "by email" for abroad members.
- **Site**: form tick box + foreign number field; member profile shows/edits them; forgot-password text
  mentions email.

## Not changed / left out

- Login stays email or BD phone. The foreign number is never a login.
- The printed membership form PDF keeps the client's Appendix 04 layout (no new line).
- Email needs real SMTP on the server (still `MAIL_MAILER=log`) before this is announced.

## Builder's calls

Column placement on `users`, the foreign-number format, the "resend" failure behaviour, and the email
wording are implementation calls made here.
