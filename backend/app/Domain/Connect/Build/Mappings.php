<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Connect\Files\Kinds\Kinds;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Field;

/**
 * Which field of a source is which field of a dataset, by how it is called, what stands in it and what was approved
 * before. Plain rules: the same places always give the same answer, and each says why and how sure it is.
 *
 * It proposes and nothing more. What an amount, a currency, a day, a state or an identity is taken from is written
 * into no description by it: {@see Lines} keeps those waiting for a person.
 */
final readonly class Mappings
{
    /** What the lists of children tend to be called. */
    private const CHILDREN = [
        'order_lines' => ['line_items', 'items', 'lines', 'products', 'order_lines', 'order_items'], 'order_reductions' => ['discounts', 'coupons', 'reductions'], 'return_lines' => ['refund_line_items', 'items', 'lines'],
        'parcel_events' => ['events', 'history', 'tracking', 'checkpoints', 'scans'], 'payout_items' => ['items', 'transactions', 'lines', 'entries'], 'supply_lines' => ['items', 'lines'], 'freight_lines' => ['items', 'lines'], 'freight_costs' => ['costs', 'charges'],
        'ledger_lines' => ['lines', 'entries'], 'ad_claims' => ['actions', 'conversions'],
    ];

    /** Which kinds of value can be read as which type, and by which word. The first kind fits best. */
    private const FITS = [
        'money' => ['amount' => 'money', 'number' => 'money'], 'moment' => ['moment' => null, 'unix' => 'moment:unix', 'ms' => 'moment:ms'], 'day' => ['day' => null, 'moment' => 'moment', 'unix' => 'moment:unix', 'ms' => 'moment:ms'],
        'currency' => ['currency' => null], 'flag' => ['flag' => null], 'integer' => ['number' => null], 'quantity' => ['number' => null, 'amount' => null], 'rate' => ['amount' => null, 'number' => null], 'decimal' => ['amount' => null, 'number' => null],
        'code' => ['text' => null, 'number' => null, 'currency' => null], 'key' => ['text' => null, 'number' => null, 'unix' => null, 'ms' => null, 'currency' => null], 'text' => ['text' => null, 'number' => null, 'address' => null, 'currency' => null], 'country' => ['text' => null],
        'one_of' => ['text' => null], 'person' => ['text' => null, 'number' => null],
    ];

    private const OF_EVERY_ROW = ['key' => 'key', 'seen_at' => 'moment'];

    private const NAMES_OF_THESE = ['key' => ['id', 'uuid', 'uid', 'number', 'reference'], 'seen_at' => ['updated at', 'changed at', 'modified at', 'date modified', 'last updated', 'updated', 'modified', 'updated on', 'last modified', 'date updated']];

    /** @var array<string, array<string, true>> by the name of a field at a source, what it was approved as before */
    private array $before;

    /** @param  array<string, array<string, true>>  $before */
    public function __construct(array $before = [])
    {
        $this->before = $before;
    }

    /**
     * What the descriptions in force read from which name.
     *
     * @param  iterable<array<string, mixed>>  $manifests
     */
    public static function after(iterable $manifests): self
    {
        $before = [];

        foreach ($manifests as $told) {
            foreach ((array) ($told['datasets'] ?? []) as $dataset => $one) {
                foreach ([[$dataset, $one['map'] ?? []], ...array_map(static fn (string $child): array => [$child, $one['with'][$child]['map'] ?? []], array_keys((array) ($one['with'] ?? [])))] as [$of, $map]) {
                    foreach ((array) $map as $field => $its) {
                        $place = is_array($its) ? ($its[0] ?? null) : $its;
                        is_string($place) && $before[$of.'|'.self::words($place)][(string) $field] = true;
                    }
                }
            }
        }

        return new self($before);
    }

    /**
     * @param  array<string, Leaf>  $leaves  the places of one row
     * @param  string  $by  who proposes: `rules`, `description`, `pages`
     * @return list<array<string, mixed>> lines for {@see Lines}
     */
    public function propose(Dataset $set, array $leaves, string $by = 'rules'): array
    {
        $lines = $this->fields($set, "datasets.{$set->key}.map", array_filter($leaves, static fn (Leaf $one): bool => ! str_contains($one->place, '[*]')), $by);

        foreach ($set->children as $child => $its) {
            $rows = array_find($leaves, static fn (Leaf $one): bool => $one->kind === 'list' && ! str_contains($one->place, '[*]') && in_array(strtolower(self::snake($one->name())), self::CHILDREN[$child] ?? [$child], true));

            if ($rows === null) {
                continue;
            }

            $within = [];

            foreach ($leaves as $one) {
                if (str_starts_with($one->place, $rows->place.'[*].') && ! str_contains(substr($one->place, strlen($rows->place) + 4), '[*]')) {
                    $place = substr($one->place, strlen($rows->place) + 4);
                    $within[$place] = new Leaf($place, $one->kind, $one->example, $one->words, $one->source, $one->says);
                }
            }

            $found = $this->fields($its, "datasets.{$set->key}.with.{$child}.map", $within, $by, isAChild: true);

            if ($found !== []) {
                array_push($lines, Lines::line("datasets.{$set->key}.with.{$child}.rows", $rows->place, 'called_so', Lines::LIKELY, $by, $rows->says, $rows->source), ...$found);
            }
        }

        return $lines;
    }

    /** @param  array<string, Leaf>  $leaves  @return list<array<string, mixed>> */
    private function fields(Dataset $set, string $at, array $leaves, string $by, bool $isAChild = false): array
    {
        [$lines, $hasMoney, $hasCurrency] = [[], false, false];

        foreach ([...($isAChild ? ['key' => 'key'] : self::OF_EVERY_ROW), ...array_map(static fn (Field $one): string => $one->type, $set->fields)] as $field => $type) {
            [$leaf, $because, $sure] = $this->bestFor($set, (string) $field, $type, $leaves);

            if ($leaf === null) {
                // A child without a number of its own is counted in its parent.
                $isAChild && $field === 'key' && $lines[] = Lines::line("{$at}.key", ['nth'], 'has_no_number', Lines::LIKELY, $by, type: 'key');

                continue;
            }

            $hasMoney = $hasMoney || $type === 'money';
            $hasCurrency = $hasCurrency || $field === 'currency';
            // A whole number for an amount may be in the smallest unit of its currency, and nothing in the number says so.
            [$because, $sure] = $type === 'money' && $leaf->kind === 'number' ? ['unit_not_told', Lines::GUESSED] : [$because, $sure];
            $lines[] = Lines::line("{$at}.{$field}", $this->told($set, (string) $field, $type, $leaf), $because, $sure, $by, $leaf->says, $leaf->source, $type);
        }

        if ($hasMoney && ! $hasCurrency && isset($set->fields['currency'])) {
            $lines[] = Lines::line("{$at}.currency", ['source'], 'no_currency_told', Lines::GUESSED, $by, type: 'currency');
        }

        return $lines;
    }

    /** @param  array<string, Leaf>  $leaves  @return array{0: ?Leaf, 1: string, 2: string} */
    private function bestFor(Dataset $set, string $field, string $type, array $leaves): array
    {
        $names = array_map(self::words(...), [$field, ...(self::NAMES_OF_THESE[$field] ?? Kinds::names($field))]);
        [$best, $points, $because] = [null, 0, 'called_so'];

        foreach ($leaves as $leaf) {
            $kinds = self::FITS[$type] ?? [];

            if (! array_key_exists($leaf->kind, $kinds) && $leaf->kind !== 'nothing') {
                continue;
            }

            $whole = self::words($leaf->place);
            $last = self::words($leaf->name());
            $isBefore = isset($this->before["{$set->key}|{$whole}"][$field]);
            $its = match (true) {
                $isBefore => 100,
                $whole === self::words($field) => 60,
                in_array($whole, $names, true) => 50 - 2 * (int) array_search($whole, $names, true),
                in_array($last, $names, true) => 25 - (int) array_search($last, $names, true) - 4 * substr_count($leaf->place, '.'),
                default => 0,
            };
            // A place that was empty in every row may be anything.
            $its -= $leaf->kind === 'nothing' ? 20 : 2 * (int) array_search($leaf->kind, array_keys($kinds), true);

            if ($its > $points) {
                [$best, $points, $because] = [$leaf, $its, $isBefore ? 'approved_before' : 'called_so'];
            }
        }

        return [$best, $because, match (true) {
            $points >= 100 => Lines::SURE, $points >= 40 => Lines::LIKELY, default => Lines::GUESSED
        }];
    }

    private function told(Dataset $set, string $field, string $type, Leaf $leaf): mixed
    {
        $as = self::FITS[$type][$leaf->kind] ?? null;

        return match ($type) {
            'money' => [$leaf->place, 'money'],
            'person' => [$leaf->place, 'person:customer'],
            'one_of' => [$leaf->place, 'one_of' => self::wordsFor($set, $field, $leaf), ...(in_array('unknown', $set->fields[$field]->words, true) ? ['else' => 'unknown'] : [])],
            default => $as === null ? $leaf->place : [$leaf->place, $as],
        };
    }

    /**
     * Their words to ours, those a list of ours knows. A word of theirs that is in none is left out: it comes in as
     * `unknown` and is told, which is better than a guess.
     *
     * @return array<string, string>
     */
    private static function wordsFor(Dataset $set, string $field, Leaf $leaf): array
    {
        $ours = $set->fields[$field]->words;
        $known = [];

        foreach (Kinds::wordsOf($set->key, $field) as $theirs => $word) {
            $known[self::words((string) $theirs)] = (string) $word;
        }

        $theirs = $leaf->words !== [] ? $leaf->words : array_values(array_unique([...$ours, ...array_filter([$leaf->example])]));
        $told = [];

        foreach ($theirs as $one) {
            $word = in_array($one, $ours, true) ? $one : ($known[self::words($one)] ?? null);
            $word === null || $word === 'unknown' || $told[$one] = $word;
        }

        return $told === [] ? array_combine($ours, $ours) : $told;
    }

    /** A name as words: `updatedAt`, `updated_at` and `order.updated-at` differ only in how they are written. */
    public static function words(string $name): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(self::snake($name))));
    }

    private static function snake(string $name): string
    {
        return (string) preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $name);
    }
}
