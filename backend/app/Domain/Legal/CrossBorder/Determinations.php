<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Tax\TaxStanding;
use App\Models\CrossBorderDetermination;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\TaxTreatyVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The answers that are kept, and how each is given again.
 *
 * An answer is decided from the case that is stored with it and from nothing else, so asking the
 * stored case again is the same act as asking it the first time. Where the facts or the rules have
 * moved on, the new answer is a new row and the old one keeps the versions it was given under.
 */
final readonly class Determinations
{
    /** Raised when the way a case is decided changes, so that an old answer says which way it was. */
    public const ENGINE = '1';

    public function __construct(private AuditLogger $audit) {}

    /**
     * Decide a case and keep the answer, or hand back the one that already stands.
     *
     * @param  array{0: string, 1: int}  $subject  what it is about
     * @param  array<string, mixed>  $case
     */
    public function keep(LegalEntity $entity, array $subject, array $case, CarbonImmutable $asOf, ?User $by): CrossBorderDetermination
    {
        $fingerprint = self::fingerprint($case);

        $standing = $this->standing($entity, $case['question'], $subject);
        $decision = self::decide($case);

        // Both, because a protected value is named in the case and not held by it: the same case
        // comes out differently once the row it names has been corrected.
        if ($standing?->fingerprint === $fingerprint && self::isWhatWasKept($decision, $standing)) {
            return $standing;
        }

        return DB::transaction(function () use ($entity, $subject, $case, $asOf, $by, $fingerprint, $decision, $standing): CrossBorderDetermination {
            // The index allows one standing answer, so the old one steps aside before the new one is
            // written and is pointed at it straight after.
            $standing?->forceFill(['superseded_by_id' => $standing->id])->save();

            /** @var CrossBorderDetermination $row */
            $row = CrossBorderDetermination::query()->create([
                'legal_entity_id' => (int) $entity->id,
                'question' => $case['question'],
                'subject_type' => $subject[0],
                'subject_id' => $subject[1],
                'jurisdiction_id' => $decision->jurisdictionId,
                'status' => $decision->status,
                'outcome' => $decision->outcome,
                'result' => $decision->stored(),
                'case_put' => $case,
                'rule_version_ids' => self::versionsIn($case),
                'treaty_version_id' => $decision->result['treaty_version_id'] ?? null,
                'as_of' => $asOf->toDateString(),
                'engine_version' => self::ENGINE,
                'fingerprint' => $fingerprint,
                'reviewer_permission' => $decision->reviewer,
                'determined_by' => $by?->id,
                'determined_at' => CarbonImmutable::now(),
            ]);

            $standing?->forceFill(['superseded_by_id' => $row->id])->save();

            $this->audit->log('legal.cross_border.determined', $row, [], [
                'legal_entity_id' => (int) $entity->id,
                'question' => $case['question'],
                'status' => $decision->status,
                'replaces' => $standing?->id,
            ], $by);

            return $row;
        });
    }

    /**
     * Whether a case would come to something else than the answer that stands.
     *
     * @param  array<string, mixed>  $case
     */
    public function moves(CrossBorderDetermination $row, array $case): bool
    {
        return $row->fingerprint !== self::fingerprint($case) || ! self::isWhatWasKept(self::decide($case), $row);
    }

    /**
     * Give a stored answer again from what was stored with it.
     *
     * @return array{status: string, outcome: string|null, agrees: bool}
     */
    public function replay(CrossBorderDetermination $row): array
    {
        $again = self::decide($row->case_put);

        return [
            'status' => $again->status,
            'outcome' => $again->outcome,
            'agrees' => self::isWhatWasKept($again, $row),
        ];
    }

    /** @param  array{0: string, 1: int}  $subject */
    public function standing(LegalEntity $entity, string $question, array $subject): ?CrossBorderDetermination
    {
        return CrossBorderDetermination::query()
            ->where('legal_entity_id', $entity->id)
            ->where('question', $question)
            ->where('subject_type', $subject[0])
            ->where('subject_id', $subject[1])
            ->standing()
            ->first();
    }

    /**
     * What the case comes to, and the same thing every time.
     *
     * @param  array<string, mixed>  $case
     */
    public static function decide(array $case): Decision
    {
        $versions = LegalRuleVersion::query()->whereKey(self::versionsIn($case))->get()->keyBy('id');
        $isAPayment = $case['question'] === CrossBorderVocabulary::WITHHOLDING;
        $protected = $isAPayment ? Payment::protectedAgain($case['sources']) : [];

        $case = AskedRules::putAgain($case, $versions, $protected);

        return match ($case['question']) {
            CrossBorderVocabulary::PERMANENT_ESTABLISHMENT => EstablishmentExposure::decide($case, $versions),
            CrossBorderVocabulary::RESIDENCE,
            CrossBorderVocabulary::ECONOMIC_NEXUS,
            CrossBorderVocabulary::TREATY_ENTITLEMENT => TaxStanding::decide($case, $versions),
            CrossBorderVocabulary::WITHHOLDING => Withholding::decide(
                $case, $versions,
                TaxTreatyVersion::query()->with('rates')->whereKey($case['treaty_version_ids'])->get()->keyBy('id'),
                $protected,
            ),
            default => SupplyQuestion::decide($case, $versions),
        };
    }

    /**
     * @param  array<string, mixed>  $case
     * @return list<int>
     */
    private static function versionsIn(array $case): array
    {
        $ids = array_map(intval(...), [...array_column($case['asked'], 'rule_version_id'), ...ReliefAtHome::versionsIn($case)]);
        sort($ids);

        return array_values(array_unique($ids));
    }

    private static function isWhatWasKept(Decision $decision, CrossBorderDetermination $row): bool
    {
        return $decision->status === $row->status
            && $decision->outcome === $row->outcome
            && $decision->jurisdictionId === ($row->jurisdiction_id === null ? null : (int) $row->jurisdiction_id)
            // `==`, because the database keeps the keys of an object in its own order.
            && $decision->stored() == $row->result;
    }

    /** @param  array<string, mixed>  $case */
    private static function fingerprint(array $case): string
    {
        return hash('sha256', json_encode([self::ENGINE, $case], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }
}
