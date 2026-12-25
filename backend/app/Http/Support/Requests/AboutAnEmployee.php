<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Workforce\Governance\WhatIsAsked;
use App\Models\Approval;

/** What an office of the workforce asks a yes for: a version of an employee, permissions for a time, a piece of work. */
final class AboutAnEmployee implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        $said->words('about', WhatIsAsked::title($request));

        match ($request->operation) {
            ApprovalOperation::WORKFORCE_VERSION_APPROVE => $said->count('autonomy', $asked['level'] ?? null)
                ->items('permissions_asked', self::permissions($asked['permissions'] ?? []))
                ->items('begins_itself', self::acts($asked['may_begin'] ?? []))
                ->money('budget', $asked['budget']['month'] ?? null, $asked['budget']['currency'] ?? null),
            ApprovalOperation::WORKFORCE_GRANT_GIVE => $said->items('permissions_asked', self::permissions($asked['permissions'] ?? []))
                ->items('acts_asked', self::acts($asked['acts'] ?? []))
                ->typed('purpose', $asked['purpose'] ?? null)->typed('why', $asked['because'] ?? null)
                ->day('until', $asked['ends_at'] ?? null),
            ApprovalOperation::WORKFORCE_WORK_APPROVE => $said->typed('purpose', $asked['purpose'] ?? null)
                ->items('acts_asked', self::acts($asked['acts'] ?? [])),
            default => $said->typed('purpose', $asked['purpose'] ?? null),
        };

        $said->typed('version', $request->subject_version);
    }

    /**
     * @param  array<array-key, mixed>  $keys
     * @return list<array{title: string, title_ar: string, href: null}>
     */
    private static function permissions(array $keys): array
    {
        return array_values(array_map(static function (mixed $key): array {
            [, $name, $nameAr] = Permissions::catalogue()[$key] ?? [null, (string) $key, (string) $key];

            return ['title' => $name, 'title_ar' => $nameAr, 'href' => null];
        }, $keys));
    }

    /**
     * @param  array<array-key, mixed>  $keys
     * @return list<array{title: string, title_ar: string, href: null}>
     */
    private static function acts(array $keys): array
    {
        return array_values(array_map(static fn (mixed $key): array => ['title' => (string) __('workforce_gov.acts.'.$key, [], 'en'), 'title_ar' => (string) __('workforce_gov.acts.'.$key, [], 'ar'), 'href' => null], $keys));
    }
}
