<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Models\LegalEntity;

/**
 * What one reading is about: a company of the office, or one of its sets of books in Odoo. Several are read one after
 * the other and stand side by side; nothing is added over them.
 */
final readonly class Part
{
    /**
     * @param  array{company_id: int, name: string, connection_id: int, currency: string}|null  $book
     * @param  string|null  $name  what tells it from the others, or null where there is no other
     */
    public function __construct(public LegalEntity $company, public ?array $book = null, public ?string $name = null) {}

    /** The key of a figure of this part: its own where there is one part, with the part it is of where there are several. */
    public function key(string $key): string
    {
        return $this->name === null ? $key : $key.'@'.$this->mark();
    }

    /**
     * @param  array{en: string, ar: string}  $label
     * @return array{en: string, ar: string}
     */
    public function label(array $label): array
    {
        return $this->name === null ? $label : ['en' => $label['en'].', '.$this->name, 'ar' => $label['ar'].'، '.$this->name];
    }

    /**
     * A sentence about this part, with its name before it where there are several.
     *
     * @param  array{en: string, ar: string}  $words
     * @return array{en: string, ar: string}
     */
    public function said(array $words): array
    {
        return $this->name === null ? $words : ['en' => $this->name.': '.$words['en'], 'ar' => $this->name.': '.$words['ar']];
    }

    /** Which books or which company, for the source of a figure. */
    public function mark(): string
    {
        return $this->book === null ? 'e'.$this->company->id : 'c'.$this->book['company_id'];
    }
}
