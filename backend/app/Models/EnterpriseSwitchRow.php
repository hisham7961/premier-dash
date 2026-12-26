<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Whether the connectivity center is on for one company, since when, by whom and why. Read and written by `EnterpriseSwitch`. */
class EnterpriseSwitchRow extends Model
{
    use LegalEntityScoped;

    protected $table = 'enterprise_switches';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_on' => 'boolean', 'turned_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return BelongsTo<User, $this> */
    public function turnedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'turned_by')->withTrashed();
    }
}
