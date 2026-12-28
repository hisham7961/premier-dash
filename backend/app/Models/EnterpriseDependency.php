<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Between two things a company hangs on: the first needs the second, or the second could do its work instead. */
class EnterpriseDependency extends Model
{
    use LegalEntityScoped;

    public const NEEDS = 'needs';

    public const INSTEAD = 'instead';

    /** How far something else is ready to do the work: only named, set up, or tried. */
    public const READINESS = ['named', 'set_up', 'tried'];

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['lock_version' => 'integer', 'decided_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<EnterpriseEssential, $this> */
    public function essential(): BelongsTo
    {
        return $this->belongsTo(EnterpriseEssential::class, 'essential_id');
    }

    /** @return BelongsTo<EnterpriseEssential, $this> */
    public function onEssential(): BelongsTo
    {
        return $this->belongsTo(EnterpriseEssential::class, 'on_essential_id');
    }
}
