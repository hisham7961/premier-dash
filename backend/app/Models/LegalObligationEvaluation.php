<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One answer an obligation was given, and everything that answer rested on.
 *
 * Written when the answer or its grounds change, so the rows of one obligation are its history. Never
 * changed and never deleted on its own: `EvaluationReplay` works the status out again from the row
 * alone, and a row that could be edited would only prove what it was last edited to say.
 */
class LegalObligationEvaluation extends Model
{
    use LegalEntityScoped;

    public const FIRST = 'first_evaluation';

    public const SCHEDULED = 'scheduled';

    public const EVIDENCE = 'evidence';

    public const REVIEW = 'review';

    public const OVERRIDE = 'override';

    public const RULE_CHANGE = 'rule_change';

    public const FACT_CHANGE = 'fact_change';

    public const DAYS_OFF_CHANGE = 'days_off_change';

    /** Periods that were over before anybody looked were asked for by the law of then. */
    public const LOOK_BACK = 'look_back';

    /** Somebody took up a duty that nothing was recorded about. */
    public const TAKEN_UP = 'taken_up';

    /** @var list<string> */
    public const CAUSES = [
        self::FIRST, self::SCHEDULED, self::EVIDENCE, self::REVIEW,
        self::OVERRIDE, self::RULE_CHANGE, self::FACT_CHANGE, self::DAYS_OFF_CHANGE,
        self::LOOK_BACK, self::TAKEN_UP,
    ];

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $hidden = ['inputs_sealed'];

    protected function casts(): array
    {
        return [
            'evaluated_at' => 'immutable_datetime',
            'judged_on' => 'date',
            'due_on' => 'date',
            'basis' => 'array',
            'sequence' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('An evaluation records what was decided and is never changed.');
        });

        static::deleting(static function (): never {
            throw new LogicException('An evaluation is kept for as long as its obligation is.');
        });
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(LegalObligation::class, 'legal_obligation_id');
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'rule_version_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caused_by')->withTrashed();
    }

    /** The last line of the entity's history, to compare with after a walk. */
    public static function latestFor(LegalEntity $entity): int
    {
        return (int) self::query()->where('legal_entity_id', $entity->id)->max('id');
    }

    /** @return list<array{kind: string, id: int}> the duties whose history gained a line since that one */
    public static function dutiesMovedSince(LegalEntity $entity, int $line): array
    {
        return self::query()
            ->where('legal_entity_id', $entity->id)
            ->where('id', '>', $line)
            ->orderBy('id')
            ->pluck('legal_obligation_id')
            ->unique()
            ->map(static fn (mixed $id): array => ['kind' => 'legal_obligation', 'id' => (int) $id])
            ->values()
            ->all();
    }
}
