<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Intake;

use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\SourceScope;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Field;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reads a row strictly against its dataset. What is not an amount is refused and never becomes a nought; what was not
 * told is not there; what the dataset does not name is left out; an address or a telephone number inside a text is taken
 * out of it. What comes back holds no fraction of the machine: an amount is the text it was told as, without idle noughts.
 */
final readonly class Reads
{
    /** Always in UTC and always this long, so two of them compare as texts. */
    public const MOMENT = 'Y-m-d\TH:i:s.u\Z';

    /** How many digits an amount may have before its point, as the columns hold them. */
    private const WHOLE = ['money' => 14, 'rate' => 12, 'quantity' => 14, 'decimal' => 16];

    /** What each amount is in. The others of a dataset are in its `currency`. */
    private const IN = ['paid_amount' => 'paid_currency', 'cod_amount' => 'cod_currency', 'original_amount' => 'original_currency'];

    /** Sentences somebody typed. A long number in one is somebody's telephone, in the others it is a number of the thing. */
    private const SENTENCES = ['reason', 'cancel_reason', 'end_reason', 'failure', 'title', 'headline', 'query'];

    private const MOST = 200;

    public function __construct(private Persons $persons) {}

    public function row(Dataset $set, Row $row, SourceScope $source, CarbonImmutable $now): Told
    {
        $key = self::key($row->key);
        $at = $row->seenAt?->utc()->format(self::MOMENT);

        // A clock that is ahead would keep out everything that comes after it.
        if ($at !== null && $row->seenAt->greaterThan($now->addDay())) {
            throw new Broken('moment_ahead', 'seen_at');
        }

        if ($row->isGone) {
            return new Told($key, $at, [], isGone: true);
        }

        $sealed = [];
        $body = $this->fields($set, $row->values, $source, null, $sealed);

        foreach ($row->children as $name => $children) {
            $part = $set->children[$name] ?? throw new Broken('part_unknown', $name);
            $read = [];

            foreach ($children as $child) {
                try {
                    $its = self::key($child['key'] ?? null);

                    if (isset($read[$its])) {
                        throw new Broken('key_twice', 'key');
                    }

                    $read[$its] = $this->fields($part, $child, $source, $body['currency'] ?? null, $sealed);
                } catch (Broken $broken) {
                    throw $broken->in($name);
                }
            }

            ksort($read, SORT_STRING);
            $body[$name] = array_map(static fn (string|int $its, array $one): array => ['key' => (string) $its] + $one, array_keys($read), $read);
        }

        return new Told($key, $at, $body, $sealed);
    }

    /**
     * A state that was read before. Words stay where they are the ones the state had. Where they are others the state is
     * without them, so that whoever tells them again brings them back.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, ?string>  $words  closed, as they stand beside the fact now
     */
    public function again(SourceScope $source, string $key, array $body, array $words): Told
    {
        $sealed = [];

        foreach ($words as $field => $closed) {
            if ($closed !== null && isset($body[$field]) && $this->persons->ofText($source->company, Crypt::decryptString($closed)) === $body[$field]) {
                $sealed[$field] = $closed;
            } else {
                unset($body[$field]);
            }
        }

        return new Told($key, null, $body, $sealed);
    }

    /** A key as text. One that is somebody's address is none. */
    public static function key(mixed $told): string
    {
        $key = is_int($told) || is_string($told) ? trim((string) $told) : '';

        return match (true) {
            $key === '' => throw new Broken('key_missing', 'key'),
            mb_strlen($key) > 191, preg_match('/[\x00-\x1f\x7f]/', $key) === 1, ! mb_check_encoding($key, 'UTF-8'), str_contains($key, '@') => throw new Broken('key_not_usable', 'key'),
            default => $key,
        };
    }

    /**
     * @param  array<array-key, mixed>  $told
     * @param  array<string, string>  $sealed
     * @return array<string, mixed>
     */
    private function fields(Dataset $set, array $told, SourceScope $source, ?string $above, array &$sealed): array
    {
        $read = [];

        foreach ($set->fields as $name => $field) {
            $value = $told[$name] ?? null;
            $value = is_string($value) ? trim($value) : $value;

            if ($value === null || $value === '') {
                continue;
            }

            try {
                $one = $this->value($field, $value, $source, $sealed);
            } catch (Broken $broken) {
                throw new Broken($broken->why, $name);
            }

            if ($one !== null && $one !== []) {
                $read[$name] = $one;
            }
        }

        if (isset($set->fields['is_tax_inside']) && $source->isTaxInside !== null) {
            $read['is_tax_inside'] ??= $source->isTaxInside;
        }

        $read = self::withItsCurrency($set, $read, $source, $above);

        foreach ($set->required() as $name) {
            if (! isset($read[$name])) {
                throw new Broken($set->fields[$name]->type === 'currency' ? 'currency_unknown' : 'field_missing', $name);
            }
        }

        return $read;
    }

    /**
     * An amount has the currency its row tells, else that of what it belongs to, else that of the source. Without one it is no amount.
     *
     * @param  array<string, mixed>  $read
     * @return array<string, mixed>
     */
    private static function withItsCurrency(Dataset $set, array $read, SourceScope $source, ?string $above): array
    {
        foreach ($set->fields as $name => $field) {
            if ($field->type !== 'money' || ! isset($read[$name])) {
                continue;
            }

            $in = self::IN[$name] ?? 'currency';

            // Where the dataset has no place for it, it is in that of its parent.
            if (isset($set->fields[$in])) {
                // What was paid in another currency is in another one, so that of the source says nothing about it.
                $read[$in] ??= $above ?? ($in === 'original_currency' ? null : $source->currency) ?? throw new Broken('currency_unknown', $in);
            }
        }

        return $read;
    }

    /** @param  array<string, string>  $sealed */
    private function value(Field $field, mixed $value, SourceScope $source, array &$sealed): mixed
    {
        return match ($field->type) {
            'text' => self::cut(Persons::withoutThem(self::text($value), in_array($field->key, self::SENTENCES, true)), 500),
            'code' => self::code(self::text($value)),
            'key' => self::keyOf($value),
            'country' => preg_match('/^[a-z]{2}$/i', $code = self::text($value)) === 1 ? strtoupper($code) : throw new Broken('not_a_country'),
            'currency' => preg_match('/^[a-z]{3}$/i', $code = self::text($value)) === 1 ? strtoupper($code) : throw new Broken('not_a_currency'),
            'money' => self::number($value, self::WHOLE['money'], 'not_an_amount'),
            'rate', 'quantity', 'decimal' => self::number($value, self::WHOLE[$field->type], 'not_a_number'),
            'integer' => self::integer($value),
            'flag' => match (is_string($value) ? strtolower($value) : $value) {
                true, 1, '1', 'true', 'yes' => true,
                false, 0, '0', 'false', 'no' => false,
                default => throw new Broken('not_a_flag'),
            },
            'moment' => self::moment($value, $source->zone),
            'day' => self::day($value),
            'one_of' => is_string($value) && in_array($value, $field->words, true) ? $value : throw new Broken('word_unknown'),
            'person' => is_string($value) && preg_match('/^[etasnx][0-9a-f]{64}$/', $value) === 1 ? $this->persons->ofSource($source->company, $source->source, $value) : throw new Broken('person_in_clear'),
            'private' => $this->sealed($field->key, self::text($value), $source, $sealed),
            'list' => self::list($value),
            'map' => self::map($value),
            default => throw new Broken('word_unknown'),
        };
    }

    private static function text(mixed $value): string
    {
        if (is_int($value) || is_float($value)) {
            return (string) json_encode($value);
        }

        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
            throw new Broken('not_a_text');
        }

        return Str::squish((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $value));
    }

    private static function cut(string $text, int $most): string
    {
        return mb_strlen($text) > $most ? mb_substr($text, 0, $most - 1).'…' : $text;
    }

    /** A code that names somebody is left out; one in another script is written in ours, so that two stay two. */
    private static function code(string $text): ?string
    {
        if (Persons::isReachedBy($text)) {
            return null;
        }

        $code = trim((string) preg_replace('/[^a-z0-9_.:-]+/', '_', strtolower(Str::ascii($text))), '_');

        return match (true) {
            strlen($code) > 120 => throw new Broken('too_long'),
            $code === '' => throw new Broken('not_a_text'),
            default => $code,
        };
    }

    private static function keyOf(mixed $value): string
    {
        try {
            return self::key($value);
        } catch (Broken) {
            throw new Broken('key_not_usable');
        }
    }

    private static function number(mixed $value, int $whole, string $why): string
    {
        // A fraction out of JSON is written the way it stood there.
        $text = is_int($value) || is_float($value) ? (string) json_encode($value) : $value;

        if (! is_string($text) || strlen($text) > 60 || preg_match('/^[+-]?(?:\d+(?:\.\d+)?|\.\d+)(?:e[+-]?\d{1,2})?$/i', $text) !== 1) {
            throw new Broken($why);
        }

        $number = (string) BigDecimal::of($text)->strippedOfTrailingZeros();

        if (strlen(ltrim(explode('.', ltrim($number, '-'))[0], '0')) > $whole) {
            throw new Broken('too_large');
        }

        return $number;
    }

    private static function integer(mixed $value): int
    {
        $number = self::number($value, 18, 'not_a_number');

        return str_contains($number, '.') ? throw new Broken('not_a_number') : (int) $number;
    }

    private static function moment(mixed $value, string $zone): string
    {
        try {
            $moment = match (true) {
                $value instanceof DateTimeInterface => CarbonImmutable::instance($value),
                // Without a zone it is told by the clock of the source. A bare day is not a moment.
                is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d{1,9})?)?\s?(Z|[+-]\d{2}:?\d{2})?$/', $value) === 1 => CarbonImmutable::parse($value, $zone),
                default => null,
            };
        } catch (Throwable) {
            $moment = null;
        }

        if ($moment === null || $moment->year < 1900 || $moment->year > 2200) {
            throw new Broken('not_a_moment');
        }

        return $moment->utc()->format(self::MOMENT);
    }

    private static function day(mixed $value): string
    {
        $day = $value instanceof DateTimeInterface ? $value->format('Y-m-d') : $value;

        if (! is_string($day) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $of) !== 1 || ! checkdate((int) $of[2], (int) $of[3], (int) $of[1]) || $of[1] < '1900' || $of[1] > '2200') {
            throw new Broken('not_a_day');
        }

        return $day;
    }

    /** @param  array<string, string>  $sealed */
    private function sealed(string $field, string $text, SourceScope $source, array &$sealed): string
    {
        $sealed[$field] = Crypt::encryptString(self::cut($text, 2000));

        return $this->persons->ofText($source->company, $text);
    }

    /** @return list<string> */
    private static function list(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) > self::MOST) {
            throw new Broken('not_a_list');
        }

        return array_values(array_unique(array_filter(array_map(static fn (mixed $one): string => self::inside($one, 'not_a_list'), $value), static fn (string $one): bool => $one !== '')));
    }

    /** @return array<string, string> */
    private static function map(mixed $value): array
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value)) || count($value) > self::MOST) {
            throw new Broken('not_a_map');
        }

        $read = [];

        foreach ($value as $name => $one) {
            $code = self::code(self::text($name));

            if ($code !== null && $one !== null && $one !== '') {
                $read[$code] = self::inside($one, 'not_a_map');
            }
        }

        ksort($read, SORT_STRING);

        return $read;
    }

    private static function inside(mixed $value, string $why): string
    {
        return is_array($value) || is_object($value) ? throw new Broken($why) : self::cut(Persons::withoutThem(self::text(is_bool($value) ? ($value ? 'yes' : 'no') : $value)), 200);
    }
}
