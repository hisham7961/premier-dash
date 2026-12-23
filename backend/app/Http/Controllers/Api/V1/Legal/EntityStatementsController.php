<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Books\ChecksOfOwnBooks;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Closing\FiscalAnchor;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Domain\Reporting\Statements\ProfitAndLoss;
use App\Http\Support\OwnBooksDoor;
use App\Models\LegalEntity;
use App\Providers\Legal\BooksLedgerReview;
use App\Providers\Legal\OwnStatements;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the entries of a company that is not on Odoo come to: its statements, and what the checks of its
 * books find.
 *
 * Both are worked out when they are asked for, over days the reader names, and kept nowhere. A closing
 * is where they are kept, with whoever approved them. Where nobody said anything of a month, the answer
 * names it and draws nothing in its place. A statement asks for what the same one of a company on Odoo
 * asks for in the reports: it puts income beside expenses.
 */
final class EntityStatementsController extends EntityRecordController
{
    protected const CATALOGUE = 'legal_books';

    /** As far as one question about the books of a company on Odoo may go, too. */
    private const LONGEST_YEARS = 3;

    /** An entry does not say which account is a bank, so there is no statement of cash among them. */
    private const DRAWN = [FinancialStatements::PROFIT_AND_LOSS, FinancialStatements::BALANCE_SHEET, FinancialStatements::TRIAL_BALANCE];

    public function __construct(AuditLogger $audit, private readonly OwnStatements $statements, private readonly ChecksOfOwnBooks $checks)
    {
        parent::__construct($audit);
    }

    /** One statement over the days named, or over this financial year so far. */
    public function show(Request $request, int $entity, string $statement): JsonResponse
    {
        $owner = $this->reach($entity);

        if ($owner === null || ! in_array($statement, self::DRAWN, true)) {
            return $this->notFound();
        }

        [$from, $to, $problems] = self::days($request, $owner);

        if ($problems !== []) {
            return $this->refused($problems);
        }

        $lacks = ReportCatalogue::get($statement)->whatIsMissing($this->actor($request));
        $why = $lacks === null ? self::whyNotRead($owner) : TaxDisclosure::withheld($lacks, $this->actor($request));
        $made = $why === null ? $this->statements->of($statement, $owner, $from, $to) : null;
        $said = $made?->withheldBecause;

        if ($made !== null && $statement === FinancialStatements::PROFIT_AND_LOSS && ! $this->actor($request)->hasPermission(Permissions::FINANCE_VIEW_COST_OF_SALES)) {
            $made = ProfitAndLoss::withoutCostOfSalesInDetail($made, $this->actor($request));
        }

        return response()->json([
            'data' => [
                'statement' => $statement,
                'from' => $from, 'to' => $to,
                'currency' => $made?->currency,
                'columns' => ReportCatalogue::get($statement)->columns,
                'rows' => $made === null || $said !== null ? [] : $made->rows(),
                'why_not' => $why ?? ($said === null ? null : Metric::missing($said['reason'], $said['en'], $said['ar'])),
            ],
            'meta' => [
                'statements' => array_map(static fn (string $one): array => [
                    'key' => $one, 'en' => ReportCatalogue::get($one)->label, 'ar' => ReportCatalogue::get($one)->labelAr,
                ], self::DRAWN),
                'longest_years' => self::LONGEST_YEARS,
            ],
        ]);
    }

    /** The checks of its books over the days named, or over this financial year so far. */
    public function checks(Request $request, int $entity): JsonResponse
    {
        $owner = $this->reach($entity);

        if ($owner === null) {
            return $this->notFound();
        }

        [$from, $to, $problems] = self::days($request, $owner);

        if ($problems !== []) {
            return $this->refused($problems);
        }

        // A finding names single entries, so it opens where those do.
        $why = self::whyNotRead($owner) ?? OwnBooksDoor::whyNotTheEntries($this->actor($request));
        $made = $why === null ? $this->checks->over($owner, $from, $to) : null;
        $read = $made['read'] ?? null;

        return response()->json([
            'data' => [
                'from' => $from, 'to' => $to,
                // Only where every check was made of every month: a month nobody said anything of was not looked at.
                'clean' => $made !== null && $made['clean'] && $read?->isWhole() === true,
                'checks_run' => $made['checks_run'] ?? 0,
                'lines' => $read === null ? 0 : $read->lines,
                'findings' => array_map(
                    static fn (array $row): array => ClosingReadiness::toPrint(BooksLedgerReview::finding($row), null), $made['findings'] ?? [],
                ),
                'not_checked' => array_map(BooksLedgerReview::unchecked(...), $made['not_checked'] ?? []),
                'months_missing' => $read === null || $read->isWhole() ? null : [
                    'months' => $read->without, 'en' => $read->saidOfTheRest('en'), 'ar' => $read->saidOfTheRest('ar'),
                ],
                'why_not' => $why,
            ],
            'meta' => ['longest_years' => self::LONGEST_YEARS],
        ]);
    }

    /** Why nothing is made of its own entries: every figure comes from Odoo, or there are none. */
    private static function whyNotRead(LegalEntity $entity): ?Metric
    {
        return OwnBooks::areRead($entity) ? null : EntityBooks::whyNotOnOdoo($entity);
    }

    /** @return array{0: string, 1: string, 2: list<string>} the first and the last day, and what is wrong with them */
    private static function days(Request $request, LegalEntity $entity): array
    {
        $today = (new EntityClock)->date($entity);
        $said = [];

        foreach (['from', 'to'] as $end) {
            $day = $request->string($end)->trim()->value();

            if ($day !== '' && (preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $day, $part) !== 1 || ! checkdate((int) $part[2], (int) $part[3], (int) $part[1]))) {
                return ['', '', ['not_a_date:'.$end]];
            }

            $said[$end] = $day === '' ? null : CarbonImmutable::parse($day);
        }

        $to = $said['to'] ?? $today;
        // The calendar's year where nobody recorded when its own begins. The answer names the days either way.
        $from = $said['from']
            ?? ClosingScope::containing(ClosingScope::YEAR, $to, FiscalAnchor::ofEntity((int) $entity->id, $to))['start']
            ?? $to->startOfYear();

        return [$from->toDateString(), $to->toDateString(), match (true) {
            $from->greaterThan($to) => ['the_last_day_comes_first:to'],
            $from->lessThan($to->subYearsNoOverflow(self::LONGEST_YEARS)) => ['more_than_three_years:from'],
            default => [],
        }];
    }
}
