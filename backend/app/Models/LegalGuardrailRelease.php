<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\GuardrailScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Somebody with the authority letting a stopped operation through, and why.
 *
 * Three kinds, and they are not three names for one thing:
 *
 * - an **override** says the decision was right and this person may proceed anyway;
 * - a **correction** says the decision was wrong, so it lets everybody through and opens the work of
 *   putting the record right;
 * - an **emergency** release says the check could not be made, and names what was not working.
 *
 * Each has a written reason and an end. After the end the policy applies again by itself.
 */
#[ScopedBy([GuardrailScope::class])]
class LegalGuardrailRelease extends Model
{
    public const OVERRIDE = 'override';

    public const CORRECTION = 'correction';

    public const EMERGENCY = 'emergency';

    /** @var list<string> */
    public const KINDS = [self::OVERRIDE, self::CORRECTION, self::EMERGENCY];

    public const ENGINE_UNAVAILABLE = 'engine_unavailable';

    public const RULE_SOURCE_UNAVAILABLE = 'rule_source_unavailable';

    public const INTEGRATION_UNAVAILABLE = 'integration_unavailable';

    /** @var list<string> What was not working when an emergency release was given. */
    public const BASES = [self::ENGINE_UNAVAILABLE, self::RULE_SOURCE_UNAVAILABLE, self::INTEGRATION_UNAVAILABLE];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'legal_entity_id' => 'integer',
            'granted_by' => 'integer',
            'granted_to' => 'integer',
            'granted_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public function decision(): BelongsTo
    {
        return $this->belongsTo(LegalGuardrailDecision::class, 'legal_guardrail_decision_id');
    }

    public function granter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by')->withTrashed();
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_to')->withTrashed();
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by')->withTrashed();
    }

    /** Releases that still let something through. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function isStanding(): bool
    {
        return $this->revoked_at === null && $this->expires_at !== null && $this->expires_at->isFuture();
    }
}
