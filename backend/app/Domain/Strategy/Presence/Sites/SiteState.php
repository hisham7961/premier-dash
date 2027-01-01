<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Sites;

use App\Domain\Research\PageRead;
use App\Domain\Research\Why;
use App\Domain\Strategy\Presence\PresencePlaces;
use App\Domain\Strategy\Presence\Written;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyPresencePlace;
use App\Models\StrategySiteCheck;
use Illuminate\Support\Collection;

/** How a site stood at our visits, and what its pages come to beside those of peers. Read from what was kept. */
final readonly class SiteState
{
    /** What says nothing about the site: it asked not to be read, or our own way out was closed. */
    private const NOT_KNOWN = [PageRead::REFUSED, PageRead::PAUSED, PageRead::OVER_BUDGET];

    /** What was read longer ago says little of today. */
    public const FRESH_DAYS = 14;

    public static function wasAsked(StrategySiteCheck $one): bool
    {
        return ! in_array($one->state, [PageRead::PAUSED, PageRead::OVER_BUDGET], true);
    }

    /** Nothing was learned of the site: nobody was let ask, or our own way out was closed. */
    public static function isNotKnown(StrategySiteCheck $one): bool
    {
        return in_array($one->state, self::NOT_KNOWN, true) || in_array($one->reason, [Why::WAY_OUT, Why::TOO_OFTEN], true);
    }

    /** It answered and showed nothing to a program. Whether people find it open is not known. */
    public static function isShutToUs(StrategySiteCheck $one): bool
    {
        return in_array($one->state, [PageRead::BLOCKED, PageRead::NEEDS_A_BROWSER], true);
    }

    public static function isDown(StrategySiteCheck $one): bool
    {
        return ($one->state === PageRead::FAILED && $one->reason !== Why::LETTERS_UNKNOWN && ! self::isNotKnown($one)) || ($one->state === PageRead::GONE && $one->kind === PageKinds::HOME);
    }

    /**
     * Of the visits to the first page, how many were answered. One that learned nothing is in no share: nobody was let
     * ask, or the site answered and shut out programs, which says nothing of what people find. They are told beside it.
     *
     * @return array{visits: int, answered: int, not_known: int, shut_out: int, known: int, percent: string|null, since: string|null, last_on: string|null, said: Said, days: list<array{on: string, visits: int, answered: int, not_known: int, shut_out: int}>, last_failures: list<array{at: string, state: string, reason: Said|null}>}
     */
    public function availability(StrategyPresencePlace $place, int $days = 90): array
    {
        $all = StrategySiteCheck::query()->where('strategy_presence_place_id', $place->id)->where('kind', PageKinds::HOME)
            ->where('checked_at', '>=', now()->subDays($days))->orderBy('checked_at')->get(['id', 'kind', 'state', 'reason', 'checked_on', 'checked_at']);
        $isUnknown = static fn (StrategySiteCheck $one): bool => self::isNotKnown($one) || self::isShutToUs($one);
        $count = static fn (Collection $some): array => [
            'visits' => $some->count(), 'answered' => $some->reject(static fn (StrategySiteCheck $one): bool => $isUnknown($one) || self::isDown($one))->count(),
            'not_known' => $some->filter($isUnknown)->count(), 'shut_out' => $some->filter(self::isShutToUs(...))->count(),
        ];
        $told = $count($all);
        $known = $told['visits'] - $told['not_known'];

        return [
            ...$told, 'known' => $known, 'percent' => Written::share($told['answered'], $known), 'since' => $all->first()?->checked_on->toDateString(), 'last_on' => $all->last()?->checked_on->toDateString(),
            'said' => Said::of('strategy_presence.availability.'.match (true) {
                $told['visits'] === 0 => 'none', $known === 0 => $told['shut_out'] > 0 ? 'shut_out' : 'nothing_learned', $told['not_known'] > 0 => 'and_some_unknown', default => 'only_our_visits',
            }, ['count' => $known, 'unknown' => $told['not_known']]),
            'days' => $all->groupBy(static fn (StrategySiteCheck $one): string => $one->checked_on->toDateString())->map(static fn (Collection $some, string $on): array => ['on' => $on, ...$count($some)])->values()->all(),
            'last_failures' => $all->filter(self::isDown(...))->reverse()->take(5)->map(static fn (StrategySiteCheck $one): array => [
                'at' => $one->checked_at->toIso8601String(), 'state' => $one->state, 'reason' => $one->reason === null ? null : Said::of('strategy_fetch.why.'.$one->reason),
            ])->values()->all(),
        ];
    }

    /** @return Collection<int, StrategySiteCheck> the pages of the last walk */
    public function lastWalk(StrategyPresencePlace $place): Collection
    {
        return $place->round === null ? collect() : StrategySiteCheck::query()->where('strategy_presence_place_id', $place->id)->where('round', $place->round)->orderBy('id')->get();
    }

    public static function wasWalkedLately(StrategyPresencePlace $place): bool
    {
        return $place->walked_at?->isAfter(now()->subDays(self::FRESH_DAYS)) === true;
    }

    /**
     * A measurement of one reader from one place at a moment, and no experience of customers.
     *
     * @return array{pages: int, middle_ms: int|null, slowest_ms: int|null, middle_bytes: int|null, on: string|null, from: string|null, said: Said}
     */
    public function speed(StrategyPresencePlace $place): array
    {
        $timed = $this->lastWalk($place)->whereNotNull('milliseconds');
        $from = trim((string) config('premier.research.measured_from'));

        return [
            'pages' => $timed->count(), 'middle_ms' => Written::middle($timed->pluck('milliseconds')->map(intval(...))->values()->all()), 'slowest_ms' => $timed->max('milliseconds'),
            'middle_bytes' => Written::middle($timed->pluck('bytes')->map(intval(...))->values()->all()), 'on' => $timed->first()?->checked_on->toDateString(), 'from' => $from === '' ? null : $from,
            'said' => Said::of($timed->isEmpty() ? 'strategy_presence.speed.none' : 'strategy_presence.speed.in_a_laboratory'),
        ];
    }

    /**
     * What the pages of a site come to, each as so many of so many. Null where nothing was read lately to say it of.
     *
     * @return array<string, array{value: string|null, some: int|null, of: int|null, more_is_better: bool|null}>
     */
    public function measures(StrategyPresencePlace $place): array
    {
        $isFresh = self::wasWalkedLately($place);
        $walk = $isFresh ? $this->lastWalk($place) : collect();
        $read = $walk->filter(static fn (StrategySiteCheck $one): bool => $one->found !== []);
        $products = $read->where('kind', PageKinds::PRODUCT);
        $speed = $isFresh ? $this->speed($place) : ['middle_ms' => null, 'pages' => 0];
        $of = static fn (Collection $all, \Closure $has): array => ['value' => Written::share($all->filter(static fn (StrategySiteCheck $one): bool => $has($one->found))->count(), $all->count()), 'some' => $all->filter(static fn (StrategySiteCheck $one): bool => $has($one->found))->count(), 'of' => $all->count(), 'more_is_better' => true];
        $images = (int) $read->sum('found.build.images');
        $said = $images - (int) $read->sum('found.build.images_without_words');
        $policies = $read->flatMap(static fn (StrategySiteCheck $one): array => $one->found['policies'] ?? [])->unique()->count();

        return [
            'answers' => ['value' => $this->availability($place)['percent'], 'some' => null, 'of' => null, 'more_is_better' => true],
            'middle_ms' => ['value' => $speed['middle_ms'] === null ? null : (string) $speed['middle_ms'], 'some' => null, 'of' => $speed['pages'] ?: null, 'more_is_better' => false],
            'described' => $of($read, static fn (array $one): bool => ($one['build']['description'] ?? null) !== null),
            'for_phones' => $of($read, static fn (array $one): bool => $one['build']['fits_small_screens'] ?? false),
            'pictures_said' => ['value' => Written::share($said, $images), 'some' => $said, 'of' => $images, 'more_is_better' => true],
            'product_data' => $of($products, static fn (array $one): bool => array_any($one['products'] ?? [], static fn (array $product): bool => isset($product['price']))),
            'rated' => $of($products, static fn (array $one): bool => array_any($one['products'] ?? [], static fn (array $product): bool => isset($product['rating']))),
            'on_offer' => ['more_is_better' => null] + $of($products, static fn (array $one): bool => array_any($one['products'] ?? [], static fn (array $product): bool => isset($product['price'], $product['list_price']))),
            'rules' => ['value' => $read->isEmpty() ? null : Written::share($policies, count(PageKinds::policies())), 'some' => $read->isEmpty() ? null : $policies, 'of' => count(PageKinds::policies()), 'more_is_better' => true],
            'searchable' => $of($read->where('kind', PageKinds::HOME), static fn (array $one): bool => $one['build']['has_search'] ?? false),
        ];
    }

    /**
     * Our site beside those of confirmed competitors, one measure at a time. A peer that was not read has no
     * value, and fewer than one peer with a value is no comparison.
     *
     * @return array{measures: list<array<string, mixed>>, peers: list<array<string, mixed>>, said: Said|null}
     */
    public function besidePeers(Knowledge $who, StrategyPresencePlace $ours): array
    {
        $peers = PresencePlaces::ofPeers()->with('party')->where('legal_entity_id', $who->company->id)->where('kind', StrategyPresencePlace::SITE)->orderBy('id')->get();
        $theirs = $peers->mapWithKeys(fn (StrategyPresencePlace $one): array => [(int) $one->id => $this->measures($one)]);
        $rows = [];

        foreach ($this->measures($ours) as $key => $own) {
            $values = $theirs->map(static fn (array $one): ?string => $one[$key]['value'])->filter(static fn (?string $one): bool => $one !== null);
            // Each by itself: `map` hands the key over as well, and `intval` would take it for the base the number is written in.
            $middle = Written::middle($values->map(static fn (string $one): int => (int) $one)->values()->all());
            $rows[] = [
                'key' => $key, 'title' => Said::of('strategy_presence.measures.'.$key), 'ours' => $own,
                'peers' => $theirs->map(static fn (array $one, int $id): array => ['place_id' => $id, ...$one[$key]])->values()->all(),
                'among' => $values->count(), 'middle' => $middle,
                'stands' => $own['value'] === null || $middle === null || $own['more_is_better'] === null ? null : match ((int) $own['value'] <=> $middle) {
                    0 => 'alike', 1 => $own['more_is_better'] ? 'better' : 'worse', default => $own['more_is_better'] ? 'worse' : 'better',
                },
            ];
        }

        return [
            'measures' => $rows,
            'peers' => $peers->map(static fn (StrategyPresencePlace $one): array => [
                'place_id' => (int) $one->id, 'party_id' => (int) $one->strategy_party_id, 'name' => $one->name, 'name_ar' => $one->name_ar, 'address' => $one->address,
                'read_at' => $one->walked_at?->toIso8601String(), 'state' => $one->state, 'why' => $one->reason === null ? null : Said::of('strategy_fetch.why.'.$one->reason),
            ])->values()->all(),
            'said' => match (true) {
                $peers->isEmpty() => Said::of('strategy_presence.peers.none_confirmed'),
                $peers->every(static fn (StrategyPresencePlace $one): bool => $one->walked_at === null) => Said::of('strategy_presence.peers.none_read'),
                ! $peers->contains(self::wasWalkedLately(...)) => Said::of('strategy_presence.peers.none_lately'),
                default => null,
            },
        ];
    }
}
