<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalFilingArtifact;
use App\Models\LegalFormLayout;
use Carbon\CarbonImmutable;
use Closure;

/**
 * A filing nobody has, to show what a file laid out this way looks like before anybody relies on it.
 *
 * Every value is invented and can be told to be. The third field holds 3 with its decimals, or
 * "Invented text 3", so whoever reads the file sees which field stands where. They are made to fit the
 * places they go into: what an authority's file looks like is shown, and not what a careless
 * description of it would do to a real figure.
 */
final class LayoutSamples
{
    private const CURRENCY = 'XTS';

    /** Nobody's, and with a day that cannot be taken for a month. */
    private const FORMED_ON = '2001-03-25';

    private const NUMBER = '123456789012345';

    private const NAMES = ['entity.name' => 'Invented Company', 'entity.name_ar' => 'شركة مخترعة', 'entity.country' => 'ZZ'];

    /** @var array<string, int> the narrowest place each field or fact goes into */
    private array $room = [];

    /** @var array<string, true> what goes into a place that may cut. A number does not, so there it is shown at its length */
    private array $mayBeCut = [];

    /** @var array<string, int> the fewest decimals each amount is written with */
    private array $decimals = [];

    /** The first day the layout is for, and of the period of what is invented. */
    private readonly CarbonImmutable $from;

    private function __construct(LegalFormLayout $layout)
    {
        $this->from = CarbonImmutable::parse($layout->effective_from->toDateString());
        $kind = (string) $layout->kind;
        $rules = LayoutRules::of($layout);
        $inTurn = [];

        foreach ($rules->places as $place) {
            $goes = match ($place->source) {
                LayoutPlace::FIELD, LayoutPlace::FACT => [$place->source.':'.$place->from],
                LayoutPlace::EACH_VALUE => $inTurn[(string) $rules->repeatedWith($place)] ??= self::repeatedIn($rules, (string) $rules->repeatedWith($place), $layout),
                default => [],
            };
            $room = $kind === LegalFormLayout::FIXED ? $place->width : $place->longest;

            foreach ($goes as $one) {
                $this->mayBeCut += $place->cut ? [$one => true] : [];
                $this->room[$one] = min($this->room[$one] ?? PHP_INT_MAX, $room ?? PHP_INT_MAX);
                $this->decimals[$one] = min($this->decimals[$one] ?? PHP_INT_MAX, $place->rounds() === null ? $place->decimals ?? PHP_INT_MAX : PHP_INT_MAX);
            }
        }
    }

    /** @return array{0: FilingContent, 1: Closure(string): string} what an invented filing says, and what would be on record about whoever files it */
    public static function for(LegalFormLayout $layout): array
    {
        $samples = new self($layout);
        $fields = array_map(FormField::read(...), $layout->form->fields);

        return [
            new FilingContent(
                kind: LegalFilingArtifact::FORM,
                lines: array_map($samples->line(...), $fields, array_keys($fields)),
                currency: self::CURRENCY,
                ruleVersionIds: [],
            ),
            $samples->onRecord(...),
        ];
    }

    private function line(FormField $field, int $before): FilingLine
    {
        $nth = $before + 1;
        $key = LayoutPlace::FIELD.':'.$field->key;
        $amount = FormField::isAnAmount($field->type, $field->source);

        return new FilingLine(
            key: $field->key, label: $field->label, labelAr: $field->labelAr, type: $field->type,
            state: FilingLine::FILLED, source: $field->source, from: $field->from, required: $field->required,
            value: match (true) {
                $amount => $this->figure($key, $nth),
                $field->source === FormField::FACT => $this->onRecord((string) $field->from, $key),
                $field->type === FormField::DATE => $this->from->addDays($nth)->toDateString(),
                default => $this->words($key, 'Invented text '.$nth, $nth),
            },
            currency: $amount && $field->type === FormField::MONEY ? self::CURRENCY : null,
            section: $field->section, sectionAr: $field->sectionAr,
        );
    }

    /** The number of the field, and a quarter more where the place has decimals for it. */
    private function figure(string $key, int $nth): string
    {
        $decimals = $this->decimals[$key] ?? PHP_INT_MAX;

        return $decimals >= 2 ? $nth.'.25' : ($decimals === 1 ? $nth.'.2' : (string) $nth);
    }

    private function onRecord(string $fact, ?string $key = null): string
    {
        $key ??= LayoutPlace::FACT.':'.$fact;

        return match (true) {
            $fact === 'period.from' => $this->from->toDateString(),
            $fact === 'period.to' => $this->from->addMonthsNoOverflow(3)->subDay()->toDateString(),
            FilingFacts::typeOf($fact) === FormField::DATE => self::FORMED_ON,
            isset(self::NAMES[$fact]) => $this->words($key, self::NAMES[$fact], 0),
            // Every other fact is a number somebody was given. This one was given to nobody, and it is as long
            // as such numbers get, where there is room.
            isset($this->mayBeCut[$key]) => self::NUMBER,
            default => substr(self::NUMBER, 0, max(1, min($this->room[$key] ?? PHP_INT_MAX, strlen(self::NUMBER)))),
        };
    }

    /** The words where there is room for them, and otherwise the number of the field and a row of crosses. */
    private function words(string $key, string $words, int $nth): string
    {
        $room = $this->room[$key] ?? PHP_INT_MAX;

        return mb_strlen($words) <= $room ? $words : substr(str_pad($nth === 0 ? '' : (string) $nth, max(1, $room), 'X'), 0, max(1, $room));
    }

    /** @return list<string> the fields one element, record or sheet is written again for */
    private static function repeatedIn(LayoutRules $rules, string $with, LegalFormLayout $layout): array
    {
        $kinds = $rules->repeated()[$with] ?? [];
        $fields = array_filter(array_map(FormField::read(...), $layout->form->fields), static fn (FormField $field): bool => in_array($field->type, $kinds, true) && ! $rules->hasItsOwnPlace($field->key));

        return array_values(array_map(static fn (FormField $field): string => LayoutPlace::FIELD.':'.$field->key, $fields));
    }
}
