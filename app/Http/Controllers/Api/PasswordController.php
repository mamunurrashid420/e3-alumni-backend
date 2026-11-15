<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ForgotPasswordRequest;
use App\Models\User;
use App\Notifications\PasswordResetCodeSms;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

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

    /**
     * Text a reset code to a member. Always answers the same way so it never reveals whether an account exists.
     */
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        $user = User::findByEmailOrPhone($request->string('email_or_phone')->toString());

        if ($user && $this->canResetBySms($user) && $this->takeSmsAllowance($user)) {
            $code = (string) random_int(100000, 999999);

            $user->passwordResetCode()->updateOrCreate([], [
                'code_hash' => Hash::make($code),
                'attempts' => 0,
                'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
            ]);

            $user->notify(new PasswordResetCodeSms($code));
        }

        return response()->json([
            'message' => 'If an account matches, a code has been sent to its registered phone.',
        ]);
    }

    private function canResetBySms(User $user): bool
    {
        return $user->isMember() && ! $user->isDisabled() && $user->hasPhone();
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
