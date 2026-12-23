<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\LegalFactKey;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change to what is recorded about a legal entity: since when, on whose word, and by which act.
 *
 * Appended and never rewritten, which the database holds. For an entity's identity, its places and
 * its registrations it carries the values before and after, so a past date can be read as it stood.
 * For a fact it carries neither: the fact keeps its own rows, and those are where it is masked. What
 * somebody typed beside a protected value is not copied here either, for the same reason.
 */
class LegalEntityChange extends Model
{
    use LegalEntityScoped;

    public const IDENTITY = 'identity';

    public const FACT = 'fact';

    public const ESTABLISHMENT = 'establishment';

    public const REGISTRATION = 'registration';

    /** Several holdings moved by one transfer, which is one thing that happened. */
    public const OWNERSHIP = 'ownership';

    public const CAPITAL = 'capital';

    public const LINK = 'link';

    /** One step of forming or closing the company. */
    public const LIFECYCLE_STAGE = 'lifecycle_stage';

    public const BANK_OPENING = 'bank_opening';

    public const SUBJECTS = [
        self::IDENTITY, self::FACT, self::ESTABLISHMENT, self::REGISTRATION, self::OWNERSHIP, self::CAPITAL, self::LINK,
        self::LIFECYCLE_STAGE, self::BANK_OPENING,
    ];

    /** The subjects whose rows are changed in place, so what they said before is kept here. */
    public const WITH_VALUES = [
        self::IDENTITY, self::ESTABLISHMENT, self::REGISTRATION, self::LIFECYCLE_STAGE, self::BANK_OPENING,
    ];

    public const RECORDED = 'recorded';

    /** The old value was true until the new one began. */
    public const REPLACED = 'replaced';

    /** The old value was never true. */
    public const CORRECTED = 'corrected';

    public const ENDED = 'ended';

    public const WITHDRAWN = 'withdrawn';

    public const VERIFIED = 'verified';

    public const CHANGED = 'changed';

    public const ACTIONS = [
        self::RECORDED, self::REPLACED, self::CORRECTED, self::ENDED, self::WITHDRAWN, self::VERIFIED, self::CHANGED,
    ];

    public $timestamps = false;

    protected $table = 'legal_entity_changes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'evaluation' => 'array',
            'effective_on' => 'date',
            'material' => 'boolean',
            'recorded_at' => 'datetime',
            'evaluated_at' => 'datetime',
        ];
    }

    /** Whether what this row is about, and so any note on it, is for some readers only. */
    public static function protects(string $subject, ?string $key): bool
    {
        return match ($subject) {
            self::FACT => LegalFactKey::isSensitive((string) $key),
            self::OWNERSHIP, self::CAPITAL, self::BANK_OPENING => true,
            default => false,
        };
    }

    /**
     * What there is a change of in one entity's records, and how many.
     *
     * @return array<string, int>
     */
    public static function countsOf(int $entity): array
    {
        return self::query()
            ->where('legal_entity_id', $entity)
            ->groupBy('subject')->selectRaw('subject, count(*) as changes')->pluck('changes', 'subject')
            ->map(static fn (mixed $count): int => (int) $count)->all();
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function causedBy(): BelongsTo
    {
        return $this->belongsTo(LegalGovernanceAct::class, 'caused_by_act_id');
    }

    public function evidenceDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'evidence_document_id');
    }

    /** Whether it says the earlier value was never true, and so answers for no date. */
    public function isCorrection(): bool
    {
        return in_array($this->action, [self::CORRECTED, self::WITHDRAWN], true);
    }
}
