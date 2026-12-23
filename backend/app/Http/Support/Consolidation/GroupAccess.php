<?php

declare(strict_types=1);

namespace App\Http\Support\Consolidation;

use App\Domain\Access\Permissions;
use App\Domain\Business\LedgerDisclosure;
use App\Domain\Consolidation\Holding;
use App\Models\ConsolidationGroup;
use App\Models\User;

/**
 * What one reader may do with a group, so that a page offers it and nothing else.
 *
 * A report states whole balance sheets, so its figures cost every permission a balance sheet costs.
 * The routes ask for the same ones. This says which are missing before somebody meets them.
 */
final readonly class GroupAccess
{
    public function __construct(private Holding $holding) {}

    /** @return list<string> what the figures of a report cost beside the key to the reports themselves */
    public static function figures(): array
    {
        return [Permissions::FINANCE_VIEW, ...array_values(array_unique(array_column(LedgerDisclosure::segments(), 'permission')))];
    }

    /** @return list<string> what the posted entries behind a figure cost beside the figure */
    public static function entries(): array
    {
        return [Permissions::FINANCE_VIEW_JOURNAL_DETAILS];
    }

    /** @return list<string> what a report costs in a file beside its figures */
    public static function files(): array
    {
        return [Permissions::REPORTS_EXPORT, Permissions::FINANCE_EXPORT_SENSITIVE_JOURNALS];
    }

    /** @return array{prepare: bool, approve: bool, see_figures: bool, see_entries: bool, export: bool, lacks: list<array{key: string, name: string, name_ar: string}>} */
    public function of(ConsolidationGroup $group, User $reader): array
    {
        // One that was put away is there to be read.
        $isKept = $this->holding->whole($group) && $group->archived_at === null;
        $lacks = Permissions::namesOf(array_filter(self::figures(), static fn (string $key): bool => ! $reader->hasPermission($key)));

        return [
            'prepare' => $isKept && $reader->hasPermission(Permissions::FINANCE_PREPARE_CONSOLIDATION),
            'approve' => $isKept && $reader->hasPermission(Permissions::FINANCE_APPROVE_CONSOLIDATION),
            'see_figures' => $lacks === [],
            'see_entries' => $lacks === [] && $reader->firstMissing(self::entries()) === null,
            'export' => $lacks === [] && $reader->firstMissing(self::files()) === null,
            'lacks' => array_map(static fn (string $key, array $named): array => ['key' => $key] + $named, array_keys($lacks), $lacks),
        ];
    }
}
