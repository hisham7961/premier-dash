<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyEvidence;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOpportunityReading;
use App\Models\StrategyOpportunityReview;
use App\Models\StrategyPaperVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What came in against what was agreed, by the measures and days of the paper that was said yes to.
 *
 * A day that is not over, or whose books were not read, has no reading yet and is read again. One that is known stays
 * as it was read, so that nobody's review is about figures that moved since.
 */
final readonly class FollowUp
{
    /** Stages in which what was agreed is measured. */
    public const FOLLOWED = [StrategyOpportunity::IN_PROGRESS, StrategyOpportunity::COMPLETED, StrategyOpportunity::OUTCOME_REVIEW];

    /** What somebody may decide where it goes otherwise than agreed. */
    public const WAYS = ['continue', 'repair', 'change_the_plan', 'stop', 'do_more'];

    public function __construct(private FigureRead $figures, private EvidenceDesk $evidence, private ChanceDesk $desk, private ChanceScore $score, private EntityClock $clock, private AuditLogger $audit) {}

    /** The version that was agreed to in this round. */
    public static function agreed(StrategyOpportunity $one): ?StrategyPaperVersion
    {
        $step = StagesOfAnOpportunity::approvedStep($one);

        return $step?->paper_version_id === null ? null : StrategyPaperVersion::query()->whateverItNeeds()->where('legal_entity_id', $one->legal_entity_id)->find($step->paper_version_id);
    }

    /** @return int how many figures came in that were not known before */
    public function read(Knowledge $who, StrategyOpportunity $one): int
    {
        $version = self::agreed($one);
        $today = $this->clock->today($who->company)->toDateString();
        $known = 0;

        foreach ($version?->content['measures'] ?? [] as $measure) {
            foreach (($measure['metric'] ?? null) === null ? [] : $measure['checkpoints'] as $point) {
                if ($point['on'] >= $today || $this->isKnown($one, $measure['key'], $point['on'])) {
                    continue;
                }

                $last = CarbonImmutable::parse($point['on']);
                $days = DateRange::of($last->subDays((int) $measure['over_days'] - 1)->toDateString(), $last->toDateString());
                [$figure, $why] = $this->figures->over($who, $measure['metric'], $days);
                $currency = $figure?->metric->money()?->currency;

                if ($currency !== null && ($measure['currency'] ?? $currency) !== $currency) {
                    [$figure, $why] = [null, Said::of('strategy_chances.not_read.other_currency')];
                }

                $evidence = $figure === null ? null : $this->evidence->keep($who->company, EvidenceDraft::ofFigure($figure));
                $this->keep($one, $version, $measure, $point, $days, $figure?->metric->decimal(), $currency, $why, $evidence, null, null);
                $evidence !== null && $this->evidence->attach($one, $evidence, EvidenceKind::CONTEXT);
                $known += $figure === null ? 0 : 1;
            }
        }

        return $known;
    }

    /**
     * A figure somebody counted, for a measure no engine reads.
     *
     * @return StrategyOpportunityReading|list<string>
     */
    public function counted(Knowledge $who, StrategyOpportunity $one, string $key, string $on, string $value, string $how, string $language, User $by): StrategyOpportunityReading|array
    {
        $version = self::agreed($one);
        $measure = array_values(array_filter($version?->content['measures'] ?? [], static fn (array $its): bool => $its['key'] === $key))[0] ?? null;
        $point = array_values(array_filter($measure['checkpoints'] ?? [], static fn (array $its): bool => $its['on'] === $on))[0] ?? null;
        $problems = array_keys(array_filter([
            'not_followed_now' => ! in_array($one->stage, self::FOLLOWED, true),
            'measure_not_found' => $point === null,
            'part_not_shown' => $version !== null && ! $this->score->mayRead($by, (int) $who->company->id, $version->needs),
            'measured_by_itself' => ($measure['metric'] ?? null) !== null,
            'day_not_over' => $on >= $this->clock->today($who->company)->toDateString(),
            'is_known_already' => $point !== null && $this->isKnown($one, $key, $on),
        ]));

        if ($problems !== []) {
            return $problems;
        }

        return DB::transaction(function () use ($who, $one, $version, $measure, $point, $value, $how, $language, $by): StrategyOpportunityReading {
            $last = CarbonImmutable::parse($point['on']);
            $evidence = $this->desk->stated($who, $how, $language, $by, $version->needs);
            $this->evidence->attach($one, $evidence, EvidenceKind::CONTEXT);
            $kept = $this->keep($one, $version, $measure, $point, DateRange::of($last->subDays((int) $measure['over_days'] - 1)->toDateString(), $last->toDateString()), $value, $measure['currency'] ?? null, null, $evidence, $how, $by);
            $this->audit->log('strategy.opportunity.measured', $one, ['measure' => $measure['key'], 'on' => $point['on']], actor: $by);

            return $kept;
        });
    }

    /**
     * What somebody concludes from it: why it went as it did, what is done now, and at the end what was learned.
     *
     * @param  array{kind: string, reasons: list<string>, chosen: string|null, outcome: string|null, lesson: string|null, next_review_on: string|null, evidence_ids?: list<int>}  $says
     * @return StrategyOpportunityReview|list<string>
     */
    public function review(Knowledge $who, StrategyOpportunity $one, array $says, string $language, int $revision, User $by): StrategyOpportunityReview|array
    {
        $today = $this->clock->today($who->company)->toDateString();
        $isTheEnd = $says['kind'] === StrategyOpportunityReview::OUTCOME;
        $ids = array_values(array_unique($says['evidence_ids'] ?? []));
        $version = self::agreed($one);
        $problems = array_keys(array_filter([
            'not_followed_now' => ! in_array($one->stage, $isTheEnd ? [StrategyOpportunity::OUTCOME_REVIEW, StrategyOpportunity::ABANDONED] : self::FOLLOWED, true),
            'part_not_shown' => $version !== null && ! $this->score->mayRead($by, (int) $who->company->id, $version->needs),
            'lesson_missing' => $isTheEnd && (trim((string) ($says['lesson'] ?? '')) === '' || ($says['outcome'] ?? null) === null),
            'day_is_over' => ($says['next_review_on'] ?? null) !== null && $says['next_review_on'] <= $today,
            'day_missing' => ! $isTheEnd && ($says['next_review_on'] ?? null) === null && ($says['chosen'] ?? null) !== 'stop',
            'evidence_not_found' => $this->evidence->among($who->company, $ids, $by)->rows->count() !== count($ids),
        ]));

        if ($problems !== []) {
            return $problems;
        }

        return DB::transaction(function () use ($who, $one, $says, $language, $revision, $by, $today, $ids, $version, $isTheEnd): StrategyOpportunityReview|array {
            $held = StrategyOpportunity::query()->lockForUpdate()->findOrFail($one->id);

            if ((int) $held->revision !== $revision) {
                return ['somebody_was_faster'];
            }

            $stood = $held->readings()->where('round', $held->round)->orderBy('days_to')->get()->map(static fn (StrategyOpportunityReading $its): array => [
                'measure' => $its->measure, 'on' => $its->days_to->toDateString(), 'state' => $its->state, 'actual' => $its->actual['value'], 'expected' => $its->agreed['expected'],
            ])->all();
            $review = $held->reviews()->create([
                'legal_entity_id' => $held->legal_entity_id, 'round' => $held->round, 'kind' => $says['kind'], 'on_day' => $today, 'stood' => $stood, 'reasons' => array_values($says['reasons'] ?? []),
                'chosen' => $says['chosen'] ?? null, 'outcome' => $isTheEnd ? $says['outcome'] : null, 'lesson' => $says['lesson'] ?? null, 'language' => $language, 'about' => $ids,
                'next_review_on' => $says['next_review_on'] ?? null, 'written_by' => $by->id, 'needs' => array_values(array_unique([...$held->needs, ...$version?->needs ?? []])),
            ]);
            $held->forceFill(['next_review_on' => $says['next_review_on'] ?? null, 'revision' => $held->revision + 1])->save();

            foreach (StrategyEvidence::query()->where('legal_entity_id', $held->legal_entity_id)->whereKey($ids)->get() as $row) {
                $this->evidence->attach($held, $row, EvidenceKind::CONTEXT);
            }

            // What was learned is found again wherever evidence is looked for, long after this case is closed.
            if ($isTheEnd) {
                $this->evidence->attach($held, $this->desk->stated($who, (string) $says['lesson'], $language, $by, $review->needs), EvidenceKind::CONTEXT);
            }

            $this->audit->log('strategy.opportunity.reviewed', $held, ['kind' => $review->kind, 'outcome' => $review->outcome, 'chosen' => $review->chosen], actor: $by);
            $one->setRawAttributes($held->refresh()->getAttributes(), true);

            return $review;
        });
    }

    private function isKnown(StrategyOpportunity $one, string $measure, string $on): bool
    {
        return $one->readings()->whateverItNeeds()->where('round', $one->round)->where('measure', $measure)->where('days_to', $on)->where('state', '!=', StrategyOpportunityReading::NOT_KNOWN)->exists();
    }

    /**
     * @param  array<string, mixed>  $measure
     * @param  array<string, mixed>  $point
     */
    private function keep(StrategyOpportunity $one, StrategyPaperVersion $version, array $measure, array $point, DateRange $days, ?string $value, ?string $currency, ?Said $why, ?StrategyEvidence $evidence, ?string $note, ?User $by): StrategyOpportunityReading
    {
        $off = $value === null ? null : bcsub($value, $point['expected'], 3);
        $isUp = ($measure['is_better'] ?? 'up') === 'up';
        $state = match (true) {
            $value === null => StrategyOpportunityReading::NOT_KNOWN,
            bccomp($value, $point['low'], 6) < 0 => $isUp ? StrategyOpportunityReading::WORSE : StrategyOpportunityReading::BETTER,
            bccomp($value, $point['high'], 6) > 0 => $isUp ? StrategyOpportunityReading::BETTER : StrategyOpportunityReading::WORSE,
            default => StrategyOpportunityReading::WITHIN,
        };

        return StrategyOpportunityReading::query()->whateverItNeeds()->updateOrCreate(['opportunity_id' => $one->id, 'round' => $one->round, 'measure' => $measure['key'], 'days_to' => $days->endDate()], [
            'legal_entity_id' => $one->legal_entity_id, 'paper_version_id' => $version->id, 'days_from' => $days->startDate(), 'actual' => ['value' => $value, 'currency' => $currency, 'why' => $why?->toKept()],
            'agreed' => ['name' => $measure['name'], 'expected' => $point['expected'], 'low' => $point['low'], 'high' => $point['high'], 'baseline' => $measure['baseline']['value'] ?? null, 'is_better' => $measure['is_better'] ?? 'up'],
            'variance' => $off === null ? null : ['value' => $off, 'percent' => bccomp($point['expected'], '0', 6) === 0 ? null : bcmul(bcdiv($off, ltrim($point['expected'], '-'), 8), '100', 1)],
            'state' => $state, 'note' => $note, 'evidence_id' => $evidence?->id, 'read_by' => $by?->id, 'read_at' => now(), 'needs' => $version->needs,
        ]);
    }
}
