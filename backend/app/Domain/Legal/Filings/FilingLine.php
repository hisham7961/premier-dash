<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

/**
 * One line of a filing: what it asks for, what was found, and where.
 */
final readonly class FilingLine
{
    /** There is something to write. */
    public const FILLED = 'filled';

    /** Nothing here says where it comes from. */
    public const UNMAPPED = 'unmapped';

    /** It is worked out or looked up here, and this time it could not be. */
    public const UNAVAILABLE = 'unavailable';

    /** It waits for somebody to type it. */
    public const UNANSWERED = 'unanswered';

    public function __construct(
        public string $key,
        public string $label,
        public string $labelAr,
        public string $type,
        public string $state,
        public string $source,
        public ?string $from,
        public bool $required,
        public ?string $value = null,
        public ?string $currency = null,
        public ?string $why = null,
        public ?string $whyAr = null,
        public string $section = '',
        public string $sectionAr = '',
        // How the figure was reached, in a sentence.
        public ?string $basis = null,
        public ?string $basisAr = null,
        // The days the figure is of, where they are not the filing's own.
        public ?string $firstDay = null,
        public ?string $lastDay = null,
        // A figure these books have no place for, which a person reads off their own papers instead.
        public bool $mayBeTyped = false,
    ) {}

    /** What stands where the value would be. @return array{en: string, ar: string}|null */
    public static function describe(string $state): ?array
    {
        return match ($state) {
            self::UNMAPPED => ['en' => 'Unmapped', 'ar' => 'غير مرتبط'],
            self::UNAVAILABLE => ['en' => 'Unavailable', 'ar' => 'غير متاح'],
            self::UNANSWERED => ['en' => 'Not filled in', 'ar' => 'لم يُعبّأ'],
            default => null,
        };
    }

    public function isFilled(): bool
    {
        return $this->state === self::FILLED;
    }

    public function isAnAmount(): bool
    {
        return FormField::isAnAmount($this->type, $this->source);
    }

    /** Whether what stands in it is a day, which can be written in more than one way. */
    public function isADay(): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $this->value) === 1
            && ($this->type === FormField::DATE || ($this->source === FormField::FACT && FilingFacts::typeOf((string) $this->from) === FormField::DATE));
    }

    /** Whether the filing waits for it. An optional field left empty is an answer. */
    public function holds(): bool
    {
        return $this->state === self::UNMAPPED || (! $this->isFilled() && $this->required);
    }

    /** @return array<string, string|bool|null> as it is shown, and as it is kept with a document */
    public function toArray(): array
    {
        return [
            'key' => $this->key, 'label' => $this->label, 'label_ar' => $this->labelAr,
            'section' => $this->section, 'section_ar' => $this->sectionAr,
            'type' => $this->type, 'state' => $this->state, 'source' => $this->source, 'from' => $this->from,
            'required' => $this->required, 'value' => $this->value, 'currency' => $this->currency,
            'why' => $this->why, 'why_ar' => $this->whyAr, 'basis' => $this->basis, 'basis_ar' => $this->basisAr,
            'first_day' => $this->firstDay, 'last_day' => $this->lastDay, 'may_be_typed' => $this->mayBeTyped,
        ];
    }
}
