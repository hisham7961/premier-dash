<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\GuardrailScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * What the guardrails answered about one attempt, for one company or one legal person.
 *
 * History, so it is written once: a decision that was wrong is corrected by a
 * {@see LegalGuardrailRelease} beside it and stays as it was. The database refuses an edit too; this
 * refuses it here so that the mistake reads as a mistake rather than as a query exception.
 */
#[ScopedBy([GuardrailScope::class])]
class LegalGuardrailDecision extends Model
{
    public const SUBJECT_TYPE = 'legal_guardrail_decision';

    /** The operation went ahead. */
    public const PROCEEDED = 'proceeded';

    /** It went ahead, and the person acting was told. */
    public const WARNED = 'warned';

    /** It waits for a person who may release it. */
    public const HELD = 'held';

    /** It was refused. */
    public const BLOCKED = 'blocked';

    /** It would have been held or refused, and somebody with the authority had let it through. */
    public const RELEASED = 'released';

    /** @var list<string> Gentlest first. */
    public const EFFECTS = [self::PROCEEDED, self::WARNED, self::RELEASED, self::HELD, self::BLOCKED];

    /** The effects under which nothing happened. */
    public const STOPPED = [self::HELD, self::BLOCKED];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(static function (self $decision): void {
            throw new LogicException('A guardrail decision is never edited. Record a correction beside it.');
        });
    }

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'legal_entity_id' => 'integer',
            'actor_id' => 'integer',
            'legal_guardrail_policy_version_id' => 'integer',
            'legal_rule_version_id' => 'integer',
            'request_summary' => 'array',
            'trace' => 'array',
            'decided_at' => 'immutable_datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function policyVersion(): BelongsTo
    {
        return $this->belongsTo(LegalGuardrailPolicyVersion::class, 'legal_guardrail_policy_version_id');
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    public function releases(): HasMany
    {
        return $this->hasMany(LegalGuardrailRelease::class)->orderBy('id');
    }

    /**
     * How often each operation was decided on for one entity since a day, and with what result.
     *
     * @return array<string, array<string, int>> by operation, then by effect
     */
    public static function countedSince(int $legalEntityId, CarbonInterface $since): array
    {
        $counts = [];

        $rows = self::query()
            ->where('legal_entity_id', $legalEntityId)
            ->where('decided_at', '>=', $since)
            ->selectRaw('operation, effect, count(*) as n')
            ->groupBy('operation', 'effect')
            ->toBase()
            ->get();

        foreach ($rows as $row) {
            $counts[(string) $row->operation] ??= array_fill_keys(self::EFFECTS, 0);
            $counts[(string) $row->operation][(string) $row->effect] = (int) $row->n;
        }

        return $counts;
    }

    public function stoppedTheOperation(): bool
    {
        return in_array($this->effect, self::STOPPED, true);
    }
}
