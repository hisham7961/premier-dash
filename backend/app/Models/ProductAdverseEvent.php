<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Products\ProductSafetyVocabulary;
use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A report that a product harmed somebody.
 *
 * {@see self::PERSONAL} is encrypted at rest and is read only with its own permission. Those columns are
 * hidden from every serialisation of this model, so a controller that forgets to choose its fields
 * leaks a reference and a date rather than a patient.
 */
class ProductAdverseEvent extends Model
{
    use CompanyScoped;
    use LegalEntityScoped;

    /**
     * What identifies or describes the person. The assessment is among them because it discusses the
     * patient in order to reach its conclusion.
     *
     * @var list<string>
     */
    public const PERSONAL = ['reporter_name', 'reporter_contact', 'patient_description', 'narrative', 'assessment'];

    protected $hidden = self::PERSONAL;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'reported_on' => 'date',
            'occurred_on' => 'date',
            'assessed_at' => 'datetime',
            'reporter_name' => 'encrypted',
            'reporter_contact' => 'encrypted',
            'patient_description' => 'encrypted',
            'narrative' => 'encrypted',
            'assessment' => 'encrypted',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    public function recalls(): HasMany
    {
        return $this->hasMany(ProductRecall::class, 'product_adverse_event_id');
    }

    /** What was put right about it since, oldest first. */
    public function corrections(): HasMany
    {
        return $this->hasMany(ProductAdverseEventChange::class, 'product_adverse_event_id')->orderBy('id');
    }

    public function isClosed(): bool
    {
        return $this->state === ProductSafetyVocabulary::EVENT_CLOSED;
    }

    /** Whether somebody said that it was serious. Not known is not a no, and is asked about on its own. */
    public function isSerious(): bool
    {
        return in_array($this->severity, ProductSafetyVocabulary::SERIOUS, true);
    }
}
