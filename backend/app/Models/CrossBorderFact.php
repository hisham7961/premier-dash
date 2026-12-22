<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Models\Concerns\DatedStatement;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where each part of one supply happens, or of one class of supplies, or of a transfer of data.
 *
 * An empty column is a question nobody has answered yet. It is never the seller's own country.
 */
class CrossBorderFact extends Model
{
    use DatedStatement;
    use LegalEntityScoped;

    /** The columns somebody fills in, which are the ones a rule may ask about. */
    public const RECORDED = [
        RecordAttribute::SUPPLY_KIND, RecordAttribute::SUPPLIER_COUNTRY, RecordAttribute::CUSTOMER_COUNTRY,
        RecordAttribute::STORAGE_COUNTRY, RecordAttribute::DISPATCH_COUNTRY, RecordAttribute::DESTINATION_COUNTRY,
        RecordAttribute::CUSTOMER_IS_A_BUSINESS, RecordAttribute::DATA_CATEGORY,
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['customer_is_a_business' => 'boolean', 'is_digital_service' => 'boolean'];
    }

    /** One document is described once. Two classes of supply may share a name and stay two. */
    public function oneStandsFor(): array
    {
        return $this->invoice_id === null ? [] : ['invoice_id'];
    }

    /** The database works `is_digital_service` out for itself and refuses to be told it. */
    public function replicate(?array $except = null): static
    {
        return parent::replicate([...($except ?? []), 'is_digital_service']);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }

    /** @return array{0: string, 1: int} what an answer about it is kept under */
    public function subject(): array
    {
        return $this->invoice_id === null
            ? [CrossBorderVocabulary::ABOUT_A_CROSSING, (int) $this->id]
            : [CrossBorderVocabulary::ABOUT_AN_INVOICE, (int) $this->invoice_id];
    }
}
