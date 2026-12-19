<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\AppSetting;

/**
 * Whether anybody is *obliged* to hold a second factor.
 *
 * The capability has never been in question: {@see TwoFactor} enrols, the sign-in path issues
 * a challenge to any account that has one, and turning it off takes a code from the device it
 * is on. What this answers is narrower and is the thing the owner objected to — that
 * `EnsureTwoFactorConfirmed` refused the user, role and Odoo administration routes outright to
 * an account without a second factor.
 *
 * That refusal was a requirement wearing a middleware's clothes. Administering the dashboard
 * is what the owner does, so "you may not administer without a second factor" is "you must
 * enrol", and note ٤ of `docs/feature-requests/OWNER_NOTES.md` says plainly that two-factor is
 * not to be a condition on every user, the owner included.
 *
 * So the requirement became a stored setting, shipped off. The middleware stays on exactly the
 * routes it was on: nothing about which acts are sensitive has changed, and turning the
 * setting back on re-imposes the old behaviour without a deployment. What those routes still
 * cost, whatever this says, is `reauth` — the password, typed again, within the window — and
 * that was never two-factor's job.
 *
 * @see EnsureTwoFactorConfirmed
 */
final class TwoFactorPolicy
{
    public const KEY = 'security.two_factor_required_for_admin';

    /**
     * Must an account hold a confirmed second factor to reach the administrative routes?
     *
     * False as shipped, which is the owner's recorded decision. An installation that has never
     * saved the setting reads false, so no deployment step stands between a fresh install and
     * the behaviour he asked for.
     */
    public static function requiredForAdministration(): bool
    {
        $stored = AppSetting::get(self::KEY);

        // Only an explicit true turns it on. A row holding a string, a number or null is a row
        // somebody half-wrote, and reading "1" as "required" would lock the owner out of his
        // own administration screens on the strength of a typo.
        return $stored === true;
    }

    public static function setRequiredForAdministration(bool $required, ?int $userId = null): void
    {
        AppSetting::set(self::KEY, $required, group: 'security', userId: $userId);
    }
}
