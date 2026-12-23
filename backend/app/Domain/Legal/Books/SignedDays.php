<?php

declare(strict_types=1);

namespace App\Domain\Legal\Books;

use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Models\ClosingPeriod;
use App\Models\LegalAccountingImport;
use Illuminate\Database\Eloquent\Builder;

/**
 * The days of a company's own books that somebody has signed as closed.
 *
 * These books are kept here, so what was signed is held where they are written: nothing is booked in
 * such days, taken out of them or said of them until the period has been opened again.
 */
final class SignedDays
{
    /** Whether any day between two lies in a signed period of these books. */
    public static function between(int $entityId, ?string $from, ?string $to): bool
    {
        return $from !== null && $to !== null && self::signed($entityId)
            ->whereDate('period_start', '<=', $to)->whereDate('period_end', '>=', $from)->exists();
    }

    /** Whether anything a file brings lies in one. The file may cover days it says nothing of. */
    public static function hold(LegalAccountingImport $import): bool
    {
        return $import->kind === LegalAccountingImport::NOTHING_BOOKED
            ? self::between((int) $import->legal_entity_id, $import->covers_from?->toDateString(), $import->covers_to?->toDateString())
            : self::signed((int) $import->legal_entity_id)->whereExists(static fn ($lines) => $lines
                ->from('legal_accounting_entries')
                ->where('legal_accounting_entries.legal_entity_id', $import->legal_entity_id)
                ->where('legal_accounting_entries.legal_accounting_import_id', $import->id)
                ->whereColumn('legal_accounting_entries.entry_date', '>=', 'legal_closing_periods.period_start')
                ->whereColumn('legal_accounting_entries.entry_date', '<=', 'legal_closing_periods.period_end'))->exists();
    }

    /** @return Builder<ClosingPeriod> */
    private static function signed(int $entityId): Builder
    {
        return ClosingPeriod::query()->whereNull('company_id')->where('legal_entity_id', $entityId)->where('status', ClosingLifecycle::APPROVED);
    }
}
