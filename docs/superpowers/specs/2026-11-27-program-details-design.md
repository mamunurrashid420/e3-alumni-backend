# Program details page — design (short)

Date: 2026-11-27 · Size: small change · Apps: backend, frontend, admin

## Intent

The client sent a longer paragraph (277–323 characters) for each homepage "Our Programs" card (Academic
Coaching, Model Test Program, Special Care Program, Training & Skill Development Programs, Relevant
Contacts). A card description is capped at 200 characters and shows about 3 lines, so the text does not
fit. The user wants the longer text on a page of its own for each program, reached from a "Read more"
link on the card.

## Goals

- Each program gets an optional **details** text, formatted (bold, italics, headings, lists, links), edited
  by the super admin on the existing Programs page.
- Cards with details show a **Read more** link to a public program page, `/programs/<id>`.

## Non-goals

- The card description stays as it is: plain text, required, 200 characters.
- No slugs, no programs index page, no photo gallery per program.
- No seeding of the client's paragraphs: the admin pastes them in (titles can be renamed the same way).

## Decisions (user, 2026-11-27)

- **Two fields**: short card description plus a separate long details text (not one long field clamped on
  the card).
- Details are **formatted** (rich text), not plain text.

## Approaches considered

1. **One long description**, clamped on the card: one text to write, but cards cut off mid-sentence. Not chosen.
2. **Two fields, details as plain text with paragraph breaks**: simplest, no formatting. Not chosen.
3. **Two fields, details as rich text (chosen)**: reuses what the leadership messages already use, so
   very little is new: TipTap `RichTextEditor` in admin, `MessageHtmlSanitizer` on save,
   `SafeHtml` (DOMPurify) on the public site.

## Design

**Backend**
- Migration: nullable `programs.details` (text). Add to `Program::$fillable`.
- `StoreProgramRequest` / `UpdateProgramRequest`: `details` nullable|string|max:20000
  (`MessageHtmlSanitizer::MAX_LENGTH`). The controller cleans it with `MessageHtmlSanitizer::clean()`
  before saving in store and update; an editor that only holds empty paragraphs is saved as `null`.
  Sending `details` empty clears it. (Docblock of the sanitizer widened from "leadership messages" to
  "rich text such as leadership messages and program details".)
- `ProgramResource` adds `details` (HTML or null). It is returned everywhere the resource is used
  (programs list, homepage, single program); five short pages of HTML are not worth a separate shape.
- New public `GET /api/programs/{program}` → `ProgramController::show`, with `OptionalSanctumAuth` like
  the list: a hidden program is a 404 unless the caller is a super admin. Registered beside the public
  list route (it is a GET, so it cannot clash with `POST /programs/reorder`).
- Pest tests: store/update save cleaned details (script stripped, link kept), empty editor → null,
  details too long → 422, show returns a visible program, hidden program 404 for guests and members,
  visible to super admin, unknown id 404. Admin route middleware test still passes (the new route is public).

**Frontend (public site)**
- `Program` type gets `details: string | null`; endpoint + `apiClient.getProgram(id)`.
- `ProgramCard`: when `details` is present, a "Read more →" link (TanStack `Link` to `/programs/$id`)
  under the description, and the title links there too. Cards without details are unchanged.
  The card's fixed height and absolute layout stay; the link sits in the space below the 3-line
  description, left of the decorative corner.
- New route `/programs/$id` in `router.tsx` under the same layout as the other public pages, page
  `pages/ProgramDetailPage.tsx`: header photo (or the same default image the card uses), icon, title,
  the short description as a lead line, then the details through `SafeHtml` styled like the leadership
  message pages. Below it, "Other programs": the remaining visible programs as small links. A program
  with no details still renders (title + description) so a shared link never breaks; a 404 shows a
  simple "Program not found" with a link home.

**Admin**
- `Program` type gets `details`; form state gets `details`.
- Edit/Add dialog: a "Details (shown on the program page)" `RichTextEditor` under the description, with a
  hint that leaving it empty means no Read more link. Dialog widened (`max-w-3xl`) to give the editor room.
- Table: a small "Has page" marker (or the description cell notes "+ details") so the admin can see which
  cards link to a page.

## Left to the builder

- Exact styling of the program page and the Read more link, matching the site's existing colours
  (`#7166F5`, `#211F38`, `#737092`) and explicit hex greys (the theme redefines `gray-*`).
