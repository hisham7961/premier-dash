<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use App\Domain\Connect\Manifest\FieldTold;
use App\Domain\Connect\Manifest\Place;
use App\Domain\Fabric\Intake\Persons;
use App\Domain\Fabric\Intake\Reads;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Does to a value what the manifest says, in the few words there are for it, and strictly: what is not an amount is
 * refused and never a nought, a word nobody described is unknown and told, a person becomes a digest and what went in is forgotten.
 */
final class Words
{
    public const NUMBER = '/^[+-]?(?:\d{1,30}(?:\.\d{1,20})?|\.\d{1,20})(?:[eE][+-]?\d{1,2})?$/D';

    /** @var array<string, int> words of the provider nobody described, by field and word */
    private array $unknown = [];

    public function __construct(private readonly Persons $persons, private readonly int $company, private readonly string $zone, private readonly string $decimal = '.', private readonly string $thousands = '') {}

    /** @return array<string, int> */
    public function unknown(): array
    {
        return $this->unknown;
    }

    /**
     * @param  mixed  $given  what stands at the place, or the values of several places in their order
     * @param  ?string  $currency  that of the row, for an amount in its smallest unit
     */
    public function read(FieldTold $told, mixed $given, ?string $currency): mixed
    {
        if ($told->from === 'sum_of') {
            $given = $this->sum($told, (array) $given);
        } elseif ($told->from === 'join') {
            $parts = array_map($this->text(...), (array) $given);
            $given = in_array(null, $parts, true) ? null : ($told->field->type === 'key' ? LongKey::of($parts) : implode('|', $parts));
        }

        if ($given === null || $given === '' || $given === []) {
            return null;
        }

        $value = $told->isByAge() ? $this->isOfAge($told, $given) : match ($told->as) {
            'text', 'code' => $this->text($given),
            'flag' => $this->flag($told, $given),
            'integer' => $this->integer($given),
            'decimal' => (string) ($told->param === 'share' ? $this->number($given)->multipliedBy(100)->strippedOfTrailingZeros() : $this->number($given)),
            'money' => $this->money($told, $given, $currency),
            'country' => preg_match('/^[a-z]{2}$/iD', $code = (string) $this->text($given)) === 1 ? strtoupper($code) : throw new Unread('not_a_country'),
            'currency' => self::currency($given),
            'moment' => $this->moment($given, $told->param),
            'day' => $this->day($given, $told->param),
            'person' => $this->persons->digest($this->company, (string) $told->param, (string) $this->text($given)),
            'one_of' => $this->ours($told, $given),
            default => throw new Unread('word_unknown'),
        };

        if ($told->field->type === 'day' && $value instanceof CarbonImmutable) {
            $value = $value->setTimezone($this->zone)->format('Y-m-d');
        }

        if ($told->isTurned && is_string($value)) {
            $value = (string) BigDecimal::of($value)->negated();
        } elseif ($told->isTurned && is_int($value)) {
            $value = -$value;
        }

        $value = $told->last !== null && is_string($value) ? mb_substr($value, -$told->last) : $value;

        return $told->under === null ? $value : "{$told->under}:{$value}";
    }

    /** @return list<string> */
    public function listed(mixed $given): array
    {
        if (! is_array($given) || ! array_is_list($given)) {
            throw new Unread('not_a_list');
        }

        return array_values(array_filter(array_map($this->text(...), $given), static fn (?string $one): bool => $one !== null));
    }

    /**
     * Codes with amounts: out of a list of things that each have a name and an amount, or as they stand under their names.
     *
     * @return array<string, string>
     */
    public function mapped(FieldTold $told, mixed $given, ?string $currency): array
    {
        if (! is_array($given)) {
            throw new Unread('not_a_map');
        }

        $pairs = [];

        if (is_array($told->what)) {
            [$name, $amount] = [Place::read($told->what[1]), Place::read($told->what[2])];

            foreach ($given as $one) {
                $code = $this->text($name->in($one)[1]) ?? throw new Unread('not_a_map');
                $value = $amount->in($one)[1];

                if ($value === null) {
                    continue;
                }

                // The same name twice is one amount made of both, and not the second of them.
                $read = $told->as === 'money' ? $this->money($told, $value, $currency) : (string) $this->number($value);
                $pairs[$code] = isset($pairs[$code]) ? (string) BigDecimal::of($pairs[$code])->plus($read) : $read;
            }

            return $pairs;
        }

        if ($given !== [] && array_is_list($given)) {
            throw new Unread('not_a_map');
        }

        foreach ($given as $code => $value) {
            if ($value !== null && $value !== '') {
                $pairs[(string) $code] = $told->as === 'money' ? $this->money($told, $value, $currency) : (is_scalar($value) && preg_match(self::NUMBER, $this->numeral($value)) === 1 ? (string) $this->number($value) : (string) $this->text($value));
            }
        }

        return $pairs;
    }

    public static function currency(mixed $given): string
    {
        return is_string($given) && preg_match('/^[a-z]{3}$/iD', trim($given)) === 1 ? strtoupper(trim($given)) : throw new Unread('not_a_currency');
    }

    private function text(mixed $given): ?string
    {
        if ($given === null) {
            return null;
        }

        if (is_bool($given) || ! is_scalar($given) || ! mb_check_encoding((string) $given, 'UTF-8')) {
            throw new Unread('not_a_text');
        }

        $text = trim((string) preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/', ' ', (string) $given));

        return $text === '' ? null : $text;
    }

    private function flag(FieldTold $told, mixed $given): bool
    {
        if ($told->words !== null && is_scalar($given)) {
            $ours = $told->words[FieldTold::plain($given)] ?? $told->else;

            return $ours !== null ? $ours === '1' || $ours === 'true' : throw new Unread('not_a_flag');
        }

        return match (is_string($given) ? strtolower(trim($given)) : $given) {
            true, 1, '1', 'true', 'yes' => true,
            false, 0, '0', 'false', 'no' => false,
            default => throw new Unread('not_a_flag'),
        };
    }

    /** Whether so many days behind the one it is told for are over by the clock of the source, or are not. */
    private function isOfAge(FieldTold $told, mixed $given): bool
    {
        $day = match ($told->as) {
            'moment' => $this->moment($given, $told->param)->setTimezone($this->zone)->format('Y-m-d'),
            'day' => $this->day($given, $told->param),
            // A day with an hour behind it is the same day.
            default => $this->day(is_string($given) ? substr(trim($given), 0, 10) : $given, null),
        };
        $isOver = CarbonImmutable::parse($day, $this->zone)->addDays($told->olderThan ?? $told->youngerThan)->lessThan(CarbonImmutable::now($this->zone)->startOfDay());

        return $told->olderThan !== null ? $isOver : ! $isOver;
    }

    private function integer(mixed $given): int
    {
        try {
            return $this->number($given)->toInt();
        } catch (MathException) {
            throw new Unread('not_a_number');
        }
    }

    private function numeral(mixed $given): string
    {
        $text = trim((string) $given);

        if ($this->thousands !== '' && str_contains($text, $this->thousands)) {
            // A sign between thousands stands before three digits. Anywhere else the number is another one than it seems.
            if (preg_match('/^[+-]?\d{1,3}(?:'.preg_quote($this->thousands, '/').'\d{3})+(?:'.preg_quote($this->decimal, '/').'\d+)?$/uD', $text) !== 1) {
                return '';
            }

            $text = str_replace($this->thousands, '', $text);
        }

        return $this->decimal === '.' ? $text : (str_contains($text, '.') ? '' : str_replace($this->decimal, '.', $text));
    }

    private function number(mixed $given, string $why = 'not_a_number'): BigDecimal
    {
        $text = is_int($given) || is_string($given) ? $this->numeral($given) : '';

        return preg_match(self::NUMBER, $text) === 1 ? BigDecimal::of($text) : throw new Unread($why);
    }

    private function money(FieldTold $told, mixed $given, ?string $currency): string
    {
        $amount = $this->number($given, 'not_an_amount');
        $behind = match ($told->param) {
            'minor' => $told->places[$currency] ?? SmallestUnit::places($currency ?? throw new Unread('currency_unknown')),
            '100' => 2,
            'micro' => 6,
            default => 0,
        };

        // Moved and never rounded: a part of a smallest unit is kept.
        $moved = $behind === 0 ? $amount : $amount->withPointMovedLeft($behind);

        return (string) $moved->toScale(max(0, $moved->getScale()), RoundingMode::Unnecessary);
    }

    /** @param  list<mixed>  $given */
    private function sum(FieldTold $told, array $given): ?string
    {
        $sum = BigDecimal::zero();

        foreach ($given as $one) {
            if ($one === null || $one === '') {
                return null;
            }

            $sum = $sum->plus($this->number($one, $told->as === 'money' ? 'not_an_amount' : 'not_a_number'));
        }

        return str_replace('.', $this->decimal, (string) $sum);
    }

    private function moment(mixed $given, ?string $how): CarbonImmutable
    {
        try {
            $at = match (true) {
                $how === 'zoned' => $this->zoned($given),
                in_array($how, ['unix', 'ms', 'ms_of_clock'], true) && (is_int($given) || is_string($given)) && preg_match('/^\d{9,14}(?:\.\d{1,9})?$/D', (string) $given) === 1 => $this->counted((string) $given, $how),
                in_array($how, ['unix', 'ms', 'ms_of_clock'], true) => null,
                $how !== null => is_scalar($given) ? CarbonImmutable::createFromFormat('!'.$how, trim((string) $given), $this->zone) : null,
                // Without a zone it is told by the clock of the source. A bare day is not a moment.
                is_string($given) && preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d{1,9})?)?\s?(?:Z|UTC|[+-]\d{2}:?\d{2})?$/D', trim($given)) === 1 => CarbonImmutable::parse(trim($given), $this->zone),
                default => null,
            };
        } catch (Throwable) {
            $at = null;
        }

        if (! $at instanceof CarbonImmutable || ($how === null && ! Reads::isADay($given)) || $at->year < 1990 || $at->year > 2200 || ($how !== null && ! in_array($how, ['unix', 'ms', 'ms_of_clock', 'zoned'], true) && (CarbonImmutable::getLastErrors()['warning_count'] ?? 0) > 0)) {
            throw new Unread('not_a_moment');
        }

        return $at->utc();
    }

    /** A thing that tells its clock beside it: `{"date": "2026-12-22 18:05:00.000000", "timezone": "Asia/Riyadh"}`. */
    private function zoned(mixed $given): ?CarbonImmutable
    {
        [$date, $zone] = is_array($given) ? [$given['date'] ?? null, $given['timezone'] ?? null] : [null, null];

        return is_string($date) && is_string($zone) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?$/D', $date) === 1 ? CarbonImmutable::parse($date, $zone) : null;
    }

    private function counted(string $given, string $how): CarbonImmutable
    {
        // Counted from what the clock of the provider showed as if that had been UTC.
        if ($how === 'ms_of_clock') {
            return CarbonImmutable::parse($this->counted($given, 'ms')->format('Y-m-d H:i:s.u'), $this->zone);
        }

        return CarbonImmutable::createFromFormat('U.u', $how === 'ms'
            ? (string) BigDecimal::of($given)->withPointMovedLeft(3)->toScale(6, RoundingMode::Down)
            : (string) BigDecimal::of($given)->toScale(6, RoundingMode::Down));
    }

    private function day(mixed $given, ?string $how): string
    {
        $text = is_scalar($given) ? trim((string) $given) : '';

        try {
            $day = CarbonImmutable::createFromFormat('!'.($how ?? 'Y-m-d'), $text, 'UTC');
        } catch (Throwable) {
            $day = null;
        }

        // The thirty-first of June is not the first of July.
        if (! $day instanceof CarbonImmutable || $day->year < 1990 || $day->year > 2200 || (CarbonImmutable::getLastErrors()['warning_count'] ?? 0) > 0) {
            throw new Unread('not_a_day');
        }

        return $day->format('Y-m-d');
    }

    private function ours(FieldTold $told, mixed $given): ?string
    {
        if ($told->from === 'is') {
            return (string) $told->what;
        }

        if (! is_scalar($given)) {
            throw new Unread('word_unknown');
        }

        $theirs = FieldTold::plain($given);
        $ours = $told->words[$theirs] ?? null;

        if ($ours !== null) {
            return $ours;
        }

        $this->tellUnknown($told->field->key, $theirs);

        return $told->else ?? (in_array('unknown', $told->field->words, true) ? 'unknown' : ($told->field->isRequired ? throw new Unread('word_unknown') : null));
    }

    /** A word is told as it stands only where it can be one: a sentence, a name or an address is told as something else. */
    private function tellUnknown(string $field, string $theirs): void
    {
        $word = $field.':'.(preg_match('/^[a-z0-9_.-]{1,48}$/D', $code = str_replace(' ', '_', $theirs)) === 1 && preg_match('/\d{6,}/', $code) !== 1 ? $code : 'other');

        if (isset($this->unknown[$word]) || count($this->unknown) < 100) {
            $this->unknown[$word] = ($this->unknown[$word] ?? 0) + 1;
        }
    }
}
