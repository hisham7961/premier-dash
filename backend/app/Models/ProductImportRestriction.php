<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something that stands between a product and a border, and the rule version that says so.
 */
class ProductImportRestriction extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quota_quantity' => 'decimal:6',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ProductComplianceProfile::class, 'product_compliance_profile_id');
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    public function isInForceOn(CarbonImmutable $asOf): bool
    {
        return $asOf->gte(CarbonImmutable::parse((string) $this->effective_from))
            && ($this->effective_to === null || $asOf->lte(CarbonImmutable::parse((string) $this->effective_to)));
    }
}
