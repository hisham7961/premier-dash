<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An address an authority takes filings at.
 *
 * Two separate things are recorded about it and both are needed: that somebody checked it is the
 * authority's own, and that somebody allowed this platform to talk to it.
 */
class LegalFilingEndpoint extends Model
{
    public const TEST = 'test';

    public const LIVE = 'live';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['verified_at' => 'immutable_datetime', 'host_approved_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<LegalAuthority, $this> */
    public function authority(): BelongsTo
    {
        return $this->belongsTo(LegalAuthority::class, 'authority_id');
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public function hostIsApproved(): bool
    {
        return $this->host_approved_at !== null;
    }
}
