<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Validation\Rules\Password;
use JsonSerializable;

/**
 * What counts as an acceptable password here — in one place, for every flow that sets one.
 *
 * The rules used to be written out three times over, as `Password::min(14)->letters()
 * ->mixedCase()->numbers()->symbols()` in the change-password handler and in two console
 * commands, with a fourth copy installed as the framework default. Four copies of a policy is
 * four policies: tightening one tightened nothing, and the owner could not see what any of
 * them said without reading the source. Every one of those sites now asks this class.
 *
 * ## The shipped values are permissive, on purpose
 *
 * The owner's decision, recorded in `docs/feature-requests/OWNER_NOTES.md` note ٤: he creates
 * every account himself and hands it to the person, so a four-character password he can say
 * out loud is what he wants, and the composition requirements — a capital, a digit, a symbol —
 * are friction he is paying for nothing. There is no public sign-up form here to defend. So
 * the defaults below accept `1234`.
 *
 * That is a decision about WHO MAY HOLD a weak password. It is not a decision about the
 * defences around the sign-in itself, and none of those were touched for it: a wrong password
 * is still counted and still locks the account before any hash is compared
 * ({@see CredentialCheck}), the account still carries its own rate limiter, and turning the
 * second factor off still takes the second factor.
 *
 * ## Why it is a stored setting and not a constant
 *
 * The values live in `app_settings` under {@see self::KEY}, so tightening them later is a
 * value change rather than a deployment — the owner's own answer to "and if we take this
 * dashboard outside the office". The defaults are what ships, and an installation that has
 * never saved a policy reads exactly the defaults, so nothing is required of a fresh
 * deployment to get the behaviour the owner asked for.
 *
 * Reading a password policy is deliberately not a privileged act: the create-user screen and
 * the change-password screen both show the person what is being asked of them, and a minimum
 * length that is a surprise is a minimum length somebody meets by trial and error.
 */
final class PasswordPolicy implements JsonSerializable
{
    public const KEY = 'security.password_policy';

    /**
     * The shortest password anything here will ever accept.
     *
     * Not zero. An empty string is not a weak password, it is no password, and an account
     * whose password is the empty string authenticates anybody who leaves the field alone —
     * including the browser that submits the form on `Enter` before the person has typed. The
     * owner asked for `1234`; nothing in that asks for nothing at all.
     */
    public const FLOOR = 1;

    public const CEILING = 1024;

    /** The shortest password an account from outside the business may have. */
    public const LEAST_FROM_OUTSIDE = 12;

    private function __construct(
        public readonly int $minLength,
        public readonly bool $requireLetters,
        public readonly bool $requireMixedCase,
        public readonly bool $requireNumbers,
        public readonly bool $requireSymbols,
    ) {}

    /**
     * What ships: a length the owner named and not one composition rule.
     *
     * Four, because `١٢٣٤` is four characters and it is the example he gave.
     */
    public static function defaults(): self
    {
        return new self(
            minLength: 4,
            requireLetters: false,
            requireMixedCase: false,
            requireNumbers: false,
            requireSymbols: false,
        );
    }

    public static function current(): self
    {
        $stored = AppSetting::get(self::KEY);

        if (! is_array($stored)) {
            return self::defaults();
        }

        return self::fromArray($stored);
    }

    /**
     * What one person's password has to be.
     *
     * The four characters the owner chose are for people he hands an account to himself. An adviser
     * signs in from another office, over a page anybody can reach, so theirs is never shorter than
     * {@see self::LEAST_FROM_OUTSIDE}, whatever the policy here allows.
     */
    public static function for(?User $person): self
    {
        $policy = self::current();

        return $person?->isFromOutside() ? $policy->atLeast(self::LEAST_FROM_OUTSIDE) : $policy;
    }

    public function atLeast(int $length): self
    {
        return self::fromArray(['min_length' => max($length, $this->minLength)], $this);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function fromArray(array $input, ?self $fallback = null): self
    {
        $fallback ??= self::defaults();

        $min = isset($input['min_length']) ? (int) $input['min_length'] : $fallback->minLength;

        return new self(
            // Clamped rather than refused. A stored row that has drifted out of range — a hand
            // edit, a restored backup from a version with different bounds — must not lock
            // every password change out of the application, which is what throwing here would
            // do: `PasswordController` is one of the three endpoints an account with
            // `must_change_password` can still reach, so a policy that cannot be read is an
            // account that can never finish its first sign-in.
            minLength: max(self::FLOOR, min(self::CEILING, $min)),
            requireLetters: (bool) ($input['require_letters'] ?? $fallback->requireLetters),
            requireMixedCase: (bool) ($input['require_mixed_case'] ?? $fallback->requireMixedCase),
            requireNumbers: (bool) ($input['require_numbers'] ?? $fallback->requireNumbers),
            requireSymbols: (bool) ($input['require_symbols'] ?? $fallback->requireSymbols),
        );
    }

    public function save(?int $userId = null): void
    {
        AppSetting::set(self::KEY, $this->toArray(), group: 'security', userId: $userId);
    }

    /**
     * The validation rules, as every flow that sets a password must apply them.
     *
     * A `Password` rule object rather than a string, because `mixedCase()` and the rest have no
     * string spelling, and because one object means the create flow and the change flow cannot
     * drift apart by a character. `uncompromised()` is deliberately absent and always was: it
     * calls an external breach API this deployment cannot reach, and the rule passes silently
     * when the call fails, so it would read as a protection that is not there.
     *
     * @return list<Password|string>
     */
    public function rules(): array
    {
        // `max` is not part of the policy the owner sets: it exists so that a request body
        // cannot ask bcrypt to hash a megabyte, and that is a limit on this server rather than
        // a rule about passwords.
        return ['string', 'max:'.self::CEILING, $this->rule()];
    }

    /**
     * The policy as Laravel's own rule object, for the places that want it alone.
     *
     * `AppServiceProvider` hands this to `Password::defaults()`. Before it existed, that
     * registration carried a fifth hand-written copy of the old fourteen-character rule, which
     * nothing read — but the moment anybody wrote `Password::default()` they would have
     * silently got the rule the owner removed instead of the one he set.
     */
    public function rule(): Password
    {
        $rule = Password::min($this->minLength);

        if ($this->requireLetters) {
            $rule = $rule->letters();
        }

        if ($this->requireMixedCase) {
            $rule = $rule->mixedCase();
        }

        if ($this->requireNumbers) {
            $rule = $rule->numbers();
        }

        if ($this->requireSymbols) {
            $rule = $rule->symbols();
        }

        return $rule;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'min_length' => $this->minLength,
            'require_letters' => $this->requireLetters,
            'require_mixed_case' => $this->requireMixedCase,
            'require_numbers' => $this->requireNumbers,
            'require_symbols' => $this->requireSymbols,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
