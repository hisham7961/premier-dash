<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Reports;

use Closure;

/** One column of a compliance report: what it is called, and how a row answers it. */
final readonly class ReportColumn
{
    /** @param  Closure(object): mixed  $read  A value, or the same words in two languages as `en` and `ar`. */
    public function __construct(
        public string $key,
        public string $type,
        public string $label,
        public string $labelAr,
        private Closure $read,
    ) {}

    public function cell(object $row): mixed
    {
        return ($this->read)($row);
    }

    /** @return array{key: string, type: string, label: string, label_ar: string} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'type' => $this->type, 'label' => $this->label, 'label_ar' => $this->labelAr];
    }

    /** The cell as a file prints it: one language, and nothing where nothing is known. */
    public function printed(object $row, string $locale): string|int|null
    {
        $cell = $this->cell($row);

        return match (true) {
            is_array($cell) => $cell[$locale === 'ar' ? 'ar' : 'en'] ?? null,
            is_bool($cell) => $cell ? ($locale === 'ar' ? 'نعم' : 'Yes') : ($locale === 'ar' ? 'لا' : 'No'),
            default => $cell,
        };
    }
}
