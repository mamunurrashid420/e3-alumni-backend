# Forgot password (SMS code) — design

Date: 2026-11-15. Source: client feedback item 9 ("Log in - Forgot password needs to activate").

## Intent

The "Forgot password?" link on the member login page (`alumni-frontend/src/components/Login.tsx`) does nothing.
Members must be able to get back into their account themselves, without asking an admin to "send credentials".

## Goals

- A member who forgot their password can set a new one using a 6-digit code sent by SMS to their registered phone.
- Strict limits on SMS sending (each SMS costs money) and on code guessing.
- Members can change their own password from their profile (today they are stuck with the random 8-digit password from approval).

## Non-goals

- Email delivery (SMTP not configured; 15 of 92 members have no email). Can be added later as a second channel.
- Forgot password for the admin portal. The three super admins reset each other through existing tools.
- Changing how approval / "send credentials" generate and send passwords.

## Anti-goals

- Telling a stranger whether an account exists for a phone/email.
- Letting someone who knows a member's number change or lock that member's password.
- Relying on the queue: production has no queue worker, so the SMS is sent synchronously.

## Approaches considered

1. **SMS code, member picks the new password (chosen).** Nothing changes for the member until the right code is entered. More screens.
2. New random password by SMS, reusing the approval flow. Quickest, but anyone who knows a member's number can reset their password, and the member keeps 8 random digits.
3. Email reset link (Laravel password broker). Blocked on SMTP; doesn't reach members without email.

User chose 1 "with strict limit".

## Backend (`alumni-backend`)

**Storage:** new table `password_reset_codes`: `id`, `user_id` (unique, FK cascade), `code_hash`, `attempts` (int, default 0), `expires_at`, timestamps.
One live code per user; a new request replaces the old row. Code stored hashed (`Hash::make`), never logged.

**`POST /api/forgot-password`** `{ email_or_phone }` (public)
- Look up the user the same way `AuthController::login` does (contains `@` → email, else phone).
- Send only if the user exists, is a member, is not disabled and has a phone, and the account limits below allow it.
- Code: `random_int(100000, 999999)`, valid 10 minutes.
- SMS (English/ASCII, one segment): `Your Jahapur Alumni password reset code is 123456. It expires in 10 minutes. Do not share this code.`
- Response is always the same 200 `{ message }` ("If an account matches, a code has been sent to its registered phone."), including when nothing was sent, so account existence is not revealed.

**`POST /api/reset-password`** `{ email_or_phone, code, password, password_confirmation }` (public)
- Fails with one generic 422 (`code`: "The code is invalid or has expired.") for unknown account, no code, expired code, used-up code or wrong code.
- Each wrong code increments `attempts`; at 5 the code is deleted and a new one must be requested.
- On success: set the password, delete the code row, revoke all of the user's Sanctum tokens. The user then logs in normally.
- Password rule: `required|string|min:8|confirmed`.

**`PUT /api/user/password`** `{ current_password, password, password_confirmation }` (auth:sanctum, member route → add to `MEMBER_ROUTES` in `AdminRouteMiddlewareTest`)
- Checks `current_password`; sets the new password; revokes the user's other tokens (keeps the current one).

**Strict limits**
| What | Limit | When exceeded |
|---|---|---|
| SMS per account | 1 per 2 minutes, 3 per hour, 5 per 24 hours | Silently not sent; same generic 200 |
| `forgot-password` per IP | 20 per hour (raised from 5 on 2026-11-15: Bangladeshi mobile carriers share IPs; SMS cost is capped per account) | 429 |
| `reset-password` per IP | 10 per hour | 429 |
| Wrong codes per issued code | 5 | Code deleted |
| `user/password` per user | 5 per hour | 429 |

Account limits use `RateLimiter` keyed by user id; IP limits are named limiters in `AppServiceProvider` (next to the existing `api` limiter).

**Tests (Pest):** code sent and stored hashed (`Http::fake`); generic response for unknown/disabled/admin accounts with no SMS sent; each account and IP limit; expiry; 5 wrong attempts burn the code; successful reset changes the password and revokes tokens; change password with wrong/right current password.

## Frontend (`alumni-frontend`)

- New route `/forgot-password` (code-based route tree in `router.tsx`, `AuthLayout` like `/login`), linked from the existing "Forgot password?" in `Login.tsx`.
- Step 1: phone or email field → submit → step 2 (always, whatever the API found).
- Step 2: 6-digit code, new password, confirm password. "Resend code" disabled for 2 minutes with a countdown. On success: toast and go to `/login`.
- Change-password form (current, new, confirm) on the member profile page in the user space.
- API layer: add to `api/endpoints.ts`, `api/client.ts`, `types/api.ts`. Forms with React Hook Form + Zod.

## Left to the builder

Exact component placement on the profile page, wording of helper text, migration/model naming within Laravel conventions.
