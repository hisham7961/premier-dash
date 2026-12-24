<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a person said of a site: a public body publishes there, or the law is not read there. */
class LegalHostRule extends Model
{
    public const OFFICIAL = 'official';

    public const REFUSED = 'refused';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['with_subdomains' => 'boolean'];
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function setter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by')->withTrashed();
    }
}
