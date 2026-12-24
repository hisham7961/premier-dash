<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one company wants looked for in the law. Without a row the usual holds. */
class LegalResearchPreference extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected $attributes = ['is_on' => true, 'may_pay' => true, 'left_out_places' => '[]'];

    protected function casts(): array
    {
        return ['is_on' => 'boolean', 'may_pay' => 'boolean', 'topics' => 'array', 'languages' => 'array', 'left_out_places' => 'array'];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }
}
