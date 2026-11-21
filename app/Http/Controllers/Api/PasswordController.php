<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ChangePasswordRequest;
use App\Http\Requests\Api\ForgotPasswordRequest;
use App\Http\Requests\Api\ResetPasswordRequest;
use App\Mail\MemberMessageMail;
use App\Models\User;
use App\Notifications\PasswordResetCodeSms;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

class PasswordController extends Controller
{
    /**
     * Per-account SMS limits: key suffix => [max sends, window in seconds].
     *
     * @var array<string, array{int, int}>
     */
    private const SMS_LIMITS = [
        'short' => [1, 120],
        'hour' => [3, 3600],
        'day' => [5, 86400],
    ];

    private const CODE_TTL_MINUTES = 10;

    private const MAX_CODE_ATTEMPTS = 5;

    /**
     * Send a reset code to a member: by SMS, or by email for members living abroad. Always answers the same
     * way so it never reveals whether an account exists.
     */
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        $user = User::findByEmailOrPhone($request->string('email_or_phone')->toString());

        if ($user && $this->canResetByCode($user) && $this->takeSmsAllowance($user)) {
            $code = (string) random_int(100000, 999999);

            $user->passwordResetCode()->updateOrCreate([], [
                'code_hash' => Hash::make($code),
                'attempts' => 0,
                'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
            ]);

            $this->deliverCode($user, $code);
        }

        return response()->json([
            'message' => 'If an account matches, a code has been sent to its registered phone or email.',
        ]);
    }

    /**
     * Set a new password with a texted code. Every failure gives the same error; 5 wrong codes use the code up.
     */
    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $user = User::findByEmailOrPhone($request->string('email_or_phone')->toString());

        if (! $user) {
            $this->failInvalidCode();
        }

        $code = $request->string('code')->toString();
        $password = $request->string('password')->toString();

        // The row lock makes concurrent guesses take turns, so the attempt count can't be raced past the limit.
        $reset = DB::transaction(function () use ($user, $code, $password): bool {
            $resetCode = $user->passwordResetCode()->lockForUpdate()->first();

            if (! $resetCode || $resetCode->expires_at->isPast()) {
                return false;
            }

            if ($resetCode->attempts >= self::MAX_CODE_ATTEMPTS) {
                $resetCode->delete();

                return false;
            }

            if (! Hash::check($code, $resetCode->code_hash)) {
                $resetCode->increment('attempts');

                if ($resetCode->attempts >= self::MAX_CODE_ATTEMPTS) {
                    $resetCode->delete();
                }

                return false;
            }

            $user->update(['password' => Hash::make($password)]);
            $resetCode->delete();
            $user->tokens()->delete();

            return true;
        });

        if (! $reset) {
            $this->failInvalidCode();
        }

        return response()->json([
            'message' => 'Your password has been reset. You can now log in.',
        ]);
    }

    /**
     * Change the signed-in user's password and sign out their other sessions.
     */
    public function change(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->string('current_password')->toString(), $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'The current password is incorrect.',
            ]);
        }

        $user->update(['password' => Hash::make($request->string('password')->toString())]);
        $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();

        return response()->json([
            'message' => 'Your password has been changed.',
        ]);
    }

    private function failInvalidCode(): never
    {
        throw ValidationException::withMessages([
            'code' => 'The code is invalid or has expired.',
        ]);
    }

    /**
     * Members get the code by SMS; members living abroad get it by email, so they need an email address.
     */
    private function canResetByCode(User $user): bool
    {
        if (! $user->isMember() || $user->isDisabled()) {
            return false;
        }

        return $user->receivesSms() ? $user->hasPhone() : $user->hasEmail();
    }

    /**
     * Send the code right away (never queued, so it is never stored). A mail failure is reported, not shown,
     * so the reply still never reveals whether the account exists.
     */
    private function deliverCode(User $user, string $code): void
    {
        $notification = new PasswordResetCodeSms($code);

        if ($user->receivesSms()) {
            $user->notify($notification);

            return;
        }

        try {
            Mail::to($user->email)->send(new MemberMessageMail('Your JSSAA password reset code', $notification->toSms($user)));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Use one SMS from the account's allowance, or return false when any window is used up.
     */
    private function takeSmsAllowance(User $user): bool
    {
        foreach (self::SMS_LIMITS as $suffix => [$max]) {
            if (RateLimiter::tooManyAttempts($this->smsLimitKey($user, $suffix), $max)) {
                return false;
            }
        }

        foreach (self::SMS_LIMITS as $suffix => [, $seconds]) {
            RateLimiter::hit($this->smsLimitKey($user, $suffix), $seconds);
        }

        return true;
    }

    private function smsLimitKey(User $user, string $suffix): string
    {
        return "password-reset-sms:{$user->id}:{$suffix}";
    }
}
