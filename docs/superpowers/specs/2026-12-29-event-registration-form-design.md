# Event registration form (client feedback Dec 29 2026, part 2)

Approved in chat 2026-12-29. Approval, SMS links and cards are part 3.

## What the user decided

- One **Participant type** dropdown, then an "I am bringing guests" tick box with a count. Only the chosen type's fee is shown.
- Ticking the box shows the **Guest** row only. Everything else in the dropdown comes from the admin's fee list for that event.
- Members log in to get the Member fee. "Including you" goes away: the registrant is never a guest.
- Uploads up to **10 MB per file**.

## Design

- **Fee rows** keep their three types. `member` = logged-in members, `extra` = the admin's participant types, `guest` = people brought along. The site sends `participant_fee_id` and `guests`; the old `counts` is refused with a "reload the page" message.
- **Batch**: `event_fees.needs_batch` per extra row (admin tick box). Members always need a batch on gatherings; competitions never ask.
- **Ex-student** is an ordinary extra row, prefilled for new events. The migration adds it to existing events at their Guest price, right after Guest.
- **Photo**: required. A member may keep their profile photo instead (nothing stored; the profile photo is read when needed).
- **Competitions**: team name, team photo and number of people in the team (including the leader) are required; institute name and institute photo are optional. The registrant is the leader; every other person is a row in `event_team_members` with name and phone required, father's name and email optional.
- **Team label**: `events.team_label` replaces the word "Team" on that event's form and admin screens.
- `event_registrations.participant_type` keeps the chosen name even if the admin later renames or deletes the row.
- Photos are shrunk in the browser (longest side 1600px) and deleted with the registration.
- PHP limits: `public/.user.ini` sets 10 MB per file and 50 MB per request for PHP-FPM / LiteSpeed.

## Approaches

- Participant types: a fixed Member / Ex-student list, or the admin's fee list. **The fee list** (user's choice), which also needs no new admin screen.
- Team members: JSON on the registration, or a table. **A table**, so part 3 can print and export people.

Deploy: migrate (2 migrations), then site and admin straight after. Between the two, old registration forms are refused with "reload the page".
