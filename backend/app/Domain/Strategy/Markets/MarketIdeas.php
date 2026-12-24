<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Models\StrategyEvidence;
use App\Models\StrategyMarket;
use App\Models\StrategyParty;
use Illuminate\Database\Eloquent\Builder;

/**
 * Markets the profile does not name and that something speaks for: customers who buy from there already, parties that
 * work there, the same region, or what was seen in public. Each is a suggestion with its reasons, and never a finding
 * that it would pay.
 */
final readonly class MarketIdeas
{
    private const DAYS = 365;

    private const EVIDENCE_DAYS = 180;

    /** So many things seen in public about a place are more than an accident. */
    private const LEAST_SEEN = 3;

    private const MOST = 12;

    public function __construct(
        private MarketBook $book, private PlaceBook $places, private CompanyFigures $figures, private EntityClock $clock,
    ) {}

    /** @return int how many were not there before */
    public function look(Knowledge $who): int
    {
        $known = $this->named($who);
        $new = 0;
        [$fromCustomers, $wereRead] = $this->fromCustomers($who);
        $countries = $this->countries($who, $known, $fromCustomers);
        $online = [];

        foreach (array_slice($countries, 0, self::MOST) as $country => $because) {
            $new += $this->book->suggest($who, ['kind' => StrategyMarket::COUNTRY, 'country' => $country], $because)->wasRecentlyCreated ? 1 : 0;
        }

        foreach ($this->marketplaces($who) as $one) {
            $because = [WithReasons::kept(Said::of('strategy_markets.because.marketplace', ['who' => ['en' => $one['name'], 'ar' => $one['name_ar'] ?? $one['name']]]), $one['needs'])];
            unset($one['needs']);
            $online[SameThing::fold($one['name'])] = $because;
            $new += $this->book->suggest($who, $one, $because)->wasRecentlyCreated ? 1 : 0;
        }

        // Books that could not be read say nothing about customers, and not that there are none.
        $this->book->renew($who, $countries, $online, $wereRead ? [] : ['strategy_markets.because.customers']);

        return $new;
    }

    /**
     * @param  list<string>  $known
     * @param  array<string, list<array<string, mixed>>>  $fromCustomers
     * @return array<string, list<array<string, mixed>>> the most reasons first
     */
    private function countries(Knowledge $who, array $known, array $fromCustomers): array
    {
        $ideas = array_merge_recursive($fromCustomers, $this->fromParties(), $this->fromTheRegion($who, $known), $this->fromWhatWasSeen($who));
        $ideas = array_filter($ideas, fn (string $country): bool => PlaceBook::isACountry($country) && ! in_array($country, $known, true) && ! $this->book->isLeftOut($who, $country), ARRAY_FILTER_USE_KEY);
        uksort($ideas, static fn (string $one, string $other): int => [count($ideas[$other]), $one] <=> [count($ideas[$one]), $other]);

        return $ideas;
    }

    /** @return list<string> countries the profile names, sold in or planned */
    private function named(Knowledge $who): array
    {
        return array_values(array_unique(array_filter(array_map(static fn (Statement $one): mixed => is_array($one->value) ? $one->value['country'] ?? $one->market : $one->market, $who->markets()))));
    }

    /** @return array{0: array<string, list<array<string, mixed>>>, 1: bool} the countries, and whether the books could be read */
    private function fromCustomers(Knowledge $who): array
    {
        $today = $this->clock->today($who->company);
        $needs = $this->figures->needs($who->company, ['revenue'], ['country']);
        $ideas = [];
        $all = $this->figures->askEach($who->company, ['metrics' => ['revenue'], 'dimensions' => ['country'], 'limit' => 100], DateRange::of($today->subDays(self::DAYS), $today));

        foreach ($all as $books) {
            foreach ($books['result']->rows as $row) {
                $sold = $row->metrics['revenue']->value;
                $country = strtoupper((string) $row->keys['country']);

                if ($sold instanceof Money && $sold->amount->isPositive() && PlaceBook::isACountry($country)) {
                    $ideas[$country] = [WithReasons::kept(Said::of('strategy_markets.because.customers', ['days' => self::DAYS]), $needs)];
                }
            }
        }

        return [$ideas, self::wereRead($all)];
    }

    /**
     * Whether every one of the books gave an answer. An empty one with a reason is a question nobody could answer.
     *
     * @param  list<array<string, mixed>>  $all
     */
    public static function wereRead(array $all): bool
    {
        return $all !== [] && array_all($all, static fn (array $books): bool => $books['result']->rows !== [] || array_all($books['result']->totals, static fn (Metric $one): bool => $one->isAvailable()));
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function fromParties(): array
    {
        $at = [];

        foreach ($this->parties()->orderBy('id')->get(['id', 'legal_entity_id', 'name', 'name_ar', 'markets', 'needs']) as $party) {
            foreach ($party->markets as $country) {
                $at[$country][] = $party;
            }
        }

        // A name that only a few may read is counted and told only where no open one speaks for the place.
        return array_map(static function (array $parties): array {
            $open = array_values(array_filter($parties, static fn (StrategyParty $one): bool => $one->needs === []));
            $told = $open === [] ? $parties : $open;

            return [WithReasons::kept(Said::of('strategy_markets.because.parties', ['count' => count($told), 'who' => [
                'en' => $told[0]->name, 'ar' => $told[0]->name_ar ?? $told[0]->name,
            ]]), $open === [] ? array_values(array_unique(array_merge(...array_map(static fn (StrategyParty $one): array => $one->needs, $told)))) : [])];
        }, $at);
    }

    /**
     * @param  list<string>  $known
     * @return array<string, list<array<string, mixed>>>
     */
    private function fromTheRegion(Knowledge $who, array $known): array
    {
        $ideas = $needs = [];

        foreach ($who->markets() as $one) {
            $country = is_array($one->value) ? $one->value['country'] ?? $one->market : $one->market;
            $country === null || $needs[$country] = $one->needs;
        }

        foreach ($known as $country) {
            foreach ($this->places->besideIn($country) as $beside) {
                $region = $this->places->region($country);
                $ideas[$beside] = [WithReasons::kept(Said::of('strategy_markets.because.same_region', [
                    'region' => ['en' => $region->name, 'ar' => $region->name_ar ?? $region->name], 'country' => $this->places->name($country),
                ]), $needs[$country] ?? [])];
            }
        }

        return $ideas;
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function fromWhatWasSeen(Knowledge $who): array
    {
        return StrategyEvidence::query()->where('kind', EvidenceKind::PUBLIC_OBSERVATION)->whereNotNull('place')->whereRaw("needs = '[]'::jsonb")
            // A number of a statistical office exists for every country and speaks for none.
            ->whereRaw("coalesce(source->>'method', '') <> 'series'")
            ->where('observed_at', '>=', $this->clock->today($who->company)->subDays(self::EVIDENCE_DAYS)->utc())
            ->groupBy('place')->havingRaw('count(*) >= ?', [self::LEAST_SEEN])->toBase()->selectRaw('place, count(*) as seen')->pluck('seen', 'place')
            ->map(static fn (mixed $seen): array => [WithReasons::kept(Said::of('strategy_markets.because.seen_in_public', ['count' => (int) $seen, 'days' => self::EVIDENCE_DAYS]))])->all();
    }

    /** @return list<array<string, mixed>> */
    private function marketplaces(Knowledge $who): array
    {
        $sold = array_merge(...array_map(static fn (Statement $one): array => [$one->name('en'), $one->name('ar')], $who->channels()));

        return $this->parties()->whereHas('roles', static fn (Builder $role): Builder => $role->where('role', PartyRole::MARKETPLACE))->orderBy('id')->limit(self::MOST)->get()
            ->reject(static fn (StrategyParty $one): bool => SameThing::isOneOf([$one->name, $one->name_ar], $sold))
            ->map(static fn (StrategyParty $one): array => ['kind' => StrategyMarket::ONLINE, 'name' => $one->name, 'name_ar' => $one->name_ar, 'countries' => array_values(array_filter($one->markets, PlaceBook::isACountry(...))), 'needs' => $one->needs])->values()->all();
    }

    /** @return Builder<StrategyParty> */
    private function parties(): Builder
    {
        return StrategyParty::query()->whereIn('state', [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED]);
    }
}
