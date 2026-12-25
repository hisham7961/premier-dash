<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One version of a skill: whether it was checked, who reviewed it, and whether it may be used. The same for every
 * office, so it names none. Written by `SkillRegister`.
 *
 * @property string $skill_key
 * @property int $version
 * @property string $digest
 * @property string $effect
 * @property bool $is_on
 * @property string|null $off_because
 * @property CarbonImmutable|null $checked_at
 * @property list<string> $found
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $review_note
 */
class WorkforceSkill extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'is_on' => 'boolean', 'found' => 'array', 'checked_at' => 'immutable_datetime', 'reviewed_at' => 'immutable_datetime', 'reviewed_by' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }
}
