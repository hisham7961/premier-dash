<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingSnapshot;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\Rules\PackVersions;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxReconciliation;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Domain\Reporting\Statements\LiquidityJournals;
use App\Domain\Reporting\Statements\RecordedTax;
use App\Domain\Reporting\Statements\Statement;
use App\Domain\Reporting\Statements\TaxWorkingPaper;
use App\Domain\Support\CalculationArtifacts;
use App\Models\CalculationArtifact;
use App\Models\ClosingDocument;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What a close was signed on: the checklist, the checks, the four statements, bank and cash, the
 * tax both ways, the rules behind it and every entry it rests on.
 *
 * Composed here because it reads the reporting module and the legal one, and neither may import the
 * other. The figures are worked out for the books and not for the person asking, so whoever may
 * read one of them is decided by whatever hands it out.
 */
final class BooksSnapshot implements ClosingSnapshot
{
    /** The declared metrics the statements and the tax position read. */
    public const METRICS = [
        'ledger_revenue', 'cost_of_sales', 'gross_profit', 'operating_expenses', 'unclassified_expenses', 'net_profit', ...TaxWorkingPaper::METRICS,
    ];

    /** Raised when the shape changes, so a reader of an old snapshot knows what it is looking at. */
    public const SHAPE = 1;

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly FinancialStatements $statements,
        private readonly LiquidityJournals $liquidity,
        private readonly RecordedTax $recorded,
        private readonly TaxWorkingPaper $workingPaper,
        private readonly TaxReconciliation $tax,
        private readonly CalculationArtifacts $artifacts,
        private readonly OwnBooksClose $own,
    ) {}

    public static function subject(ClosingPeriod $period): string
    {
        return 'closing_period:'.$period->id;
    }

    public function take(ClosingPeriod $period, array $readiness, ?User $by = null): CalculationArtifact
    {
        $book = $period->book();
        $company = $book->isOwn() ? null : Company::query()->findOrFail($period->company_id);
        $from = (string) $period->period_start?->toDateString();
        $to = (string) $period->period_end?->toDateString();

        [$statements, $liquidity, $tax, $workingPaper] = $company === null ? [
            $this->own->statements($period),
            OwnBooksClose::bankAndCash(),
            OwnBooksClose::tax($period->legalEntity, $from, $to),
            OwnBooksClose::workingPaper($period->legalEntity),
        ] : $this->companies->runOver([(int) $company->id], fn (): array => [
            $this->statements($company, $from, $to),
            $this->liquidity->of($company, $from, $to),
            $this->tax->of($company, $from, $to, $this->recorded->of($company, $from, $to), new TaxDisclosure(true, true)),
            $this->workingPaper->of($company, $from, $to),
        ]);

        $rules = PackVersions::behind(array_map(
            static fn (array $rate): int => (int) $rate['rule_version_id'],
            $tax['basis']['rates_in_force'],
        ));
        $ledger = $readiness['reconciliation'];
        $readAt = $ledger['read_at'] ?? null;
        $lifting = array_column($readiness['accepted_as_missing'], 'exception_id');
        $accepted = array_values(array_filter($readiness['exceptions'], static fn (array $one): bool => in_array($one['id'], $lifting, true)));

        $payload = [
            'shape' => self::SHAPE,
            'period' => [
                'id' => (int) $period->id,
                'scope' => (string) $period->scope,
                'label' => (string) $period->label,
                'from' => $from,
                'to' => $to,
            ],
            'company' => ['id' => $company === null ? null : (int) $company->id, 'name' => (string) $period->books()],
            ...($company === null ? ['legal_entity_id' => (int) $period->legal_entity_id] : []),
            'books_read_at' => $readAt,
            'source_fingerprint' => (string) $readiness['source_fingerprint'],
            'checklist' => $readiness['checklist'],
            'missing_data' => $readiness['missing_data'],
            // Said only where something is, so that figures stored before this was asked read the same.
            ...($accepted === [] ? [] : ['accepted_as_missing' => $accepted]),
            'reconciliation' => array_diff_key($ledger, ['figures' => null]),
            'figures' => $ledger['figures'] ?? null,
            'statements' => $statements,
            'bank_and_cash' => $liquidity,
            'tax' => $tax,
            'tax_working_paper' => $workingPaper,
            'rules' => $rules,
            'documents' => $this->documents($period),
            'disclaimer' => ClosingReadiness::disclaimer(),
        ];

        return $this->artifacts->keep(
            kind: self::KIND,
            book: $book,
            subject: self::subject($period),
            metricIds: self::METRICS,
            scope: (string) $readiness['source_fingerprint'],
            engineVersion: MetricRegistry::version(),
            rulePackVersions: array_map(static fn (array $pack): array => [
                'pack' => $pack['pack'],
                'version' => $pack['version'],
                'rule_version_ids' => $pack['rule_version_ids'],
            ], $rules),
            asOf: $readAt === null ? null : CarbonImmutable::parse($readAt),
            payload: self::plain($payload),
            inputs: [
                ...$book->named(),
                ...($company === null ? [] : ['odoo_connection_id' => (int) $company->odoo_connection_id]),
                'currency' => (string) ($company === null ? OwnBooks::currencyOf($period->legalEntity) : $company->currency_code),
                'from' => $from,
                'to' => $to,
                'fiscal_year_start_month' => $period->fiscal_year_start_month,
                'fiscal_year_start_day' => $period->fiscal_year_start_day,
            ],
            recordReferences: $company === null ? ['own_entries' => OwnBooks::linesBetween($period->legalEntity, $from, $to)] : [
                'account.move' => $this->entries($company, $from, $to),
                TaxWorkingPaper::RECORDS => self::taxLines($workingPaper['lines']),
            ],
            by: $by,
        );
    }

    public function kept(ClosingPeriod $period, string $figuresDigest): ?CalculationArtifact
    {
        return $this->artifacts->holding($period->book(), self::subject($period), $figuresDigest);
    }

    /** @return array<string, array<string, mixed>> */
    private function statements(Company $company, string $from, string $to): array
    {
        $drawn = [];

        foreach (FinancialStatements::ALL as $kind) {
            $drawn[$kind] = self::statement($this->statements->of($kind, $company, $from, $to));
        }

        return $drawn;
    }

    /** @return array<string, mixed> */
    public static function statement(Statement $statement): array
    {
        return [
            'drawn' => $statement->isDrawn(),
            'reason' => $statement->withheldBecause['en'] ?? null,
            'reason_ar' => $statement->withheldBecause['ar'] ?? null,
            'currency' => $statement->currency,
            'columns' => $statement->columns,
            'rows' => $statement->rows(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function documents(ClosingPeriod $period): array
    {
        return ClosingDocument::query()
            ->where('closing_period_id', '=', $period->id)
            ->with('attachment')
            ->orderBy('id')
            ->get()
            ->map(static fn (ClosingDocument $row): array => [
                'id' => (int) $row->id,
                'item_key' => $row->item_key,
                'name' => $row->attachment?->original_name,
                'sha256' => $row->attachment?->sha256,
                'bytes' => $row->attachment === null ? null : (int) $row->attachment->bytes,
                // Said only of such a file, so that a snapshot taken before this was asked reads the same.
                ...($row->attachment?->isQuarantined() === true ? ['set_aside' => true] : []),
            ])
            ->all();
    }

    /**
     * The Odoo ids of every posted entry dated in the period.
     *
     * @return list<int>
     */
    private function entries(Company $company, string $from, string $to): array
    {
        return DB::table('accounting_entry_lines')
            ->where('company_id', $company->id)
            ->where('move_state', 'posted')
            ->whereNull('removed_at')
            ->whereBetween('date', [$from, $to])
            ->distinct()
            ->orderBy('move_odoo_id')
            ->pluck('move_odoo_id')
            ->map(intval(...))
            ->all();
    }

    /**
     * The posted tax lines the working paper is made of.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<int>
     */
    private static function taxLines(array $lines): array
    {
        $ids = array_merge([], ...array_column($lines, 'records'));
        sort($ids);

        return $ids;
    }

    /**
     * The payload with every {@see Metric} written out as the answer a client would get.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private static function plain(array $payload): array
    {
        return (array) json_decode(
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    }
}
