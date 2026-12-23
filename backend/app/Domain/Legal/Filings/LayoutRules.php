<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Support\CharacterSet;
use App\Models\LegalFormDefinition;
use App\Models\LegalFormLayout;

/**
 * What has to be right in the description of a layout, and what is still missing from it.
 *
 * Whatever is wrong is refused when it is written. What is missing keeps it from being approved and
 * nothing else, because a layout is described one place at a time.
 *
 * Every place is called by where it stands, the way whoever reads the authority's own description
 * would look for it: the path of an element, the record and the name of a position, the heading of a
 * column.
 */
final class LayoutRules
{
    /** What the rows of a sheet are repeated with, where they are. An element or a record has a key of its own. */
    public const ROWS = 'rows';

    /** What an XML name may be made of. */
    private const XML_NAME = '/^(?!xml)[\p{L}_][\p{L}\p{M}\p{N}._-]*$/iu';

    /** Bound to its address by XML itself, and declared by nobody. */
    private const OWN_PREFIX = 'xml';

    private const KEY = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/';

    /** What a spreadsheet takes as the name of one of its sheets. */
    private const SHEET_NAME = '~^(?!\')[^\\\\/?*:\[\]]{1,31}(?<!\')$~u';

    /** @var list<LayoutPlace> */
    public readonly array $places;

    public readonly LayoutSettings $settings;

    /** @var array<string, LayoutPlace> the first of each key */
    private array $byKey = [];

    /** @var array<string, FormField> */
    private array $fields;

    /**
     * @param  array<string, mixed>  $settings
     * @param  list<array<string, mixed>>  $places
     */
    public function __construct(private readonly string $kind, array $settings, array $places, LegalFormDefinition $form)
    {
        $this->settings = LayoutSettings::read($settings);
        $this->places = array_map(LayoutPlace::read(...), array_values(array_filter($places, is_array(...))));
        $this->fields = array_column(array_map(FormField::read(...), $form->fields), null, 'key');

        foreach ($this->places as $place) {
            $this->byKey[$place->key] ??= $place;
        }
    }

    public static function of(LegalFormLayout $layout): self
    {
        return new self((string) $layout->kind, $layout->settings, $layout->places, $layout->form);
    }

    /** What is wrong with what is described so far. @return list<string> */
    public function problems(): array
    {
        $problems = match ($this->kind) {
            LegalFormLayout::XML => $this->wrongWithTheNamespaces(),
            LegalFormLayout::FIXED => $this->wrongWithTheRecords(),
            default => $this->wrongWithTheSheet(),
        };
        $seen = [];

        foreach ($this->places as $place) {
            $problems = [...$problems, ...array_filter([
                preg_match(self::KEY, $place->key) !== 1 ? 'place_key_not_readable:'.$place->key : null,
                isset($seen[$place->key]) ? 'place_named_twice:'.$place->key : null,
                $place->name === '' ? 'place_not_named' : null,
            ]), ...$this->wrongWithWhatGoesIn($place), ...$this->wrongWithWhereItStands($place)];
            $seen[$place->key] = true;
        }

        return array_values(array_unique($problems));
    }

    /** What has to be there before anybody is asked to approve it. @return list<string> */
    public function missing(): array
    {
        if ($this->places === []) {
            return ['no_places'];
        }

        $missing = $this->kind === LegalFormLayout::FIXED ? $this->missingFromTheRecords() : [];

        foreach ($this->places as $place) {
            if ($place->sign === LayoutPlace::APART && $this->takesAnAmount($place) && $this->beside($place) === null) {
                $missing[] = 'place_sign_is_nowhere:'.$this->called($place);
            }
        }

        return array_values(array_unique($missing));
    }

    /**
     * The fields of the form no place takes. The file is made without them and says so.
     *
     * @return list<FormField>
     */
    public function withoutAPlace(): array
    {
        $repeated = array_merge(...array_values($this->repeated()), ...[[]]);

        return array_values(array_filter($this->fields, fn (FormField $field): bool => ! $this->hasItsOwnPlace($field->key)
            && ! in_array($field->type, $repeated, true)));
    }

    /** Whether the field stands somewhere by name, and so in nothing that is repeated for the others. */
    public function hasItsOwnPlace(string $field): bool
    {
        foreach ($this->places as $place) {
            if ($place->source === LayoutPlace::FIELD && $place->from === $field) {
                return true;
            }
        }

        return false;
    }

    /** What a place is called when something is said about it. */
    public function called(LayoutPlace $place): string
    {
        if ($this->kind === LegalFormLayout::FIXED) {
            $record = $this->settings->record($place->record);

            return $record === null || count($this->settings->records) < 2 ? $place->name : self::calledRecord($record).': '.$place->name;
        }

        $path = [($place->attribute ? '@' : '').$place->name];
        $passed = [$place->key => true];

        for ($above = $this->above($place); $above !== null && ! isset($passed[$above->key]); $above = $this->above($above)) {
            $passed[$above->key] = true;
            array_unshift($path, $above->name);
        }

        return implode('/', $path);
    }

    /** @param  array{key: string, name: string, type: string}  $record */
    public static function calledRecord(array $record): string
    {
        return $record['name'] !== '' ? $record['name'] : ($record['type'] !== '' ? $record['type'] : $record['key']);
    }

    /**
     * An amount that is written without its sign, and the place that says it: the one beside the other,
     * whichever of the two is asked about.
     */
    public function beside(LayoutPlace $one): ?LayoutPlace
    {
        $other = [
            LayoutPlace::FIELD => LayoutPlace::SIGN, LayoutPlace::SIGN => LayoutPlace::FIELD,
            LayoutPlace::EACH_VALUE => LayoutPlace::EACH_SIGN, LayoutPlace::EACH_SIGN => LayoutPlace::EACH_VALUE,
        ][$one->source] ?? null;

        foreach ($this->places as $place) {
            if ($place->source === $other && $place->from === $one->from && $this->repeatedWith($place) === $this->repeatedWith($one)) {
                return $place;
            }
        }

        return null;
    }

    /** The key of the element or the record this place is written again with, or null where it stands once. */
    public function repeatedWith(LayoutPlace $place): ?string
    {
        if ($this->kind === LegalFormLayout::SHEET) {
            return $this->settings->each === [] ? null : self::ROWS;
        }

        if ($this->kind === LegalFormLayout::FIXED) {
            $record = $this->settings->record($place->record);

            return $record === null || $record['each'] === [] ? null : $record['key'];
        }

        for ($at = $place, $passed = []; $at !== null && ! isset($passed[$at->key]); $at = $this->above($at)) {
            if ($at->each !== []) {
                return $at->key;
            }
            $passed[$at->key] = true;
        }

        return null;
    }

    /**
     * The kinds of field each element, record or sheet is repeated for, by its key.
     *
     * @return array<string, list<string>>
     */
    public function repeated(): array
    {
        return match ($this->kind) {
            LegalFormLayout::XML => array_filter(array_map(static fn (LayoutPlace $place): array => $place->each, $this->byKey)),
            LegalFormLayout::FIXED => array_filter(array_column($this->settings->records, 'each', 'key')),
            default => $this->settings->each === [] ? [] : [self::ROWS => $this->settings->each],
        };
    }

    /** @return list<LayoutPlace> of one record, in the order they stand in */
    public function placesOf(string $record): array
    {
        $places = array_values(array_filter($this->places, static fn (LayoutPlace $place): bool => $place->record === $record));
        usort($places, static fn (LayoutPlace $one, LayoutPlace $other): int => (int) $one->position <=> (int) $other->position);

        return $places;
    }

    /** @return list<LayoutPlace> what stands inside an element, or the element everything stands in */
    public function placesIn(?string $element): array
    {
        return array_values(array_filter($this->places, static fn (LayoutPlace $place): bool => $place->inside === $element));
    }

    /** Whether the characters of the file can say this. An XML file and a workbook can say anything. */
    public function holds(string $text): bool
    {
        return $this->kind === LegalFormLayout::XML
            || ($this->kind === LegalFormLayout::SHEET && $this->settings->file === LayoutSettings::WORKBOOK)
            || CharacterSet::encode($text, $this->settings->characters) !== null;
    }

    /** @return list<string> */
    private function wrongWithWhatGoesIn(LayoutPlace $place): array
    {
        $called = $this->called($place);
        $field = $this->fields[(string) $place->from] ?? null;
        $repeated = $this->repeatedWith($place);

        return array_values(array_filter([
            match ($place->source) {
                LayoutPlace::FIELD => $field === null ? 'place_field_unknown:'.$called : null,
                LayoutPlace::SIGN => match (true) {
                    $field === null => 'place_field_unknown:'.$called,
                    ! FormField::isAnAmount($field->type, $field->source) => 'place_sign_of_no_amount:'.$called,
                    default => null,
                },
                LayoutPlace::CURRENCY => $place->from !== null && $field === null ? 'place_field_unknown:'.$called : null,
                LayoutPlace::FACT => FilingFacts::has((string) $place->from) ? null : 'place_fact_unknown:'.$called,
                LayoutPlace::TEXT => trim($place->text) === '' ? 'place_text_not_given:'.$called : null,
                LayoutPlace::COUNT => $this->counts($place) ? null : 'place_counts_nothing:'.$called,
                LayoutPlace::NUMBER => match (true) {
                    $place->from !== null => $place->from === $repeated,
                    default => $repeated !== null || $this->kind === LegalFormLayout::FIXED,
                } ? null : 'place_is_not_repeated:'.$called,
                LayoutPlace::RECORD_TYPE => $this->kind === LegalFormLayout::FIXED ? null : 'place_source_unknown:'.$called,
                LayoutPlace::NOTHING => null,
                default => match (true) {
                    ! $place->isOfEach() => 'place_source_unknown:'.$called,
                    $repeated === null => 'place_is_not_repeated:'.$called,
                    default => null,
                },
            },
            in_array($place->source, [LayoutPlace::SIGN, LayoutPlace::EACH_SIGN], true) && $place->plus === '' && $place->minus === '' ? 'place_signs_not_given:'.$called : null,
            // Nobody could tell where its decimals begin.
            $place->mark === LayoutPlace::NO_MARK && $place->decimals === null && $this->takesAnAmount($place) ? 'place_decimals_not_stated:'.$called : null,
            $place->cut && ! $this->mayBeCut($place) ? 'place_is_never_cut:'.$called : null,
            $place->without === LayoutPlace::LEFT_OUT && $this->kind !== LegalFormLayout::XML ? 'place_cannot_be_left_out:'.$called : null,
            $this->holds($place->text.$place->plus.$place->minus.$place->filling) ? null : 'place_has_another_character:'.$called,
        ]));
    }

    /** @return list<string> */
    private function wrongWithWhereItStands(LayoutPlace $place): array
    {
        return match ($this->kind) {
            LegalFormLayout::XML => $this->wrongWithTheElement($place),
            LegalFormLayout::FIXED => $this->wrongWithThePosition($place),
            default => $this->holds($place->name) ? [] : ['place_has_another_character:'.$this->called($place)],
        };
    }

    /** @return list<string> */
    private function wrongWithTheElement(LayoutPlace $place): array
    {
        $called = $this->called($place);
        $above = $this->above($place);
        $declared = [...array_column($this->settings->namespaces, 'prefix'), '', ...($place->attribute ? [self::OWN_PREFIX] : [])];
        $first = array_values(array_filter($this->places, static fn (LayoutPlace $one): bool => $one->inside === null && ! $one->attribute))[0] ?? null;
        $alike = array_filter($this->places, static fn (LayoutPlace $one): bool => $one->attribute && [$one->inside, $one->prefix, $one->name] === [$place->inside, $place->prefix, $place->name]);

        return array_values(array_filter([
            $place->name !== '' && preg_match(self::XML_NAME, $place->name) !== 1 ? 'place_name_not_for_xml:'.$called : null,
            in_array($place->prefix, $declared, true) ? null : 'place_prefix_unknown:'.$called,
            match (true) {
                $place->inside === null && $place->attribute => 'place_attribute_of_nothing:'.$called,
                $place->inside === null && $place !== $first => 'place_is_a_second_root:'.$called,
                $place->inside === null && $place->each !== [] => 'place_root_is_repeated:'.$called,
                $place->inside !== null && ($above === null || $above->attribute) => 'place_parent_unknown:'.$called,
                $place->inside !== null && $this->isInsideItself($place) => 'place_inside_itself:'.$called,
                default => null,
            },
            ! $place->attribute && $above !== null && $above->source !== LayoutPlace::NOTHING ? 'place_holds_two_things:'.$this->called($above) : null,
            $place->each !== [] && $above !== null && $this->repeatedWith($above) !== null ? 'place_repeated_twice:'.$called : null,
            $place->attribute && count($alike) > 1 ? 'place_attribute_twice:'.$called : null,
        ]));
    }

    /** @return list<string> */
    private function wrongWithThePosition(LayoutPlace $place): array
    {
        $called = $this->called($place);
        $record = $this->settings->record($place->record);

        if ($record === null) {
            return ['place_record_unknown:'.$called];
        }

        if ($place->position === null || $place->width === null || $place->position < 1 || $place->width < 1) {
            return ['place_has_no_position:'.$called];
        }

        $under = array_filter($this->placesOf($record['key']), static fn (LayoutPlace $one): bool => $one !== $place
            && $one->position !== null && $one->width !== null
            && $one->position <= $place->position && $one->position + $one->width > $place->position);

        return array_values(array_filter([
            $under !== [] ? 'place_overlaps:'.$called : null,
            $record['length'] !== null && $place->position + $place->width - 1 > $record['length'] ? 'place_past_the_end:'.$called : null,
            mb_strlen($place->filling) !== 1 ? 'place_filled_with_one_character:'.$called : null,
            $this->wouldChangeANumber($place) ? 'place_filling_changes_the_number:'.$called : null,
        ]));
    }

    /** @return list<string> */
    private function wrongWithTheNamespaces(): array
    {
        $problems = [];
        $seen = [];

        foreach ($this->settings->namespaces as ['prefix' => $prefix, 'address' => $address]) {
            $problems = [...$problems, ...array_filter([
                $prefix !== '' && preg_match('/^(?!xml)[A-Za-z_][A-Za-z0-9._-]*$/i', $prefix) !== 1 ? 'namespace_prefix_not_readable:'.$prefix : null,
                isset($seen[$prefix]) ? 'namespace_named_twice:'.$prefix : null,
                $address === '' || preg_match('/\s/', $address) === 1 ? 'namespace_without_an_address:'.$prefix : null,
            ])];
            $seen[$prefix] = true;
        }

        return array_values($problems);
    }

    /** @return list<string> */
    private function wrongWithTheRecords(): array
    {
        $problems = [];
        $seen = [];

        foreach ($this->settings->records as $record) {
            $called = self::calledRecord($record);
            $problems = [...$problems, ...array_filter([
                preg_match(self::KEY, $record['key']) !== 1 ? 'record_key_not_readable:'.$record['key'] : null,
                isset($seen[$record['key']]) ? 'record_named_twice:'.$called : null,
                $this->holds($record['type']) ? null : 'record_has_another_character:'.$called,
            ])];
            $seen[$record['key']] = true;
        }

        return array_values($problems);
    }

    /** @return list<string> */
    private function wrongWithTheSheet(): array
    {
        $workbook = $this->settings->file === LayoutSettings::WORKBOOK;

        return array_values(array_filter([
            $workbook && preg_match(self::SHEET_NAME, $this->settings->sheet) !== 1 ? 'sheet_name_not_usable' : null,
            ! $workbook && LayoutSettings::LINE_ENDS[$this->settings->lineEnd] === '' ? 'rows_run_together' : null,
        ]));
    }

    /** @return list<string> */
    private function missingFromTheRecords(): array
    {
        $missing = $this->settings->records === [] ? ['no_records'] : [];

        foreach ($this->settings->records as $record) {
            $called = self::calledRecord($record);
            $places = $this->placesOf($record['key']);
            $next = 1;
            $gap = false;

            foreach ($places as $place) {
                $gap = $gap || (int) $place->position > $next;
                $next = max($next, (int) $place->position + (int) $place->width);
            }

            $missing = [...$missing, ...array_filter([
                $places === [] ? 'record_is_empty:'.$called : null,
                $gap ? 'record_has_a_gap:'.$called : null,
                $places !== [] && $record['length'] !== null && $next - 1 < $record['length'] ? 'record_ends_too_soon:'.$called : null,
                $record['type'] !== '' && array_filter($places, static fn (LayoutPlace $one): bool => $one->source === LayoutPlace::RECORD_TYPE) === [] ? 'record_type_is_nowhere:'.$called : null,
            ])];
        }

        return array_values($missing);
    }

    private function above(LayoutPlace $place): ?LayoutPlace
    {
        return $this->kind === LegalFormLayout::XML ? $this->byKey[(string) $place->inside] ?? null : null;
    }

    /** Whether an amount is written here. What is repeated for several kinds of field can be one. */
    private function takesAnAmount(LayoutPlace $place): bool
    {
        $field = $this->fields[(string) $place->from] ?? null;

        return $place->source === LayoutPlace::EACH_VALUE
            || ($place->source === LayoutPlace::FIELD && $field !== null && FormField::isAnAmount($field->type, $field->source));
    }

    /**
     * Whether what fills the rest of a place would be read as part of the number in it. Noughts before a
     * number leave it what it is, and after it they make it ten times as large with each one.
     */
    public function wouldChangeANumber(LayoutPlace $place): bool
    {
        return $this->kind === LegalFormLayout::FIXED && $this->takesANumber($place)
            && ($place->filling === '0' ? $place->align !== LayoutPlace::RIGHT : preg_match('/^[1-9٠-٩+\-.,٫٬]$/u', $place->filling) === 1);
    }

    /** Whether figures can stand here: an amount, a count, a number somebody was given, or one that was typed. */
    private function takesANumber(LayoutPlace $place): bool
    {
        $field = $this->fields[(string) $place->from] ?? null;

        return match ($place->source) {
            LayoutPlace::EACH_VALUE, LayoutPlace::COUNT, LayoutPlace::NUMBER => true,
            LayoutPlace::FIELD => $field !== null && ! ($field->source === FormField::FACT && FilingFacts::isAName($field->from)),
            LayoutPlace::FACT => ! FilingFacts::isAName($place->from),
            default => false,
        };
    }

    /** A text that is cut is still that text. An amount, a day or a number that is cut is another one. */
    private function mayBeCut(LayoutPlace $place): bool
    {
        $field = $this->fields[(string) $place->from] ?? null;

        return match ($place->source) {
            LayoutPlace::FIELD => $field?->type === FormField::TEXT && ($field->source !== FormField::FACT || FilingFacts::isAName($field->from)),
            LayoutPlace::FACT => FilingFacts::isAName($place->from),
            // Where what is repeated turns out to be an amount or a day, that one is not.
            LayoutPlace::EACH_VALUE, LayoutPlace::EACH_LABEL, LayoutPlace::EACH_LABEL_AR, LayoutPlace::TEXT => true,
            default => false,
        };
    }

    /** Whether what it is to count is counted: something that is repeated, or the records of the file. */
    private function counts(LayoutPlace $place): bool
    {
        return $place->from === null ? $this->kind === LegalFormLayout::FIXED : isset($this->repeated()[$place->from]);
    }

    private function isInsideItself(LayoutPlace $place): bool
    {
        for ($at = $this->above($place), $passed = []; $at !== null && ! isset($passed[$at->key]); $at = $this->above($at)) {
            if ($at->key === $place->key) {
                return true;
            }
            $passed[$at->key] = true;
        }

        return false;
    }
}
