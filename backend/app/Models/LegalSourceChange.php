<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One difference between what a source said before and what it says now, waiting for a person.
 *
 * It changes no rule. Somebody reads it, says what kind of change it is, and decides whether it
 * stands; a rule moves only when somebody drafts a new version of it and that version is approved.
 */
class LegalSourceChange extends Model
{
    public const BY_MONITORING = 'monitoring';

    public const BY_UPLOAD = 'upload';

    public const BY_TYPING = 'typed';

    public const UNCLASSIFIED = 'unclassified';

    public const FUTURE_EFFECTIVE = 'future_effective';

    /** What a person can say a difference is. `unclassified` is what it is until they have. */
    public const KINDS = ['amendment', 'repeal', 'new_instrument', self::FUTURE_EFFECTIVE, 'correction', 'reissue'];

    public const OPEN = 'open';

    public const ACCEPTED = 'accepted';

    public const REFUSED = 'refused';

    public const STATES = [self::OPEN, self::ACCEPTED, self::REFUSED];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::OPEN, 'change_kind' => self::UNCLASSIFIED];

    protected function casts(): array
    {
        return [
            'detected_at' => 'immutable_datetime',
            'comparison' => 'array',
            'takes_effect_on' => 'date',
            'read_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(LegalSource::class, 'legal_source_id');
    }

    public function check(): BelongsTo
    {
        return $this->belongsTo(LegalSourceCheck::class, 'legal_source_check_id');
    }

    public function beforeVersion(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'before_version_id');
    }

    public function beforeText(): BelongsTo
    {
        return $this->belongsTo(LegalSourceText::class, 'before_text_id');
    }

    public function afterText(): BelongsTo
    {
        return $this->belongsTo(LegalSourceText::class, 'after_text_id');
    }

    public function recordedVersion(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'recorded_version_id');
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function reader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by')->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function recommendations(): HasMany
    {
        return $this->hasMany(LegalChangeRecommendation::class);
    }

    public function impacts(): HasMany
    {
        return $this->hasMany(LegalChangeImpact::class);
    }

    /** What a model made of it, for whoever reads it. Never the reading itself. */
    public function suggestion(): HasOne
    {
        return $this->hasOne(LegalChangeSuggestion::class);
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    public function isRead(): bool
    {
        return $this->change_kind !== self::UNCLASSIFIED;
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('state', self::OPEN);
    }

    /** Announced and not yet in force: nothing it says applies to today. */
    public function scopeForthcoming(Builder $query, string $today): Builder
    {
        return $query
            ->where('state', '!=', self::REFUSED)
            ->whereNotNull('takes_effect_on')
            ->whereDate('takes_effect_on', '>', $today);
    }
}
