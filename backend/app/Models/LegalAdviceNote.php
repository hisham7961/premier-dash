<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Scopes\PrivilegeScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A note written under an engagement, by the adviser or by whoever engaged them.
 *
 * One marked privileged is absent for a reader without that key, by the same scope that keeps a
 * privileged paper from them: not in a list, not in a count, not at its own address. A note is not
 * edited afterwards. What was thought on a day is what it is kept for.
 */
class LegalAdviceNote extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::addGlobalScope(new PrivilegeScope);
    }

    protected function casts(): array
    {
        return ['privileged_at' => 'datetime'];
    }

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(UserLegalEntityAccess::class, 'engagement_id');
    }

    public function writtenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_by')->withTrashed();
    }
}
