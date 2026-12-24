<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketGap;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Gaps as they are kept. What a person decided about one stays, however often it is found again. */
final readonly class GapDesk
{
    /** What a person may write down by hand. The others are only ever found. */
    public const BY_HAND = ['asked_for', 'not_sold_there', 'complaint', 'price_band', 'service', 'plan_for_the_place', 'nearby'];

    public const KINDS = [...self::BY_HAND, 'sold_out_elsewhere', 'not_delivered'];

    public function __construct(private EvidenceDesk $evidence, private EntityClock $clock, private AuditLogger $audit) {}

    /** @param  array<string, mixed>  $one  {@see GapFinder} */
    public function suggest(Knowledge $who, array $one): StrategyMarketGap
    {
        return DB::transaction(function () use ($who, $one): StrategyMarketGap {
            $gap = $this->write($who, $one, StrategyMarketGap::SUGGESTED);

            if (! $gap->wasRecentlyCreated) {
                $gap = StrategyMarketGap::query()->whateverItNeeds()->lockForUpdate()->findOrFail($gap->id);
                $isTheirs = $gap->found_by === MarketBook::BY_A_PERSON;
                // It rests on what was found this time, so it takes what this takes. The words of a person stay theirs.
                $gap->fill([
                    ...($gap->state === StrategyMarketGap::GONE ? $gap->askedAgain($gap->state) : []),
                    'last_seen_on' => max($gap->last_seen_on->toDateString(), $one['seen_to']), 'state' => $gap->state === StrategyMarketGap::GONE ? StrategyMarketGap::SUGGESTED : $gap->state,
                    ...($isTheirs ? [] : [
                        'offer_key' => $one['offer']?->key, 'offer_name' => $one['offer']?->name, 'needs' => self::needs($one), 'confidence' => $one['confidence']->toKept(),
                        ...array_map(Said::allToKept(...), array_intersect_key($one, array_flip(['asked', 'offered', 'could', 'against']))),
                    ]),
                ])->save();
            }

            foreach ($one['evidence'] as $evidence) {
                $this->evidence->attach($gap, $evidence, EvidenceKind::SUPPORTS);
            }

            return $gap;
        });
    }

    /**
     * A gap that was only suggested, and that nothing shows any more, is no longer waiting for anybody. What a person
     * decided about one stays.
     *
     * @param  list<array<string, mixed>>  $found  all that was found this time, whether it was suggested or not
     * @param  list<string>  $lookedAt  where it was looked for, and all of it was read
     */
    public function letGo(array $found, array $lookedAt): void
    {
        StrategyMarketGap::query()->whateverItNeeds()->where('state', StrategyMarketGap::SUGGESTED)->whereIn('found_by', $lookedAt)->whereNotIn('identity', array_map(self::identity(...), $found))->get()
            ->each(static fn (StrategyMarketGap $gap): bool => $gap->update(['state' => StrategyMarketGap::GONE, 'against' => Said::allToKept([Said::of('strategy_markets.gaps.cause_is_gone')])]));
    }

    /** @param  array<string, mixed>  $one */
    private static function identity(array $one): string
    {
        return hash('sha256', $one['kind'].'|'.($one['market']?->id ?? 0).'|'.SameThing::fold($one['subject']));
    }

    /**
     * @param  array<string, mixed>  $one
     * @return list<string>
     */
    private static function needs(array $one): array
    {
        return array_values(array_unique([...($one['market']?->needs ?? []), ...$one['needs']]));
    }

    /**
     * @param  array<string, mixed>  $says
     * @return StrategyMarketGap|list<string>
     */
    public function enter(Knowledge $who, array $says, User $by): StrategyMarketGap|array
    {
        $offer = isset($says['offer_key']) ? OfferAtHand::of($who)[$says['offer_key']] ?? null : null;
        $market = isset($says['market_id']) ? StrategyMarket::query()->find($says['market_id']) : null;
        $problems = array_keys(array_filter(['market_not_found' => isset($says['market_id']) && $market === null, 'offer_not_found' => isset($says['offer_key']) && $offer === null]));

        if ($problems !== []) {
            return $problems;
        }

        $today = $this->clock->today($who->company)->toDateString();
        $words = static fn (?string $text): array => trim((string) $text) === '' ? [] : [Said::of('strategy_markets.in_words', ['words' => trim((string) $text)])];

        return DB::transaction(function () use ($who, $says, $by, $offer, $market, $today, $words): StrategyMarketGap|array {
            $gap = $this->write($who, $one = [
                'kind' => $says['kind'], 'market' => $market, 'subject' => $says['subject'], 'subject_ar' => $says['subject_ar'] ?? null, 'offer' => $offer, 'found_by' => MarketBook::BY_A_PERSON, 'note' => $says['note'] ?? null,
                'asked' => $words($says['asked']), 'offered' => $words($says['offered'] ?? null), 'could' => $words($says['could'] ?? null), 'against' => $words($says['against'] ?? null), 'language' => $says['language'] ?? null,
                'confidence' => Confidence::of(Confidence::LOW, Said::of('strategy_markets.gaps.somebody_says')), 'seen_from' => $today, 'seen_to' => $today, 'needs' => $market?->needs ?? [],
            ], StrategyMarketGap::CONFIRMED, $by);

            // One that this person cannot see, or that waits for nobody any more, is new for them.
            if (! $gap->wasRecentlyCreated && $gap->state !== StrategyMarketGap::GONE && $gap->mayBeReadBy($by)) {
                return ['gap_is_there'];
            }

            $gap->wasRecentlyCreated || $gap->forceFill([...$gap->askedAgain($gap->state), ...self::row($who, $one, StrategyMarketGap::CONFIRMED, $by)])->save();

            $this->evidence->attach($gap, $this->evidence->keep($who->company, new EvidenceDraft(
                EvidenceKind::STATEMENT, ['text' => $says['asked'], 'by' => (int) $by->id], Standing::OWNER_STATED, Said::of('strategy_markets.evidence.gap', ['what' => $says['subject']]), place: $market?->country,
            )), EvidenceKind::SUPPORTS);
            $this->audit->log('strategy.gap.entered', $gap, ['kind' => $gap->kind], actor: $by);

            return $gap;
        });
    }

    public function decide(StrategyMarketGap $gap, string $state, ?string $because, User $by): void
    {
        $was = $gap->state;
        $gap->forceFill(['state' => $state, 'decided_by' => $by->id, 'decided_at' => now(), 'decided_because' => $because])->save();
        $this->audit->log('strategy.gap.decided', $gap, ['state' => ['from' => $was, 'to' => $state]], actor: $by);
    }

    /** @param  array<string, mixed>  $one */
    private function write(Knowledge $who, array $one, string $state, ?User $by = null): StrategyMarketGap
    {
        return StrategyMarketGap::query()->whateverItNeeds()->createOrFirst(['legal_entity_id' => $who->company->id, 'identity' => self::identity($one)], self::row($who, $one, $state, $by));
    }

    /**
     * @param  array<string, mixed>  $one
     * @return array<string, mixed>
     */
    private static function row(Knowledge $who, array $one, string $state, ?User $by): array
    {
        $offer = $one['offer'];

        return [
            'strategy_market_id' => $one['market']?->id, 'kind' => $one['kind'], 'subject' => mb_substr($one['subject'], 0, 300), 'subject_ar' => $one['subject_ar'] ?? null, 'offer_key' => $offer?->key, 'offer_name' => $offer?->name,
            'asked' => Said::allToKept($one['asked']), 'offered' => Said::allToKept($one['offered']), 'could' => Said::allToKept($one['could']), 'against' => Said::allToKept($one['against']), 'note' => $one['note'] ?? null,
            'language' => $one['language'] ?? null, 'state' => $state, 'found_by' => $one['found_by'], 'confidence' => $one['confidence']->toKept(), 'first_seen_on' => $one['seen_from'], 'last_seen_on' => $one['seen_to'],
            'decided_by' => $by?->id, 'decided_at' => $by === null ? null : now(), 'profile_version_id' => $who->versionId, 'needs' => self::needs($one),
        ];
    }
}
