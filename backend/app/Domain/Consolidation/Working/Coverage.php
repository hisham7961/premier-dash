<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Consolidation\Reason;
use App\Domain\Reporting\Statements\LedgerCoverage;
use App\Domain\Reporting\Statements\StatementBooks;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationAdjustmentLine;
use App\Models\ConsolidationMember;

/**
 * How complete a report is, one company at a time: whether its books could be read and when they were,
 * which of its accounts stand nowhere, which rates are missing, and which dealings with the rest of
 * the group are still in the figures.
 *
 * A reason makes the report incomplete. A note is something to know about a report that is complete.
 */
final class Coverage
{
    /** @return array{0: list<array{code: string, with: array<string, scalar|null>}>, 1: array<string, mixed>} the reasons, and when the books were read */
    public static function books(StatementBooks $books, LedgerCoverage $read, string $to): array
    {
        $company = (int) $books->company->id;
        $problem = match ($books->problem['reason'] ?? null) {
            null => null,
            Unavailable::NEVER_SYNCED => Reason::of('books_never_read', ['company' => $company]),
            Unavailable::BEFORE_COVERAGE => Reason::of('books_begin_late', ['company' => $company, 'on' => $read->heldFrom?->toDateString()]),
            default => Reason::of('books_in_several_currencies', ['company' => $company]),
        };
        $since = $problem === null ? $read->readSince($to) : true;

        return [array_values(array_filter([
            $problem,
            $since === false ? Reason::of('books_read_before_the_end', ['company' => $company, 'read_on' => $read->lastReadAt?->toDateString()]) : null,
            $since === null ? Reason::of('nobody_knows_when_read', ['company' => $company]) : null,
        ])), ['read_at' => $read->lastReadAt?->toIso8601String(), 'held_from' => $read->heldFrom?->toDateString()]];
    }

    /**
     * What the figures of one company lack.
     *
     * @param  array{verified: int, waiting: int, changed: int, left_in: int}  $dealings
     * @return list<array{code: string, with: array<string, scalar|null>}>
     */
    public static function figures(Worked $worked, array $dealings): array
    {
        $company = $worked->taken->company;
        $count = static fn (string $code, int $count): ?array => $count === 0 ? null : Reason::of($code, ['company' => $company, 'count' => $count]);
        $missing = [];

        foreach ($worked->parts as [, $part]) {
            $missing = Reason::together($missing, array_values(array_filter($part->missing, static fn (array $one): bool => $one['code'] === 'rate_missing')));
        }

        return [
            ...array_values(array_filter([
                $worked->accounts['by'] === 'accounts' ? $count('accounts_not_placed', count($worked->accounts['not_placed'])) : null,
                $count('accounts_without_a_type', count($worked->accounts['without_a_type'])),
                $count('dealings_changed', $dealings['changed']),
                $count('dealings_left_in', $dealings['left_in']),
            ])),
            ...$missing,
        ];
    }

    /**
     * What the group paid for a company has to be taken out against that company's net worth, and nobody
     * can work that out from the books. So either an approved entry does it, or somebody said there is
     * nothing to take out.
     *
     * @param  iterable<ConsolidationAdjustment>  $entries
     * @return list<array{code: string, with: array<string, scalar|null>}>
     */
    public static function investment(ConsolidationMember $member, iterable $entries): array
    {
        if ($member->control === ConsolidationMember::HEAD || $member->investment === ConsolidationMember::NOT_CARRIED) {
            return [];
        }

        $company = (int) $member->company_id;

        if ($member->investment === null) {
            return [Reason::of('investment_not_said', ['company' => $company])];
        }

        // One that was turned round again took nothing out in the end, and neither did what turned it.
        $turned = [];

        foreach ($entries as $entry) {
            if ($entry->reverses_id !== null) {
                array_push($turned, (int) $entry->id, (int) $entry->reverses_id);
            }
        }

        foreach ($entries as $entry) {
            if ($entry->kind === ConsolidationAdjustment::INVESTMENT && ! in_array((int) $entry->id, $turned, true)
                && $entry->lines->contains(static fn (ConsolidationAdjustmentLine $line): bool => (int) $line->company_id === $company)) {
                return [];
            }
        }

        return [Reason::of('investment_not_taken_out', ['company' => $company])];
    }
}
