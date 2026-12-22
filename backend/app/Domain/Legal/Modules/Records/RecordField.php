<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

/**
 * One field of a compliance record, declared once for the form, the validation and the page.
 *
 * Both clients draw a record from these declarations, so a field added here is a field on the web,
 * on the handset and in the API on the same day, with its words in both languages.
 *
 * Built by the named constructors and narrowed with the `with…` methods, because a twelve-argument
 * constructor is where a `required` and a `personal` get swapped.
 */
final readonly class RecordField
{
    public const TEXT = 'text';

    public const NOTE = 'note';

    public const NUMBER = 'number';

    public const DATE = 'date';

    public const MOMENT = 'moment';

    public const YES_NO = 'yes_no';

    public const CHOICE = 'choice';

    public const CHOICES = 'choices';

    /** A short list of words the business writes itself. */
    public const WORDS = 'words';

    /** An exact amount with its own currency. */
    public const AMOUNT = 'amount';

    public const URL = 'url';

    /** A two-letter country, or a named region such as `EU`. Where data sits, not whose law applies. */
    public const PLACE = 'place';

    /** One or several places. */
    public const PLACES = 'places';

    /** Other records of the same entity, by id. */
    public const RECORDS = 'records';

    /** Jurisdictions of the registry, by id. */
    public const JURISDICTIONS = 'jurisdictions';

    /** @var list<string> */
    public const TYPES = [
        self::TEXT, self::NOTE, self::NUMBER, self::DATE, self::MOMENT, self::YES_NO, self::CHOICE,
        self::CHOICES, self::WORDS, self::AMOUNT, self::URL, self::PLACE, self::PLACES, self::RECORDS,
        self::JURISDICTIONS,
    ];

    /**
     * @param  array<string, array{0: string, 1: string}>  $options  value => [English, Arabic]
     */
    private function __construct(
        public string $key,
        public string $type,
        public string $label,
        public string $labelAr,
        public array $options = [],
        /** The column that holds it, where one does. Otherwise it lives in `data` or `personal_data`. */
        public ?string $column = null,
        /** The kind a `records` field points at. */
        public ?string $kind = null,
        /** A record cannot be saved without it. */
        public bool $required = false,
        /** A record can be saved without it, and says it is incomplete until it is there. */
        public bool $completes = false,
        /** It describes a person: encrypted, masked without the parties key, erased at retention. */
        public bool $personal = false,
        public ?string $help = null,
        public ?string $helpAr = null,
    ) {}

    public static function text(string $key, string $label, string $labelAr): self
    {
        return new self($key, self::TEXT, $label, $labelAr);
    }

    public static function note(string $key, string $label, string $labelAr): self
    {
        return new self($key, self::NOTE, $label, $labelAr);
    }

    public static function number(string $key, string $label, string $labelAr): self
    {
        return new self($key, self::NUMBER, $label, $labelAr);
    }

    public static function date(string $key, string $label, string $labelAr): self
    {
        return new self($key, self::DATE, $label, $labelAr);
    }

    public static function moment(string $key, string $label, string $labelAr): self
    {
        return new self($key, self::MOMENT, $label, $labelAr);
    }

    public static function yesNo(string $key, string $label, string $labelAr): self
    {
        return new self($key, self::YES_NO, $label, $labelAr);
    }

    /** @param  array<string, array{0: string, 1: string}>  $options */
    public static function choice(string $key, string $label, string $labelAr, array $options): self
    {
        return new self($key, self::CHOICE, $label, $labelAr, $options);
    }

    /** @param  array<string, array{0: string, 1: string}>  $options */
    public static function choices(string $key, string $label, string $labelAr, array $options): self
    {
        return new self($key, self::CHOICES, $label, $labelAr, $options);
    }

    public static function words(string $key, string $label, string $labelAr): self
    {
        return new self($key, self::WORDS, $label, $labelAr);
    }

    public static function amount(string $key, string $label, string $labelAr): self
    {
        return new self($key, self::AMOUNT, $label, $labelAr);
    }

    public static function url(string $key, string $label, string $labelAr): self
    {
        return new self($key, self::URL, $label, $labelAr);
    }

    public static function place(string $key, string $label, string $labelAr): self
    {
        return new self($key, self::PLACE, $label, $labelAr);
    }

    public static function places(string $key, string $label, string $labelAr): self
    {
        return new self($key, self::PLACES, $label, $labelAr);
    }

    public static function records(string $key, string $label, string $labelAr, string $kind): self
    {
        return new self($key, self::RECORDS, $label, $labelAr, kind: $kind);
    }

    public static function jurisdictions(string $key, string $label, string $labelAr): self
    {
        return new self($key, self::JURISDICTIONS, $label, $labelAr);
    }

    /** Kept in a column of its own, because something sorts, filters or counts days by it. */
    public function in(string $column): self
    {
        return $this->with(['column' => $column]);
    }

    public function required(): self
    {
        return $this->with(['required' => true]);
    }

    public function completes(): self
    {
        return $this->with(['completes' => true]);
    }

    public function personal(): self
    {
        return $this->with(['personal' => true]);
    }

    public function help(string $help, string $helpAr): self
    {
        return $this->with(['help' => $help, 'helpAr' => $helpAr]);
    }

    /** @return array<string, mixed> The field as a form needs it. */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'type' => $this->type,
            'label' => $this->label,
            'label_ar' => $this->labelAr,
            'required' => $this->required,
            'completes' => $this->completes,
            'personal' => $this->personal,
            'record_kind' => $this->kind,
            'help' => $this->help,
            'help_ar' => $this->helpAr,
            'options' => array_map(
                static fn (string $value, array $words): array => [
                    'value' => $value, 'label' => $words[0], 'label_ar' => $words[1],
                ],
                array_keys($this->options),
                array_values($this->options),
            ),
        ];
    }

    /** @param  array<string, mixed>  $changes */
    private function with(array $changes): self
    {
        $now = [
            'key' => $this->key, 'type' => $this->type, 'label' => $this->label, 'labelAr' => $this->labelAr,
            'options' => $this->options, 'column' => $this->column, 'kind' => $this->kind,
            'required' => $this->required, 'completes' => $this->completes, 'personal' => $this->personal,
            'help' => $this->help, 'helpAr' => $this->helpAr,
        ];

        return new self(...[...$now, ...$changes]);
    }
}
