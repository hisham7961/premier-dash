<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

use App\Domain\Legal\Modules\Notices\NoticeVocabulary;

/**
 * One kind of compliance record: what it is called, what it holds and what it needs.
 *
 * A module is a declaration plus records, so adding a register is adding one of these. Everything
 * that reads records (the writer, the due list, the export, both clients) works from it.
 */
final readonly class RecordKind
{
    /**
     * @param  list<RecordField>  $fields
     * @param  list<string>  $statuses  the statuses this kind uses, the first being where it starts
     * @param  list<string>  $notices  the outgoing drafts a record of this kind may carry
     */
    public function __construct(
        public string $key,
        public string $module,
        public string $label,
        public string $labelAr,
        public string $plural,
        public string $pluralAr,
        public string $about,
        public string $aboutAr,
        public array $fields,
        public array $statuses = RecordVocabulary::HOLDING,
        /** The kind this one sits under: an app under a developer account. */
        public ?string $parent = null,
        /**
         * Its subject is a person, so it carries no free title: a name typed into a heading would
         * be on every list a reader without the parties key can open.
         */
        public bool $namesPeople = false,
        /** A change is a new version and the old one stays readable. */
        public bool $versioned = false,
        /** Somebody other than the person asking has to decide on it. */
        public bool $decided = false,
        /** It runs out, so an entry with no end date says so instead of reading as current. */
        public bool $expires = false,
        /** The approved `due_date` rule, by its exact key, that dates the event. Null for no clock. */
        public ?string $clock = null,
        /** Only recorded where approved rules make the module apply. */
        public bool $needsAnApplicableRule = false,
        public array $notices = [],
        /** The field whose value says which requirement a held record answers. */
        public ?string $answers = null,
        /**
         * Rule inputs a record of this kind answers, by input name and field. A rule asking for one
         * is evaluated once per record, so a duty of a classed service is that service's alone.
         *
         * @var array<string, string>
         */
        public array $supplies = [],
        /** It is about one market, so it cannot be recorded without naming it. */
        public bool $inOneCountry = false,
        /** One may be read out of a document by a machine, and waits for a person until it is confirmed. */
        public bool $extractable = false,
    ) {}

    public function field(string $key): ?RecordField
    {
        foreach ($this->fields as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        return null;
    }

    /** The field a fixed column holds for this kind, so a page can call the date what this kind calls it. */
    public function fieldIn(string $column): ?RecordField
    {
        foreach ($this->fields as $field) {
            if ($field->column === $column) {
                return $field;
            }
        }

        return null;
    }

    public function startsAt(): string
    {
        return $this->statuses[0];
    }

    /** Whether any of it, or of what is drafted from it, describes a person. */
    public function holdsPersonalData(): bool
    {
        foreach ($this->fields as $field) {
            if ($field->personal) {
                return true;
            }
        }

        return array_intersect($this->notices, NoticeVocabulary::ABOUT_A_PERSON) !== [];
    }

    /**
     * What this kind calls each date somebody has to act on. An object, so that a kind with none
     * answers `{}`.
     */
    private function dateWords(): object
    {
        $words = [];

        foreach (['ends_on', 'due_on', 'review_on'] as $column) {
            $field = $this->fieldIn($column);

            if ($field !== null) {
                $words[$column] = ['label' => $field->label, 'label_ar' => $field->labelAr];
            }
        }

        return (object) $words;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $labels = RecordVocabulary::statusLabels();

        return [
            'key' => $this->key,
            'module' => $this->module,
            'label' => $this->label,
            'label_ar' => $this->labelAr,
            'plural' => $this->plural,
            'plural_ar' => $this->pluralAr,
            'about' => $this->about,
            'about_ar' => $this->aboutAr,
            'parent' => $this->parent,
            'names_people' => $this->namesPeople,
            'versioned' => $this->versioned,
            'decided' => $this->decided,
            'expires' => $this->expires,
            'has_a_clock' => $this->clock !== null,
            'needs_an_applicable_rule' => $this->needsAnApplicableRule,
            'in_one_country' => $this->inOneCountry,
            'extractable' => $this->extractable,
            'notices' => $this->notices,
            'holds_personal_data' => $this->holdsPersonalData(),
            'statuses' => array_map(static fn (string $status): array => [
                'value' => $status, 'label' => $labels[$status]['en'], 'label_ar' => $labels[$status]['ar'],
            ], $this->statuses),
            'dates' => $this->dateWords(),
            'fields' => array_map(static fn (RecordField $field): array => $field->toArray(), $this->fields),
        ];
    }
}
