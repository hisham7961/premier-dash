<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Shapes;

use App\Domain\Connect\Files\Kinds\Kind;
use App\Domain\Connect\Files\Kinds\Kinds;
use App\Domain\Connect\Files\Unwelcome;
use App\Domain\Connect\Files\Written\Amounts;
use App\Domain\Connect\Files\Written\WrittenDays;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Datasets\Field;
use App\Domain\Support\Tables\TableFile;

/**
 * What the columns of a table most likely mean, by what they are called and how their cells are written. Plain rules,
 * and only a proposal: a person confirms it, and what the rules cannot settle is left open and said.
 */
final class Proposal
{
    private const NUMBERS = ['money', 'rate', 'quantity', 'decimal'];

    /** @var array<string, string> the name of a column as it is compared => as it stands there */
    private array $there = [];

    /** @var list<string> columns nothing is ever read from */
    private array $leftOut = [];

    /**
     * @param  list<string>  $headings
     * @param  list<array<string, string>>  $sample  the first lines of the table
     */
    public function __construct(private readonly array $headings, private readonly array $sample)
    {
        foreach ($headings as $heading) {
            if (Unwelcome::byItsHeading($heading) || $this->holdsCards($heading)) {
                $this->leftOut[] = $heading;
            } else {
                $this->there[TableFile::plain($heading)] ??= $heading;
            }
        }
    }

    /** @return list<string> */
    public function leftOut(): array
    {
        return $this->leftOut;
    }

    /** The kind whose columns this table has most of. Null where none of the prepared ones has all it needs. */
    public function likeliest(): ?Kind
    {
        $best = null;
        $most = 0;

        foreach (Kinds::all() as $kind) {
            if (! $kind->isPrepared) {
                continue;
            }

            $shape = $this->for($kind);

            // How its days and amounts are written may still be open. What it cannot do without may not.
            if (array_diff($shape->problems(), ['days_not_settled', 'amounts_not_settled']) !== [] || array_diff($kind->needs, array_keys($shape->columns)) !== []) {
                continue;
            }

            $fits = count($shape->used());

            if ($fits > $most && $fits >= 3) {
                [$best, $most] = [$kind, $fits];
            }
        }

        return $best;
    }

    public function for(Kind $kind, ?int $headingsAt = null, ?int $sheet = null, ?string $letters = null): Shape
    {
        $dataset = Datasets::get($kind->dataset);
        $used = [];
        $columns = [];
        $key = null;

        if ($kind->number !== null && $kind->number !== Kind::TOGETHER) {
            $heading = $this->named([...Kinds::numbers($kind->number === 'line'), ...Kinds::names($kind->number === 'line' ? 'key' : $kind->number)], $used);
            $key = match (true) {
                $heading !== null => ['from' => [$heading]],
                in_array('key', $kind->asks, true) => ['asked' => true],
                default => null,
            };
        }

        foreach (array_keys($kind->columns) as $name) {
            $its = $used;
            $told = $this->column($dataset, $dataset->fields[$name], Kinds::names($name), $its);

            // What a kind is taken for is only said otherwise by words that are known. Lines that belong together often
            // have a state of their own, which is not that of the whole.
            if ($told !== null && isset($kind->fixed[$name]) && $kind->children !== [] && $dataset->fields[$name]->type === 'one_of' && ! isset($told['words'])) {
                $told = null;
            } else {
                $used = $its;
            }

            if ($told !== null && isset($kind->fixed[$name]) && Kinds::wordsOf($dataset->key, $name) !== []) {
                unset($told['else']);
            }

            if ($told !== null) {
                $columns[$name] = $told;
            } elseif (in_array($name, $kind->asks, true)) {
                $columns[$name] = ['asked' => true];
            }
        }

        foreach ($kind->fixed as $name => $is) {
            $columns[$name] ??= ['is' => $is];
        }

        if ($kind->number === Kind::TOGETHER) {
            $said = array_filter(array_map(static fn (string $name): ?string => $columns[$name]['from'][0] ?? null, Shape::NATURAL[$kind->dataset]));
            $key = $said === [] ? null : ['from' => array_values($said)];
        }

        $children = [];

        foreach ($kind->children as $child) {
            $below = $dataset->children[$child['dataset']];
            $its = [];
            $own = [];

            foreach ($child['columns'] as $name => $of) {
                $taken = ($of[2]['again'] ?? false) === true ? [] : $own;
                $told = $this->column($below, $below->fields[$name], array_map(TableFile::plain(...), $of[0]), $taken);
                $own += $taken;

                if ($told !== null) {
                    $its[$name] = isset($told['from']) && isset($of[2]) ? $this->alsoSaid($told, $of[2]) : $told;
                }
            }

            // The heading says what the number under it is one of.
            $is = $child['about'][TableFile::plain($its['for_key']['from'][0] ?? '')] ?? null;
            $child['fixed'] = $is === null ? $child['fixed'] : ['for_kind' => $is] + $child['fixed'];

            // A child is there where its own required columns are; a table without duty has no duty.
            if ($its !== [] && array_diff($below->required(), array_keys($its), array_keys($child['fixed']), ['currency']) === []) {
                $children[] = ['dataset' => $child['dataset'], 'columns' => [...array_map(static fn (mixed $is): array => ['is' => $is], $child['fixed']), ...$its]];
            }
        }

        foreach ($kind->sums as $name => $of) {
            $of = is_array($of) ? $of : ['sum' => $of];
            [$part, $field] = explode('.', $of['sum']);

            if (! isset($columns[$name]) && array_any($children, static fn (array $child): bool => isset($child['columns'][$field]) && $child['dataset'] === $part && (! isset($of['of']) || ($child['columns']['kind']['is'] ?? null) === $of['of']))) {
                $columns[$name] = $of;
            }
        }

        $shape = new Shape($kind->dataset, $this->headings, $columns, $children, $key, null, null, null, null, $headingsAt, $sheet, $letters);

        return new Shape(...[...get_object_vars($shape), 'days' => $this->waysOf($shape, true), 'amounts' => $this->waysOf($shape, false)]);
    }

    /**
     * How the days or the amounts of the columns in use are written, where what stands there leaves only one way.
     *
     * @return list<string> the ways it could be
     */
    public function possible(Shape $shape, bool $areDays): array
    {
        $said = [];

        foreach (self::columnsOf($shape, $areDays) as $heading) {
            foreach ($this->sample as $cells) {
                $said[] = $cells[$heading] ?? '';
            }
        }

        $ways = $areDays ? WrittenDays::waysOf($said) : Amounts::waysOf($said);

        return $ways['asks'] || count($ways['fits']) !== 1 ? $ways['fits'] : [$ways['fits'][0]];
    }

    private function waysOf(Shape $shape, bool $areDays): ?string
    {
        $ways = $this->possible($shape, $areDays);

        return count($ways) === 1 ? $ways[0] : null;
    }

    /** @return list<string> the columns a shape reads days from, or amounts */
    public static function columnsOf(Shape $shape, bool $areDays): array
    {
        $types = $areDays ? ['day', 'moment'] : self::NUMBERS;
        $dataset = Datasets::get($shape->dataset);
        $found = [];

        foreach ([[$dataset, $shape->columns], ...array_map(static fn (array $child): array => [$dataset->children[$child['dataset']] ?? $dataset, $child['columns']], $shape->children)] as [$one, $columns]) {
            foreach ($columns as $field => $told) {
                if (in_array($one->fields[$field]->type ?? '', $types, true)) {
                    $found = [...$found, ...(array) ($told['from'] ?? []), ...array_filter([$told['plus'] ?? null, $told['in'] ?? null, $told['out'] ?? null])];
                }
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * @param  list<string>  $names
     * @param  array<string, true>  $used
     * @return array<string, mixed>|null
     */
    private function column(Dataset $dataset, Field $field, array $names, array &$used): ?array
    {
        // Two columns for what came and what went say more than a third that only repeats them without a sign.
        if ($dataset->key === 'movements' && $field->key === 'amount') {
            $sides = [$this->named(Kinds::names('in'), $used), $this->named(Kinds::names('out'), $used)];

            if ($sides[0] !== null && $sides[1] !== null) {
                return ['in' => $sides[0], 'out' => $sides[1]];
            }
        }

        $heading = $this->named($names, $used);

        if ($heading === null) {
            return null;
        }

        $told = ['from' => [$heading]];

        return $field->type === 'one_of' ? [...$told, ...$this->words($field, $dataset, $heading)] : $told;
    }

    /**
     * What a prepared kind knows beyond the name of a column: the words its providers write there, and where the same is
     * said on a line that leaves the column empty.
     *
     * @param  array<string, mixed>  $told
     * @param  array{words?: array<string, string>, or?: list<string>, plus?: list<string>, minus?: bool}  $more
     * @return array<string, mixed>
     */
    private function alsoSaid(array $told, array $more): array
    {
        $others = array_filter(array_map(fn (string $name): ?string => $this->there[TableFile::plain($name)] ?? null, $more['or'] ?? []));
        $told['from'] = array_values(array_unique([...$told['from'], ...$others]));

        $plus = array_filter(array_map(fn (string $name): ?string => $this->there[TableFile::plain($name)] ?? null, $more['plus'] ?? []));
        $told += [...($plus === [] ? [] : ['plus' => array_values($plus)[0]]), ...(($more['minus'] ?? false) === true ? ['minus' => true] : [])];

        return isset($more['words']) ? ['words' => [...$more['words'], ...$told['words'] ?? []]] + $told : $told;
    }

    /**
     * @param  list<string>  $names
     * @param  array<string, true>  $used
     */
    private function named(array $names, array &$used): ?string
    {
        foreach ($names as $name) {
            if (isset($this->there[$name]) && ! isset($used[$name])) {
                $used[$name] = true;

                return $this->there[$name];
            }
        }

        return null;
    }

    /** @return array{words?: array<string, string>, else?: string} which word of the table is which of ours */
    private function words(Field $field, Dataset $dataset, string $heading): array
    {
        $ours = Kinds::wordsOf($dataset->key, $field->key);

        foreach ($field->words as $word) {
            $ours[TableFile::plain(str_replace('_', ' ', $word))] = $word;

            foreach (['en', 'ar'] as $language) {
                $said = __("enterprise_facts.words.{$word}", locale: $language);
                is_string($said) && $ours[TableFile::plain($said)] ??= $word;
            }
        }

        $words = [];

        foreach (array_unique(array_filter(array_column($this->sample, $heading), static fn (string $said): bool => trim($said) !== '')) as $said) {
            $plain = TableFile::plain($said);
            isset($ours[$plain]) && count($words) < 60 && $words[mb_substr(trim($said), 0, 120)] = $ours[$plain];
        }

        $else = array_values(array_intersect(['unknown', 'other'], $field->words))[0] ?? null;

        return array_filter(['words' => $words, 'else' => $else], static fn (mixed $one): bool => $one !== null && $one !== []);
    }

    private function holdsCards(string $heading): bool
    {
        $cells = array_filter(array_column($this->sample, $heading), static fn (string $said): bool => trim($said) !== '');

        return Unwelcome::byItsCells(count(array_filter($cells, Unwelcome::isACard(...))), count($cells));
    }
}
