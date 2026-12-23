<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Nobody signs in with this name or this address.
 *
 * An account that was switched off keeps its own, so that it can come back with it, and the table holds
 * everybody to that. Whoever types one of those is told so, because what they can do then is another
 * thing: bring that account back.
 */
final readonly class SignInNameIsFree implements ValidationRule
{
    /** @param  User|null  $besides  whoever is being changed, whose own it may be */
    public function __construct(private ?User $besides = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $holder = self::holderOf($attribute, $value, $this->besides);

        if ($holder !== null) {
            $fail($holder->trashed() ? 'company_authority.people.switched_off_account_has_it' : 'validation.unique')->translate();
        }
    }

    /** Whose name or address it is, an account that was switched off included. */
    public static function holderOf(string $attribute, string $value, ?User $besides = null): ?User
    {
        return User::withTrashed()
            ->where($attribute, mb_strtolower(trim($value)))
            ->whereKeyNot($besides?->getKey() ?? 0)
            ->first();
    }
}
