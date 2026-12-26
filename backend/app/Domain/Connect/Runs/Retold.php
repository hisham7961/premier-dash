<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Connect\Manifest\FieldTold;
use App\Domain\Connect\Manifest\Reads;
use App\Domain\Connect\Reading\SmallestUnit;
use App\Domain\Connect\Reading\Unread;
use App\Domain\Connect\Reading\Words;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Intake\Persons;
use App\Models\ConnectSource;
use Brick\Math\BigDecimal;

/**
 * What one state says when it is read by a corrected reader, without asking the provider again.
 *
 * What a source sent is not kept, only the declared fields. So a field whose reading changed is worked out from what
 * was kept of its place: the same place taken as it stood, an amount put back into the unit it came in, a word of ours
 * that stands for one of theirs alone. What cannot be told from that stays as it was, and is counted by its name.
 */
final class Retold
{
    /** @var array<string, int> by field */
    private array $left = [];

    private readonly Words $words;

    public function __construct(private readonly Reads $before, private readonly Reads $now, private readonly ConnectSource $source, Persons $persons)
    {
        $this->words = new Words($persons, (int) $source->legal_entity_id, Rhythm::zone($now, $source));
    }

    /** @return array<string, int> what could not be told anew, by field, and in how many states */
    public function left(): array
    {
        return $this->left;
    }

    /** Whether the two read anything differently. */
    public function isTheSame(): bool
    {
        return $this->before->map === $this->now->map && $this->before->with === $this->now->with;
    }

    /**
     * @param  array<string, mixed>  $body  as it was kept: the fields, and its parts by name
     * @return array{0: array<string, mixed>, 1: array<string, list<array<string, mixed>>>} the fields and the parts
     *
     * @throws Unread
     */
    public function of(array $body): array
    {
        $set = $this->now->dataset();
        $parts = array_intersect_key($body, $set->children);
        $values = $this->fields($set, '', $this->before->map, $this->now->map, array_diff_key($body, $set->children), null);

        foreach ($parts as $name => $rows) {
            $parts[$name] = array_map(fn (array $row): array => ['key' => $row['key']] + $this->fields($set->children[$name], $name.'.', (array) ($this->before->with[$name]['map'] ?? []), (array) ($this->now->with[$name]['map'] ?? []), $row, $values['currency'] ?? null), $rows);
        }

        return [$values, $parts];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $now
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function fields(Dataset $set, string $of, array $before, array $now, array $values, ?string $currency): array
    {
        $new = $values;

        foreach (array_intersect_key($now, $set->fields) as $key => $told) {
            if (($before[$key] ?? null) === $told) {
                continue;
            }

            $its = FieldTold::read($set->fields[$key], $told);
            $given = match (true) {
                $its->from === FieldTold::SOURCE => [$this->source->currency],
                $its->from === 'is' => [$its->what],
                $its->from === FieldTold::PLACE => $this->given($set, $before, $values, (string) $its->what, $values['currency'] ?? $currency),
                default => null,
            };

            if ($given === null) {
                $this->left[$of.$key] = ($this->left[$of.$key] ?? 0) + 1;

                continue;
            }

            try {
                $money = $new[$its->currencyField] ?? $currency ?? $this->source->currency;
                $new[$key] = $given[0] === null ? null : $this->words->read($its, $given[0], is_string($money) ? $money : null);
            } catch (Unread $unread) {
                throw new Unread($unread->why, $of.$key);
            }
        }

        return $new;
    }

    /**
     * What stood at a place, by any field that was read from it and can be turned back.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $values
     * @return ?array{0: mixed}
     */
    private function given(Dataset $set, array $before, array $values, string $place, ?string $currency): ?array
    {
        $found = null;

        foreach (array_intersect_key($before, $set->fields) as $key => $told) {
            $its = FieldTold::read($set->fields[$key], $told);

            if ($its->from !== FieldTold::PLACE || $its->what !== $place || ! array_key_exists($key, $values)) {
                continue;
            }

            $back = self::back($its, $values[$key], $values[$its->currencyField] ?? $currency ?? $this->source->currency);

            // One that was taken as it stood says more than one that was turned into a word of ours.
            if ($back !== null && ($found === null || $its->words === null)) {
                $found = $back;
            }
        }

        return $found;
    }

    /** @return ?array{0: mixed} the value as it came, or null where it cannot be told any more */
    private static function back(FieldTold $told, mixed $value, ?string $currency): ?array
    {
        if ($value === null) {
            return [null];
        }

        if ($told->last !== null || ! is_scalar($value)) {
            return null;
        }

        if ($told->words !== null) {
            $theirs = array_keys($told->words, is_bool($value) ? ($value ? '1' : '0') : (string) $value, true);

            return count($theirs) === 1 && $told->else !== (string) $value ? [(string) $theirs[0]] : null;
        }

        if ($told->isTurned) {
            $value = (string) BigDecimal::of((string) $value)->negated();
        }

        return match ($told->as) {
            'text', 'code', 'integer', 'decimal', 'flag', 'currency', 'country' => [$value],
            'moment', 'day' => $told->param === null ? [$value] : null,
            'money' => match ($told->param) {
                null => [$value],
                'minor' => $currency === null ? null : [self::moved((string) $value, SmallestUnit::places($currency))],
                '100' => [self::moved((string) $value, 2)],
                'micro' => [self::moved((string) $value, 6)],
                default => null,
            },
            default => null,
        };
    }

    private static function moved(string $amount, int $places): string
    {
        return (string) BigDecimal::of($amount)->withPointMovedRight($places)->strippedOfTrailingZeros();
    }
}
