<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Models\User;
use App\Models\UserCompanyPermission;

/**
 * One permission given to one person for one company, as every page that shows one writes it: whether
 * it counts today, who gave it and why, and how it ended.
 */
final class CompanyGrantView
{
    /** Where the words are for a grant that ended without anybody writing why. */
    private const WORDS = 'company_authority';

    /** @return array<string, mixed> */
    public static function of(UserCompanyPermission $grant, User $holder): array
    {
        $key = (string) $grant->permission?->key;
        $endedAt = $grant->revoked_at ?? ($grant->expires_at?->isPast() ? $grant->expires_at : null);
        $code = self::WORDS.'.reasons.'.$grant->revoked_reason;
        $known = $grant->revoked_reason === UserCompanyPermission::COMPANY_TAKEN_AWAY;

        return [
            'id' => (int) $grant->id,
            'permission' => self::permission($key),
            'company' => ['id' => (int) $grant->company_id, 'name' => $grant->company?->displayName()],
            'purpose' => $grant->purpose,
            'given_by' => $grant->grantedBy?->name,
            'given_at' => $grant->created_at?->toIso8601String(),
            'from' => $grant->starts_at->toIso8601String(),
            'until' => $grant->expires_at?->toIso8601String(),
            'state' => match (true) {
                $grant->revoked_at !== null => 'taken_back',
                ! $grant->isOpen() => 'ran_out',
                $grant->stands() => 'counts',
                default => 'begins_later',
            },
            // It stands and opens nothing: the permission it refines is not held for this company.
            'needs' => CompanyAuthority::isInert($holder, $grant) ? array_map(self::permission(...), Permissions::parentsOf($key)) : [],
            'ended' => $endedAt === null ? null : [
                'at' => $endedAt->toIso8601String(),
                'by' => $grant->revokedBy?->name,
                'reason' => $known ? __($code, locale: 'en') : $grant->revoked_reason,
                'reason_ar' => $known ? __($code, locale: 'ar') : $grant->revoked_reason,
            ],
            'replaces' => $grant->replaces_id === null ? null : (int) $grant->replaces_id,
        ];
    }

    /** @return array{key: string, label: string, label_ar: string, description: string, description_ar: string} */
    public static function permission(string $key): array
    {
        [, $label, $labelAr, , $description, $descriptionAr] = Permissions::catalogue()[$key];

        return ['key' => $key, 'label' => $label, 'label_ar' => $labelAr, 'description' => $description, 'description_ar' => $descriptionAr];
    }
}
