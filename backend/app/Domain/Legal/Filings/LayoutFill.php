<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalFormLayout;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Closure;

/**
 * What a filing says, put into the places an authority's own layout gives it.
 *
 * An amount is never cut, never rounded unless the layout says how, and never written as nought where
 * there is none. Whatever does not fit where it belongs stops the file, and is named by the place.
 *
 * @phpstan-import-type LeftOut from InstanceFacts
 *
 * @phpstan-type Element array{name: string, attributes: array<string, string>, text: string, children: list<array<string, mixed>>}
 */
final class LayoutFill
{
    /** Why a line that has something in it is not in the file. */
    private const NO_PLACE = ['The authority\'s layout has no place for it.', 'ليس له موضع في تنسيق الجهة.'];

    private const NOT_ON_RECORD = ['It is not on the entity\'s record.', 'غير مسجَّل في ملف الكيان.'];

    /** Characters no XML file can hold, and none a reader could see. */
    private const NOT_A_CHARACTER = '/[^\x{9}\x{A}\x{D}\x{20}-\x{7E}\x{A0}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u';

    /** The longest list of what is in the way that anybody reads. */
    private const MOST_PROBLEMS = 50;

    private readonly LayoutRules $layout;

    private readonly string $kind;

    /** @var array<string, FilingLine> */
    private readonly array $lines;

    /** @var array<string, list<FilingLine>> what each element, record or sheet is written again for */
    private readonly array $repeated;

    /** @var list<string> */
    private array $problems = [];

    /** @var list<LeftOut> */
    private array $leftOut = [];

    /** Which record of the file is being written, from 1. */
    private int $record = 0;

    /** @param  Closure(string): ?string  $onRecord  what is known of the entity and the period, by its name */
    public function __construct(LegalFormLayout $layout, private readonly FilingContent $content, private readonly Closure $onRecord)
    {
        $this->layout = LayoutRules::of($layout);
        $this->kind = (string) $layout->kind;
        $this->lines = array_column($content->lines, null, 'key');
        $this->repeated = array_map(fn (array $kinds): array => array_values(array_filter(
            $content->lines,
            fn (FilingLine $line): bool => $line->isFilled() && in_array($line->type, $kinds, true) && ! $this->layout->hasItsOwnPlace($line->key),
        )), $this->layout->repeated());
    }

    /**
     * The one element everything else stands in.
     *
     * @return Element
     */
    public function tree(): array
    {
        $root = $this->layout->placesIn(null)[0] ?? null;

        return ($root === null ? null : $this->element($root, null, 1)) ?? ['name' => '', 'attributes' => [], 'text' => '', 'children' => []];
    }

    /** @return list<string> the records of a file of fixed width, one after another */
    public function records(): array
    {
        $written = [];

        foreach ($this->layout->settings->records as $record) {
            foreach ($this->times($record['key'], $record['each'] !== []) as [$line, $nth]) {
                $this->record++;
                $written[] = $this->line($record, $line, $nth);
            }
        }

        return $written;
    }

    /** @return list<list<string>> the rows of a sheet, without its headings */
    public function rows(): array
    {
        return array_map(
            fn (array $one): array => array_map(fn (LayoutPlace $place): string => (string) $this->written($place, ...$one), $this->layout->places),
            $this->times(LayoutRules::ROWS, $this->layout->settings->each !== []),
        );
    }

    /** What stops the file, each with the place it is about. Asked once it has been put together. @return list<string> */
    public function problems(): array
    {
        return array_slice(array_values(array_unique($this->problems)), 0, self::MOST_PROBLEMS);
    }

    /**
     * What the file does not say, and why.
     *
     * @return list<LeftOut>
     */
    public function leftOut(): array
    {
        $without = array_column($this->layout->withoutAPlace(), null, 'key');
        $lines = [];

        foreach ($this->content->lines as $line) {
            if (! $line->isFilled() || isset($without[$line->key])) {
                [$why, $whyAr] = $line->isFilled() ? self::NO_PLACE : [(string) $line->why, (string) $line->whyAr];
                $lines[] = ['key' => $line->key, 'label' => $line->label, 'label_ar' => $line->labelAr, 'why' => $why, 'why_ar' => $whyAr];
            }
        }

        return [...$lines, ...$this->leftOut];
    }

    /** @return Element|null */
    private function element(LayoutPlace $place, ?FilingLine $each, int $nth): ?array
    {
        $text = $this->written($place, $each, $nth);

        if ($text === null) {
            return null;
        }

        $attributes = [];
        $children = [];

        foreach ($this->layout->placesIn($place->key) as $one) {
            if ($one->attribute) {
                $said = $this->written($one, $each, $nth);
                $attributes += $said === null ? [] : [self::nameOf($one) => $said];

                continue;
            }

            foreach ($one->each === [] ? [[$each, $nth]] : $this->times($one->key, true) as [$line, $time]) {
                $child = $this->element($one, $line, $time);
                $children = $child === null ? $children : [...$children, $child];
            }
        }

        // One that only holds others can be left out where it would hold none.
        return $place->source === LayoutPlace::NOTHING && $place->without === LayoutPlace::LEFT_OUT && $attributes === [] && $children === []
            ? null
            : ['name' => self::nameOf($place), 'attributes' => $attributes, 'text' => $text, 'children' => $children];
    }

    /** @param  array{key: string, name: string, type: string, length: ?int, each: list<string>}  $record */
    private function line(array $record, ?FilingLine $each, int $nth): string
    {
        $line = '';

        foreach ($this->layout->placesOf($record['key']) as $place) {
            // Nothing is described up to here. An approved layout has no such gap, and one that is being written can.
            $line = mb_str_pad($line, (int) $place->position - 1).$this->written($place, $each, $nth);
        }

        return mb_str_pad($line, (int) $record['length']);
    }

    /**
     * Each time something is written: the field it is written for and which time it is, or once.
     *
     * @return list<array{0: ?FilingLine, 1: int}>
     */
    private function times(string $key, bool $repeated): array
    {
        $lines = $this->repeated[$key] ?? [];

        return $repeated ? array_map(static fn (FilingLine $line, int $before): array => [$line, $before + 1], $lines, array_keys($lines)) : [[null, 1]];
    }

    /** What is written in a place, or null where nothing is and the place itself is left out. */
    private function written(LayoutPlace $place, ?FilingLine $each, int $nth): ?string
    {
        if ($place->source === LayoutPlace::NOTHING) {
            return $this->kind === LegalFormLayout::FIXED ? str_repeat($place->filling, (int) $place->width) : '';
        }

        $line = $place->isOfEach() ? $each : $this->lines[(string) $place->from] ?? null;
        $line = $line?->isFilled() === true ? $line : null;
        $isTheAmount = $line?->isAnAmount() === true && in_array($place->source, [LayoutPlace::FIELD, LayoutPlace::EACH_VALUE], true);
        $parts = $isTheAmount ? $this->amount($place, (string) $line->value) : $this->words($place, $line, $nth);

        return match (true) {
            $parts === null => $this->nothing($place),
            implode('', $parts) === '' => $place->without === LayoutPlace::LEFT_OUT ? null : $this->blank($place),
            default => $this->fitted($place, $parts, $place->cut && ! $isTheAmount && $line?->isADay() !== true && ! self::isANumberOnRecord($place, $line)),
        };
    }

    /** A number somebody was given. One that is cut is another number, wherever it stands. */
    private static function isANumberOnRecord(LayoutPlace $place, ?FilingLine $line): bool
    {
        return match ($place->source) {
            LayoutPlace::FACT => ! FilingFacts::isAName($place->from),
            LayoutPlace::FIELD, LayoutPlace::EACH_VALUE => $line?->source === FormField::FACT && ! FilingFacts::isAName($line->from),
            default => false,
        };
    }

    /**
     * An amount the way this place takes it: what stands before its digits, the digits, and what stands
     * after them.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function amount(LayoutPlace $place, string $value): array
    {
        $called = $this->layout->called($place);
        $amount = self::brought($place, BigDecimal::of($value));

        if ($amount === null) {
            $this->problems[] = 'layout_would_round:'.$called;

            return ['', $value, ''];
        }

        if ($amount->isNegative() && $place->sign === LayoutPlace::NO_SIGN) {
            $this->problems[] = 'layout_takes_no_minus:'.$called;
        }

        $digits = str_replace('.', $place->decimalMark(), (string) $amount->abs());
        $sign = $amount->isNegative() ? ($place->minus === '' ? '-' : $place->minus) : $place->plus;

        return match ($place->sign) {
            LayoutPlace::BEFORE => [$sign, $digits, ''],
            LayoutPlace::AFTER => ['', $digits, $sign],
            default => ['', $digits, ''],
        };
    }

    /** With the decimals that are written, or null where it has more and nothing says what becomes of them. */
    private static function brought(LayoutPlace $place, BigDecimal $amount): ?BigDecimal
    {
        return match (true) {
            $place->decimals === null => $amount,
            $amount->strippedOfTrailingZeros()->getScale() <= $place->decimals => $amount->toScale($place->decimals),
            $place->rounds() !== null => $amount->toScale($place->decimals, $place->rounds()),
            default => null,
        };
    }

    /**
     * Anything that is not an amount, or null where there is nothing.
     *
     * @return array{0: string, 1: string, 2: string}|null
     */
    private function words(LayoutPlace $place, ?FilingLine $line, int $nth): ?array
    {
        $said = match ($place->source) {
            LayoutPlace::FIELD, LayoutPlace::EACH_VALUE => $line?->isADay() === true ? self::day($place, (string) $line->value) : $line?->value,
            LayoutPlace::SIGN, LayoutPlace::EACH_SIGN => $line?->isAnAmount() === true ? $this->sign($place, (string) $line->value) : null,
            LayoutPlace::CURRENCY => $place->from === null ? $this->content->currency : $line?->currency,
            LayoutPlace::EACH_CURRENCY => $line?->currency,
            LayoutPlace::FACT => $this->fact($place),
            LayoutPlace::TEXT => $place->text,
            LayoutPlace::COUNT => (string) ($place->from === null ? $this->recordsInAll() : count($this->repeated[$place->from] ?? [])),
            LayoutPlace::NUMBER => (string) ($place->from === null && $this->kind === LegalFormLayout::FIXED ? $this->record : $nth),
            LayoutPlace::RECORD_TYPE => $this->layout->settings->record($place->record)['type'] ?? null,
            LayoutPlace::EACH_KEY => $line?->key,
            LayoutPlace::EACH_LABEL => $line?->label,
            LayoutPlace::EACH_LABEL_AR => $line?->labelAr,
            default => null,
        };

        return $said === null ? null : ['', $this->readable($place, $said), ''];
    }

    /** Of what is written, which can be nought where the amount itself was a little below it. */
    private function sign(LayoutPlace $place, string $value): string
    {
        $amount = BigDecimal::of($value);
        $beside = $this->layout->beside($place);
        $written = $beside === null ? $amount : self::brought($beside, $amount) ?? $amount;

        return $written->isNegative() ? $place->minus : $place->plus;
    }

    private function fact(LayoutPlace $place): ?string
    {
        $value = ($this->onRecord)((string) $place->from);

        if ($value === null) {
            if ($place->without !== LayoutPlace::STOPS) {
                $called = $this->layout->called($place);
                $this->leftOut[] = ['key' => $place->key, 'label' => $called, 'label_ar' => $called, 'why' => self::NOT_ON_RECORD[0], 'why_ar' => self::NOT_ON_RECORD[1]];
            }

            return null;
        }

        return FilingFacts::typeOf((string) $place->from) === FormField::DATE ? self::day($place, $value) : $value;
    }

    private static function day(LayoutPlace $place, string $value): string
    {
        $day = CarbonImmutable::parse($value);

        return $place->day === LayoutPlace::QUARTER ? (string) $day->quarter : $day->format(LayoutPlace::DAYS[$place->day] ?? 'Y-m-d');
    }

    /** A text the file can hold. Nothing in it is changed for another character, except where a line would break. */
    private function readable(LayoutPlace $place, string $text): string
    {
        $called = $this->layout->called($place);
        // A line of its own in a file whose lines are records, or rows, would be read as another one.
        $text = $this->kind === LegalFormLayout::XML ? $text : (string) preg_replace('/\R|\t/u', ' ', $text);

        if (preg_match(self::NOT_A_CHARACTER, $text) !== 0 || ! $this->layout->holds($text)) {
            $this->problems[] = 'layout_lacks_a_character:'.$called;
        }

        if ($this->kind === LegalFormLayout::SHEET && $this->layout->settings->file !== LayoutSettings::WORKBOOK && self::startsAFormula($text)) {
            $this->problems[] = 'layout_would_be_a_formula:'.$called;
        }

        return $text;
    }

    /** What a spreadsheet works out when it opens the file, instead of showing it. A number with its sign is none. */
    private static function startsAFormula(string $text): bool
    {
        return preg_match('/^[=@]/', $text) === 1 || preg_match('/^[+-](?![\d.,\s()]*$)/', $text) === 1;
    }

    /**
     * As wide as the place, where it has a width.
     *
     * @param  array{0: string, 1: string, 2: string}  $parts
     */
    private function fitted(LayoutPlace $place, array $parts, bool $cut): string
    {
        $text = implode('', $parts);
        $fixed = $this->kind === LegalFormLayout::FIXED;
        $room = $fixed ? (int) $place->width : $place->longest;

        if ($room !== null && mb_strlen($text) > $room) {
            $text = mb_substr($text, 0, $room);

            if (! $cut) {
                $this->problems[] = 'layout_has_no_room:'.$this->layout->called($place);

                return $text;
            }
        }

        if (! $fixed) {
            return $text;
        }

        $filled = str_repeat($place->filling, (int) $place->width - mb_strlen($text));

        // Such a layout is refused today. One that was approved before stops here.
        if ($filled !== '' && $this->layout->wouldChangeANumber($place)) {
            $this->problems[] = 'layout_filling_changes_the_number:'.$this->layout->called($place);
        }

        return match (true) {
            $place->align !== LayoutPlace::RIGHT => $text.$filled,
            // A sign in the middle of the noughts a place is filled with would be read as nothing.
            $parts[0] !== '' && $place->filling !== ' ' => $parts[0].$filled.$parts[1].$parts[2],
            default => $filled.$text,
        };
    }

    private function nothing(LayoutPlace $place): ?string
    {
        if ($place->without === LayoutPlace::STOPS) {
            $this->problems[] = 'layout_needs:'.$this->layout->called($place);
        }

        return $place->without === LayoutPlace::LEFT_OUT ? null : $this->blank($place);
    }

    /** Spaces, whatever else the place is filled with: noughts would be read as an amount. */
    private function blank(LayoutPlace $place): string
    {
        return $this->kind === LegalFormLayout::FIXED ? str_repeat(' ', (int) $place->width) : '';
    }

    private function recordsInAll(): int
    {
        return array_sum(array_map(fn (array $record): int => count($this->times($record['key'], $record['each'] !== [])), $this->layout->settings->records));
    }

    private static function nameOf(LayoutPlace $place): string
    {
        return $place->prefix === '' ? $place->name : $place->prefix.':'.$place->name;
    }
}
