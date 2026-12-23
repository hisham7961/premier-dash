<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\FederatedSignIn;
use App\Domain\Access\LoginChallenge;
use App\Domain\Platform\IntegrationProvider;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Signing in with Google or Apple, and managing the links — V4-OPS.
 *
 * The sign-in half is unauthenticated by necessity and is therefore the most exposed route this
 * platform has. Its guarantees live in `FederatedSignIn` and `FederatedToken`; what this
 * controller adds is that the HTTP shape reveals nothing the domain was careful not to decide.
 *
 * ## One answer for every refusal
 *
 * `FederatedSignIn` returns a named reason — `no_link`, `deactivated`, `locked`, `recovering`,
 * `not_configured` — and this controller collapses all of them into one 422 with one message.
 * The reasons exist for the audit log and for the operator reading it, not for the client. Told
 * apart, they are an oracle: `no_link` says a Google subject has no account here, which means
 * the absence of that answer says one does.
 *
 * The single exception is the lockout, which is already public on the password path — somebody
 * who has triggered it is told so there — and which a client must distinguish to show a wait
 * rather than a retry.
 *
 * ## The second factor is not skipped
 *
 * When the resolved account holds one, this returns the same challenge envelope
 * `LoginController` returns, and the client exchanges it at the same endpoint. Not a parallel
 * flow: the same one. A second path to the same challenge is a second path to get it wrong.
 */
class FederatedSignInController extends Controller
{
    public function __construct(
        private readonly FederatedSignIn $federated,
        private readonly LoginChallenge $challenge,
        private readonly LoginController $login,
    ) {}

    /**
     * Sign in with a provider ID token.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'string', Rule::in(IntegrationProvider::SIGN_IN_PROVIDERS)],

            // No max length. An ID token is a JWT whose size depends on the provider's claims,
            // and refusing a long one would be refusing a valid sign-in for a user who belongs
            // to many Google groups.
            'id_token' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:120'],
        ]);

        $outcome = $this->federated->resolve($data['provider'], $data['id_token']);

        if (isset($outcome['refused'])) {
            if ($outcome['refused'] === FederatedSignIn::LOCKED) {
                return response()->json([
                    'message' => __('auth.throttle_generic'),
                    'error' => 'account_locked',
                ], 423);
            }

            return response()->json([
                'message' => __('auth.federated_failed'),
                'error' => 'federated_sign_in_failed',
            ], 422);
        }

        $user = $outcome['user'];

        if ($user->hasTwoFactorEnabled()) {
            $issued = $this->challenge->issue($user, $data['device_name'], $request->ip());

            return response()->json([
                'two_factor_required' => true,
                'challenge_token' => $issued['token'],
                'expires_in' => $issued['expires_in'],
                'recovery_available' => true,
            ]);
        }

        // The same minting path as the password sign-in, so abilities, device naming and the
        // audit entry cannot drift between the two ways of arriving here.
        return $this->login->issueToken($user, $data['device_name'], $request);
    }

    /**
     * The links on the signed-in account.
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->federated->forUser($request->user()),
        ]);
    }

    /**
     * Link a provider account to the signed-in account. Behind `reauth` on the route.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'string', Rule::in(IntegrationProvider::SIGN_IN_PROVIDERS)],
            'id_token' => ['required', 'string'],
        ]);

        $user = $request->user();

        $outcome = $this->federated->link($user, $data['provider'], $data['id_token'], $user);

        if (isset($outcome['problem'])) {
            // Named here, unlike a sign-in refusal, and safely: the caller has already proved
            // they hold this account and typed its password again, so "that provider account is
            // linked elsewhere" tells them nothing they could not learn by trying to sign in.
            return response()->json([
                'message' => __('auth.federated_link_failed'),
                'problem' => $outcome['problem'],
            ], 422);
        }

        return response()->json(['data' => $outcome['identity']->present()], 201);
    }

    /**
     * Remove a link from the signed-in account.
     */
    public function destroy(Request $request, string $provider): JsonResponse
    {
        if (! in_array($provider, IntegrationProvider::SIGN_IN_PROVIDERS, true)) {
            abort(404);
        }

        $user = $request->user();

        if (! $this->federated->unlink($user, $provider, $user)) {
            return response()->json([
                'message' => __('auth.federated_link_missing'),
                'problem' => 'no_such_link',
            ], 404);
        }

        return response()->json(['data' => ['provider' => $provider, 'linked' => false]]);
    }
}
