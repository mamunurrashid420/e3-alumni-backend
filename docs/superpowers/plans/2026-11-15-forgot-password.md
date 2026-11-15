# Forgot Password (SMS code) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Members reset a forgotten password with a 6-digit SMS code, and can change their password from their profile.

**Architecture:** One new backend controller (`PasswordController`) with three actions, a `password_reset_codes` table holding one hashed code per user, a non-queued SMS notification through the existing `SmsChannel`, and named rate limiters. The frontend gets a `/forgot-password` page and a change-password card on the profile page.

**Tech Stack:** Laravel 12, Pest 4, PostgreSQL, Sanctum; React 19, TanStack Router (code-based), React Hook Form + Zod, sonner.

**Spec:** `alumni-backend/docs/superpowers/specs/2026-11-15-forgot-password-design.md`

## Global Constraints

- Two separate git repos: `alumni-backend/` and `alumni-frontend/`. Commit in each. No `Co-Authored-By` trailer (user's global rule).
- Backend: curly braces always, explicit return types, constructor promotion, PHPDoc over inline comments; run `vendor/bin/pint --dirty` before each backend commit; tests run with `php artisan test --compact <file>`.
- Members only: the flow sends nothing for `role = super_admin`, disabled users (`disabled_at` set) or users with no `phone`.
- Code: `random_int(100000, 999999)`, valid 10 minutes, stored with `Hash::make`, never logged, never in the `database` notification channel.
- SMS text exactly: `Your Jahapur Alumni password reset code is {code}. It expires in 10 minutes. Do not share this code.`
- Forgot response always 200 `{ "message": "If an account matches, a code has been sent to its registered phone." }`.
- Reset failure always 422 with error key `code`: `The code is invalid or has expired.`
- Password rule for new passwords: `required|string|min:8|confirmed`.
- Limits: SMS per account 1 per 120 s, 3 per hour, 5 per 24 h (silently skipped); `forgot-password` 20/hour per IP (429; raised from 5 after review); `reset-password` 10/hour per IP (429); 5 wrong codes deletes the code; `user/password` 5/hour per user (429).
- The SMS is sent synchronously (no `ShouldQueue`): production has no queue worker.

## Review Focus

1. Account-limit hit must look identical to a normal send (same 200 body) — test asserts the body on the 2nd request within 120 s.
2. A code issued to member A must not reset member B, even if B also has a live code — test in Task 2.
3. Requesting a new code replaces the old one: the old code stops working — test in Task 2.
4. Lookup by email works for a member whose code goes to their phone — test in Task 1.
5. Change password keeps the current token valid but revokes others — test in Task 3.

---

### Task 1: Code request endpoint (`POST /api/forgot-password`)

**Files:**
- Create: `database/migrations/2026_11_15_000001_create_password_reset_codes_table.php`
- Create: `app/Models/PasswordResetCode.php`
- Create: `app/Notifications/PasswordResetCodeSms.php`
- Create: `app/Http/Requests/Api/ForgotPasswordRequest.php`
- Create: `app/Http/Controllers/Api/PasswordController.php`
- Modify: `app/Models/User.php` (add lookup + relation), `app/Http/Controllers/Api/AuthController.php:54-57` (use the lookup), `app/Providers/AppServiceProvider.php:25` (limiters), `routes/api.php:58` (route after `/login`)
- Test: `tests/Feature/PasswordResetTest.php`

**Interfaces:**
- Produces:
  - Table `password_reset_codes`: `id`, `user_id` (unique, FK → users, cascade delete), `code_hash` string, `attempts` unsignedSmallInteger default 0, `expires_at` timestamp, timestamps.
  - `App\Models\PasswordResetCode` (fillable `user_id`, `code_hash`, `attempts`, `expires_at`; `expires_at` cast `datetime`; `user(): BelongsTo`).
  - `User::findByEmailOrPhone(string $value): ?User` — contains `@` → match `email`, else match `phone` (same as current login logic).
  - `User::passwordResetCode(): HasOne`.
  - `App\Notifications\PasswordResetCodeSms(public string $code)`, `via()` returns `[SmsChannel::class]` only, `toSms()` returns the exact SMS text.
  - `PasswordController::forgot(ForgotPasswordRequest $request): JsonResponse`.
  - Rate limiters named `forgot-password`, `reset-password`, `change-password`.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/PasswordResetTest.php` (use `RefreshDatabase` like sibling tests, `Notification::fake()` in `beforeEach`; create members with `User::factory()->create(['role' => UserRole::Member, 'phone' => '01700000001'])`)

```php
it('sends a 6-digit code by sms to a member found by phone', function () {
    $user = member();
    $this->postJson('/api/forgot-password', ['email_or_phone' => $user->phone])
        ->assertOk()
        ->assertExactJson(['message' => 'If an account matches, a code has been sent to its registered phone.']);

    Notification::assertSentTo($user, PasswordResetCodeSms::class, function ($n) use ($user) {
        return preg_match('/^\d{6}$/', $n->code)
            && Hash::check($n->code, $user->passwordResetCode->code_hash)
            && $n->toSms($user) === "Your Jahapur Alumni password reset code is {$n->code}. It expires in 10 minutes. Do not share this code.";
    });
    expect($user->passwordResetCode->expires_at->between(now()->addMinutes(9), now()->addMinutes(10)))->toBeTrue();
});

it('finds a member by email and sends the code to their phone');            // assertSentTo + one row
it('returns the same response and sends nothing for an unknown account');    // assertNothingSent, same exact json
it('sends nothing to disabled members, super admins or members without phone'); // dataset of 3, assertNothingSent, same json
it('sends at most one code per 2 minutes per account');      // 2nd call: same 200 json, assertSentToTimes 1; travel(121)->seconds(), 3rd call sends
it('sends at most 3 codes per hour and 5 per day per account'); // 121 s between calls: calls 1-3 sent, 4th not; travel 1 h: next two sent (5 total), the one after not sent
it('limits forgot-password to 5 requests per hour per ip'); // 6th request → 429 (use different unknown phones so account limits don't matter)
```

`member()` is a file-local helper returning a fresh member with a unique phone.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/PasswordResetTest.php`
Expected: FAIL (route not found / class missing).

- [ ] **Step 3: Implement**
  - Migration, model, `User` lookup + relation; switch `AuthController::login` to `User::findByEmailOrPhone`.
  - `AppServiceProvider::boot`: `forgot-password` → `Limit::perHour(5)->by($request->ip())`; `reset-password` → `Limit::perHour(10)->by($request->ip())`; `change-password` → `Limit::perHour(5)->by($request->user()?->id ?: $request->ip())`.
  - Route: `Route::post('/forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:forgot-password');`
  - `forgot()`: look up user; return the generic response unless member + not disabled + has phone. Account limits with `RateLimiter` keys `password-reset-sms:{id}:short` (1, 120 s), `:hour` (3, 3600 s), `:day` (5, 86400 s): if any `tooManyAttempts`, return the generic response; else `hit` all three, `updateOrCreate` the code row (new hash, `attempts = 0`, `expires_at = now()->addMinutes(10)`), `$user->notify(new PasswordResetCodeSms($code))`, return the generic response.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/PasswordResetTest.php tests/Feature/AdminRouteMiddlewareTest.php`
Expected: PASS. Also run any login test file that exists (`php artisan test --compact --filter=login`) to confirm the lookup refactor.

- [ ] **Step 5: Format and commit (backend repo)**

```bash
vendor/bin/pint --dirty
git add database/migrations app/Models app/Notifications app/Http app/Providers routes/api.php tests/Feature/PasswordResetTest.php docs/superpowers
git commit -m "forgot password: sms code request with per-account and per-ip limits"
```

---

### Task 2: Reset endpoint (`POST /api/reset-password`)

**Files:**
- Create: `app/Http/Requests/Api/ResetPasswordRequest.php`
- Modify: `app/Http/Controllers/Api/PasswordController.php`, `routes/api.php`
- Test: `tests/Feature/PasswordResetTest.php`

**Interfaces:**
- Consumes: `PasswordResetCode`, `User::findByEmailOrPhone`, limiter `reset-password` (Task 1).
- Produces: `PasswordController::reset(ResetPasswordRequest $request): JsonResponse`; route `POST /api/reset-password` with `throttle:reset-password`. Request rules: `email_or_phone` required string; `code` required string `size:6`; `password` `required|string|min:8|confirmed`. Success body: `{ "message": "Your password has been reset. You can now log in." }`.

- [ ] **Step 1: Write the failing tests** (helper `requestCode(User $u): string` posts to forgot-password and returns the code captured via `Notification::sent($u, PasswordResetCodeSms::class)->last()->code`)

```php
it('resets the password with a valid code and revokes all tokens', function () {
    $user = member();
    $user->createToken('a'); $user->createToken('b');
    $code = requestCode($user);

    $this->postJson('/api/reset-password', ['email_or_phone' => $user->phone, 'code' => $code,
        'password' => 'newpass123', 'password_confirmation' => 'newpass123'])
        ->assertOk()->assertJson(['message' => 'Your password has been reset. You can now log in.']);

    $user->refresh();
    expect(Hash::check('newpass123', $user->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0)
        ->and($user->passwordResetCode)->toBeNull();
});

it('rejects a wrong code with the generic error');     // 422, errors.code[0] === 'The code is invalid or has expired.', password unchanged, attempts === 1
it('rejects an expired code');                          // travel 11 minutes → generic 422
it('deletes the code after 5 wrong attempts');          // 5 wrong → row gone; 6th try with the right code → generic 422
it('does not accept one member\'s code for another');   // A and B both request; B's identifier + A's code → generic 422
it('stops accepting the old code after a new one is requested'); // request, travel 121 s, request again; old code → 422, new → 200
it('rejects an unknown account with the same generic error');
it('requires a confirmed password of at least 8 characters'); // 422 on password
it('limits reset-password to 10 requests per hour per ip');  // 11th → 429
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/PasswordResetTest.php`
Expected: new tests FAIL (404).

- [ ] **Step 3: Implement `reset()`**: find user and their code row; if user, row, or unexpired row is missing → throw `ValidationException::withMessages(['code' => 'The code is invalid or has expired.'])`. If `! Hash::check`, increment `attempts`, delete the row when `attempts >= 5`, throw the same error. On match: update password (`Hash::make`), delete the row, `$user->tokens()->delete()`, return the success body.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/PasswordResetTest.php`
Expected: PASS.

- [ ] **Step 5: Format and commit (backend repo)**

```bash
vendor/bin/pint --dirty
git add app/Http routes/api.php tests/Feature/PasswordResetTest.php
git commit -m "forgot password: reset with code, 5 attempts, revoke tokens"
```

---

### Task 3: Change password (`PUT /api/user/password`)

**Files:**
- Create: `app/Http/Requests/Api/ChangePasswordRequest.php`
- Modify: `app/Http/Controllers/Api/PasswordController.php`, `routes/api.php` (next to `PUT /user`, line ~53), `tests/Feature/AdminRouteMiddlewareTest.php:20-34` (add `'PUT api/user/password'` to `MEMBER_ROUTES`)
- Test: `tests/Feature/ChangePasswordTest.php`

**Interfaces:**
- Consumes: limiter `change-password` (Task 1).
- Produces: `PasswordController::change(ChangePasswordRequest $request): JsonResponse`; route `PUT /api/user/password` with `auth:sanctum` + `throttle:change-password`. Request rules: `current_password` required string; `password` `required|string|min:8|confirmed`. Success body `{ "message": "Your password has been changed." }`. Wrong current password → 422 key `current_password`: `The current password is incorrect.`

- [ ] **Step 1: Write the failing tests** (authenticate with a real token in the `Authorization: Bearer` header so "current token" is meaningful)

```php
it('changes the password and keeps only the current token', function () {
    $user = User::factory()->create(['role' => UserRole::Member, 'password' => Hash::make('oldpass12')]);
    $current = $user->createToken('current')->plainTextToken;
    $user->createToken('other');

    $this->withToken($current)->putJson('/api/user/password', ['current_password' => 'oldpass12',
        'password' => 'newpass123', 'password_confirmation' => 'newpass123'])
        ->assertOk()->assertJson(['message' => 'Your password has been changed.']);

    expect(Hash::check('newpass123', $user->fresh()->password))->toBeTrue()
        ->and($user->tokens()->pluck('name')->all())->toBe(['current']);
});

it('rejects a wrong current password');     // 422 errors.current_password[0] === 'The current password is incorrect.', password unchanged
it('requires authentication');              // 401 without token
it('limits change-password to 5 per hour per user'); // 6th → 429
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/ChangePasswordTest.php`
Expected: FAIL (404).

- [ ] **Step 3: Implement `change()`**: `Hash::check` current password or throw the validation error; update password; `$user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete()`; return the success body. Add the route and the `MEMBER_ROUTES` entry.

- [ ] **Step 4: Run tests to verify they pass, then the full suite**

Run: `php artisan test --compact tests/Feature/ChangePasswordTest.php tests/Feature/AdminRouteMiddlewareTest.php` then `php artisan test --compact`
Expected: PASS, no regressions.

- [ ] **Step 5: Format and commit (backend repo)**

```bash
vendor/bin/pint --dirty
git add app/Http routes/api.php tests/Feature/ChangePasswordTest.php tests/Feature/AdminRouteMiddlewareTest.php
git commit -m "member change password from profile"
```

---

### Task 4: Frontend forgot-password page

**Files:**
- Create: `alumni-frontend/src/components/ForgotPassword.tsx`
- Modify: `src/api/endpoints.ts` (after `login`), `src/api/client.ts` (after `login()`), `src/types/api.ts` (near `LoginResponse`), `src/router.tsx` (route after `loginRoute`, add to tree at ~line 491), `src/components/Login.tsx:202-211`

**Interfaces:**
- Consumes: backend routes from Tasks 1–2.
- Produces:
  - endpoints `forgotPassword: \`${API_BASE}/forgot-password\``, `resetPassword: \`${API_BASE}/reset-password\``, `changePassword: \`${API_BASE}/user/password\``.
  - `interface MessageResponse { message: string }` in `types/api.ts`.
  - `apiClient.forgotPassword(emailOrPhone: string): Promise<MessageResponse>`, `apiClient.resetPassword(data: { emailOrPhone: string; code: string; password: string; passwordConfirmation: string }): Promise<MessageResponse>`, `apiClient.changePassword(data: { currentPassword: string; password: string; passwordConfirmation: string }): Promise<MessageResponse>` — each maps to the snake_case body fields.
  - Route `/forgot-password` rendering `<ForgotPassword />` (no layout wrapper, like `/login`).

- [ ] **Step 1: Add the API layer** (endpoints, types, the three client methods).

- [ ] **Step 2: Build `ForgotPassword`** with the same split layout/visual style as `Login.tsx` (left image panel, right form, logo). Two steps in local state:
  - Step 1: "Phone number or email" input → `forgotPassword` → toast the returned message → step 2 (keep the identifier, show it read-only with a "Change" link back to step 1).
  - Step 2: Zod schema `code: /^\d{6}$/` ("Enter the 6-digit code"), `password: min(8)`, `passwordConfirmation` must match ("Passwords do not match"). Submit → `resetPassword` → `toast.success(message)` → `navigate({ to: '/login' })`. Show API errors inline (422 `errors.code[0]`, 429 "Too many attempts. Please try again later.").
  - "Resend code" button disabled with a countdown from 120 s, started on each successful send.
  - "Back to login" link.

- [ ] **Step 3: Wire the link**: replace the `console.log` button in `Login.tsx` with `<Link to="/forgot-password" ...>` keeping the same classes. Add the route.

- [ ] **Step 4: Verify**

Run (in `alumni-frontend/`): `npm run lint` and `npm run build`
Expected: no new lint errors in touched files, build succeeds. Then run the real flow in Chrome with a Playwright script in `C:\Users\Tushar\playwright-scripts\` against `php artisan serve` + `npm run dev`. Local `SMS_TOKEN` is commented out (the local DB is a prod copy), so no real SMS goes out but the code row is still written. After step 1, set a known code with tinker: `PasswordResetCode::where('user_id', $id)->update(['code_hash' => Hash::make('123456')])`. Check: step 1 → step 2, resend countdown, client-side validation messages, wrong code shows "The code is invalid or has expired.", `123456` resets and lands on `/login`, and the new password logs in.

- [ ] **Step 5: Commit (frontend repo)**

```bash
git add src/components/ForgotPassword.tsx src/components/Login.tsx src/router.tsx src/api src/types/api.ts
git commit -m "forgot password page with sms code"
```

---

### Task 5: Frontend change-password card on the profile

**Files:**
- Create: `alumni-frontend/src/components/ChangePasswordCard.tsx`
- Modify: `src/components/Profile.tsx` (render the card at the end of the page, after the last existing card)

**Interfaces:**
- Consumes: `apiClient.changePassword` (Task 4).
- Produces: `export function ChangePasswordCard(): JSX.Element`.

- [ ] **Step 1: Build the card** in the same card styling as Profile's existing sections: heading "Change password", fields current / new / confirm (password inputs with show/hide eye like Login). Zod: `currentPassword` required, `password` min 8, confirm matches. Submit → `toast.success(message)`, reset the form. 422 `errors.current_password[0]` shown under the current-password field; 429 → "Too many attempts. Please try again later.".

- [ ] **Step 2: Verify**

Run (in `alumni-frontend/`): `npm run lint` and `npm run build`
Expected: no new lint errors, build succeeds. Then log in as a test member in Chrome via Playwright, change the password, log out, log in with the new password.

- [ ] **Step 3: Commit (frontend repo)**

```bash
git add src/components/ChangePasswordCard.tsx src/components/Profile.tsx
git commit -m "change password card on member profile"
```
