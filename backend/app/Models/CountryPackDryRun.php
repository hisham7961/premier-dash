<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one pack version came to when it was tried out before publication.
 *
 * It is about rules and names no company: whom a version would touch is worked out for each reader
 * from what that reader may see, and is not kept here.
 */
class CountryPackDryRun extends Model
{
    use HasFactory;

    public const PASSED = 'passed';

    public const FAILED = 'failed';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'results' => 'array',
            'ran_at' => 'immutable_datetime',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(CountryPackVersion::class, 'country_pack_version_id');
    }

    public function comparedWith(): BelongsTo
    {
        return $this->belongsTo(CountryPackVersion::class, 'compared_with_id');
    }

    public function runner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'run_by')->withTrashed();
    }

    public function passed(): bool
    {
        return $this->verdict === self::PASSED;
    }
}
