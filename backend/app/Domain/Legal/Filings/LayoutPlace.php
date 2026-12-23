<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalFormLayout;
use Brick\Math\RoundingMode;

/**
 * One place in a file an authority wants laid out its own way: where it stands, what goes into it,
 * and how that is written.
 *
 * Where it stands is an element or an attribute, a position and a width, or a column. What goes into
 * it is a field of the form, something on record, a text that is always the same, or something about
 * the file itself. A figure that is not there is never written as nought.
 */
final readonly class LayoutPlace
{
    /** What the form holds in one of its fields. */
    public const FIELD = 'field';

    /** The sign of an amount that is written without one. */
    public const SIGN = 'sign';

    /** The currency of a field, or of the whole filing where none is named. */
    public const CURRENCY = 'currency';

    public const FACT = 'fact';

    /** The same in every file. */
    public const TEXT = 'text';

    /** How many times something is repeated or, where nothing is named, how many records the file has. */
    public const COUNT = 'count';

    /** Which record this is, or which time something is repeated. */
    public const NUMBER = 'number';

    public const RECORD_TYPE = 'record_type';

    /** Inside something that is repeated for each field: that field. */
    public const EACH_KEY = 'each_key';

    public const EACH_LABEL = 'each_label';

    public const EACH_LABEL_AR = 'each_label_ar';

    public const EACH_VALUE = 'each_value';

    public const EACH_SIGN = 'each_sign';

    public const EACH_CURRENCY = 'each_currency';

    /** An element that only holds others, a position that is only filled up, a column left empty. */
    public const NOTHING = 'nothing';

    public const OF_EACH = [self::EACH_KEY, self::EACH_LABEL, self::EACH_LABEL_AR, self::EACH_VALUE, self::EACH_SIGN, self::EACH_CURRENCY];

    public const SOURCES = [
        self::FIELD, self::SIGN, self::CURRENCY, self::FACT, self::TEXT, self::COUNT, self::NUMBER, self::RECORD_TYPE, ...self::OF_EACH, self::NOTHING,
    ];

    /** No file is made without it. */
    public const STOPS = 'stop';

    /** The element or the attribute is not written. */
    public const LEFT_OUT = 'out';

    /** It is there and has nothing in it. */
    public const BLANK = 'blank';

    public const WITHOUT = [self::STOPS, self::LEFT_OUT, self::BLANK];

    /** An amount with more places than are written stops the file. */
    public const AS_IT_IS = 'none';

    /** How an amount is brought to fewer places, where the authority says that it is. */
    public const ROUNDINGS = [self::AS_IT_IS, 'half_up', 'down', 'up'];

    public const BEFORE = 'before';

    public const AFTER = 'after';

    /** Another place says it. */
    public const APART = 'apart';

    /** Such a place takes no amount below nought. */
    public const NO_SIGN = 'none';

    public const SIGNS = [self::BEFORE, self::AFTER, self::APART, self::NO_SIGN];

    /** What stands between the whole number and its decimals. */
    public const MARKS = ['point', 'comma', self::NO_MARK];

    /** The digits follow one another, and only the layout says where the decimals begin. */
    public const NO_MARK = 'none';

    /** How a day can be written, or the part of one that is asked for. */
    public const DAYS = [
        'YYYY-MM-DD' => 'Y-m-d', 'YYYYMMDD' => 'Ymd', 'YYYY/MM/DD' => 'Y/m/d', 'DD/MM/YYYY' => 'd/m/Y', 'DD-MM-YYYY' => 'd-m-Y', 'DD.MM.YYYY' => 'd.m.Y',
        'DDMMYYYY' => 'dmY', 'YYMMDD' => 'ymd', 'YYYY-MM' => 'Y-m', 'YYYYMM' => 'Ym', 'MM/YYYY' => 'm/Y', 'MMYYYY' => 'mY', 'YYYY' => 'Y', 'MM' => 'm', 'DD' => 'd',
        self::QUARTER => '',
    ];

    /** The quarter of the year the day is in, from 1 to 4. */
    public const QUARTER = 'Q';

    private const FIRST_DAY = 'YYYY-MM-DD';

    public const LEFT = 'left';

    public const RIGHT = 'right';

    /** @param  list<string>  $each  the kinds of field it is repeated for, one after another */
    private function __construct(
        public string $key,
        public string $name,
        public string $source,
        public ?string $from,
        public string $text,
        // An element or an attribute.
        public ?string $inside,
        public string $prefix,
        public bool $attribute,
        public array $each,
        // A position in a record.
        public ?string $record,
        public ?int $position,
        public ?int $width,
        public string $align,
        public string $filling,
        // How it is written.
        public ?int $decimals,
        public string $mark,
        public string $rounding,
        public string $sign,
        public string $plus,
        public string $minus,
        public string $day,
        public ?int $longest,
        public bool $cut,
        public string $without,
    ) {}

    /** @param  array<string, mixed>  $row */
    public static function read(array $row): self
    {
        $text = static fn (string $key, string $else = ''): string => is_scalar($row[$key] ?? null) && (string) $row[$key] !== '' ? (string) $row[$key] : $else;
        $named = static fn (string $key): ?string => trim($text($key)) === '' ? null : trim($text($key));
        $whole = static fn (string $key): ?int => is_numeric($row[$key] ?? null) ? (int) $row[$key] : null;
        $source = $named('source') ?? self::NOTHING;
        $attribute = (bool) ($row['attribute'] ?? false);
        $without = $named('without') ?? ($source === self::NOTHING ? self::BLANK : self::STOPS);

        return new self(
            key: (string) $named('key'),
            name: (string) $named('name'),
            source: $source,
            from: $named('from'),
            text: $text('text'),
            inside: $named('inside'),
            prefix: (string) $named('prefix'),
            attribute: $attribute,
            // An attribute stands once in its element.
            each: $attribute ? [] : self::kinds($row['each'] ?? []),
            record: $named('record'),
            position: $whole('position'),
            width: $whole('width'),
            align: $text('align', self::LEFT),
            // Blank where nothing is said. Whoever sends a blank has sent nothing.
            filling: $text('filling', ' '),
            decimals: $whole('decimals'),
            mark: $text('mark', self::MARKS[0]),
            rounding: $text('rounding', self::AS_IT_IS),
            sign: $text('sign', self::BEFORE),
            plus: $text('plus'),
            minus: $text('minus'),
            day: $text('day', self::FIRST_DAY),
            longest: $whole('longest'),
            cut: (bool) ($row['cut'] ?? false),
            // What holds nothing has nothing that could be missing.
            without: $source === self::NOTHING && $without === self::STOPS ? self::BLANK : $without,
        );
    }

    /**
     * The kinds of field something is repeated for, each once and in the order a form lists them.
     *
     * @return list<string>
     */
    public static function kinds(mixed $given): array
    {
        return array_values(array_intersect(FormField::TYPES, is_array($given) ? $given : []));
    }

    /** Whether it says something of the field that something is being repeated for. */
    public function isOfEach(): bool
    {
        return in_array($this->source, self::OF_EACH, true);
    }

    /** The mark between a whole number and its decimals, as it is written. */
    public function decimalMark(): string
    {
        return ['point' => '.', 'comma' => ','][$this->mark] ?? '';
    }

    /** How an amount is brought to the places that are written, or null where it never is. */
    public function rounds(): ?RoundingMode
    {
        return ['half_up' => RoundingMode::HalfUp, 'down' => RoundingMode::Down, 'up' => RoundingMode::Up][$this->rounding] ?? null;
    }

    /**
     * As it is kept, and so what is approved: only what a place in a file of this kind has.
     *
     * @return array<string, mixed>
     */
    public function toArray(string $kind): array
    {
        $elsewhere = match ($kind) {
            LegalFormLayout::XML => ['record', 'position', 'width', 'align', 'filling'],
            LegalFormLayout::FIXED => ['inside', 'prefix', 'attribute', 'each', 'longest'],
            default => ['inside', 'prefix', 'attribute', 'each', 'record', 'position', 'width', 'align', 'filling'],
        };

        return array_diff_key(get_object_vars($this), array_flip($elsewhere));
    }
}
