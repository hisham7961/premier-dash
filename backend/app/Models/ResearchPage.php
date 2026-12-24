<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One public address, how it was last found, and since when it says what it says. It never says who follows it. */
class ResearchPage extends Model
{
    public const MOVED = 'moved';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['visited_at' => 'immutable_datetime', 'read_at' => 'immutable_datetime', 'changed_at' => 'immutable_datetime', 'build' => 'array'];
    }

    /** @return BelongsTo<ResearchHost, $this> */
    public function host(): BelongsTo
    {
        return $this->belongsTo(ResearchHost::class, 'research_host_id');
    }

    /** @return BelongsTo<ResearchPage, $this> */
    public function movedTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'moved_to_id');
    }

    /** @return HasMany<ResearchPageVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ResearchPageVersion::class);
    }

    public function newestVersion(): ?ResearchPageVersion
    {
        return $this->versions()->orderByDesc('number')->first();
    }
}
