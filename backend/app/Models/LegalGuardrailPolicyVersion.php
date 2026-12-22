<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\ThroughGuardrailPolicyScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a guardrail policy does, as one version of it said.
 *
 * Never edited. A change is a new version, a rollback is a new version that says what an old one
 * said, and ending a policy is a version that says so. The database refuses anything else, and
 * refuses a version in force whose words are not the words somebody approved.
 *
 * The three modes are the constants below and no others. {@see self::ADVISORY} is what a version is
 * when nobody said, both here and in the column.
 */
#[ScopedBy([ThroughGuardrailPolicyScope::class])]
class LegalGuardrailPolicyVersion extends Model
{
    public const ADVISORY = 'advisory';

    public const APPROVAL = 'approval';

    public const ENFORCEMENT = 'enforcement';

    /** @var list<string> */
    public const MODES = [self::ADVISORY, self::APPROVAL, self::ENFORCEMENT];

    /** Written, and not in force. Whether it was approved is the approval's to say. */
    public const PROPOSED = 'proposed';

    public const LIVE = 'live';

    public const SUPERSEDED = 'superseded';

    /** @var list<string> */
    public const STATES = [self::PROPOSED, self::LIVE, self::SUPERSEDED];

    /** Speaks about every attempt at the operation, whatever the registers say. */
    public const EVERY_TIME = 'every_time';

    /** Speaks only where the registers hold something. */
    public const ON_FINDING = 'on_finding';

    /** @var list<string> */
    public const TRIGGERS = [self::EVERY_TIME, self::ON_FINDING];

    public $timestamps = false;

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'state' => self::PROPOSED,
        'mode' => self::ADVISORY,
        'advice' => 'observe',
        'trigger' => self::ON_FINDING,
        'ends_policy' => false,
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'escalate_after_hours' => 'integer',
            'ends_policy' => 'boolean',
            'definition_version' => 'integer',
            'proposed_at' => 'immutable_datetime',
            'in_force_from' => 'immutable_datetime',
            'in_force_until' => 'immutable_datetime',
        ];
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(LegalGuardrailPolicy::class, 'legal_guardrail_policy_id');
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function restores(): BelongsTo
    {
        return $this->belongsTo(self::class, 'restores_version_id');
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by')->withTrashed();
    }

    public function activator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'put_in_force_by')->withTrashed();
    }

    public function isLive(): bool
    {
        return $this->state === self::LIVE;
    }

    public function enforces(): bool
    {
        return $this->mode === self::ENFORCEMENT && ! $this->ends_policy;
    }
}
