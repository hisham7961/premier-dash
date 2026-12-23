<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LoginChallenge;
use App\Domain\Access\Reauthentication;
use App\Domain\Access\Recovery\Recoveries;
use App\Domain\Access\TimingDigest;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Http\Support\RecoveryView;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Password sign-in.
 *
 * On success this returns either an API token or, when the account has two-factor
 * authentication confirmed, a short-lived challenge handle that must be exchanged for a
 * token by TwoFactorChallengeController.
 *
 * The failure response is identical for an unknown identifier and a wrong password, so the
 * endpoint cannot be used to enumerate which accounts exist here.
 *
 * ## The field is still called `email`, and now carries either
 *
 * An account need no longer have an e-mail address — the owner creates each one by hand and a
 * username is enough (note ٤ of `docs/feature-requests/OWNER_NOTES.md`). The request field was
 * deliberately NOT renamed, and the value is validated as a plain string rather than as an
 * address.
 *
 * Renaming it would have touched four things at once: both clients, the published
 * `docs/openapi.json` contract, and — least obviously and most importantly — the `login` rate
 * limiter, which buckets per account by reading `$request->input('email')`. A request arriving
 * under a new field name would have fallen into the shared empty-string bucket, so one person
 * signing in would have spent the limit for everybody and a caller could choose which bucket to
 * drain by choosing what to send. That is the exact defect the limiter's own comment records
 * having already been fixed once. One misleading field name is a smaller cost than reopening
 * it; the clients label the box for the person reading it.
 */
class LoginController extends Controller
{
    public function __construct(
        private readonly LoginChallenge $challenge,
        private readonly AuditLogger $audit,
        private readonly Recoveries $recoveries,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            // Not `email:rfc` any more. An account's sign-in identifier may be a username the
            // owner chose, and validating the field as an address would have refused one at the
            // form before the lookup ever ran — telling the colleague the owner just handed an
            // account to that their own name is not a valid e-mail address.
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
            'device_name' => ['required', 'string', 'max:120'],
        ]);

        /*
         * Lower-cased before the lookup, because that is how the account was stored:
         * `UserAdminController` writes `mb_strtolower($data['email'])` when it creates or renames
         * one. Compared as typed, the two halves of the round trip disagreed — an owner whose
         * keyboard capitalised the first letter of their own address was told their credentials
         * were wrong, and because the lookup missed, `registerFailedLogin()` below was never
         * reached either, so the attempt was not counted against the account it named.
         *
         * Normalising on the lookup and not in the validator is deliberate: what is stored is
         * the canonical form, so the canonical form is what the query asks for, and the
         * identifier the caller typed is left alone everywhere else. The failure response is
         * unchanged either way — see `LoginEmailNormalisationTest`, which holds the
         * unknown-address answer byte-identical to the wrong-password one so that this cannot
         * become a way of asking which accounts exist here (SEC-06).
         *
         * The lower-casing itself moved into `User::findBySignInIdentifier()` when a username
         * became a second way to sign in, so that the sign-in path and anything else resolving
         * a typed identifier cannot drift apart on case. That method searches both identifier
         * columns in one query, which is only safe because the two namespaces are disjoint by
         * construction — every address contains '@' and no username may — so it can never match
         * two different accounts and pick between them by insertion order.
         */
        /** @var User|null $user */
        $user = User::findBySignInIdentifier($data['email']);

        if ($user === null) {
            // Pay the same price for an address that does not exist.
            //
            // Bcrypt is deliberately slow and skipping it is deliberately fast: measured in
            // this codebase before this line existed, an unknown address answered in 3.3ms
            // and a known one with a wrong password in 256ms, a 79-fold difference. The
            // bodies were already identical — one request per address still told an attacker
            // which of them have accounts here (SEC-06). Now both paths run one hash.
            TimingDigest::burn($data['password'], 1);
        }

        if ($user === null || ! Hash::check($data['password'], $user->password)) {
            if ($user !== null) {
                $user->registerFailedLogin();
                $this->audit->log('auth.login_failed', $user, context: [
                    'reason' => 'bad_password',
                    'attempts' => $user->failed_login_count,
                ], actor: $user);
            } else {
                // Logged without the address, so the audit trail does not become a list of
                // guessed email addresses.
                $this->audit->log('auth.login_failed', context: ['reason' => 'unknown_account']);
            }

            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        // Checked after the password, not before: answering differently to a deactivated
        // account than to a wrong password would turn this endpoint into a way to ask which
        // addresses have accounts here. Someone who already knows the password learns only
        // what they are entitled to learn — that their access was withdrawn.
        if (! $user->is_active) {
            $this->audit->log('auth.login_refused', $user, actor: $user, context: [
                'reason' => 'account_disabled',
            ]);

            throw ValidationException::withMessages([
                'email' => [__('auth.disabled')],
            ]);
        }

        // After the password too, and for the same reason. It is also where the person learns of a
        // recovery they never asked for, and how to stop it.
        if ($this->recoveries->shutsOut($user)) {
            return $this->isBeingRecovered($user);
        }

        if ($user->isLocked()) {
            $this->audit->log('auth.locked_out', $user, actor: $user, context: [
                'locked_until' => $user->locked_until?->toIso8601String(),
            ]);

            return response()->json([
                'message' => __('auth.throttle', ['seconds' => (int) CarbonImmutable::now()->diffInSeconds($user->locked_until, true)]),
                'error' => 'account_locked',
                'locked_until' => $user->locked_until?->toIso8601String(),
            ], 423);
        }

        if ($user->hasTwoFactorEnabled()) {
            $issued = $this->challenge->issue($user, $data['device_name'], $request->ip());

            return response()->json([
                'two_factor_required' => true,
                'challenge_token' => $issued['token'],
                'expires_in' => $issued['expires_in'],
                'recovery_available' => true,
            ]);
        }

        return $this->issueToken($user, $data['device_name'], $request);
    }

    /**
     * Mint the API token and return the signed-in user.
     *
     * Abilities are the user's own permission keys, so a stolen token cannot be used for
     * anything its owner could not do, and a permission revoked on the role applies on the
     * next request — abilities are a ceiling, not the authority itself.
     */
    public function issueToken(User $user, string $deviceName, Request $request): JsonResponse
    {
        return DB::transaction(function () use ($user, $deviceName, $request): JsonResponse {
            // Asked again with the account held: a recovery opened while this request was on its way
            // ends every session there is, and one that began a moment later would outlive it.
            if (User::query()->whereKey($user->id)->lockForUpdate()->value('recovering_since') !== null) {
                return $this->isBeingRecovered($user);
            }

            $user->registerSuccessfulLogin($request->ip());

            $expiresAt = CarbonImmutable::now()->addMinutes((int) config('premier.token_ttl_minutes', 10080));

            $token = $user->createToken(
                mb_substr($deviceName, 0, 120),
                $user->grantedPermissionKeys() ?: ['*'],
                $expiresAt,
            );

            // Signing in is itself a confirmation, so the administrative window opens here rather
            // than making someone type the password twice in a row (SEC-03).
            Reauthentication::stamp($token->accessToken);

            $this->audit->log('auth.login', $user, actor: $user, context: [
                'device_name' => $deviceName,
                'token_id' => $token->accessToken->getKey(),
            ]);

            return response()->json([
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => $expiresAt->toIso8601String(),
                'user' => new UserResource($user->load(UserResource::relations())),
            ]);
        });
    }

    private function isBeingRecovered(User $user): JsonResponse
    {
        $this->audit->log('auth.login_refused', $user, actor: $user, context: [
            'reason' => 'account_recovery',
        ]);

        return RecoveryView::accountIsShut(403);
    }
}
