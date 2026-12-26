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
                ->items('fields_asked', self::said('fields', $asked['fields'] ?? []))
                ->typed('purpose', $asked['purpose'] ?? null)->typed('why', $asked['because'] ?? null)
                ->day('until', $asked['ends_at'] ?? null),
            ApprovalOperation::WORKFORCE_WORK_APPROVE => $said->typed('purpose', WhatIsAsked::purpose($request))
                ->items('it_asks', self::questions(WhatIsAsked::questions($request)))
                ->items('acts_asked', self::acts($asked['acts'] ?? [])),
            ApprovalOperation::WORKFORCE_PLAN_START => $said->typed('purpose', $asked['purpose'] ?? null)->count('steps', $asked['steps'] ?? null)
                ->money('budget', $asked['cost']['amount'] ?? null, $asked['cost']['currency'] ?? null),
            ApprovalOperation::WORKFORCE_LESSON_ADOPT => $said->typed('purpose', WhatIsAsked::better($request)),
            default => $said->typed('purpose', $asked['purpose'] ?? null),
        };

        // What was read is known by its number, or by the print of its words, and a print is nothing to read.
        $said->typed('version', ctype_digit((string) $request->subject_version) ? $request->subject_version : null);
    }

    /**
     * @param  array<array-key, mixed>  $keys
     * @return list<array{en: string, ar: string}>
     */
    private static function permissions(array $keys): array
    {
        return array_values(array_map(static function (mixed $key): array {
            [, $name, $nameAr] = Permissions::catalogue()[$key] ?? [null, (string) $key, (string) $key];

            return ['en' => $name, 'ar' => $nameAr];
        }, $keys));
    }

    /**
     * @param  array<array-key, array{what: string, why: string}>  $questions  as the employee wrote them
     * @return list<array{en: string, ar: string}>
     */
    private static function questions(array $questions): array
    {
        return array_values(array_map(static function (array $one): array {
            $said = $one['what'].($one['why'] === '' ? '' : ' ('.$one['why'].')');

            return ['en' => $said, 'ar' => $said];
        }, $questions));
    }

    /**
     * @param  array<array-key, mixed>  $keys
     * @return list<array{en: string, ar: string}>
     */
    private static function acts(array $keys): array
    {
        return self::said('acts', $keys);
    }

    /**
     * @param  array<array-key, mixed>  $keys
     * @return list<array{en: string, ar: string}>
     */
    private static function said(string $group, array $keys): array
    {
        return array_values(array_map(static fn (mixed $key): array => ['en' => (string) __('workforce_gov.'.$group.'.'.$key, [], 'en'), 'ar' => (string) __('workforce_gov.'.$group.'.'.$key, [], 'ar')], $keys));
    }
}
