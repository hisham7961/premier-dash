<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\Role;
use App\Models\User;

/**
 * What the page where accounts are kept may not do to an account from outside the business.
 *
 * What an adviser reaches is written in their engagement and nowhere else. A company ticked on the
 * account, or a permission added to it, would go on standing after the engagement had ended, so
 * neither can be put there. An account does not cross between inside and outside either: whoever
 * joins the business is given one of their own, and their old one keeps what they did as an adviser.
 */
final class OutsideAccounts
{
    /**
     * @param  array<string, mixed>  $asked  what the request would write
     * @param  array<string, bool>  $overrides  permission => whether it is granted
     */
    public static function problemWith(?User $account, array $asked, array $overrides): ?string
    {
        $role = isset($asked['role_id']) ? Role::query()->find($asked['role_id']) : null;
        $becomesOutside = Roles::isOutside($role?->key);

        if ($account === null || ! $account->isFromOutside()) {
            return match (true) {
                ! $becomesOutside => null,
                $account === null => 'invited_and_not_created',
                default => 'stays_inside',
            };
        }

        return match (true) {
            $role !== null && ! $becomesOutside => 'stays_outside',
            ($asked['company_ids'] ?? []) !== [] => 'holds_no_company',
            in_array(true, $overrides, true) => 'opened_by_engagement',
            default => null,
        };
    }
}
