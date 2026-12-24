<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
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

        foreach (array_slice($this->countries($who, $known), 0, self::MOST) as $country => $because) {
            $new += $this->book->suggest($who, ['kind' => StrategyMarket::COUNTRY, 'country' => $country], $because)->wasRecentlyCreated ? 1 : 0;
        }

        foreach ($this->marketplaces($who) as $one) {
            $new += $this->book->suggest($who, $one, [WithReasons::kept(Said::of('strategy_markets.because.marketplace', ['who' => ['en' => $one['name'], 'ar' => $one['name_ar'] ?? $one['name']]]))])->wasRecentlyCreated ? 1 : 0;
        }

        return $new;
    }

    /**
     * @param  list<string>  $known
     * @return array<string, list<array<string, mixed>>> the most reasons first
     */
    private function countries(Knowledge $who, array $known): array
    {
        $ideas = array_merge_recursive($this->fromCustomers($who), $this->fromParties(), $this->fromTheRegion($known), $this->fromWhatWasSeen($who));
        $ideas = array_filter($ideas, fn (string $country): bool => PlaceBook::isACountry($country) && ! in_array($country, $known, true) && ! $this->book->isLeftOut($who, $country), ARRAY_FILTER_USE_KEY);
        uksort($ideas, static fn (string $one, string $other): int => [count($ideas[$other]), $one] <=> [count($ideas[$one]), $other]);

        return $ideas;
    }

    /** @return list<string> countries the profile names, sold in or planned */
    private function named(Knowledge $who): array
    {
        return array_values(array_unique(array_filter(array_map(static fn (Statement $one): mixed => is_array($one->value) ? $one->value['country'] ?? $one->market : $one->market, $who->markets()))));
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function fromCustomers(Knowledge $who): array
    {
        $today = $this->clock->today($who->company);
        $needs = $this->figures->needs($who->company, ['revenue'], ['country']);
        $ideas = [];

        foreach ($this->figures->askEach($who->company, ['metrics' => ['revenue'], 'dimensions' => ['country'], 'limit' => 100], DateRange::of($today->subDays(self::DAYS), $today)) as $books) {
            foreach ($books['result']->rows as $row) {
                $sold = $row->metrics['revenue']->value;
                $country = strtoupper((string) $row->keys['country']);

                if ($sold instanceof Money && $sold->amount->isPositive() && PlaceBook::isACountry($country)) {
                    $ideas[$country] = [WithReasons::kept(Said::of('strategy_markets.because.customers', ['days' => self::DAYS]), $needs)];
                }
            }
        }

        return $ideas;
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function fromParties(): array
    {
        $at = [];

        foreach ($this->parties()->get(['id', 'name', 'name_ar', 'markets']) as $party) {
            foreach ($party->markets as $country) {
                $at[$country][] = $party;
            }
        }

        return array_map(static fn (array $parties): array => [WithReasons::kept(Said::of('strategy_markets.because.parties', ['count' => count($parties), 'who' => [
            'en' => $parties[0]->name, 'ar' => $parties[0]->name_ar ?? $parties[0]->name,
        ]]))], $at);
    }

    /**
     * @param  list<string>  $known
     * @return array<string, list<array<string, mixed>>>
     */
    private function fromTheRegion(array $known): array
    {
        $ideas = [];

        foreach ($known as $country) {
            foreach ($this->places->besideIn($country) as $beside) {
                $region = $this->places->region($country);
                $ideas[$beside] = [WithReasons::kept(Said::of('strategy_markets.because.same_region', [
                    'region' => ['en' => $region->name, 'ar' => $region->name_ar ?? $region->name], 'country' => $this->places->name($country),
                ]))];
            }
        }

        return $ideas;
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function fromWhatWasSeen(Knowledge $who): array
    {
        return StrategyEvidence::query()->where('kind', EvidenceKind::PUBLIC_OBSERVATION)->whereNotNull('place')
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
            ->map(static fn (StrategyParty $one): array => ['kind' => StrategyMarket::ONLINE, 'name' => $one->name, 'name_ar' => $one->name_ar, 'countries' => array_values(array_filter($one->markets, PlaceBook::isACountry(...)))])->values()->all();
    }

    /** @return Builder<StrategyParty> */
    private function parties(): Builder
    {
        return StrategyParty::query()->whereIn('state', [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED]);
    }
}
