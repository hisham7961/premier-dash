<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A body that issues obligations inside one jurisdiction: a tax authority, a registrar, a ministry.
 *
 * Public legal knowledge, so not company-scoped — see {@see Jurisdiction}'s note. `website` is
 * stored and read by nothing in M1: §8's fetching is allowlisted and separately authorised, and
 * arrives in M2. Holding the address here means the allowlist is derived from a table an
 * administrator maintains rather than from a constant in code.
 */
class LegalAuthority extends Model
{
    use HasFactory;

    public const KINDS = [
        'tax', 'registrar', 'ministry', 'customs', 'labor', 'regulator',
        'court', 'municipality', 'central_bank', 'statistics', 'other',
    ];

    protected $table = 'legal_authorities';

    protected $guarded = ['id'];

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    public function displayName(string $locale = 'en'): string
    {
        return $locale === 'ar' && $this->name_ar ? (string) $this->name_ar : (string) $this->name;
    }
}
