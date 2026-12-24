<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Legal\Books\ChecksOfOwnBooks;
use App\Domain\Legal\Closing\LedgerReview;
use App\Domain\Legal\Derived\EntriesRead;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\Tax\TaxReconciliation;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Domain\Reporting\Statements\RecordedTax;
use App\Domain\Reporting\Statements\Statement;
use App\Domain\Reporting\Statements\TaxWorkingPaper;
use App\Models\ClosingPeriod;
use App\Models\LegalEntity;

/**
 * What a close reads where the books are a company's own and not on Odoo: its entries instead of a
 * ledger, in the shapes a close already has.
 *
 * What an entry has no place for, a tax, a journal, a bank line, is not left out: it stands where it
 * always does with the reason it is missing, and a person records what they checked by hand.
 */
final class OwnBooksClose
{
    public function __construct(
        private readonly ChecksOfOwnBooks $checks,
        private readonly OwnStatements $statements,
    ) {}

    /** @return array<string, mixed> see {@see LedgerReview::for()} */
    public function review(ClosingPeriod $period): array
    {
        [$entity, $from, $to] = self::of($period);
        $report = $this->checks->over($entity, $from, $to);
        $gaps = self::gaps($report['read']);

        return [
            'clean' => $report['clean'] && $gaps === [],
            'checks_run' => $report['checks_run'],
            'findings' => array_map(BooksLedgerReview::finding(...), $report['findings']),
            'not_checked' => array_map(BooksLedgerReview::unchecked(...), $report['not_checked']),
            'withheld' => [],
            'gaps' => $gaps,
            'figures' => $this->figures($period),
            // They are kept here and read as they stand. Nothing is fetched, so there is no day it was.
            'read_at' => null,
            'reason' => null,
            'reason_ar' => null,
        ];
    }

    /** @return array<string, mixed> what a later entry is noticed by */
    public function figures(ClosingPeriod $period): array
    {
        [$entity, $from, $to] = self::of($period);
        [, $without, $quiet] = OwnBooks::monthsOf($entity, $from, $to);

        return [
            'legal_entity_id' => (int) $entity->id, 'from' => $from, 'to' => $to,
            'entries' => OwnBooks::totals($entity, $from, $to), 'months_without' => $without, 'months_quiet' => $quiet,
        ];
    }

    /** @return array<string, array<string, mixed>> the four statements, as they are kept with a signature */
    public function statements(ClosingPeriod $period): array
    {
        [$entity, $from, $to] = self::of($period);
        $drawn = [];

        foreach (FinancialStatements::ALL as $kind) {
            $drawn[$kind] = BooksSnapshot::statement($this->statements->of($kind, $entity, $from, $to));
        }

        return $drawn;
    }

    public function statement(string $kind, LegalEntity $entity, string $from, string $to): Statement
    {
        return $this->statements->of($kind, $entity, $from, $to);
    }

    /** @return array<string, mixed> */
    public static function bankAndCash(): array
    {
        $why = OwnBooks::doNotSay(OwnBooks::JOURNALS);

        return [
            'state' => 'unavailable', 'reason_code' => $why->reason, 'reason' => $why->detail, 'reason_ar' => $why->detailAr,
            'currency' => null, 'journals' => [], 'statements' => null, 'what_this_is' => null,
        ];
    }

    /** @return array<string, mixed> the tax recorded beside the tax worked out, each missing with its reason */
    public static function tax(LegalEntity $entity, string $from, string $to): array
    {
        $why = OwnBooks::doNotSay(OwnBooks::TAXES);

        return [
            'company' => null,
            'legal_entity' => ['id' => (int) $entity->id, 'name' => (string) $entity->name, 'name_ar' => $entity->name_ar],
            'period' => ['from' => $from, 'to' => $to],
            'currency' => OwnBooks::currencyOf($entity),
            'recorded' => array_fill_keys(RecordedTax::FIGURES, $why),
            'recorded_accounts' => [],
            'modelled' => [TaxReconciliation::OUTPUT_TAX => $why],
            'difference' => [TaxReconciliation::OUTPUT_TAX => $why],
            'basis' => [
                'rates_in_force' => [], 'rate_changed_on' => [], 'rules_ambiguous' => [],
                'sale_shapes' => null, 'sale_shapes_undecided' => null, 'sale_shapes_decided_without_a_value' => null, 'shapes' => [],
            ],
            'what_this_is' => ['en' => (string) $why->detail, 'ar' => (string) $why->detailAr],
        ];
    }

    /** @return array<string, mixed> */
    public static function workingPaper(LegalEntity $entity): array
    {
        $why = OwnBooks::doNotSay(OwnBooks::TAXES);

        return [
            'currency' => OwnBooks::currencyOf($entity),
            'declared' => [],
            'lines' => [],
            'totals' => array_fill_keys(TaxWorkingPaper::METRICS, $why),
            'lines_agree_with_totals' => null,
            'unavailable' => $why,
        ];
    }

    /**
     * Where these books fall short of the period, whatever the checks made of them.
     *
     * @return list<array{key: string, reason: string, reason_ar: string}>
     */
    private static function gaps(?EntriesRead $read): array
    {
        return match (true) {
            $read === null => [self::gap(LedgerReview::NEVER_READ, (string) __('legal_books.closing.never', [], 'en'), (string) __('legal_books.closing.never', [], 'ar'))],
            ! $read->hasSomethingInEveryMonth() => [self::gap('books_months_without_entries', $read->saidOfTheRest('en'), $read->saidOfTheRest('ar'))],
            // Signing the period says that its months are complete, so what is still open of that is named here.
            ! $read->isVerified() => [self::gap('books_not_known_to_be_complete', $read->saidOfTheState('en'), $read->saidOfTheState('ar'))],
            default => [],
        };
    }

    /** @return array{key: string, reason: string, reason_ar: string} */
    private static function gap(string $key, string $en, string $ar): array
    {
        return ['key' => $key, 'reason' => $en, 'reason_ar' => $ar];
    }

    /** @return array{0: LegalEntity, 1: string, 2: string} */
    private static function of(ClosingPeriod $period): array
    {
        return [
            $period->legalEntity ?? LegalEntity::query()->findOrFail($period->legal_entity_id),
            (string) $period->period_start?->toDateString(),
            (string) $period->period_end?->toDateString(),
        ];
    }
}
