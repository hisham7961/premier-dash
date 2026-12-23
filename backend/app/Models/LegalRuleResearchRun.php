<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One time a model was asked to draft the rules of a place on a subject, by somebody or by the legal
 * officer at the cost of whoever stands in `asked_by`.
 *
 * The law belongs to nobody, so the row names no company and everybody who may read the law may read it.
 */
class LegalRuleResearchRun extends Model
{
    public const WAITING = 'waiting';

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const STOPPED = 'stopped';

    /** Asked for and not at its end. */
    public const UNDER_WAY = [self::WAITING, self::RUNNING];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'left_out' => 'array',
            'begun_by_officer' => 'boolean',
            'asked_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function packVersion(): BelongsTo
    {
        return $this->belongsTo(CountryPackVersion::class, 'country_pack_version_id');
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    /** @return HasMany<LegalRuleResearchText, $this> */
    public function texts(): HasMany
    {
        return $this->hasMany(LegalRuleResearchText::class)->orderBy('id');
    }

    /**
     * What it wrote. One carried on into a later version of the subject is the same draft and is not
     * among them twice.
     *
     * @return HasMany<LegalRuleResearchProposal, $this>
     */
    public function proposals(): HasMany
    {
        return $this->hasMany(LegalRuleResearchProposal::class)->whereNull('carried_from_id')->orderBy('id');
    }

    public function isUnderWay(): bool
    {
        return in_array($this->state, self::UNDER_WAY, true);
    }
}
