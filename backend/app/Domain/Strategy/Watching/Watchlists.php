<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Watching;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Research\Way\Address;
use App\Domain\Strategy\Discovery\QuerySanitiser;
use App\Domain\Strategy\Discovery\ReadWords;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyFind;
use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The lists of what a company follows: made, changed, put to rest, and filled by a person or by a suggestion. */
final readonly class Watchlists
{
    /** What is followed by its page. The others can be, and are otherwise followed by what is newly said of them. */
    private const ONLY_BY_ITS_PAGE = ['product', 'price', 'site', 'channel'];

    private const MOST_ITEMS = 500;

    public function __construct(private QuerySanitiser $words, private EntityClock $clock, private AuditLogger $audit) {}

    /** @param  array<string, mixed>  $said */
    public function make(Knowledge $who, array $said, User $by): StrategyWatchlist
    {
        $list = StrategyWatchlist::query()->create([...$said, 'legal_entity_id' => $who->company->id, 'created_by' => $by->id, 'owner_id' => $said['owner_id'] ?? $by->id]);
        $this->audit->log('strategy.watchlist.made', $list, actor: $by);

        return $list->refresh();
    }

    /**
     * @param  array<string, mixed>  $said
     * @return list<string> what stands in the way
     */
    public function change(StrategyWatchlist $list, array $said, int $version, User $by): array
    {
        return DB::transaction(function () use ($list, $said, $version, $by): array {
            $held = StrategyWatchlist::query()->lockForUpdate()->findOrFail($list->id);

            if ($held->version !== $version) {
                return ['changed_since'];
            }

            $held->fill($list->isTheCenters() ? array_diff_key($said, ['name' => 1, 'about' => 1, 'about_key' => 1, 'strategy_party_id' => 1]) : $said);
            $changed = array_keys($held->getDirty());

            if ($changed !== []) {
                $held->forceFill(['version' => $version + 1])->save();
                $this->audit->log('strategy.watchlist.changed', $held, ['fields' => $changed], actor: $by);
            }

            return [];
        });
    }

    public function turn(StrategyWatchlist $list, string $state, ?string $because, User $by): void
    {
        $was = $list->state;

        if ($was === $state) {
            return;
        }

        $list->forceFill(['state' => $state, 'paused_because' => $state === StrategyWatchlist::PAUSED ? $because : null, 'version' => $list->version + 1])->save();
        $this->audit->log('strategy.watchlist.turned', $list, ['state' => ['from' => $was, 'to' => $state]], actor: $by);
    }

    /**
     * Follow something. The same thing twice on one list is one row.
     *
     * @param  array{kind: string, name: string, address?: string|null, words?: string|null, country?: string|null, language?: string|null, only?: string|null, asked_hours?: int|null, priority?: string|null, threshold?: string|null, owner_id?: int|null, strategy_party_id?: int|null, strategy_find_id?: int|null}  $said
     * @param  list<Said>  $because
     * @param  User|null  $by  null where the center suggests it
     * @return array{0: StrategyWatchItem|null, 1: list<string>} what stands in the way
     */
    public function follow(StrategyWatchlist $list, Knowledge $who, array $said, ?User $by, array $because = []): array
    {
        $way = match (true) {
            $said['kind'] === 'law' => StrategyWatchItem::LAW,
            ($said['address'] ?? null) !== null => StrategyWatchItem::PAGE,
            default => StrategyWatchItem::SEARCH,
        };
        $address = $way === StrategyWatchItem::PAGE ? Address::of((string) $said['address']) : null;
        $words = $way === StrategyWatchItem::SEARCH ? trim((string) ($said['words'] ?? $said['name'])) : null;
        $why = match (true) {
            $way === StrategyWatchItem::PAGE => $this->words->whyNotAddress($who, (string) $said['address']),
            $way === StrategyWatchItem::LAW => ($said['country'] ?? null) === null ? 'name_the_country' : null,
            in_array($said['kind'], self::ONLY_BY_ITS_PAGE, true) => 'name_the_address',
            default => $this->words->whyNotTyped($who, (string) $words) ?? (isset($said['country']) ? $this->words->whyNotPlace($who, strtoupper((string) $said['country'])) : null),
        };

        if ($why !== null) {
            return [null, [$why]];
        }

        $country = isset($said['country']) ? strtoupper((string) $said['country']) : null;
        $digest = hash('sha256', json_encode([$said['kind'], $way, $address?->digest() ?? ReadWords::of((string) $words)->text, $country, ReadWords::of((string) ($said['only'] ?? ''))->text], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        if ($list->items()->whateverItNeeds()->count() >= self::MOST_ITEMS && ! $list->items()->whateverItNeeds()->where('digest', $digest)->exists()) {
            return [null, ['list_is_full']];
        }

        $item = $list->items()->createOrFirst(['digest' => $digest], [
            'legal_entity_id' => $list->legal_entity_id, 'kind' => $said['kind'], 'way' => $way, 'name' => mb_substr($said['name'], 0, 300), 'address' => $address?->url, 'words' => $words,
            'country' => $country, 'language' => $said['language'] ?? ($words !== null && preg_match('/\p{Arabic}/u', $words) === 1 ? 'ar' : 'en'), 'only' => $said['only'] ?? null,
            'strategy_party_id' => $said['strategy_party_id'] ?? null, 'strategy_find_id' => $said['strategy_find_id'] ?? null,
            'origin' => $by === null ? StrategyWatchItem::SUGGESTION : StrategyWatchItem::SEED, 'because' => Said::allToKept($because), 'state' => $by === null ? StrategyWatchItem::SUGGESTED : StrategyWatchItem::WATCHED,
            'priority' => $said['priority'] ?? null, 'threshold' => $said['threshold'] ?? null, 'asked_hours' => $said['asked_hours'] ?? null,
            'every_hours' => Rhythm::first($said['kind'], $said['asked_hours'] ?? null, $by === null), 'next_at' => now(), 'owner_id' => $said['owner_id'] ?? $by?->id, 'created_by' => $by?->id,
            // What the compliance center has on record is told to whoever may read it there.
            'needs' => $way === StrategyWatchItem::LAW ? [Permissions::LEGAL_VIEW] : [],
        ]);

        // Somebody who types what was suggested wants it.
        if ($by !== null && ! $item->wasRecentlyCreated && in_array($item->state, [StrategyWatchItem::SUGGESTED, StrategyWatchItem::STOPPED], true)) {
            $this->turnItem($item, $who, StrategyWatchItem::WATCHED, null, null, $by);
        } elseif ($by !== null && $item->wasRecentlyCreated) {
            $this->audit->log('strategy.watch_item.added', $item, ['kind' => $item->kind], actor: $by);
        }

        return [$item, []];
    }

    /** @param  array<string, mixed>  $said */
    public function changeItem(StrategyWatchItem $item, array $said, User $by): void
    {
        $item->fill($said);

        if ($item->isDirty('asked_hours')) {
            $item->every_hours = Rhythm::first($item->kind, $item->asked_hours);
            $item->next_at = ($item->asked_at ?? now())->addHours($item->every_hours);
        }

        $changed = array_values(array_diff(array_keys($item->getDirty()), ['every_hours', 'next_at']));

        if ($changed !== []) {
            $item->save();
            $this->audit->log('strategy.watch_item.changed', $item, ['fields' => $changed], actor: $by);
        }
    }

    /**
     * Take up a suggestion, let something rest until a day, pause it with a reason, stop it, or go on.
     *
     * @return list<string> what stands in the way
     */
    public function turnItem(StrategyWatchItem $item, Knowledge $who, string $state, ?string $until, ?string $because, User $by): array
    {
        if ($state === StrategyWatchItem::SNOOZED && ($until === null || $until <= $this->clock->today($who->company)->toDateString())) {
            return ['a_day_to_come'];
        }

        $was = $item->state;
        $item->forceFill([
            'state' => $state, 'snoozed_until' => $state === StrategyWatchItem::SNOOZED ? $until : null, 'paused_because' => $state === StrategyWatchItem::PAUSED ? $because : null,
            'next_at' => $state === StrategyWatchItem::WATCHED ? now() : $item->next_at, 'owner_id' => $item->owner_id ?? $by->id,
            'every_hours' => $was === StrategyWatchItem::SUGGESTED && $state === StrategyWatchItem::WATCHED ? Rhythm::first($item->kind, $item->asked_hours) : $item->every_hours,
        ])->save();
        $this->audit->log('strategy.watch_item.turned', $item, ['state' => ['from' => $was, 'to' => $state]], actor: $by);

        return [];
    }

    public function askedToLook(StrategyWatchItem $item, User $by): void
    {
        $this->audit->log('strategy.watch_item.looked', $item, actor: $by);
    }

    /** The one the center keeps for its suggestions. */
    public function ofTheCenter(Knowledge $who): StrategyWatchlist
    {
        $its = StrategyWatchlist::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->whereNull('created_by');

        return $its->first() ?? DB::transaction(function () use ($who, $its): StrategyWatchlist {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['strategy.watchlist.'.$who->company->id]);

            return $its->first() ?? StrategyWatchlist::query()->create(['legal_entity_id' => $who->company->id, 'tells_from' => 'none'])->refresh();
        });
    }

    /**
     * Suggest what is worth following about something that was found: its site, and the prices that were seen on it.
     *
     * @param  list<array{address: string, name: string}>  $priced
     */
    public function suggest(Knowledge $who, StrategyFind $find, array $priced = []): int
    {
        $kind = match ($find->kind) {
            'competitor', 'supplier', 'partner', 'product' => $find->kind,
            'manufacturer', 'distributor' => 'supplier',
            'report', 'trend', 'source', 'marketplace', 'app' => 'site',
            default => null,
        };

        if ($kind === null || $find->address === null || $this->isFollowed($find->address, $who)) {
            return 0;
        }

        $list = $this->ofTheCenter($who);
        $because = array_slice(Said::allFromKept($find->why), 0, 2);
        $its = ['strategy_party_id' => $find->strategy_party_id, 'strategy_find_id' => (int) $find->id];
        [$item] = $this->follow($list, $who, ['kind' => $kind, 'name' => $find->name, 'address' => $find->address, ...$its], null, $because);

        foreach ($item === null ? [] : array_slice($priced, 0, 3) as $one) {
            $this->follow($list, $who, ['kind' => 'price', 'name' => $one['name'], 'address' => $one['address'], 'only' => $one['name'], ...$its], null, $because);
        }

        return $item?->wasRecentlyCreated ? 1 : 0;
    }

    private function isFollowed(string $address, Knowledge $who): bool
    {
        return StrategyWatchItem::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('address', Address::of($address)?->url)->exists();
    }
}
