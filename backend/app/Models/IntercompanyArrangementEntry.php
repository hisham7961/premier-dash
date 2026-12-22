<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One thing that happened under an arrangement, on a day, for an amount.
 */
class IntercompanyArrangementEntry extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entry_on' => 'date',
            'period_from' => 'date',
            'period_to' => 'date',
            'amount' => 'decimal:6',
        ];
    }

    public function arrangement(): BelongsTo
    {
        return $this->belongsTo(IntercompanyArrangement::class, 'intercompany_arrangement_id');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(IntercompanyAllocationShare::class, 'intercompany_arrangement_entry_id');
    }
}
