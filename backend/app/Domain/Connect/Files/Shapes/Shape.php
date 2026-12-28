<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Shapes;

use App\Domain\Connect\Files\Unwelcome;
use App\Domain\Connect\Files\Written\Amounts;
use App\Domain\Connect\Files\Written\WrittenDays;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Datasets\Field;
use App\Domain\Support\CharacterSet;
use App\Domain\Support\Tables\TableFile;
use DateTimeZone;

/**
 * What the columns of a table mean: which of them is which field of a dataset, and how its days and amounts are written.
 *
 * A field is told in one of these ways: `from` a column (or the first of several that says something), with `words`
 * that stand for ours and an `else`; `in` and `out`, two columns of which one is filled; `is`, the same for every row;
 * `asked`, told by a person for each file; `sum`, for an amount that stands nowhere but is what a field of its lines
 * comes to. Children are told as one or more rows that each line of the table brings.
 */
final readonly class Shape
{
    public const VERSION = 1;

    /** What makes a row the same thing in the next file too, where no column numbers it. */
    public const NATURAL = [
        'movements' => ['booked_on', 'amount', 'currency', 'reference'],
        'balances' => ['at', 'kind', 'currency'],
        'listings' => ['product_key', 'variant_key', 'place'],
        'stock' => ['on_day', 'place_key', 'product_key', 'sku', 'lot'],
        'defects' => ['on_day', 'sku', 'lot', 'supplier_key', 'kind', 'stage'],
        'ad_days' => ['on_day', 'campaign_key', 'set_key', 'ad_key', 'country', 'placement', 'device', 'currency'],
        'web_days' => ['on_day', 'source', 'medium', 'campaign', 'channel', 'country', 'device'],
        'search_days' => ['on_day', 'page', 'query', 'country', 'device'],
        'cost_lines' => ['on_day', 'to_day', 'service', 'project_key', 'resource_key', 'category', 'region', 'unit', 'currency', 'kind', 'bill'],
        'usage_days' => ['on_day', 'measure', 'project_key', 'resource_key', 'plan_key', 'model', 'platform', 'country'],
        'service_checks' => ['on_day', 'service_key'],
        'case_events' => ['process', 'case_key', 'activity', 'at'],
        'ledger_balances' => ['on_day', 'account_code', 'currency'],
    ];

    /** What tells a day in parts: all rows of a day are added, so it may be cut in one way only. */
    public const IN_PARTS = ['ad_days', 'web_days', 'search_days'];

    /** Two lines that say the same are two things there, and not one that was written twice. */
    public const MAY_REPEAT = ['movements', 'cost_lines', 'case_events'];

    /**
     * @param  list<string>  $headings  of the table it was made for
     * @param  array<string, array<string, mixed>>  $columns  by field
     * @param  list<array{dataset: string, columns: array<string, array<string, mixed>>}>  $children
     * @param  ?array<string, mixed>  $key  the columns that number a row (`from`, all of them together), or `asked`
     */
    public function __construct(
        public string $dataset,
        public array $headings,
        public array $columns,
        public array $children = [],
        public ?array $key = null,
        public ?string $days = null,
        public ?string $amounts = null,
        public ?string $currency = null,
        public ?string $zone = null,
        public ?int $headingsAt = null,
        public ?int $sheet = null,
        public ?string $letters = null,
    ) {}

    /** @param  array<string, mixed>  $body  as a request sends it or a table keeps it; what is of another kind is as if it were not there */
    public static function of(array $body): self
    {
        $columns = static fn (mixed $told): array => array_filter(is_array($told) ? $told : [], is_array(...));
        $text = static fn (string $name): ?string => is_string($body[$name] ?? null) && $body[$name] !== '' ? $body[$name] : null;

        return new self(
            dataset: (string) $text('dataset'),
            headings: array_values(array_filter(is_array($body['headings'] ?? null) ? $body['headings'] : [], is_string(...))),
            columns: $columns($body['columns'] ?? null),
            children: array_values(array_map(static fn (array $one): array => ['dataset' => is_string($one['dataset'] ?? null) ? $one['dataset'] : '', 'columns' => $columns($one['columns'] ?? null)], $columns($body['children'] ?? null))),
            key: is_array($body['key'] ?? null) && $body['key'] !== [] ? $body['key'] : null,
            days: $text('days'), amounts: $text('amounts'), currency: $text('currency'), zone: $text('zone'),
            headingsAt: is_int($body['headings_at'] ?? null) ? $body['headings_at'] : null, sheet: is_int($body['sheet'] ?? null) ? $body['sheet'] : null, letters: $text('letters'),
        );
    }

    /** @return array<string, mixed> */
    public function body(): array
    {
        return [
            'version' => self::VERSION, 'dataset' => $this->dataset, 'headings' => $this->headings, 'columns' => $this->columns, 'children' => $this->children, 'key' => $this->key,
            'days' => $this->days, 'amounts' => $this->amounts, 'currency' => $this->currency, 'zone' => $this->zone, 'headings_at' => $this->headingsAt, 'sheet' => $this->sheet, 'letters' => $this->letters,
        ];
    }

    /** By which a table is known again: the names of its columns, whatever their order and however they are spaced. */
    public static function digestOf(array $headings): string
    {
        $names = array_map(TableFile::plain(...), $headings);
        sort($names, SORT_STRING);

        return hash('sha256', implode("\x1f", $names));
    }

    /**
     * By what a table tells its days apart, with the column of each. Null where a day is not told in parts that add up to it.
     *
     * @return array<string, string>|null
     */
    public function cut(): ?array
    {
        if (! in_array($this->dataset, self::IN_PARTS, true)) {
            return null;
        }

        $by = array_diff_key(array_intersect_key($this->columns, array_flip(self::NATURAL[$this->dataset])), ['on_day' => true, 'currency' => true]);
        ksort($by);

        return array_map(static fn (array $told): string => (string) (((array) ($told['from'] ?? []))[0] ?? ''), $by);
    }

    /** @return list<string> the columns something is read from */
    public function used(): array
    {
        $used = is_array($this->key['from'] ?? null) ? $this->key['from'] : [];

        foreach ([$this->columns, ...array_column($this->children, 'columns')] as $columns) {
            foreach ($columns as $told) {
                $used = [...$used, ...(array) ($told['from'] ?? []), ...array_filter([$told['plus'] ?? null, $told['in'] ?? null, $told['out'] ?? null])];
            }
        }

        return array_values(array_unique(array_filter($used, is_string(...))));
    }

    /** @return list<string> the fields a person says for each file; `key` is the number of the whole of it */
    public function asked(): array
    {
        $asked = array_keys(array_filter($this->columns, static fn (array $told): bool => ($told['asked'] ?? false) === true));

        return ($this->key['asked'] ?? false) === true ? ['key', ...$asked] : $asked;
    }

    /** @return list<string> what stands in the way of reading by it: a word of `enterprise_files.shape` and what it is about */
    public function problems(): array
    {
        $dataset = Datasets::all()[$this->dataset] ?? null;

        if ($dataset === null) {
            return ['dataset_unknown'];
        }

        $problems = $this->problemsOf($dataset, $this->columns, '');

        foreach ($this->children as $child) {
            $its = $dataset->children[$child['dataset']] ?? null;
            $problems = [...$problems, ...($its === null ? ['dataset_unknown:'.$child['dataset']] : $this->problemsOf($its, $child['columns'], $its->key.'.'))];
        }

        if ($this->key === null && (! isset(self::NATURAL[$this->dataset]) || $this->children !== [])) {
            $problems[] = 'field_missing:key';
        }

        foreach ($this->used() as $heading) {
            $problems[] = match (true) {
                ! in_array($heading, $this->headings, true) => 'column_unknown:'.$heading,
                Unwelcome::byItsHeading($heading) => 'never_taken:'.$heading,
                default => null,
            };
        }

        $types = array_merge($this->typesOf($dataset, $this->columns), ...array_map(fn (array $child): array => isset($dataset->children[$child['dataset']]) ? $this->typesOf($dataset->children[$child['dataset']], $child['columns']) : [], $this->children));
        $problems[] = array_intersect(['day', 'moment'], $types) !== [] && ! in_array($this->days, WrittenDays::ALL, true) ? 'days_not_settled' : null;
        $problems[] = array_intersect(['money', 'rate', 'quantity', 'decimal'], $types) !== [] && ! in_array($this->amounts, Amounts::ALL, true) ? 'amounts_not_settled' : null;
        $problems[] = $this->currency !== null && ! KnownCodes::exists($this->currency) ? 'currency_unknown' : null;
        $problems[] = $this->zone !== null && ! in_array($this->zone, DateTimeZone::listIdentifiers(), true) ? 'zone_unknown' : null;
        $problems[] = $this->letters !== null && ! in_array($this->letters, CharacterSet::READ, true) ? 'letters_unknown' : null;

        return array_values(array_unique(array_filter($problems)));
    }

    /**
     * @param  array<string, array<string, mixed>>  $columns
     * @return list<string>
     */
    private function problemsOf(Dataset $dataset, array $columns, string $before): array
    {
        $problems = array_map(static fn (string $field): string => 'field_unknown:'.$before.$field, array_keys(array_diff_key($columns, $dataset->fields)));

        foreach ($dataset->fields as $key => $field) {
            $told = $columns[$key] ?? null;

            if ($told === null) {
                // A currency that no column says is that of the table or of its source.
                if ($field->isRequired && $field->type !== 'currency') {
                    $problems[] = 'field_missing:'.$before.$key;
                }

                continue;
            }

            $words = $field->type === 'one_of' ? [...array_values(is_array($told['words'] ?? null) ? $told['words'] : []), ...array_filter([$told['is'] ?? null, $told['else'] ?? null], static fn (mixed $one): bool => $one !== null)] : [];

            $problems[] = match (true) {
                ! self::isTold($told, $field, $dataset, $before) => 'field_told_wrongly:'.$before.$key,
                array_diff($words, $field->words) !== [] => 'word_unknown:'.$before.$key,
                // Of a list and of codes with amounts a table has no way of saying them.
                in_array($field->type, ['map'], true) => 'field_not_from_a_table:'.$before.$key,
                default => null,
            };
        }

        return array_values(array_filter($problems));
    }

    /** @param  array<string, mixed>  $told */
    private static function isTold(array $told, Field $field, Dataset $dataset, string $before): bool
    {
        $isHeading = static fn (mixed $one): bool => is_string($one) && $one !== '';

        return match (true) {
            isset($told['plus']) && ($field->type !== 'money' || ! $isHeading($told['plus']) || ! isset($told['from'])) => false,
            array_key_exists('from', $told) => $isHeading($told['from']) || (is_array($told['from']) && $told['from'] !== [] && array_all($told['from'], $isHeading)),
            isset($told['in']) || isset($told['out']) => $field->type === 'money' && array_all(array_filter([$told['in'] ?? null, $told['out'] ?? null]), $isHeading),
            array_key_exists('is', $told) => is_scalar($told['is']) && ! in_array($field->type, ['person', 'private'], true),
            ($told['asked'] ?? false) === true => $before === '' && ! in_array($field->type, ['person', 'private'], true),
            isset($told['sum']) => $before === '' && $field->type === 'money' && is_string($told['sum']) && self::isAnAmountBelow($told['sum'], $dataset) && (! isset($told['of']) || is_string($told['of'])),
            default => false,
        };
    }

    private static function isAnAmountBelow(string $told, Dataset $dataset): bool
    {
        [$child, $field] = [...explode('.', $told, 2), ''];

        return ($dataset->children[$child]->fields[$field] ?? null)?->type === 'money';
    }

    /**
     * @param  array<string, array<string, mixed>>  $columns
     * @return list<string>
     */
    private function typesOf(Dataset $dataset, array $columns): array
    {
        return array_values(array_unique(array_map(static fn (string $key): string => $dataset->fields[$key]->type ?? '', array_keys(array_filter($columns, static fn (array $told): bool => isset($told['from']) || isset($told['in']) || isset($told['out']))))));
    }
}
