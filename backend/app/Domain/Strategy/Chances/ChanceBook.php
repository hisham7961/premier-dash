<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Strategy\Chances\Finders\Sign;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\StrategyEvidence;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOpportunityMove;
use App\Models\StrategyOpportunitySign;
use App\Models\StrategyParty;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Keeps every opportunity once. A sign seen again is the same sign. A case somebody settled stays settled until
 * something new weighs enough to open it, and the step that opens it names what that was.
 */
final readonly class ChanceBook
{
    public const NEW = 'new';

    /** Something was added to one that stands. */
    public const MORE = 'more';

    public const REOPENED = 'reopened';

    public const SAME = 'same';

    /** The profile leaves it out, and nothing was opened. */
    public const LEFT_OUT = 'left_out';

    /** So much larger than all before it has to be, to open a settled case again. */
    private const MATERIAL = '1.5';

    public function __construct(private EvidenceDesk $evidence, private ChanceScore $score) {}

    /** @return array{0: string, 1: StrategyOpportunity|null} what became of a sign */
    public function record(Knowledge $who, Sign $sign, CarbonImmutable $today): array
    {
        [$what, $one] = DB::transaction(function () use ($who, $sign, $today): array {
            if ($sign->partyId !== null) {
                // They were looked up before, and nobody is joined with another from here on.
                PartyBook::oneAfterAnother((int) $who->company->id);
                $sign = $sign->ofWhoCounts(StrategyParty::whichCountsFor($sign->partyId));
            }

            $one = $this->find((int) $who->company->id, $sign->key((int) $who->company->id));

            if ($one === null) {
                if (WhyUs::leftOutBy($who, $sign->country, ...array_values($sign->title), ...array_values($sign->titled)) !== null) {
                    return [self::LEFT_OUT, null];
                }

                $one = $this->begin($who, $sign, $today);
            }

            $isNew = $one->wasRecentlyCreated;

            if ($one->last_seen_on->lessThan($today)) {
                $one->forceFill(['last_seen_on' => $today->toDateString(), 'seen_times' => $one->seen_times + 1])->save();
            }

            $digest = $sign->digest();
            // What was seen of one that was joined to this one was seen of this one.
            $before = StrategyOpportunitySign::query()->whateverItNeeds()->where('legal_entity_id', $one->legal_entity_id)
                ->whereIn('opportunity_id', StrategyOpportunity::query()->whateverItNeeds()->where('legal_entity_id', $one->legal_entity_id)->where(static fn ($its) => $its->whereKey($one->id)->orWhere('joined_to_id', $one->id))->select('id'))
                ->get(['id', 'opportunity_id', 'finder', 'digest', 'size', 'strength']);

            if ($known = $before->where('opportunity_id', $one->id)->firstWhere('digest', $digest)?->id) {
                self::isNewest($one, $sign, (int) $known);

                return [self::SAME, $one];
            }

            $its = $before->where('finder', $sign->finder);
            $isMaterial = $its->isEmpty()
                || ($sign->size !== null && $its->whereNotNull('size')->isNotEmpty() && bccomp($sign->size, bcmul((string) $its->max('size'), self::MATERIAL, 4), 4) >= 0)
                || $its->every(static fn (StrategyOpportunitySign $kept): bool => self::weakness($kept->strength) > self::weakness($sign->strength));
            $opens = ! $isNew && $isMaterial && in_array($one->stage, StrategyOpportunity::SETTLED, true)
                && WhyUs::leftOutBy($who, $one->country ?? $sign->country, ...array_values($one->titled), ...array_values($sign->title), ...array_values($sign->titled)) === null;
            $kept = $this->keep($one, $sign, $isMaterial, $opens ? $one->round + 1 : $one->round, $today);
            self::isNewest($one, $sign, (int) $kept->id);

            foreach ($this->evidenceOf($who, $sign) as $evidence) {
                $this->evidence->attach($one, $evidence, EvidenceKind::SUPPORTS);
            }

            if ($opens) {
                $this->open($one, StrategyOpportunityMove::REOPENED, StrategyOpportunity::DISCOVER, Said::of('strategy_chances.reopened', ['what' => $sign->titled]), $kept);
            }

            return [$isNew ? self::NEW : ($opens ? self::REOPENED : self::MORE), $one];
        });

        if (in_array($what, [self::NEW, self::MORE, self::REOPENED], true)) {
            $this->score->assess($one, $who, $today);
        }

        return [$what, $one];
    }

    /** Begins another round of a settled case. What was said before stays; papers, readings and reviews belong to their round. */
    public function open(StrategyOpportunity $one, string $kind, string $to, Said $why, ?StrategyOpportunitySign $sign = null, ?string $because = null, ?int $by = null): StrategyOpportunityMove
    {
        $move = $one->moves()->create([
            'legal_entity_id' => $one->legal_entity_id, 'round' => $one->round + 1, 'kind' => $kind, 'from_stage' => $one->stage, 'to_stage' => $to, 'state' => StrategyOpportunityMove::MADE,
            'said' => $why->toKept(), 'because' => $because, 'sign_id' => $sign?->id, 'made_by' => $by, 'needs' => $sign?->needs ?? [],
        ]);
        $one->forceFill([
            'stage' => $to, 'round' => $one->round + 1, 'reopened_times' => $one->reopened_times + 1, 'closed_at' => null, 'deferred_until' => null, 'started_on' => null,
            'next_review_on' => null, 'revision' => $one->revision + 1,
        ])->save();

        return $move;
    }

    /** How far a sign stands from the strongest. Whether one customer or two stand behind a small growth makes it no other growth. */
    private static function weakness(string $strength): int
    {
        return (int) array_search($strength === StrategyOpportunitySign::THIN ? StrategyOpportunitySign::FAINT : $strength, StrategyOpportunitySign::STRENGTHS, true);
    }

    /** What a question says of this now, also where it goes back to what it said before. */
    private static function isNewest(StrategyOpportunity $one, Sign $sign, int $kept): void
    {
        $its = $sign->finder.':'.$sign->key((int) $one->legal_entity_id);

        ($one->newest_signs[$its] ?? null) === $kept || $one->forceFill(['newest_signs' => [...$one->newest_signs, $its => $kept]])->save();
    }

    /** One that was joined to another is that other. */
    private function find(int $company, string $key): ?StrategyOpportunity
    {
        $one = StrategyOpportunity::query()->whateverItNeeds()->where('legal_entity_id', $company)->where('key', $key)->lockForUpdate()->first();

        return $one?->joined_to_id === null ? $one : StrategyOpportunity::query()->whateverItNeeds()->where('legal_entity_id', $company)->lockForUpdate()->find($one->joined_to_id);
    }

    private function begin(Knowledge $who, Sign $sign, CarbonImmutable $today): StrategyOpportunity
    {
        $one = StrategyOpportunity::query()->whateverItNeeds()->createOrFirst(['legal_entity_id' => $who->company->id, 'key' => $sign->key((int) $who->company->id)], [
            'type' => $sign->type, 'finder' => $sign->finder, 'idea' => $sign->idea, 'subject' => mb_substr($sign->subject, 0, 160), 'titled' => $sign->title, 'scope' => $sign->scope, 'country' => $sign->country,
            'party_id' => $sign->partyId, 'found_on' => $today->toDateString(), 'last_seen_on' => $today->toDateString(), 'next_step' => null,
            'confidence' => Confidence::of(Confidence::UNKNOWN, Said::of('strategy_chances.confidence.no_sign'))->toKept(),
            'says' => $sign->firstStep === null ? [] : ['first_step' => ['said' => $sign->firstStep->toKept(), 'needs' => []]],
            'profile_version_id' => $who->versionId, 'needs' => $sign->needs,
        ]);
        // Whoever began it in the same moment is waited for here.
        $fresh = StrategyOpportunity::query()->whateverItNeeds()->lockForUpdate()->findOrFail($one->id);
        $fresh->wasRecentlyCreated = $one->wasRecentlyCreated;

        return $fresh;
    }

    private function keep(StrategyOpportunity $one, Sign $sign, bool $isMaterial, int $round, CarbonImmutable $today): StrategyOpportunitySign
    {
        return $one->signs()->create([
            'legal_entity_id' => $one->legal_entity_id, 'round' => $round, 'finder' => $sign->finder, 'digest' => $sign->digest(), 'titled' => $sign->titled, 'told' => $sign->told, 'method' => $sign->method,
            'figures' => [...$sign->figures, ...($sign->productIds === [] ? [] : ['product_ids' => $sign->productIds]), ...($sign->largestCustomer === null ? [] : [StrategyOpportunitySign::LARGEST_CUSTOMER => $sign->largestCustomer])], 'size' => $sign->size, 'strength' => $sign->strength, 'limitations' => $sign->limitations,
            'days_from' => $sign->days[0] ?? null, 'days_to' => $sign->days[1] ?? null, 'data_as_of' => $sign->asOf, 'link' => $sign->link, 'is_material' => $isMaterial,
            'seen_on' => $today->toDateString(), 'needs' => $sign->needs,
        ]);
    }

    /** @return list<StrategyEvidence> */
    private function evidenceOf(Knowledge $who, Sign $sign): array
    {
        $kept = $sign->evidenceIds === [] ? [] : StrategyEvidence::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->whereKey($sign->evidenceIds)->get()->all();

        // What an engine worked out is evidence under the sentence it was told in.
        return $sign->companyIds === [] ? $kept : [...$kept, $this->evidence->keep($who->company, new EvidenceDraft(
            EvidenceKind::INTERNAL_FIGURE, ['metric' => $sign->finder, 'figure' => $sign->figures, 'company_ids' => $sign->companyIds, 'engine' => Figure::engine()], Standing::VERIFIED_INTERNAL,
            Said::of('strategy_chances.sign', ['title' => $sign->titled]), happenedFrom: $sign->days[0] ?? null, happenedTo: $sign->days[1] ?? null, observedAt: $sign->asOf,
            limitations: array_map(static fn (array $one): Said => Said::of('strategy_chances.sign', ['title' => $one]), $sign->limitations), needs: $sign->needs,
        ))];
    }
}
