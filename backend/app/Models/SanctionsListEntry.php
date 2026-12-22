<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One name on one version of a sanctions list.
 *
 * Public knowledge with no owner, so it carries no scope. What a company was compared with is on
 * its own screening run, which does.
 */
class SanctionsListEntry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_alias' => 'boolean'];
    }

    public function listVersion(): BelongsTo
    {
        return $this->belongsTo(SanctionsListVersion::class, 'sanctions_list_version_id');
    }
}
