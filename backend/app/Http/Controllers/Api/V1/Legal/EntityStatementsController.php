<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Books\AccountsClosed;
use App\Domain\Legal\Books\ChecksOfOwnBooks;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Closing\FiscalAnchor;
use App\Domain\Legal\Derived\EntriesRead;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Http\Guardrails\GuardedExport;
use App\Http\Support\OwnBooksDoor;
use App\Http\Support\OwnBooksFile;
use App\Http\Support\Words;
use App\Models\LegalEntity;
use App\Models\ReportExport;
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
 * names it and draws nothing in its place. Who may read them is said by {@see OwnBooksDoor}.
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

        OwnBooksDoor::demandAny($this->actor($request), $entity);
        [$from, $to, $problems] = self::days($request, $owner);

        if ($problems !== []) {
            return $this->refused($problems);
        }

        $why = OwnBooksDoor::whyNotTheStatement($statement, $this->actor($request), $owner) ?? self::whyNotRead($owner);
        $made = $why === null ? OwnBooksDoor::drawnFor($this->actor($request), $owner, $this->statements->of($statement, $owner, $from, $to)) : null;
        $said = $made?->withheldBecause;

        return response()->json([
            'data' => [
                'statement' => $statement,
                'from' => $from, 'to' => $to,
                'currency' => $made?->currency,
                'columns' => ReportCatalogue::get($statement)->columns,
                'rows' => $made === null || $said !== null ? [] : $made->rows(),
                // How far the books it is made of are known to be complete, so that nobody takes it for the last word.
                'completeness' => $why !== null || $said !== null ? null : self::standing(OwnBooks::over($owner, $from, $to)),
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

    /**
     * One statement as a file, with how far its books are known to be complete written on it.
     *
     * What its reader may not see on the page is not in the file, and a statement that is not drawn
     * there is not written either.
     */
    public function export(Request $request, int $entity, string $statement, ReportRunner $runner, OwnBooksFile $file): JsonResponse
    {
        $owner = $this->reach($entity);

        if ($owner === null || ! in_array($statement, self::DRAWN, true)) {
            return $this->notFound();
        }

        $reader = $this->actor($request);
        OwnBooksDoor::demand($reader, Permissions::BOOKS_EXPORT, $entity);
        $format = $request->string('format')->value();
        [$from, $to, $problems] = self::days($request, $owner);

        if (! in_array($format, ReportDefinition::TABLE_FORMATS, true)) {
            $problems[] = 'not_a_format:format';
        }

        if ($problems !== []) {
            return $this->refused($problems);
        }

        if ($format === 'pdf' && ReportWriter::browser() === null) {
            return response()->json([...MissingPdfBrowser::answer(), 'formats' => ['csv', 'xlsx']], 503);
        }

        $why = OwnBooksDoor::whyNotTheStatement($statement, $reader, $owner) ?? self::whyNotRead($owner);
        $made = $why === null ? OwnBooksDoor::drawnFor($reader, $owner, $this->statements->of($statement, $owner, $from, $to)) : null;

        if ($made === null || $made->withheldBecause !== null) {
            return $this->refused(['nothing_to_write:statement']);
        }

        $locale = app()->getLocale();
        $export = $runner->runView($reader, $format, [
            'view' => GuardedExport::OWN_BOOKS, 'statement' => $statement, 'legal_entity_id' => $entity, 'from' => $from, 'to' => $to,
            // Whoever fetches it later has to see as much as whoever had it written.
            'closed_accounts' => OwnBooksDoor::seesTheClosed($reader, $entity) && AccountsClosed::of($entity) !== [],
        ], [
            'locale' => $locale, 'period' => $from.' - '.$to, 'companies' => $owner->displayName($locale), 'generated' => CarbonImmutable::now(BusinessTime::zone())->format('Y-m-d H:i'),
        ], static fn (string $locale): array => $file->build($owner, $statement, $made, $from, $to, $locale));

        return response()->json(['data' => [
            'id' => (int) $export->id, 'format' => $export->format, 'status' => $export->status, 'row_count' => $export->row_count,
            'expires_at' => $export->expires_at?->toIso8601String(),
            'download_url' => $export->status === ReportExport::COMPLETED ? url('/api/v1/exports/download/'.$export->download_token) : null,
        ]], 201);
    }

    /** The checks of its books over the days named, or over this financial year so far. */
    public function checks(Request $request, int $entity): JsonResponse
    {
        $owner = $this->reach($entity);

        if ($owner === null) {
            return $this->notFound();
        }

        OwnBooksDoor::demandAny($this->actor($request), $entity);
        [$from, $to, $problems] = self::days($request, $owner);

        if ($problems !== []) {
            return $this->refused($problems);
        }

        // A finding names single entries, so it opens where those do.
        $why = OwnBooksDoor::whyNotTheEntries($this->actor($request), $owner)
            ?? OwnBooksDoor::whyNotTheClosed($this->actor($request), $owner, null, $to) ?? self::whyNotRead($owner);
        $made = $why === null ? $this->checks->over($owner, $from, $to) : null;
        $read = $made['read'] ?? null;

        return response()->json([
            'data' => [
                'from' => $from, 'to' => $to,
                // Only where every check was made of books that are known to be complete: what is not there was not looked at.
                'clean' => $made !== null && $made['clean'] && $read?->isVerified() === true,
                'completeness' => $read === null ? null : self::standing($read),
                'checks_run' => $made['checks_run'] ?? 0,
                'lines' => $read === null ? 0 : $read->lines,
                'findings' => array_map(
                    static fn (array $row): array => ClosingReadiness::toPrint(BooksLedgerReview::finding($row), null), $made['findings'] ?? [],
                ),
                'not_checked' => array_map(BooksLedgerReview::unchecked(...), $made['not_checked'] ?? []),
                'months_missing' => $read === null || $read->hasSomethingInEveryMonth() ? null : [
                    'months' => $read->without, 'en' => $read->saidOfTheRest('en'), 'ar' => $read->saidOfTheRest('ar'),
                ],
                'why_not' => $why,
            ],
            'meta' => ['longest_years' => self::LONGEST_YEARS],
        ]);
    }

    /** @return array<string, mixed> */
    private static function standing(EntriesRead $read): array
    {
        return [
            'state' => $read->state(), 'state_name' => Words::name('legal_books.completeness.states.'.$read->state()),
            'en' => $read->saidOfTheState('en'), 'ar' => $read->saidOfTheState('ar'),
        ];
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
