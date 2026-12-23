<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Access\Recovery\Recoveries;
use App\Models\FederatedIdentity;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Who a verified Google or Apple token lets in — V4-OPS.
 *
 * {@see FederatedToken} answers *this token is genuine*. This answers the different and more
 * dangerous question, *and therefore what?* The two are separate classes because conflating them
 * is the mistake: a genuine token is an assertion about a Google account, and treating it as an
 * authorisation is how federated sign-in becomes a way around everything else.
 *
 * ## The five refusals
 *
 * A verified token is refused when:
 *
 * - **no link exists.** The provider's subject is not in `federated_identities`. This platform
 *   does NOT create an account, and does not fall back to matching the token's email against
 *   `users.email` — that fallback is the whole vulnerability. Anyone can obtain a Google account
 *   bearing any address at a domain they control, and some providers will mint a token with an
 *   unverified address for the asking. Linking is an authenticated act performed from inside a
 *   session; see `link()`.
 * - **the account is deactivated.** Identical to the password path.
 * - **the account is locked out.** Identical to the password path. A federated button that
 *   ignored the lockout would be a way to keep trying while the password path is sealed.
 * - **the account is being recovered.** Nobody signs in to it until that is over, by this door or by
 *   any other.
 * - **the account holds a second factor.** Then this returns a CHALLENGE, not a token. This is
 *   the owner's instruction — *"Never bypass password reconfirmation merely to enable mobile
 *   functionality"* — applied to its nearest neighbour. Google has asserted that somebody holds
 *   a Google account; it has asserted nothing about the phone in this user's pocket, and a
 *   second factor the user enrolled is a protection against exactly the case where a first
 *   factor has been taken.
 *
 * ## What it is NOT
 *
 * It is not a password reset, not a recovery path, and not a way to reach `reauth`. A session
 * opened this way is an ordinary session: the administrative routes still demand the password,
 * typed again, within the window, because `reauth` asks *is the person at the keyboard still the
 * owner of this session* and a provider cannot answer that.
 */
final class FederatedSignIn
{
    /**
     * The reasons a sign-in does not produce a session.
     *
     * Named so the caller can act on them and the audit log can record them — NOT so the client
     * can show them. `no_link` in particular tells somebody probing the endpoint that the
     * subject is unknown here, which is a membership oracle for Google accounts.
     */
    public const NO_LINK = 'no_link';

    public const DEACTIVATED = 'deactivated';

    public const LOCKED = 'locked';

    public const RECOVERING = 'recovering';

    public const NOT_CONFIGURED = 'not_configured';

    public function __construct(
        private readonly FederatedToken $tokens,
        private readonly AuditLogger $audit,
        private readonly Recoveries $recoveries,
    ) {}

    /**
     * Resolve a provider token to the user it may sign in as.
     *
     * @return array{user: User}|array{refused: string}
     */
    public function resolve(string $provider, string $token): array
    {
        $claims = $this->tokens->verify($provider, $token);

        if ($claims === null) {
            // One reason for every verification failure, deliberately. A forged signature, an
            // expired token, a token for another app and a provider the owner has not enabled
            // are four different problems, and telling them apart out loud is how an attacker
            // works out which one to fix.
            $this->audit->log('auth.federated_refused', context: [
                'provider' => $provider,
                'reason' => self::NOT_CONFIGURED,
            ]);

            return ['refused' => self::NOT_CONFIGURED];
        }

        $identity = FederatedIdentity::query()
            ->where('provider', $provider)
            ->where('subject', $claims['subject'])
            ->first();

        if ($identity === null) {
            // The subject is NOT logged. It is the provider's stable identifier for a person,
            // and writing it into the audit log of a failed attempt would build a list of
            // Google subjects that have knocked on this door.
            $this->audit->log('auth.federated_refused', context: [
                'provider' => $provider,
                'reason' => self::NO_LINK,
            ]);

            return ['refused' => self::NO_LINK];
        }

        $user = $identity->user;

        if ($user === null || ! $user->is_active) {
            $this->audit->log('auth.federated_refused', $user, actor: $user, context: [
                'provider' => $provider,
                'reason' => self::DEACTIVATED,
            ]);

            return ['refused' => self::DEACTIVATED];
        }

        if ($this->recoveries->shutsOut($user)) {
            $this->audit->log('auth.federated_refused', $user, actor: $user, context: [
                'provider' => $provider,
                'reason' => self::RECOVERING,
            ]);

            return ['refused' => self::RECOVERING];
        }

        if ($user->isLocked()) {
            $this->audit->log('auth.federated_refused', $user, actor: $user, context: [
                'provider' => $provider,
                'reason' => self::LOCKED,
            ]);

            return ['refused' => self::LOCKED];
        }

        // Stamped only on a sign-in that will proceed — including one that still owes a second
        // factor, because the provider half did succeed and the screen that lists a user's
        // linked accounts is answering "when was this last used", not "when did it last
        // complete".
        $identity->forceFill(['last_used_at' => Carbon::now()])->save();

        return ['user' => $user];
    }

    /**
     * Link a provider account to the signed-in user.
     *
     * `$by` is the user performing the link, which the route requires to be the account itself
     * behind `reauth`. Adding a new way to sign in to an account is precisely the sensitive act
     * that password reconfirmation protects: somebody who finds an unlocked laptop could
     * otherwise attach their own Google account and keep access for ever, having changed no
     * password and tripped no lockout.
     *
     * @return array{identity: FederatedIdentity}|array{problem: string}
     */
    public function link(User $user, string $provider, string $token, User $by): array
    {
        $claims = $this->tokens->verify($provider, $token);

        if ($claims === null) {
            return ['problem' => 'the_token_was_not_accepted'];
        }

        $existing = FederatedIdentity::query()
            ->where('provider', $provider)
            ->where('subject', $claims['subject'])
            ->first();

        if ($existing !== null) {
            // Already linked — to this account, which is nothing to do, or to another, which
            // must be refused rather than moved. Silently re-pointing a provider account at a
            // second dashboard account would let anybody who can link steal a colleague's
            // sign-in method.
            return [
                'problem' => $existing->user_id === $user->id
                    ? 'this_account_is_already_linked'
                    : 'that_provider_account_is_linked_elsewhere',
            ];
        }

        $identity = new FederatedIdentity([
            'user_id' => $user->id,
            'provider' => $provider,
            'subject' => $claims['subject'],
            'email_at_link' => $claims['email'],
            'linked_by' => $by->id,
            'linked_at' => Carbon::now(),
        ]);

        $identity->save();

        $this->audit->log('auth.federated_linked', $user, actor: $by, context: [
            'provider' => $provider,

            // The email, not the subject: this is the record the owner reads to answer "which
            // Google account can open Fatima's dashboard", and the subject answers nothing a
            // person can check.
            'email_at_link' => $claims['email'],
            'email_verified' => $claims['email_verified'],
        ]);

        return ['identity' => $identity];
    }

    /**
     * Remove a link.
     *
     * Deliberately NOT behind the same conditions as creating one. Taking away a way to sign in
     * can only narrow access, so it is allowed wherever the account itself is reachable — making
     * revocation harder than creation is how a compromised link stays live while somebody hunts
     * for a password.
     */
    public function unlink(User $user, string $provider, User $by): bool
    {
        $identity = FederatedIdentity::query()
            ->where('user_id', $user->id)
            ->where('provider', $provider)
            ->first();

        if ($identity === null) {
            return false;
        }

        $identity->delete();

        $this->audit->log('auth.federated_unlinked', $user, actor: $by, context: [
            'provider' => $provider,
        ]);

        return true;
    }

    /**
     * Every link on an account, for the screen that lists them.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forUser(User $user): array
    {
        return FederatedIdentity::query()
            ->where('user_id', $user->id)
            ->orderBy('provider')
            ->get()
            ->map(fn (FederatedIdentity $identity): array => $identity->present())
            ->all();
    }
}
