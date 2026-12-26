<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Reporting\Files\BundledTable;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Support\ArtifactClass;
use App\Domain\Support\Figures;
use App\Models\LegalEntity;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\DB;

/**
 * What an office spent in one month as a file: the month as a whole, the same told apart in the way its reader
 * looks at it, and for a group what each company bears. Charged, estimated and held stand apart, and a request
 * of which no price is known is counted beside them and never as nothing.
 */
final readonly class CostFile
{
    public const VIEW = 'workforce_costs';

    private const AMOUNTS = ['charged' => 'actual', 'estimated' => 'estimated', 'held' => 'held', 'total' => 'total'];

    private const COLUMNS = ['part' => 'text', 'what' => 'text', 'charged' => 'decimal', 'estimated' => 'decimal', 'held' => 'decimal', 'total' => 'decimal', 'currency' => 'text', 'calls' => 'integer', 'tokens' => 'integer', 'not_billed' => 'integer', 'remark' => 'text'];

    public function __construct(private OfficeLedger $ledger, private Named $named, private Division $division) {}

    /**
     * What the names in it take beside the right to the costs: a task is named to whoever may read it.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $between
     * @return list<string>
     */
    public function needs(WorkforceOffice $office, string $by, array $between): array
    {
        $of = $by === 'order' ? array_filter(array_column($this->ledger->by($office, $by, $between), 'of')) : [];

        return $of === [] ? [] : array_values(array_unique(array_merge(...WorkforceOrder::query()->whereKey($of)->get(['id', 'needs'])->map(static fn (WorkforceOrder $one): array => $one->needs ?? [])->all() ?: [[]])));
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $between  the month, in the days of the office
     * @return array{title: string, columns?: list<string>, types?: list<string>, headers?: list<string>, is_of_tables?: bool, rows: Generator, notes: list<string>, about: array{period: string|null}}
     */
    public function build(WorkforceOffice $office, string $by, array $between, string $locale, string $format): array
    {
        $say = static fn (string $key, array $with = []): string => (string) __('workforce_cost.file.'.$key, $with, $locale);
        // One state of the ledger for the whole and its parts, or a call that ends between them sets them apart.
        [$whole, $parts, $companies] = DB::transaction(fn (): array => [
            $this->ledger->sum($this->ledger->rows($office, between: $between)), $this->ledger->by($office, $by, $between),
            $office->isOfAGroup() ? $this->division->of($office, $between) : null,
        ]);
        $names = $this->named->all($by, array_values(array_filter(array_column($parts, 'of'), static fn (mixed $one): bool => $one !== null)));
        $called = static function (int|string|null $of) use ($by, $names, $say): string {
            $name = $names[$of ?? ''][$say('locale')] ?? '';

            return match (true) {
                $of === null => $say('none.'.$by),
                $name !== '' => Figures::name($name),
                $by === 'purpose' => $say('purposes.'.(in_array($of, ['chat', 'report', 'insight', 'classify', 'summarise', 'research_search', 'voice'], true) ? $of : 'other')),
                is_int($of) => $say('ways.'.$by).' '.$of,
                default => $say('unnamed'),
            };
        };
        $row = static fn (string $part, string $what, array $sum): array => [
            'part' => $part, 'what' => $what,
            ...array_map(static fn (string $key): ?string => $sum[$key] ?? null, self::AMOUNTS),
            'currency' => InDollars::CURRENCY, 'calls' => $sum['calls'] ?? null, 'tokens' => $sum['tokens'] ?? null, 'not_billed' => $sum['unmeasured'] ?? null,
            'remark' => ($sum['unpriced'] ?? 0) > 0 ? (string) trans_choice('workforce_cost.file.unpriced', $sum['unpriced'], ['n' => $sum['unpriced']], $locale) : null,
        ];
        $tables = [
            'whole' => [$say('whole'), [$row($say('whole'), $say('whole'), $whole)]],
            'parts' => [$say('ways.'.$by), array_map(static fn (array $one): array => $row($say('ways.'.$by), $called($one['of']), $one), $parts)],
        ];

        if ($companies !== null) {
            $who = LegalEntity::query()->whereKey(array_keys($companies['shares']))->get()->keyBy('id');
            $shares = array_map(static fn (int $company, string $amount): array => $row($say('companies'), Figures::name($who->get($company)?->displayName($locale) ?? $say('unnamed')), ['total' => $amount]), array_keys($companies['shares']), $companies['shares']);
            $tables['companies'] = [$say('companies'), [...$shares, ...(BigDecimal::of($companies['undivided'] ?? 0)->isPositive() ? [$row($say('companies'), $say('undivided'), ['total' => $companies['undivided']])] : [])]];
        }

        $heads = array_combine(array_keys(self::COLUMNS), array_map($say, array_keys(self::COLUMNS)));

        return [
            'title' => $say('title', ['name' => $office->displayName($locale)]),
            ...($format === 'csv'
                ? ['columns' => array_keys(self::COLUMNS), 'types' => array_values(self::COLUMNS), 'headers' => array_values($heads), 'rows' => self::each(array_merge(...array_column($tables, 1)))]
                : ['is_of_tables' => true, 'rows' => self::each(array_map(static fn (string $key, array $one): BundledTable => self::table($key, $one[0], $one[1], $heads), array_keys($tables), $tables))]),
            'notes' => [...($whole['unpriced'] > 0 ? [$say('unpriced_note')] : []), ...array_map($say, ['apart', 'once', 'not_measured'])],
            'about' => ['period' => ReportMeta::period($between[0]->toDateString(), $between[1]->subDay()->toDateString(), $locale)],
        ];
    }

    /** What writes a file takes its rows one by one. @param  list<mixed>  $rows */
    private static function each(array $rows): Generator
    {
        yield from $rows;
    }

    /**
     * What no row of a table has is no column of it.
     *
     * @param  list<array<string, string|int|null>>  $rows
     * @param  array<string, string>  $heads
     */
    private static function table(string $key, string $title, array $rows, array $heads): BundledTable
    {
        $columns = array_filter(self::COLUMNS, static fn (string $type, string $one): bool => $one !== 'part' && ($rows === [] || array_any($rows, static fn (array $row): bool => $row[$one] !== null)), ARRAY_FILTER_USE_BOTH);

        return new BundledTable($key, $title, array_combine(array_keys($columns), array_map(static fn (string $one, string $type): array => [$heads[$one], $type], array_keys($columns), $columns)),
            array_map(static fn (array $row): array => array_intersect_key($row, $columns), $rows), class: ArtifactClass::MANAGEMENT_REPORT);
    }
}
