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

    /** A line that rests on one of these says where it comes from. */
    private const NAMES_ITS_SOURCE = ['verified', 'quoted', 'observed'];

    public function __construct(
        private ProjectEngine $engine, private MarketBook $book, private InOneCurrency $money, private EntityClock $clock, private AuditLogger $audit,
    ) {}

    /**
     * A plan worked out and kept nowhere.
     *
     * @param  array<string, mixed>  $plan  as {@see ProjectPlan::of()} takes it, and `what_for` with each line
     * @return array{figures: ProjectFigures|null, what_for: array<string, string>, problems: list<string>}
     */
    public function work(array $plan): array
    {
        $whatFor = $problems = [];

        foreach ($plan['lines'] ?? [] as $at => $line) {
            $whatFor[(string) $line['key']] = $line['what_for'] ?? 'other';
            $problems[] = in_array($line['basis'], self::NAMES_ITS_SOURCE, true) && trim((string) ($line['source'] ?? '')) === '' ? 'line_needs_a_source' : null;
            unset($plan['lines'][$at]['what_for']);
        }

        $problems = array_values(array_unique(array_filter($problems)));

        return ['figures' => $problems === [] ? $this->engine->work(ProjectPlan::of($plan)) : null, 'what_for' => $whatFor, 'problems' => $problems];
    }

    /**
     * @param  array<string, mixed>  $says  name, and what a version says
     * @return StrategyMarketEntry|list<string>
     */
    public function begin(Knowledge $who, StrategyMarket $market, array $says, LegalStanding $law, User $by): StrategyMarketEntry|array
    {
        $worked = $this->work($says['plan']);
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
    public function revise(Knowledge $who, StrategyMarketEntry $entry, array $says, LegalStanding $law, User $by): StrategyMarketEntryVersion|array
    {
        $worked = $this->work($says['plan']);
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

    /** @return list<string> what stands in the way */
    public function decide(Knowledge $who, StrategyMarketEntry $entry, string $state, ?string $because, LegalStanding $law, User $by): array
    {
        if ($state === StrategyMarketEntry::READY) {
            $inTheWay = array_values(array_unique(array_column(array_filter($this->holdsBack($who, $entry, $entry->newest, $law), static fn (array $one): bool => $one['is_in_the_way']), 'what')));

            if ($inTheWay !== []) {
                return $inTheWay;
            }
        }

        $was = $entry->state;
        $entry->forceFill(['state' => $state, 'decided_by' => $by->id, 'decided_at' => now(), 'decided_because' => $because])->save();
        $this->audit->log('strategy.entry.decided', $entry, ['state' => ['from' => $was, 'to' => $state], 'version' => $entry->newest->version], actor: $by);

        return [];
    }

    /**
     * What holds it back as it stands now, the hard ones first. One that is in the way keeps the paper from being
     * ready; the others are for whoever decides.
     *
     * @return list<array{what: string, said: Said, is_in_the_way: bool}>
     */
    public function holdsBack(Knowledge $who, StrategyMarketEntry $entry, StrategyMarketEntryVersion $version, LegalStanding $law): array
    {
        $told = [];
        $say = static function (string $what, bool $isInTheWay, array $with = []) use (&$told): void {
            $told[] = ['what' => $what, 'said' => Said::of('strategy_markets.holds_back.'.$what, $with), 'is_in_the_way' => $isInTheWay];
        };
        $cases = $version->figures['cases'];
        $base = $cases['base']['figures'];
        $market = $entry->market;

        if ($market->country !== null && $law->state !== LegalStanding::CLEAR) {
            $say(match ($law->state) {
                LegalStanding::BLOCKED => 'law_blocks_it',
                LegalStanding::NOT_PERMITTED => 'law_not_shown',
                default => 'law_not_known',
            }, true);
        }

        $market->country !== null && $this->book->isLeftOut($who, $market->country) && $say('left_out_by_the_profile', true);
        ($cases['worst'] ?? null) === null && $say('no_worse_case', true);

        foreach (self::openAsks($version) as $ask) {
            $say('ask_open', true, ['ask' => Said::of('strategy_markets.asks.'.$ask)]);
        }

        $limit = $this->limitPassed($who, $version, $base['lowest_cash'] ?? []);
        $limit !== null && $say('more_than_the_limit', false, ['limit' => $limit]);
        self::isNegative($base['net_cash'] ?? []) && $say('money_does_not_come_back', false);
        self::isNegative($base['npv'] ?? []) && $say('worth_less_than_it_costs', false);
        ($base['break_even_month']['value'] ?? null) === null && $say('never_breaks_even', false);
        self::isNegative($cases['worst']['figures']['net_cash'] ?? []) && $say('worse_case_loses_money', false);
        ($version->figures['counts_as_nought'] ?? []) !== [] && $say('something_counts_as_nought', false);
        ($version->figures['rests_on']['assumed'] ?? 0) > 0 && $say('rests_on_assumptions', false, ['count' => (int) $version->figures['rests_on']['assumed'], 'of' => array_sum($version->figures['rests_on'])]);
        $version->profile_version_id !== $who->versionId && $say('profile_is_newer', false);
        $version->law_digest !== null && $law->state !== LegalStanding::NOT_PERMITTED && $version->law_digest !== self::digest($law) && $say('law_is_read_otherwise_now', false);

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
     * The limit of the profile the most money that is out at once goes beyond, or null.
     *
     * @param  array<string, mixed>  $lowest
     */
    private function limitPassed(Knowledge $who, StrategyMarketEntryVersion $version, array $lowest): ?Said
    {
        if (! self::isNegative($lowest)) {
            return null;
        }

        foreach ($who->limits() as $one) {
            $limit = is_array($one->value) && in_array($one->value['kind'] ?? null, ['budget', 'working_capital'], true) ? $one->value : [];

            if (preg_match('/^\d+(\.\d+)?$/', (string) ($limit['amount'] ?? '')) !== 1 || ! isset($limit['currency'])) {
                continue;
            }

            $most = $this->money->put((string) $limit['amount'], $limit['currency'], $version->figures['currency'], $this->clock->today($who->company));

            if ($most !== null && BigDecimal::of($lowest['value'])->abs()->isGreaterThan($most['amount'])) {
                return Said::of('strategy_markets.limits.'.$limit['kind']);
            }
        }

        return null;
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
    private function write(Knowledge $who, StrategyMarketEntry $entry, array $says, array $worked, LegalStanding $law, User $by, int $version = 1): StrategyMarketEntryVersion
    {
        $given = array_column($says['asks'] ?? [], null, 'key');
        $figures = $worked['figures'];

        return StrategyMarketEntryVersion::query()->create([
            'legal_entity_id' => $entry->legal_entity_id, 'strategy_market_entry_id' => $entry->id, 'version' => $version, 'activity' => $says['activity'] ?? null, 'offer_keys' => array_values($says['offer_keys'] ?? []),
            'plan' => $figures->plan, 'plan_digest' => $figures->plan->digest(), 'what_for' => $worked['what_for'], 'figures' => $figures, 'engine_version' => $figures->engineVersion,
            'asks' => array_map(static fn (string $key): array => ['key' => $key, 'state' => $given[$key]['state'] ?? self::OPEN, 'note' => $given[$key]['note'] ?? null], self::ASKS),
            'stops' => array_values($says['stops'] ?? []), 'note' => $says['note'] ?? null, 'law_digest' => in_array($law->state, [LegalStanding::NOT_PERMITTED, LegalStanding::OFF], true) ? null : self::digest($law),
            'profile_version_id' => $who->versionId, 'made_by' => $by->id, 'needs' => $entry->needs,
        ]);
    }
}
