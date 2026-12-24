<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Intelligence\Feasibility\ProjectEngine;
use App\Domain\Intelligence\Feasibility\ProjectFigures;
use App\Domain\Intelligence\Feasibility\ProjectPlan;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketEntry;
use App\Models\StrategyMarketEntryVersion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * The paper on going into a market: what it takes, what it costs, when it pays back, and what holds it back.
 *
 * The figures come out of the feasibility engine. The law is read each time the paper is read and stands beside it.
 * A paper that is ready is a paper somebody can decide on. It approves nothing, opens nothing and spends nothing.
 */
final readonly class EntryDesk
{
    /** What a paper still asks for, as a task. */
    public const TASK = 'strategy.markets.entry';

    /** What a line of the plan is for. */
    public const WHAT_FOR = ['goods', 'stock', 'people', 'premises', 'logistics', 'customs', 'payment', 'banking', 'marketing', 'product_rules', 'approvals', 'technology', 'formation', 'sales', 'other'];

    /** What has to be settled before anybody can say that going in is prepared. */
    public const ASKS = ['stock', 'people', 'capital', 'logistics', 'customs', 'payment', 'banking', 'premises', 'product_rules', 'approvals'];

    public const SETTLED = 'settled';

    public const OPEN = 'open';

    public const NOT_NEEDED = 'not_needed';

    public const STATES_OF_AN_ASK = [self::SETTLED, self::OPEN, self::NOT_NEEDED];

    /** Why a plan that was worked out has no month in which it breaks even. */
    private const NEVER_EVEN = ['never_covers_its_costs', 'no_sales'];

    /** A line that rests on one of these says where it comes from. */
    private const NAMES_ITS_SOURCE = ['verified', 'quoted', 'observed'];

    public function __construct(
        private ProjectEngine $engine, private MarketBook $book, private PlaceBook $places, private InOneCurrency $money, private LawOfMarkets $law, private EntityClock $clock, private AuditLogger $audit,
    ) {}

    /**
     * A plan worked out and kept nowhere, at the rates of the company's own books.
     *
     * @param  array<string, mixed>  $plan  as {@see ProjectPlan::of()} takes it, and `what_for` with each line
     * @return array{figures: ProjectFigures|null, what_for: array<string, string>, problems: list<string>}
     */
    public function work(Knowledge $who, array $plan): array
    {
        $whatFor = $problems = [];

        foreach ($plan['lines'] ?? [] as $at => $line) {
            $whatFor[(string) $line['key']] = $line['what_for'] ?? 'other';
            $problems[] = in_array($line['basis'], self::NAMES_ITS_SOURCE, true) && trim((string) ($line['source'] ?? '')) === '' ? 'line_needs_a_source' : null;
            unset($plan['lines'][$at]['what_for']);
        }

        $isTurned = array_any($plan['lines'] ?? [], static fn (array $line): bool => ($line['currency'] ?? $plan['currency']) !== $plan['currency']);
        $problems[] = $isTurned && ! $this->money->hasRatesOfItsOwn($who) ? 'no_rates_of_its_own' : null;
        $problems = array_values(array_unique(array_filter($problems)));

        return ['figures' => $problems === [] ? $this->engine->work(ProjectPlan::of($plan), $this->money->companyOf($who)) : null, 'what_for' => $whatFor, 'problems' => $problems];
    }

    /**
     * @param  array<string, mixed>  $says  name, and what a version says
     * @return StrategyMarketEntry|list<string>
     */
    public function begin(Knowledge $who, StrategyMarket $market, array $says, MarketLaw $law, User $by): StrategyMarketEntry|array
    {
        $worked = $this->work($who, $says['plan']);
        $problems = [...$worked['problems'], ...$this->unknownOffers($who, $says)];

        if ($problems !== []) {
            return $problems;
        }

        return DB::transaction(function () use ($who, $market, $says, $law, $by, $worked): StrategyMarketEntry {
            $entry = StrategyMarketEntry::query()->create([
                'legal_entity_id' => $who->company->id, 'strategy_market_id' => $market->id, 'name' => $says['name'], 'state' => StrategyMarketEntry::DRAFT, 'started_by' => $by->id, 'needs' => $market->needs,
            ]);
            $this->write($who, $entry, $says, $worked, $law, $by);
            $this->audit->log('strategy.entry.begun', $entry, ['market_id' => (int) $market->id], actor: $by);

            return $entry;
        });
    }

    /**
     * A new version. What was ready before is a draft again: it says something else now.
     *
     * @param  array<string, mixed>  $says
     * @return StrategyMarketEntryVersion|list<string>
     */
    public function revise(Knowledge $who, StrategyMarketEntry $entry, array $says, MarketLaw $law, User $by): StrategyMarketEntryVersion|array
    {
        $worked = $this->work($who, $says['plan']);
        $problems = [...$worked['problems'], ...$this->unknownOffers($who, $says)];

        return $problems !== [] ? $problems : DB::transaction(function () use ($who, $entry, $says, $law, $by, $worked): StrategyMarketEntryVersion|array {
            $entry = StrategyMarketEntry::query()->lockForUpdate()->findOrFail($entry->id);

            if ($entry->newest->version !== $says['written_on_version']) {
                return ['somebody_wrote_a_newer_one'];
            }

            $version = $this->write($who, $entry, $says, $worked, $law, $by, $entry->newest->version + 1);
            $entry->forceFill(['state' => StrategyMarketEntry::DRAFT, 'decided_by' => null, 'decided_at' => null, 'decided_because' => null])->save();
            $this->audit->log('strategy.entry.revised', $entry, ['version' => $version->version], actor: $by);

            return $version;
        });
    }

    /**
     * What somebody says of the version they have in front of them. One that was written since then is not decided
     * with it.
     *
     * @return list<string> what stands in the way
     */
    public function decide(Knowledge $who, StrategyMarketEntry $entry, int $onVersion, string $state, ?string $because, User $by): array
    {
        return DB::transaction(function () use ($who, $entry, $onVersion, $state, $because, $by): array {
            $entry = StrategyMarketEntry::query()->with(['market.place', 'newest'])->lockForUpdate()->findOrFail($entry->id);

            if ($entry->newest->version !== $onVersion) {
                return ['somebody_wrote_a_newer_one'];
            }

            $inTheWay = $state === StrategyMarketEntry::READY ? array_values(array_unique(array_column($this->inTheWay($who, $entry), 'what'))) : [];

            if ($inTheWay !== []) {
                return $inTheWay;
            }

            $was = $entry->state;
            $entry->forceFill(['state' => $state, 'decided_by' => $by->id, 'decided_at' => now(), 'decided_because' => $because])->save();
            $this->audit->log('strategy.entry.decided', $entry, ['state' => ['from' => $was, 'to' => $state], 'version' => $onVersion], actor: $by);

            return [];
        });
    }

    /**
     * What keeps the newest version from being decided on today, whatever was said of it before.
     *
     * @param  \ArrayObject<string, LegalStanding>|null  $read  {@see LawOfMarkets::of()}
     * @return list<array{what: string, said: Said, is_in_the_way: bool}>
     */
    public function inTheWay(Knowledge $who, StrategyMarketEntry $entry, ?\ArrayObject $read = null): array
    {
        return array_values(array_filter($this->holdsBack($who, $entry, $entry->newest, $this->law->ofEntry($who, $entry, $read)), static fn (array $one): bool => $one['is_in_the_way']));
    }

    /**
     * The same for a paper somebody called ready; the others say of themselves that they are not.
     *
     * @param  \ArrayObject<string, LegalStanding>|null  $read
     * @return list<array{what: string, said: Said, is_in_the_way: bool}>
     */
    public function whyNotReady(Knowledge $who, StrategyMarketEntry $entry, ?\ArrayObject $read = null): array
    {
        return $entry->state === StrategyMarketEntry::READY ? $this->inTheWay($who, $entry, $read) : [];
    }

    /**
     * Whether a paper somebody called ready still is. That a reader may not see the law says nothing against it.
     *
     * @param  \ArrayObject<string, LegalStanding>|null  $read
     */
    public function isStillReady(Knowledge $who, StrategyMarketEntry $entry, ?\ArrayObject $read = null): bool
    {
        return $entry->state === StrategyMarketEntry::READY && array_all($this->inTheWay($who, $entry, $read), static fn (array $one): bool => $one['what'] === 'law_not_shown');
    }

    /**
     * What holds it back as it stands now, the hard ones first. One that is in the way keeps the paper from being
     * ready; the others are for whoever decides.
     *
     * @return list<array{what: string, said: Said, is_in_the_way: bool}>
     */
    public function holdsBack(Knowledge $who, StrategyMarketEntry $entry, StrategyMarketEntryVersion $version, MarketLaw $law): array
    {
        $told = [];
        $say = static function (string $what, bool $isInTheWay, array $with = []) use (&$told): void {
            $told[] = ['what' => $what, 'said' => Said::of('strategy_markets.holds_back.'.$what, $with), 'is_in_the_way' => $isInTheWay];
        };
        $cases = $version->figures['cases'];
        $base = $cases['base']['figures'];
        $market = $entry->market;

        foreach ($law->inTheWay() as $one) {
            $told[] = [...$one, 'is_in_the_way' => true];
        }

        $isOneCountry = count($this->book->placesOf($market)) === 1;

        foreach ($this->book->leftOut($who, $market) as $country) {
            $told[] = ['what' => 'left_out_by_the_profile', 'said' => $isOneCountry ? Said::of('strategy_markets.holds_back.left_out_by_the_profile') : Said::of('strategy_markets.holds_back.left_out_by_the_profile_in', ['country' => $this->places->name($country)]), 'is_in_the_way' => true];
        }

        $market->state === StrategyMarket::SET_ASIDE && $say('market_is_set_aside', true);
        ($base['net_cash']['value'] ?? null) === null && $say('figures_not_known', true);
        ($cases['worst'] ?? null) === null && $say('no_worse_case', true);

        foreach (self::openAsks($version) as $ask) {
            $say('ask_open', true, ['ask' => Said::of('strategy_markets.asks.'.$ask)]);
        }

        foreach ($this->againstTheLimits($who, $version, $base['lowest_cash'] ?? []) as $kind => $isPassed) {
            $isPassed === false || $say($isPassed === null ? 'limit_not_compared' : 'more_than_the_limit', false, ['limit' => Said::of('strategy_markets.limits.'.$kind)]);
        }

        self::isNegative($base['net_cash'] ?? []) && $say('money_does_not_come_back', false);
        self::isNegative($base['npv'] ?? []) && $say('worth_less_than_it_costs', false);
        ($base['break_even_month']['value'] ?? null) === null && in_array($base['break_even_month']['meta']['why'] ?? null, self::NEVER_EVEN, true) && $say('never_breaks_even', false);
        self::isNegative($cases['worst']['figures']['net_cash'] ?? []) && $say('worse_case_loses_money', false);
        ($version->figures['counts_as_nought'] ?? []) !== [] && $say('something_counts_as_nought', false);
        ($version->figures['rests_on']['assumed'] ?? 0) > 0 && $say('rests_on_assumptions', false, ['count' => (int) $version->figures['rests_on']['assumed'], 'of' => array_sum($version->figures['rests_on'])]);
        $version->profile_version_id !== $who->versionId && $say('profile_is_newer', false);
        $version->law_digest !== null && $law->whole->state !== LegalStanding::NOT_PERMITTED && $version->law_digest !== self::digest($law->whole) && $say('law_is_read_otherwise_now', false);

        return $told;
    }

    /** What the law was when a paper was written, as a mark that says nothing of it. */
    public static function digest(LegalStanding $law): string
    {
        return hash('sha256', json_encode([$law->state, $law->blockers, $law->conditions, array_map(static fn ($one): array => [$one->type, $one->id, $one->version], $law->references)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** @return list<string> */
    private static function openAsks(StrategyMarketEntryVersion $version): array
    {
        $settled = array_column(array_filter($version->asks, static fn (array $one): bool => $one['state'] !== self::OPEN), 'key');

        return array_values(array_diff(self::ASKS, $settled));
    }

    /** @param  array<string, mixed>  $metric */
    private static function isNegative(array $metric): bool
    {
        return preg_match('/^-\d/', (string) ($metric['value'] ?? '')) === 1 && ! BigDecimal::of($metric['value'])->isZero();
    }

    /**
     * The most money that is out at once, beside each limit in money the profile names.
     *
     * @param  array<string, mixed>  $lowest
     * @return array<string, bool|null> whether it goes beyond, by the kind of the limit; null where nobody can say
     */
    private function againstTheLimits(Knowledge $who, StrategyMarketEntryVersion $version, array $lowest): array
    {
        $all = [];

        foreach ($who->limits() as $one) {
            $limit = is_array($one->value) && in_array($one->value['kind'] ?? null, ['budget', 'working_capital'], true) ? $one->value : [];

            if (preg_match('/^\d+(\.\d+)?$/', (string) ($limit['amount'] ?? '')) !== 1 || ! isset($limit['currency'])) {
                continue;
            }

            $most = $this->money->put($who, (string) $limit['amount'], $limit['currency'], $version->figures['currency'], $this->clock->today($who->company));
            $isPassed = match (true) {
                ($lowest['value'] ?? null) === null => null,
                // Nothing is ever out, so no limit is reached at any rate.
                ! self::isNegative($lowest) => false,
                $most === null => null,
                default => BigDecimal::of($lowest['value'])->abs()->isGreaterThan($most['amount']),
            };
            $all[$limit['kind']][] = $isPassed;
        }

        // Of two limits of one kind the one that is passed is told, and then one nobody can hold it against.
        return array_map(static fn (array $one): ?bool => match (true) {
            in_array(true, $one, true) => true, in_array(null, $one, true) => null, default => false,
        }, $all);
    }

    /**
     * @param  array<string, mixed>  $says
     * @return list<string>
     */
    private function unknownOffers(Knowledge $who, array $says): array
    {
        return array_diff($says['offer_keys'] ?? [], array_keys(OfferAtHand::of($who))) === [] ? [] : ['offer_not_found'];
    }

    /**
     * @param  array<string, mixed>  $says
     * @param  array{figures: ProjectFigures|null, what_for: array<string, string>, problems: list<string>}  $worked
     */
    private function write(Knowledge $who, StrategyMarketEntry $entry, array $says, array $worked, MarketLaw $law, User $by, int $version = 1): StrategyMarketEntryVersion
    {
        $given = array_column($says['asks'] ?? [], null, 'key');
        $figures = $worked['figures'];

        return StrategyMarketEntryVersion::query()->create([
            'legal_entity_id' => $entry->legal_entity_id, 'strategy_market_entry_id' => $entry->id, 'version' => $version, 'activity' => $says['activity'] ?? null, 'offer_keys' => array_values($says['offer_keys'] ?? []),
            'plan' => $figures->plan, 'plan_digest' => $figures->plan->digest(), 'what_for' => $worked['what_for'], 'figures' => $figures, 'engine_version' => $figures->engineVersion,
            'asks' => array_map(static fn (string $key): array => ['key' => $key, 'state' => $given[$key]['state'] ?? self::OPEN, 'note' => $given[$key]['note'] ?? null], self::ASKS),
            'stops' => array_values($says['stops'] ?? []), 'note' => $says['note'] ?? null, 'law_digest' => in_array($law->whole->state, [LegalStanding::NOT_PERMITTED, LegalStanding::OFF], true) ? null : self::digest($law->whole),
            'profile_version_id' => $who->versionId, 'made_by' => $by->id, 'needs' => $entry->needs,
        ]);
    }
}
