<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Shapes;

use App\Domain\Connect\Files\Unwelcome;
use App\Domain\Connect\Files\Written\Amounts;
use App\Domain\Connect\Files\Written\Digits;
use App\Domain\Connect\Files\Written\WrittenDays;
use App\Domain\Fabric\Datasets\Field;
use App\Domain\Support\Tables\TableFile;
use Closure;
use DateTimeZone;

/**
 * What a cell says, as the kind of field it is for. An empty one is nothing; one that says something else than it should
 * is refused, and never turned into a nought or into the nearest thing that would fit.
 */
final readonly class Cells
{
    private const LONGEST_TEXT = 500;

    private const YES = ['yes', 'y', 'true', '1', 'نعم', 'صح'];

    private const NO = ['no', 'n', 'false', '0', 'لا', 'خطا'];

    /** @param  Closure(string): ?string  $person  what is kept of a person, or nothing where nobody was named */
    public function __construct(private ?string $days, private ?string $amounts, private string $zone, private Closure $person) {}

    /** @return array{0: mixed, 1: ?string} the value, null for nothing, and a currency that stood beside an amount */
    public function read(Field $field, string $said): array
    {
        $said = trim($said);

        if ($said === '') {
            return [null, null];
        }

        if ($field->type === 'money') {
            [$amount, $currency] = Amounts::read($said, (string) $this->amounts);

            return [$amount ?? throw new Unreadable('not_an_amount', $field->key), $currency];
        }

        return [match ($field->type) {
            'text' => $this->text($field, $said),
            'private' => mb_substr(Unwelcome::without($said), 0, 1000),
            'key' => $this->key($field, $said),
            'code' => $this->code($field, $said),
            'country' => KnownCodes::isACountry(strtoupper($said)) ? strtoupper($said) : throw new Unreadable('not_a_country', $field->key),
            'currency' => KnownCodes::exists(strtoupper($said)) ? strtoupper($said) : throw new Unreadable('not_a_currency', $field->key),
            'rate', 'quantity', 'decimal' => Amounts::read(rtrim($said, " %\u{066A}"), (string) $this->amounts)[0] ?? throw new Unreadable('not_a_number', $field->key),
            'integer' => $this->whole($field, $said),
            'flag' => $this->flag($field, $said),
            'day' => WrittenDays::read($said, (string) $this->days) ?? throw new Unreadable('not_a_day', $field->key),
            'moment' => $this->moment($field, $said),
            'one_of' => $this->word($field, $said),
            'person' => ($this->person)($said),
            'list' => array_values(array_unique(array_filter(array_map(trim(...), preg_split('/[,;،|]/u', $said) ?: []), static fn (string $one): bool => $one !== ''))),
            default => throw new Unreadable('not_from_a_table', $field->key),
        }, null];
    }

    private function text(Field $field, string $said): string
    {
        if (Unwelcome::isACard($said)) {
            throw new Unreadable('card_number', $field->key);
        }

        return mb_substr((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', Unwelcome::without($said)), 0, self::LONGEST_TEXT);
    }

    /**
     * A number of the source goes in as it stands. A spreadsheet that made `1.0E+15` of it lost what it was. Where a
     * column holds the numbers of cards it is left out as a whole; here one beside words is met.
     */
    private function key(Field $field, string $said): string
    {
        return match (true) {
            preg_match('/^\d(?:\.\d+)?[eE]\+?\d+$/', $said) === 1 => throw new Unreadable('number_lost_its_digits', $field->key),
            ! Unwelcome::isACard($said) && Unwelcome::without($said) !== $said => throw new Unreadable('card_number', $field->key),
            mb_strlen($said) > 191 => throw new Unreadable('too_long', $field->key),
            default => $said,
        };
    }

    private function code(Field $field, string $said): string
    {
        $code = str_replace([' ', '/'], ['_', '-'], mb_strtolower(Digits::of($said)));

        return preg_match('/^[a-z0-9_.:-]{1,64}$/', $code) === 1 ? $code : throw new Unreadable('not_a_code', $field->key);
    }

    private function whole(Field $field, string $said): int
    {
        $read = Amounts::read($said, $this->amounts ?? Amounts::POINT)[0];

        return $read !== null && preg_match('/^(-?\d{1,18})(?:\.0*)?$/', $read, $whole) === 1 ? (int) $whole[1] : throw new Unreadable('not_a_whole_number', $field->key);
    }

    private function flag(Field $field, string $said): bool
    {
        $said = TableFile::plain(Digits::of($said));

        return match (true) {
            in_array($said, self::YES, true) => true,
            in_array($said, self::NO, true) => false,
            default => throw new Unreadable('not_yes_or_no', $field->key),
        };
    }

    private function moment(Field $field, string $said): string
    {
        $moment = WrittenDays::moment($said, (string) $this->days, $this->zone) ?? throw new Unreadable('not_a_day', $field->key);

        return $moment->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    /** One of our own words, however it is spaced. What a column says otherwise is told by the shape. */
    private function word(Field $field, string $said): string
    {
        $word = str_replace([' ', '-'], '_', mb_strtolower($said));

        return in_array($word, $field->words, true) ? $word : throw new Unreadable('word_not_known', $field->key);
    }
}
