<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Shapes;

use App\Domain\Connect\Files\Found;
use App\Domain\Connect\Files\Kinds\Kinds;
use App\Domain\Connect\Files\Table;
use App\Domain\Connect\Files\Unwelcome;
use App\Domain\Connect\Files\Written\Amounts;
use App\Domain\Connect\Files\Written\Digits;
use App\Domain\Connect\Reading\LongKey;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Datasets\Field;
use App\Domain\Support\Tables\TableFile;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Generator;

/**
 * The lines of a table turned into rows of a dataset, by its shape.
 *
 * A line that cannot be read is told with its reason and holds up none of the others. Where several lines belong to one
 * thing (an order, a payout), they are put together by its number, and one of them that cannot be read holds back the
 * whole of it: half of a settlement is not a settlement.
 */
final class Shaper
{
    /** So many lines are held at once where they belong together. */
    public const MOST_TOGETHER = 50_000;

    private readonly Dataset $dataset;

    /** @var array<string, int|true> what was met already */
    private array $met = [];

    /** @var array<string, array<string, string>> by child and field, the words of a table as they are compared => ours */
    private array $words = [];

    /** @var array<string, array<string, list<string>>> the headings each field is read from, by which columns they are and by field */
    private array $headings = [];

    /** @var array<string, array{0: mixed, 1: ?string}> what the shape itself says of every line, by field and by what it says */
    private array $fixed = [];

    /** The currency of what the parts belong to, for those that have no place for one of their own. */
    private ?string $above = null;

    /**
     * @param  array<string, string>  $given  what a person said for this file, by field
     * @param  ?string  $currency  that of the source, where neither a column nor the shape says one
     * @param  ?CarbonImmutable  $madeAt  the moment the table is true of, where it is known
     */
    public function __construct(private readonly Shape $shape, private readonly Cells $cells, private readonly array $given = [], private readonly ?string $currency = null, private readonly ?CarbonImmutable $madeAt = null)
    {
        $this->dataset = Datasets::get($shape->dataset);
    }

    /**
     * @param  iterable<int, array<string, string>>  $lines
     * @return Generator<int, Found>
     */
    public function rows(iterable $lines): Generator
    {
        if ($this->shape->children !== []) {
            yield from $this->together($lines);

            return;
        }

        foreach ($lines as $line => $cells) {
            try {
                self::isWhole($cells);
                $values = $this->values($this->dataset, $this->shape->columns, $cells, '');
                [$key, $otherwise] = $this->keyOf($values, $cells);

                yield Found::row($this->dataset->key, $line, new Row($key, $this->madeAt, $values + $this->empties('', $this->shape->columns, $cells)), $otherwise);
            } catch (Unreadable $why) {
                yield Found::unread($this->dataset->key, $line, $why->why, $why->field);
            }
        }
    }

    /**
     * @param  iterable<int, array<string, string>>  $lines
     * @return Generator<int, Found>
     */
    private function together(iterable $lines): Generator
    {
        /** @var array<string, array{line: int, values: array<string, mixed>, children: array<string, list<array<string, mixed>>>, broken: ?array{int, Unreadable}}> $whole */
        $whole = [];
        $held = 0;

        foreach ($lines as $line => $cells) {
            $key = null;

            try {
                $key = $this->numberOf($cells);
                $whole[$key] ??= ['line' => $line, 'values' => [], 'empty' => [], 'children' => [], 'broken' => null];
                self::isWhole($cells);
                $values = $this->values($this->dataset, array_filter($this->shape->columns, static fn (array $told): bool => ! isset($told['sum'])), $cells, '', mayMiss: true);

                foreach ($values as $field => $value) {
                    // What belongs to the whole stands on its first line, or on each of them the same.
                    if (($whole[$key]['values'][$field] ?? $value) !== $value) {
                        throw new Unreadable('lines_differ', $field);
                    }

                    $whole[$key]['values'][$field] = $value;
                }

                $whole[$key]['empty'] += $this->empties('', $this->shape->columns, $cells);
                $this->above = $whole[$key]['values']['currency'] ?? $this->shape->currency ?? $this->currency;

                foreach ($this->shape->children as $at => $child) {
                    if ($this->isATotal($child, $cells, $whole[$key]['children'][$child['dataset']] ?? [])) {
                        break;
                    }

                    $its = $this->childOf($child, $cells, $at);

                    if ($its !== null) {
                        $before = ($this->met["{$key}/{$at}/{$its['key']}"] = ($this->met["{$key}/{$at}/{$its['key']}"] ?? 0) + 1);
                        $whole[$key]['children'][$child['dataset']][] = [...$its, 'key' => $before === 1 ? $its['key'] : "{$its['key']}#{$before}"];
                        $held++;
                    }
                }
            } catch (Unreadable $why) {
                yield Found::unread($this->dataset->key, $line, $why->why, $why->field);

                if ($key !== null) {
                    $whole[$key]['broken'] ??= [$line, $why];
                }
            }

            if ($held > self::MOST_TOGETHER) {
                yield Found::unread($this->dataset->key, $line, 'too_much_belongs_together');

                return;
            }
        }

        foreach ($whole as $key => $one) {
            try {
                if ($one['broken'] !== null) {
                    throw new Unreadable('a_line_of_it_is_unreadable');
                }

                $values = $this->sums($one['values'], $one['children']);

                foreach ($this->dataset->required() as $field) {
                    $values[$field] ?? throw new Unreadable('nothing_there', $field);
                }

                yield Found::row($this->dataset->key, $one['line'], new Row((string) $key, null, $values + $one['empty'], $one['children']));
            } catch (Unreadable $why) {
                yield Found::unread($this->dataset->key, $one['line'], $why->why, $why->field);
            }
        }
    }

    /**
     * Where a column says what each line is, the line that says neither that nor whom it is about adds up the ones above
     * it. It has to fit them: a total that does not is a line that is missing.
     *
     * @param  array{dataset: string, columns: array<string, array<string, mixed>>}  $child
     * @param  array<string, string>  $cells
     * @param  list<array<string, mixed>>  $above
     */
    private function isATotal(array $child, array $cells, array $above): bool
    {
        $columns = $child['columns'];

        if (! isset($columns['kind']['from']) || $this->said($columns['kind'], $cells) !== '' || array_any(['for_key', 'order_number'], fn (string $name): bool => $this->said($columns[$name] ?? [], $cells) !== '')) {
            return false;
        }

        $of = isset($columns['net']['from']) ? 'net' : 'amount';

        if ($this->said($columns[$of] ?? [], $cells) === '') {
            return false;
        }

        [$told] = $this->value($this->dataset->children[$child['dataset']]->fields[$of], array_diff_key($columns[$of], ['plus' => true]), $cells, $child['dataset'].'.');
        $sum = array_reduce($above, static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus($one[$of] ?? 0), BigDecimal::zero());

        return $above !== [] && $sum->isEqualTo((string) $told) ? true : throw new Unreadable('total_does_not_fit', $child['dataset'].'.'.$of);
    }

    /**
     * @param  array{dataset: string, columns: array<string, array<string, mixed>>}  $child
     * @param  array<string, string>  $cells
     * @return ?array<string, mixed> null where this line has nothing of it
     */
    private function childOf(array $child, array $cells, int $at): ?array
    {
        $dataset = $this->dataset->children[$child['dataset']];
        $says = false;

        foreach ($child['columns'] as $told) {
            $says = $says || (isset($told['from']) && $this->said($told, $cells) !== '' && ($told['names'] ?? false) !== true);
        }

        // A cost that a sheet has a column for and this line has not is none. A nought that is written there is one.
        if (! $says || $this->isMissing($dataset, $child['columns'], $cells)) {
            return null;
        }

        $values = $this->values($dataset, $child['columns'], $cells, $child['dataset'].'.');

        // What is about nothing is not about a payment either.
        if (isset($child['columns']['for_key']['from'], $child['columns']['for_kind']['is']) && ! isset($values['for_key'])) {
            unset($values['for_kind']);
        }

        $names = array_filter(array_intersect_key($values, array_flip(['kind', 'for_key', 'sku', 'product_key', 'action'])), static fn (mixed $one): bool => $one !== null);

        return [...$this->empties((string) $at, $child['columns'], $cells), ...$values, 'key' => mb_substr($names === [] ? (string) $at : implode(':', $names), 0, 180)];
    }

    /**
     * Fields that have a column here with nothing in it. The file says that they are not known, which is more than having
     * no column for them.
     *
     * @param  string  $of  which columns these are: those of the whole, or of one of its parts by its place
     * @param  array<string, array<string, mixed>>  $columns
     * @param  array<string, string>  $cells
     * @return array<string, null>
     */
    private function empties(string $of, array $columns, array $cells): array
    {
        $empty = [];

        foreach ($this->headings[$of] ??= array_map(static fn (array $told): array => [...(array) ($told['from'] ?? []), ...array_filter([$told['in'] ?? null, $told['out'] ?? null])], $columns) as $field => $headings) {
            foreach ($headings as $heading) {
                if (array_key_exists($heading, $cells)) {
                    $empty[$field] = null;

                    break;
                }
            }
        }

        return $empty;
    }

    /**
     * @param  array<string, array<string, mixed>>  $columns
     * @param  array<string, string>  $cells
     */
    private function isMissing(Dataset $dataset, array $columns, array $cells): bool
    {
        return array_any(['amount', 'quantity'], fn (string $field): bool => ($dataset->fields[$field]->isRequired ?? false) && isset($columns[$field]['from']) && $this->said($columns[$field], $cells) === '');
    }

    /**
     * @param  array<string, array<string, mixed>>  $columns
     * @param  array<string, string>  $cells
     * @return array<string, mixed>
     */
    private function values(Dataset $dataset, array $columns, array $cells, string $before, bool $mayMiss = false): array
    {
        $values = [];
        $beside = null;

        foreach ($columns as $key => $told) {
            $field = $dataset->fields[$key];
            [$value, $currency] = $this->value($field, $told, $cells, $before);

            if ($value !== null) {
                $values[$key] = $value;
            }

            if ($currency !== null) {
                $beside = match (true) {
                    // A sign that several use says less than three letters, and goes with some of them.
                    $beside === null, Amounts::goesWith($beside, $currency) => $currency,
                    Amounts::goesWith($currency, $beside) => $beside,
                    default => throw new Unreadable('two_currencies', $before.$key),
                };
            }
        }

        if (isset($dataset->fields['currency'])) {
            $said = $values['currency'] ?? null;

            $currency = $said ?? ($beside === null || Amounts::isOpen($beside) ? null : $beside) ?? $this->shape->currency ?? $this->currency;

            if ($currency !== null && $beside !== null && ! Amounts::goesWith($beside, $currency)) {
                throw new Unreadable('two_currencies', $before.'currency');
            }

            $currency === null || $values['currency'] = $currency;

            if ($currency === null && $dataset->fields['currency']->isRequired) {
                throw new Unreadable('currency_unknown', $before.'currency');
            }
        } elseif ($beside !== null && ($this->above === null || ! Amounts::goesWith($beside, $this->above))) {
            throw new Unreadable($this->above === null ? 'currency_unknown' : 'two_currencies', $before === '' ? $this->dataset->key : rtrim($before, '.'));
        }

        if (! $mayMiss) {
            foreach ($dataset->required() as $field) {
                $values[$field] ?? throw new Unreadable('nothing_there', $before.$field);
            }
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $told
     * @param  array<string, string>  $cells
     * @return array{0: mixed, 1: ?string}
     */
    private function value(Field $field, array $told, array $cells, string $before): array
    {
        try {
            if (array_key_exists('is', $told)) {
                // Two costs of one shipment are told by the same field, each with a word of its own.
                return $this->fixed[$before.$field->key.'='.json_encode($told['is'])] ??= $this->fixed($field, $told['is']);
            }

            if (($told['asked'] ?? false) === true) {
                return $this->fixed($field, $this->given[$field->key] ?? throw new Unreadable('not_told', $field->key));
            }

            if (isset($told['in']) || isset($told['out'])) {
                return $this->eitherWay($field, trim($cells[$told['in'] ?? ''] ?? ''), trim($cells[$told['out'] ?? ''] ?? ''));
            }

            $said = $this->said($told, $cells);

            if ($field->type === 'one_of' && $said !== '') {
                $plain = TableFile::plain($said);
                $ours = $this->ours($before.$field->key, $told)[$plain] ?? Kinds::wordsOf($before === '' ? $this->dataset->key : rtrim($before, '.'), $field->key)[$plain] ?? null;

                if ($ours === null && isset($told['else'])) {
                    $ours = in_array(str_replace([' ', '-'], '_', mb_strtolower($said)), $field->words, true) ? null : $told['else'];
                }

                $said = $ours ?? $said;
            }

            // Where a line is about no payment, some write a number of noughts.
            if ($field->key === 'for_key' && preg_match('/^[0-]{8,}$/', $said) === 1) {
                $said = '';
            }

            if (isset($told['last'])) {
                $said = mb_substr((string) preg_replace('/\D/', '', Digits::of($said)), -(int) $told['last']);
            }

            [$value, $currency] = $this->cells->read($field, $said);

            if (isset($told['plus']) && is_string($value) && is_numeric($value)) {
                [$more] = $this->cells->read($field, trim($cells[$told['plus']] ?? ''));
                $value = is_string($more) && is_numeric($more) ? (string) BigDecimal::of($value)->plus($more) : $value;
            }

            return [($told['minus'] ?? false) === true && is_string($value) && is_numeric($value) ? (string) BigDecimal::of($value)->negated() : $value, $currency];
        } catch (Unreadable $why) {
            throw $before === '' ? $why : new Unreadable($why->why, $before.$why->field);
        }
    }

    /** What somebody typed is written our way: days with the year first, amounts with a point. */
    private function fixed(Field $field, mixed $is): array
    {
        return is_bool($is) ? [$is, null] : (new Cells('ymd', 'point', $this->shape->zone ?? 'UTC', static fn (string $said): string => throw new Unreadable('not_from_a_table')))->read($field, (string) $is);
    }

    /** Two columns, one for what came in and one for what went out. Both filled is no movement anybody can read. */
    private function eitherWay(Field $field, string $in, string $out): array
    {
        [$came, $one] = $in === '' ? [null, null] : $this->cells->read($field, $in);
        [$went, $other] = $out === '' ? [null, null] : $this->cells->read($field, $out);
        $isNought = static fn (?string $amount): bool => $amount === null || BigDecimal::of($amount)->isZero();

        return match (true) {
            $came === null && $went === null => [null, null],
            $isNought($went) => [$came ?? '0', $one ?? $other],
            // Some banks write what went out with a minus in its own column, and mean the same.
            $isNought($came) => [(string) BigDecimal::of((string) $went)->abs()->negated(), $other ?? $one],
            default => throw new Unreadable('on_both_sides', $field->key),
        };
    }

    /**
     * @param  array<string, mixed>  $told
     * @param  array<string, string>  $cells
     */
    private function said(array $told, array $cells): string
    {
        foreach ((array) ($told['from'] ?? []) as $heading) {
            if (trim($cells[$heading] ?? '') !== '') {
                return trim($cells[$heading]);
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $told
     * @return array<string, string>
     */
    private function ours(string $field, array $told): array
    {
        if (! isset($this->words[$field])) {
            $this->words[$field] = [];

            foreach (is_array($told['words'] ?? null) ? $told['words'] : [] as $theirs => $ours) {
                $this->words[$field][TableFile::plain((string) $theirs)] = (string) $ours;
            }
        }

        return $this->words[$field];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, list<array<string, mixed>>>  $children
     * @return array<string, mixed>
     */
    private function sums(array $values, array $children): array
    {
        foreach ($this->shape->columns as $key => $told) {
            if (! isset($told['sum'])) {
                continue;
            }

            [$child, $field] = explode('.', $told['sum'], 2);
            $sum = BigDecimal::zero();

            foreach ($children[$child] ?? [] as $line) {
                if (isset($told['of']) && ($line['kind'] ?? null) !== $told['of']) {
                    continue;
                }

                if (! isset($line[$field]) || ($line['currency'] ?? $values['currency'] ?? null) !== ($values['currency'] ?? $line['currency'] ?? null)) {
                    throw new Unreadable(isset($line[$field]) ? 'two_currencies' : 'nothing_there', $told['sum']);
                }

                $sum = $sum->plus((string) $line[$field]);
            }

            $values[$key] = (string) (($told['minus'] ?? false) === true ? $sum->negated() : $sum);
        }

        return $values;
    }

    /** @param  array<string, string>  $cells */
    private function numberOf(array $cells): string
    {
        if (($this->shape->key['asked'] ?? false) === true) {
            return ($this->given['key'] ?? '') !== '' ? mb_substr(trim($this->given['key']), 0, 191) : throw new Unreadable('not_told', 'key');
        }

        $parts = array_map(fn (string $heading): string => $this->partOf($heading, $cells), (array) ($this->shape->key['from'] ?? []));

        if (implode('', $parts) === '') {
            throw new Unreadable('nothing_there', 'key');
        }

        $key = LongKey::of($parts);

        return match (true) {
            preg_match('/^\d(?:\.\d+)?[eE]\+?\d+$/', $key) === 1 => throw new Unreadable('number_lost_its_digits', 'key'),
            mb_strlen($key) > LongKey::MOST => throw new Unreadable('too_long', 'key'),
            $this->dataset->key !== 'movements' && ! Unwelcome::isACard($key) && Unwelcome::without($key) !== $key => throw new Unreadable('card_number', 'key'),
            default => $key,
        };
    }

    /**
     * What a column adds to a number. The same day is the same, however the next file writes it.
     *
     * @param  array<string, string>  $cells
     */
    private function partOf(string $heading, array $cells): string
    {
        $day = $this->shape->columns['on_day'] ?? [];
        $isTheDay = count((array) ($this->shape->key['from'] ?? [])) > 1 && ($day['from'] ?? null) === [$heading] && $this->dataset->fields['on_day']->type === 'day';
        $said = $isTheDay ? $this->value($this->dataset->fields['on_day'], $day, $cells, '')[0] : null;

        return is_string($said) ? $said : trim($cells[$heading] ?? '');
    }

    /**
     * The number the table gives a row, or one made of what it says.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, string>  $cells
     * @return array{0: string, 1: ?string} and the number a movement has where another one has its number too
     */
    private function keyOf(array $values, array $cells): array
    {
        $key = $this->shape->key === null ? null : $this->numberOf($cells);

        // One that holds the number of a card is none.
        if ($key !== null && ($this->dataset->key !== 'movements' || Unwelcome::without($key) === $key)) {
            $mark = hash('xxh128', $key, true);

            if (isset($this->met[$mark])) {
                throw new Unreadable('twice_in_the_file', 'key');
            }

            $this->met[$mark] = true;

            return [$key, $this->dataset->key === 'movements' ? MadeKey::apart($key, $values) : null];
        }

        $made = MadeKey::of($this->dataset->key, $values);
        $mark = hash('xxh128', $made, true);
        $place = $this->met[$mark] = ($this->met[$mark] ?? 0) + 1;

        if ($place > 1 && ! in_array($this->dataset->key, Shape::MAY_REPEAT, true)) {
            throw new Unreadable('twice_in_the_file', 'key');
        }

        return [MadeKey::placed($made, $place), null];
    }

    /**
     * A line with more cells than there are columns was cut in the wrong places, and nobody knows where.
     *
     * @param  array<string, string>  $cells
     */
    private static function isWhole(array $cells): void
    {
        isset($cells[Table::WRONG]) && throw new Unreadable($cells[Table::WRONG]);
    }
}
