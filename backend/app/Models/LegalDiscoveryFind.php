<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One address a walk came upon, and what became of it. */
class LegalDiscoveryFind extends Model
{
    /** It is a source now that nobody entered. */
    public const OBSERVED = 'observed';

    /** It was a source already. */
    public const KNOWN = 'known';

    public const REFUSED = 'refused';

    public const STATES = [self::OBSERVED, self::KNOWN, self::REFUSED];

    protected $guarded = ['id'];

    public function discovery(): BelongsTo
    {
        return $this->belongsTo(LegalDiscovery::class, 'legal_discovery_id');
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(LegalSource::class, 'legal_source_id');
    }
}
