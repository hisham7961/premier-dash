<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A template of one office: a role as this office wants it, to begin employees from. It holds terms and no knowledge, work, right or person. */
class WorkforceTemplate extends Model
{
    use KeptInAnOffice;

    protected $guarded = ['id'];

    protected $attributes = ['version' => 1, 'lock_version' => 1];

    protected function casts(): array
    {
        return ['office_id' => 'integer', 'version' => 'integer', 'lock_version' => 'integer', 'archived_at' => 'immutable_datetime'];
    }

    /** @return HasMany<WorkforceTemplateVersion, $this> the newest first */
    public function versions(): HasMany
    {
        return $this->hasMany(WorkforceTemplateVersion::class, 'template_id')->orderByDesc('number');
    }

    /** @return BelongsTo<User, $this> */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }
}
