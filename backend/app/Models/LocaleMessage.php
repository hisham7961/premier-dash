<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One translated message.
 *
 * The code owns the key list and this table owns the words — a new key means new interface, which
 * is a release whatever happens to its wording.
 */
class LocaleMessage extends Model
{
    protected $guarded = ['id'];

    public function locale(): BelongsTo
    {
        return $this->belongsTo(Locale::class);
    }

    public function writtenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_by')->withTrashed();
    }
}
