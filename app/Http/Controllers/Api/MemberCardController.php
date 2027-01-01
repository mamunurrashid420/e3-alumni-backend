<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MemberCard;
use App\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Member ID cards: the member's own, any member's for the admin, and the public check behind the QR.
 */
class MemberCardController extends Controller
{
    public function __construct(private MemberCard $card) {}

    /**
     * Public check of a card, opened by scanning its QR. The code in the link is the only key.
     */
    public function check(string $token): JsonResponse
    {
        $member = User::query()
            ->where('card_token', $token)
            ->where('role', UserRole::Member)
            ->whereNotNull('member_id')
            ->first() ?? abort(404, 'Card not found.');

        return response()->json(['data' => $this->card->check($member)]);
    }

    /**
     * The signed-in member's own card.
     */
    public function mine(Request $request): JsonResponse
    {
        return $this->cardOf($request->user());
    }

    /**
     * Any member's card (super_admin only).
     */
    public function show(Request $request, User $user): JsonResponse
    {
        $this->authorizeAdmin($request);

        return $this->cardOf($user);
    }

    /**
     * Give a member a new QR code, e.g. after a lost card (super_admin only). Cards with the old one stop working.
     */
    public function newCode(Request $request, User $user): JsonResponse
    {
        $this->authorizeAdmin($request);
        $this->mustHaveCard($user);
        $user->replaceCardToken();

        return $this->cardOf($user);
    }

    private function cardOf(User $member): JsonResponse
    {
        $this->mustHaveCard($member);

        return response()->json(['data' => $this->card->forMember($member)]);
    }

    private function mustHaveCard(User $member): void
    {
        abort_unless($member->isMember() && $member->member_id !== null, 404, 'Member not found.');
    }

    private function authorizeAdmin(Request $request): void
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }
    }
}
