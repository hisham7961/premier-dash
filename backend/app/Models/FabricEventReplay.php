<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Somebody let events be heard again: who, why, and by whom they were to be heard. */
class FabricEventReplay extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['asked_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    /** @return HasMany<FabricEventReplayed, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(FabricEventReplayed::class);
    }
}
