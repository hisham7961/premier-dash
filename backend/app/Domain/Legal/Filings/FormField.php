<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

/**
 * One field of a form, and where it is filled from.
 *
 * Four places, and only the first two are worked out here: a figure, a fact about the entity or the
 * period, an answer a person types, or nowhere. A field that comes from nowhere is shown as such
 * for as long as that is so.
 */
final readonly class FormField
{
    public const FIGURE = 'figure';

    public const FACT = 'fact';

    public const ANSWER = 'answer';

    public const NOWHERE = 'none';

    public const SOURCES = [self::FIGURE, self::FACT, self::ANSWER, self::NOWHERE];

    public const MONEY = 'money';

    public const NUMBER = 'number';

    public const TEXT = 'text';

    public const DATE = 'date';

    public const TYPES = [self::MONEY, self::NUMBER, self::TEXT, self::DATE];

    private function __construct(
        public string $key,
        public string $label,
        public string $labelAr,
        public string $type,
        public string $source,
        public ?string $from,
        public bool $required,
        public string $section,
        public string $sectionAr,
    ) {}

    /** @param  array<string, mixed>  $row */
    public static function read(array $row): self
    {
        $text = static fn (string $key): string => trim(is_scalar($row[$key] ?? null) ? (string) $row[$key] : '');

        return new self(
            key: $text('key'),
            label: $text('label'),
            labelAr: $text('label_ar'),
            type: $text('type') === '' ? self::TEXT : $text('type'),
            source: $text('source') === '' ? self::NOWHERE : $text('source'),
            from: $text('from') === '' ? null : $text('from'),
            required: (bool) ($row['required'] ?? true),
            section: $text('section'),
            sectionAr: $text('section_ar'),
        );
    }

    /**
     * Whether what stands under this type is an amount or a number to reckon with. A number on record is
     * a name somebody was given, whatever a form calls it, and keeps its first noughts.
     */
    public static function isAnAmount(string $type, string $source): bool
    {
        return $source !== self::FACT && in_array($type, [self::MONEY, self::NUMBER], true);
    }

    /**
     * What is wrong with a list of them, or nothing.
     *
     * A name nobody knows is refused here and not left to show up as an empty field: it is a slip
     * of the person writing the form, and a field that really comes from nowhere says so.
     *
     * @param  list<self>  $fields
     * @param  list<string>  $figures
     * @return list<string>
     */
    public static function problems(array $fields, array $figures): array
    {
        $problems = $fields === [] ? ['no_fields'] : [];
        $seen = [];

        foreach ($fields as $field) {
            $problems = [...$problems, ...array_filter([
                preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $field->key) !== 1 ? 'field_key_not_readable:'.$field->key : null,
                isset($seen[$field->key]) ? 'field_named_twice:'.$field->key : null,
                $field->label === '' || $field->labelAr === '' ? 'field_not_named_in_both_languages:'.$field->key : null,
                ! in_array($field->type, self::TYPES, true) ? 'field_type_unknown:'.$field->key : null,
                match ($field->source) {
                    self::FIGURE => in_array($field->from, $figures, true) ? null : 'field_figure_unknown:'.$field->key,
                    self::FACT => FilingFacts::has((string) $field->from) ? null : 'field_fact_unknown:'.$field->key,
                    self::ANSWER, self::NOWHERE => null,
                    default => 'field_source_unknown:'.$field->key,
                },
                $field->source === self::FIGURE && $field->type !== self::MONEY ? 'field_figure_is_an_amount:'.$field->key : null,
            ])];
            $seen[$field->key] = true;
        }

        return array_values($problems);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key, 'label' => $this->label, 'label_ar' => $this->labelAr,
            'section' => $this->section, 'section_ar' => $this->sectionAr,
            'type' => $this->type, 'source' => $this->source, 'from' => $this->from, 'required' => $this->required,
        ];
    }
}
