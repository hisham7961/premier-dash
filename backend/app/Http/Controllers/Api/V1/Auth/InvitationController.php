<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\AdviserInvitations;
use App\Domain\Access\AuditLogger;
use App\Domain\Access\PasswordPolicy;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * An invited adviser opening their account, with the link they were given.
 *
 * The account exists already: whoever invited them made it, and nothing here can make one. What the
 * link does, once, is set the first password. It does not sign anybody in. That is done on the page
 * where everybody signs in, so there is one way in and one place that counts wrong guesses.
 *
 * A link that was used, ran out, was taken back or never existed gets one answer.
 */
final class InvitationController extends Controller
{
    public function __construct(private readonly AdviserInvitations $invitations, private readonly AuditLogger $audit) {}

    /** Whose link this is, so that the page can greet them and say what to type. */
    public function look(Request $request): JsonResponse
    {
        $asked = $request->validate(['token' => ['required', 'string', 'max:200']]);
        $invitation = $this->invitations->find($asked['token']);

        if ($invitation === null) {
            return $this->cannotBeUsed();
        }

        return $this->unkept(response()->json(['data' => [
            'name' => $invitation->user->name,
            'signs_in_as' => $invitation->user->signInIdentifier(),
            'locale' => $invitation->user->locale,
            'expires_at' => $invitation->expires_at?->toIso8601String(),
            'password_policy' => PasswordPolicy::for($invitation->user),
        ]]));
    }

    public function accept(Request $request): JsonResponse
    {
        $asked = $request->validate(['token' => ['required', 'string', 'max:200']]);
        $invitation = $this->invitations->find($asked['token']);

        // Before the password is looked at: "too short" about a dead link says that it is not dead.
        if ($invitation === null) {
            return $this->cannotBeUsed();
        }

        $chosen = $request->validate(['password' => ['required', 'confirmed', ...PasswordPolicy::for($invitation->user)->rules()]]);
        $adviser = $this->invitations->accept($asked['token'], $chosen['password']);

        if ($adviser === null) {
            return $this->cannotBeUsed();
        }

        $this->audit->log('advisor.account_opened', $adviser, [], [], $adviser);

        return $this->unkept(response()->json([
            'data' => ['signs_in_as' => $adviser->signInIdentifier()],
            'meta' => [
                'message' => __('legal_advisers.invitation.opened', locale: 'en'),
                'message_ar' => __('legal_advisers.invitation.opened', locale: 'ar'),
            ],
        ]));
    }

    private function cannotBeUsed(): JsonResponse
    {
        return $this->unkept(response()->json([
            'error' => 'invitation_cannot_be_used',
            'message' => __('legal_advisers.invitation.cannot_be_used', locale: 'en'),
            'message_ar' => __('legal_advisers.invitation.cannot_be_used', locale: 'ar'),
        ], 404));
    }

    /** Nothing in between keeps a copy, and no page after this one is told where it came from. */
    private function unkept(JsonResponse $answer): JsonResponse
    {
        return $answer->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }
}
