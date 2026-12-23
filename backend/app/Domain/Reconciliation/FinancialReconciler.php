<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation;

use App\Domain\Money\CurrencyPrecision;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\OdooSetupGuide;
use App\Domain\Support\Redactor;
use App\Domain\Sync\CompletenessVerifier;
use App\Models\Invoice;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\ReconciliationCheck;
use App\Models\ReconciliationRun;
use App\Models\SalesOrder;
use App\Models\SyncRun;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * V3 §31's financial half: what Odoo adds the money up to, and what the mirror does.
 *
 * The structural half — counts and ids — is {@see CompletenessVerifier}. Matching
 * row counts is not financial reconciliation, which §31 says in as many words, so this asks the
 * other question: for each of the eight measures, one aggregate from Odoo and one from the mirror,
 * compared inside a single company, a single currency and a single period.
 *
 * ## Read-only, and cheap on purpose
 *
 * Every source figure comes from one `read_group` — server-side aggregation, one request, no
 * records transferred. Nothing is written to Odoo; nothing in the mirror is changed. A full
 * reconciliation of a year is on the order of seventy requests, grouped by company and currency so
 * that one request covers every company at once rather than one each.
 *
 * ## Bounded and resumable
 *
 * §31 asks for bounded, resumable operations that avoid overloading Odoo. The work is enumerated up
 * front into a list of units — one measure over one period — and stored on the run. A pass takes at
 * most {@see self::BUDGET} units, writes their rows, advances the cursor and stops. A pass that
 * dies loses one pass's reads. A run that is never resumed leaves the units it did not reach
 * written as `not_attempted`, so the page can tell "we agree" from "we never looked".
 *
 * ## What a disagreement is, and is not
 *
 * A row records both numbers and their difference. It does not record which side is right, and no
 * status here means "reconciled" in the accounting sense: a measure that agrees means the two
 * aggregates matched to within the currency's smallest unit on the window asked, and nothing more.
 * Where Odoo could not be asked at all, the row says so — `source_unavailable`,
 * `access_restricted`, `unverifiable` — and is never written as agreement.
 */
final class FinancialReconciler
{
    /** Source reads per pass. Low enough that a pass finishes well inside a queue timeout. */
    public const BUDGET = 20;

    /** The longest window a single run may cover, in months. */
    public const MAX_MONTHS = 36;

    public const AGREES = 'agrees';

    public const DIFFERS = 'differs';

    public const SOURCE_UNAVAILABLE = 'source_unavailable';

    public const ACCESS_RESTRICTED = 'access_restricted';

    public const UNVERIFIABLE = 'unverifiable';

    public const NOT_ATTEMPTED = 'not_attempted';

    public const STATUSES = [
        self::AGREES, self::DIFFERS, self::SOURCE_UNAVAILABLE,
        self::ACCESS_RESTRICTED, self::UNVERIFIABLE, self::NOT_ATTEMPTED,
    ];

    public function __construct(
        private readonly OdooProvider $provider,
        private readonly OdooConnection $connection,
    ) {}

    /**
     * Enumerate the work and open a run. Nothing is read from Odoo, and no provider is needed.
     *
     * Static on purpose. Planning a run is arithmetic over dates and a list of measures, so the
     * screen that starts one does not have to hold an Odoo client to do it — which is what keeps
     * `App\Domain\Odoo` out of the HTTP layer, where ARCHITECTURE.md says it does not belong.
     *
     * @param  list<string>|null  $measures  null = all eight
     */
    public static function plan(
        OdooConnection $connection,
        ?array $measures = null,
        ?string $from = null,
        ?string $to = null,
        ?int $requestedBy = null,
    ): ReconciliationRun {
        $keys = $measures === null || $measures === []
            ? FinancialMeasure::keys()
            : array_values(array_intersect(FinancialMeasure::keys(), $measures));

        $end = CarbonImmutable::parse($to ?? CarbonImmutable::now()->toDateString())->startOfDay();
        $start = CarbonImmutable::parse($from ?? $end->subMonths(11)->startOfMonth()->toDateString())->startOfDay();

        if ($start->greaterThan($end)) {
            [$start, $end] = [$end, $start];
        }

        if ($start->diffInMonths($end) > self::MAX_MONTHS) {
            $start = $end->subMonths(self::MAX_MONTHS)->startOfMonth();
        }

        $units = self::enumerate($keys, $start, $end);

        return ReconciliationRun::create([
            'odoo_connection_id' => $connection->id,
            'batch_id' => (string) Str::uuid(),
            'state' => ReconciliationRun::RUNNING,
            'units_total' => count($units),
            'units_done' => 0,
            'passes' => 0,
            'source_reads' => 0,
            'from_date' => $start->toDateString(),
            'to_date' => $end->toDateString(),
            'cursor' => ['at' => 0, 'units' => $units],
            'requested_by' => $requestedBy,
            'started_at' => CarbonImmutable::now(),
        ]);
    }

    /**
     * Do up to `$budget` units of an open run.
     *
     * @return array{done: int, remaining: int, complete: bool}
     */
    public function pass(ReconciliationRun $run, int $budget = self::BUDGET): array
    {
        $cursor = $run->cursor ?? ['at' => 0, 'units' => []];
        $units = $cursor['units'] ?? [];
        $at = (int) ($cursor['at'] ?? 0);
        $companies = self::companiesOf((int) $this->connection->id);
        $reads = 0;
        $done = 0;

        while ($at < count($units) && $done < $budget) {
            $this->reconcile($run, $units[$at], $companies, $reads);
            $at++;
            $done++;
        }

        $complete = $at >= count($units);

        $run->forceFill([
            'cursor' => ['at' => $at, 'units' => $units],
            'units_done' => $at,
            'passes' => $run->passes + 1,
            'source_reads' => $run->source_reads + $reads,
            'state' => $complete ? ReconciliationRun::COMPLETE : ReconciliationRun::RUNNING,
            'finished_at' => $complete ? CarbonImmutable::now() : null,
        ])->save();

        return ['done' => $done, 'remaining' => max(0, count($units) - $at), 'complete' => $complete];
    }

    /**
     * Why a comparison of this account cannot begin now, or null where it can.
     *
     * An account whose setup is not done would queue one that fails and stays open, and with it no other
     * could begin.
     *
     * @return array{error: string, message: string, message_ar: string, run?: ReconciliationRun}|null
     */
    public static function refusal(OdooConnection $connection): ?array
    {
        $open = OdooSetupGuide::blockingSynchronisation($connection);
        $because = $open === null ? null : OdooSetupGuide::inWords($open['key'], $open['reason'])['reason_text'];

        $running = ReconciliationRun::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('state', ReconciliationRun::RUNNING)
            ->latest('id')
            ->first();

        [$error, $said] = match (true) {
            $because !== null => ['setup_incomplete', 'setup_incomplete'],
            $running !== null => ['reconciliation_in_progress', 'comparison_running'],
            SyncRun::active($connection->id) !== null => ['sync_in_progress', 'being_read'],
            default => [null, null],
        };

        if ($error === null) {
            return null;
        }

        $say = static fn (string $locale): string => (string) trans('odoo.refused.'.$said, [
            'account' => "\u{2068}{$connection->name}\u{2069}",
            'reason' => $because[$locale] ?? '',
        ], $locale);

        return [
            'error' => $error,
            'message' => $say('en'),
            'message_ar' => $say('ar'),
            ...($error === 'reconciliation_in_progress' ? ['run' => $running] : []),
        ];
    }

    /**
     * Write every unit a stopped run never reached, so silence is never read as agreement.
     *
     * @param  string  $why  one of the reasons `ComparisonNote` has words for
     */
    public static function abandon(ReconciliationRun $run, string $why, string $state = ReconciliationRun::STOPPED): void
    {
        $cursor = $run->cursor ?? ['at' => 0, 'units' => []];
        $units = array_slice($cursor['units'] ?? [], (int) ($cursor['at'] ?? 0));
        $companies = self::companiesOf((int) $run->odoo_connection_id);

        foreach ($units as $unit) {
            foreach ($companies as $company) {
                self::write($run, $unit, (int) $company->id, null, self::NOT_ATTEMPTED, null, null,
                    [ComparisonNote::with(ComparisonNote::NOT_ATTEMPTED, $why)]);
            }
        }

        $run->forceFill([
            'state' => $state,
            'note' => $why,
            'finished_at' => CarbonImmutable::now(),
        ])->save();
    }

    /**
     * One measure over one period: one aggregate from Odoo, one from the mirror, compared.
     *
     * @param  array{measure: string, from: string, to: string}  $unit
     * @param  Collection<int, object>  $companies
     */
    private function reconcile(ReconciliationRun $run, array $unit, $companies, int &$reads): void
    {
        $measure = FinancialMeasure::get($unit['measure']);

        if ($measure === null) {
            return;
        }

        try {
            $source = $this->fromOdoo($measure, $unit, $companies, $reads);
        } catch (OdooPermissionException $e) {
            $this->writeAll($run, $unit, $companies, self::ACCESS_RESTRICTED,
                [ComparisonNote::with(ComparisonNote::SOURCE_REFUSED, Redactor::string($e->getMessage()))]);

            return;
        } catch (OdooException $e) {
            $this->writeAll($run, $unit, $companies, self::UNVERIFIABLE,
                [ComparisonNote::with(ComparisonNote::SOURCE_UNREADABLE, Redactor::string($e->getMessage()))]);

            return;
        }

        if ($source === null) {
            $this->writeAll($run, $unit, $companies, self::SOURCE_UNAVAILABLE,
                [ComparisonNote::with(ComparisonNote::MODEL_ABSENT, $measure['model'])]);

            return;
        }

        $local = $this->fromMirror($measure, $unit, $companies);

        // Every (company, currency) either side reported. A figure present on one side and absent
        // on the other is the whole point of the exercise, so the keys are unioned, not intersected.
        foreach ($this->pairs($source, $local) as [$companyId, $currency]) {
            $key = $companyId.'|'.($currency ?? '');
            $sourceValue = $source[$key]['value'] ?? null;
            $localValue = $local[$key]['value'] ?? null;

            $this->compare(
                $run, $unit, $measure, $companyId, $currency,
                $sourceValue, $localValue,
                $source[$key]['records'] ?? null,
                $local[$key]['records'] ?? null,
            );
        }
    }

    /**
     * Odoo's own aggregate, grouped by company and — for a flow measure — by currency.
     *
     * Returns null when the model is not installed. One request, whatever the number of companies.
     *
     * @param  array<string, mixed>  $measure
     * @param  array{measure: string, from: string, to: string}  $unit
     * @param  Collection<int, object>  $companies
     * @return array<string, array{value: string, records: int}>|null
     */
    private function fromOdoo(array $measure, array $unit, $companies, int &$reads): ?array
    {
        if (! $this->provider->modelIsAvailable($measure['model'])) {
            return null;
        }

        $domain = FinancialMeasure::domain($measure, $this->namesKindsOfAccount());
        $companyOdooIds = $companies->pluck('odoo_id')->map(intval(...))->values()->all();
        $domain[] = ['company_id', 'in', $companyOdooIds];

        if ($measure['source_date_field'] !== null && $measure['kind'] === 'flow') {
            $domain[] = [$measure['source_date_field'], '>=', $unit['from']];
            $domain[] = [$measure['source_date_field'], '<=', $unit['to']];
        } elseif ($measure['source_date_field'] !== null) {
            // A balance is read as it stands on the closing date: everything posted up to it.
            $domain[] = [$measure['source_date_field'], '<=', $unit['to']];
        }

        $groupBy = ['company_id'];

        if ($measure['group_by_currency']) {
            $groupBy[] = 'currency_id';
        }

        $reads++;

        $groups = $this->provider->readGroup(
            $measure['model'],
            $domain,
            [$measure['sum_field']],
            $groupBy,
            ['company_ids' => $companyOdooIds],
        );

        $byOdooId = $companies->keyBy(fn ($company) => (int) $company->odoo_id);
        $out = [];

        foreach ($groups as $group) {
            $companyOdooId = self::relationId($group['company_id'] ?? null);
            $company = $companyOdooId === null ? null : $byOdooId->get($companyOdooId);

            if ($company === null) {
                continue;
            }

            $currency = $measure['group_by_currency']
                ? self::relationName($group['currency_id'] ?? null)
                : (string) ($company->currency_code ?? '');

            $key = ((int) $company->id).'|'.($currency === '' ? '' : $currency);
            $value = BigDecimal::of((string) ($group[$measure['sum_field']] ?? '0'));

            $out[$key] = [
                'value' => (string) (isset($out[$key])
                    ? BigDecimal::of($out[$key]['value'])->plus($value)
                    : $value),
                'records' => (int) ($group['__count'] ?? 0) + (int) ($out[$key]['records'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Whether an account of this Odoo says its kind in the present words. Up to 15.0 it does not.
     *
     * Taken as yes where nobody has asked. A question in words the server does not know is refused and
     * reported, and never answered with another figure.
     */
    private function namesKindsOfAccount(): bool
    {
        $accounts = OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', 'account.account')
            ->first();

        return $accounts === null || blank($accounts->fields) || $accounts->hasField('account_type');
    }

    /**
     * The same question asked of the mirror.
     *
     * @param  array<string, mixed>  $measure
     * @param  array{measure: string, from: string, to: string}  $unit
     * @param  Collection<int, object>  $companies
     * @return array<string, array{value: string, records: int}>
     */
    private function fromMirror(array $measure, array $unit, $companies): array
    {
        $companyIds = $companies->pluck('id')->map(intval(...))->values()->all();

        if ($companyIds === []) {
            return [];
        }

        $query = DB::table($measure['local_table'].' as t')
            ->whereIn('t.company_id', $companyIds)
            ->whereNull('t.removed_at');

        foreach ($this->localFilters($measure['key']) as [$column, $operator, $value]) {
            if ($operator === 'in') {
                $query->whereIn('t.'.$column, $value);

                continue;
            }

            $query->where('t.'.$column, $operator, $value);
        }

        if ($measure['local_date_column'] !== null && $measure['kind'] === 'flow') {
            $query->whereBetween('t.'.$measure['local_date_column'], [$unit['from'], $unit['to']]);
        } elseif ($measure['local_date_column'] !== null) {
            $query->where('t.'.$measure['local_date_column'], '<=', $unit['to']);
        }

        // Only a flow measure is grouped by currency. A balance is read in the company's own
        // currency, which is one figure per company — and Postgres will not group by a constant,
        // so the column is simply left out rather than selected as an empty string.
        $rows = $query
            ->selectRaw('t.company_id'
                .($measure['group_by_currency'] ? ', t.currency_code as currency' : '')
                .', sum(t.'.$measure['local_column'].') as total, count(*) as records')
            ->groupBy('t.company_id')
            ->when($measure['group_by_currency'], fn ($q) => $q->groupBy('t.currency_code'))
            ->get();

        $byId = $companies->keyBy(fn ($company) => (int) $company->id);
        $out = [];

        foreach ($rows as $row) {
            $companyId = (int) $row->company_id;
            $currency = $measure['group_by_currency']
                ? (string) ($row->currency ?? '')
                : (string) ($byId->get($companyId)?->currency_code ?? '');

            $out[$companyId.'|'.$currency] = [
                'value' => (string) BigDecimal::of((string) ($row->total ?? '0')),
                'records' => (int) $row->records,
            ];
        }

        return $out;
    }

    /**
     * Filters the mirror needs that the Odoo domain expresses differently.
     *
     * Odoo is asked with a relational traversal (`account_id.account_type`, `location_id.usage`)
     * because a related field is not always stored and so not always searchable; the mirror holds
     * the same fact as a column of its own. The pair is declared here, next to each other, so the
     * two sides cannot drift.
     *
     * @return list<array{0: string, 1: string, 2: mixed}>
     */
    private function localFilters(string $measure): array
    {
        return match ($measure) {
            FinancialMeasure::SALES_TOTAL => [
                ['state', 'in', SalesOrder::ELIGIBLE_STATES],
            ],
            FinancialMeasure::INVOICED_REVENUE, FinancialMeasure::TAXES => [
                ['move_type', 'in', Invoice::CUSTOMER_TYPES],
                ['state', '=', 'posted'],
            ],
            FinancialMeasure::RECEIVABLES => [
                ['account_type', '=', 'asset_receivable'],
                ['move_state', '=', 'posted'],
            ],
            FinancialMeasure::PAYABLES => [
                ['account_type', '=', 'liability_payable'],
                ['move_state', '=', 'posted'],
            ],
            FinancialMeasure::INVENTORY_QUANTITY, FinancialMeasure::INVENTORY_VALUE => [
                ['location_usage', '=', 'internal'],
            ],
            // Payments carry no state filter on either side: the sync mirrors every payment Odoo
            // holds, and the Odoo domain is empty to match. Filtering one side and not the other
            // is the mistake this method exists to make impossible.
            default => [],
        };
    }

    /**
     * @param  array<string, array{value: string, records: int}>  $source
     * @param  array<string, array{value: string, records: int}>  $local
     * @return list<array{0: int, 1: ?string}>
     */
    private function pairs(array $source, array $local): array
    {
        $keys = array_unique(array_merge(array_keys($source), array_keys($local)));
        sort($keys);

        return array_map(static function (string $key): array {
            [$companyId, $currency] = explode('|', $key, 2);

            return [(int) $companyId, $currency === '' ? null : $currency];
        }, $keys);
    }

    /** @param  array<string, mixed>  $measure */
    private function compare(
        ReconciliationRun $run,
        array $unit,
        array $measure,
        int $companyId,
        ?string $currency,
        ?string $sourceValue,
        ?string $localValue,
        ?int $sourceRecords,
        ?int $localRecords,
    ): void {
        $source = BigDecimal::of($sourceValue ?? '0');
        $local = BigDecimal::of($localValue ?? '0');
        $difference = $local->minus($source);
        $tolerance = $this->tolerance($measure, $currency);

        $status = $difference->abs()->isLessThanOrEqualTo($tolerance) ? self::AGREES : self::DIFFERS;

        // More than one of these can be true at once, so they are collected rather than matched:
        // a stock comparison where the mirror holds nothing needs both sentences, and dropping
        // either would leave the reader with half the reason.
        $reasons = [];

        // Odoo keeps no history of stock on hand, so both sides are read as they stand now,
        // whatever date the run was asked about. Saying so is the difference between an honest
        // comparison and one that implies a past balance was verified.
        if ($measure['source_date_field'] === null) {
            $reasons[] = ComparisonNote::NO_STOCK_HISTORY;
        }

        if ($sourceValue === null) {
            $reasons[] = ComparisonNote::SOURCE_SILENT;
        } elseif ($localValue === null) {
            $reasons[] = ComparisonNote::MIRROR_SILENT;
        }

        $said = ComparisonNote::said($reasons);

        ReconciliationCheck::updateOrCreate(
            [
                'batch_id' => $run->batch_id,
                'measure' => $measure['key'],
                'company_id' => $companyId,
                'currency_code' => $currency,
                'period_start' => $unit['from'],
            ],
            [
                'odoo_connection_id' => $this->connection->id,
                'period_end' => $unit['to'],
                'status' => $status,
                'source_value' => $source->toScale(6, RoundingMode::HalfUp)->__toString(),
                'local_value' => $local->toScale(6, RoundingMode::HalfUp)->__toString(),
                'difference' => $difference->toScale(6, RoundingMode::HalfUp)->__toString(),
                'tolerance' => $tolerance->toScale(6, RoundingMode::HalfUp)->__toString(),
                'source_records' => $sourceRecords,
                'local_records' => $localRecords,
                'note' => $said['en'] ?? null,
                'note_keys' => $reasons === [] ? null : $reasons,
                'checked_at' => CarbonImmutable::now(),
            ],
        );
    }

    /**
     * One smallest unit of the currency for money; a thousandth for a quantity.
     *
     * Both sides sum the same stored figures, so a real difference is a missing or extra record and
     * is orders of magnitude larger than this. The tolerance exists for the last decimal place, not
     * to make disagreements go away.
     *
     * @param  array<string, mixed>  $measure
     */
    private function tolerance(array $measure, ?string $currency): BigDecimal
    {
        if ($measure['unit'] === 'quantity') {
            return BigDecimal::of('0.001');
        }

        // `currencies` is one row per (account, code) since a currency's precision became the
        // property of the account that published it, so a first-row read took whichever row the
        // planner happened to return. `CurrencyPrecision::for()` resolves the widest precision
        // any account publishes, which here is the TIGHTEST tolerance — so a §31 comparison can
        // no longer be loosened by another account disagreeing about a currency.
        $decimals = $currency === null ? 2 : CurrencyPrecision::for($currency);

        return BigDecimal::one()->dividedBy(
            BigDecimal::of(10)->power(max(0, min(6, $decimals))),
            6,
        );
    }

    /**
     * @param  array{measure: string, from: string, to: string}  $unit
     * @param  Collection<int, object>  $companies
     */
    private function writeAll(ReconciliationRun $run, array $unit, $companies, string $status, array $reasons): void
    {
        foreach ($companies as $company) {
            self::write($run, $unit, (int) $company->id, (string) ($company->currency_code ?? ''),
                $status, null, null, $reasons);
        }
    }

    /** @param  array{measure: string, from: string, to: string}  $unit */
    private static function write(
        ReconciliationRun $run,
        array $unit,
        int $companyId,
        ?string $currency,
        string $status,
        ?string $sourceValue,
        ?string $localValue,
        array $reasons,
    ): void {
        // The English prose and the Arabic come out of the same templates, so the sentence in
        // the export and the sentence on the screen cannot say different things.
        $said = ComparisonNote::said($reasons);

        ReconciliationCheck::updateOrCreate(
            [
                'batch_id' => $run->batch_id,
                'measure' => $unit['measure'],
                'company_id' => $companyId,
                'currency_code' => $currency === '' ? null : $currency,
                'period_start' => $unit['from'],
            ],
            [
                'odoo_connection_id' => $run->odoo_connection_id,
                'period_end' => $unit['to'],
                'status' => $status,
                'source_value' => $sourceValue,
                'local_value' => $localValue,
                'difference' => null,
                'tolerance' => null,
                'note' => $said['en'] ?? null,
                'note_keys' => $reasons === [] ? null : $reasons,
                'checked_at' => CarbonImmutable::now(),
            ],
        );
    }

    /**
     * The work list: a flow measure once per month, a balance measure once, as at the end.
     *
     * @param  list<string>  $keys
     * @return list<array{measure: string, from: string, to: string}>
     */
    private static function enumerate(array $keys, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $units = [];

        foreach ($keys as $key) {
            $measure = FinancialMeasure::get($key);

            if ($measure === null) {
                continue;
            }

            if ($measure['kind'] === 'balance') {
                $units[] = ['measure' => $key, 'from' => $end->toDateString(), 'to' => $end->toDateString()];

                continue;
            }

            $month = $start->startOfMonth();

            while ($month->lessThanOrEqualTo($end)) {
                $to = $month->endOfMonth();
                $units[] = [
                    'measure' => $key,
                    'from' => $month->max($start)->toDateString(),
                    'to' => $to->min($end)->toDateString(),
                ];
                $month = $month->addMonth()->startOfMonth();
            }
        }

        return $units;
    }

    /** @return Collection<int, object> */
    private static function companiesOf(int $connectionId)
    {
        return DB::table('companies')
            ->where('odoo_connection_id', $connectionId)
            ->where('is_active', true)
            ->orderBy('odoo_id')
            ->get(['id', 'odoo_id', 'name', 'currency_code']);
    }

    private static function relationId(mixed $value): ?int
    {
        if (is_array($value)) {
            return isset($value[0]) ? (int) $value[0] : null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    private static function relationName(mixed $value): string
    {
        if (is_array($value)) {
            return isset($value[1]) ? (string) $value[1] : '';
        }

        return is_string($value) ? $value : '';
    }
}
