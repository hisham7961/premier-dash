<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Access\AuditLogger;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Models\Jurisdiction;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The markets one company looks at. Where it sells already is what its profile says, and is never decided here. */
final readonly class MarketBook
{
    /** Where the company is with a market. */
    public const PRESENT = 'present';

    public const PLANNED = 'planned';

    public const NEW = 'new';

    public const RELATIONS = [self::PRESENT, self::PLANNED, self::NEW];

    public const FOUND_IN_THE_PROFILE = 'profile';

    public const WORKED_OUT = 'reckoning';

    public const BY_A_PERSON = 'person';

    /** Every reason of a market is a sentence under this name. */
    private const REASON = 'strategy_markets.because.';

    public function __construct(private PlaceBook $places, private AuditLogger $audit) {}

    /** Every market of the profile has its row, so that something can be written down of it. */
    public function draw(Knowledge $who): int
    {
        $new = 0;

        foreach ($this->inTheProfile($who) as $country => $because) {
            $new += $this->write($who, ['kind' => StrategyMarket::COUNTRY, 'country' => $country], StrategyMarket::FOLLOWED, self::FOUND_IN_THE_PROFILE, $because, WithReasons::needs($because))->wasRecentlyCreated ? 1 : 0;
        }

        return $new;
    }

    /**
     * Every market carries the reasons that hold today. One that was only suggested and has none left, or that the
     * profile leaves out, is no longer suggested; one that is followed stays, and says that its reason is gone. What
     * a person said of a market stays theirs.
     *
     * @param  array<string, list<array<string, mixed>>>  $countries  what speaks for each country now
     * @param  array<string, list<array<string, mixed>>>  $online  the same for online markets, by their folded name
     * @param  list<string>  $unread  reasons nobody could look up this time, which stay as they were
     */
    public function renew(Knowledge $who, array $countries, array $online, array $unread = []): void
    {
        $named = $this->inTheProfile($who);

        foreach (StrategyMarket::query()->whateverItNeeds()->whereIn('state', [StrategyMarket::SUGGESTED, StrategyMarket::FOLLOWED])->get() as $market) {
            $isACountry = $market->kind === StrategyMarket::COUNTRY;
            $now = [...($isACountry ? [...($named[$market->country] ?? []), ...($countries[$market->country] ?? [])] : []), ...($market->kind === StrategyMarket::ONLINE ? $online[SameThing::fold($market->name)] ?? [] : [])];
            $reasons = WithReasons::together(WithReasons::only($market->because, [self::REASON.'named_by_a_person', ...$unread]), $now);
            $isLeftOut = $market->state === StrategyMarket::SUGGESTED && ($at = $this->placesOf($market)) !== [] && $this->leftOut($who, $market) === $at;

            // A person follows it, and it never said why.
            if ($reasons === [] && $market->because === [] && $market->state === StrategyMarket::FOLLOWED) {
                continue;
            }

            if ($reasons === [] || $isLeftOut) {
                // Somebody is at work on it already.
                $isOver = $market->state === StrategyMarket::SUGGESTED && ! StrategyMarketEntry::query()->whateverItNeeds()->where('strategy_market_id', $market->id)->exists();
                $market->state = $isOver ? StrategyMarket::GONE : $market->state;
                // What spoke for it may have been open to a few only, and so is that it no longer does.
                $reasons = [WithReasons::kept(Said::of(self::REASON.match (true) {
                    $isLeftOut => 'left_out',
                    WithReasons::only($market->because, [self::REASON.'in_the_profile', self::REASON.'was_in_the_profile']) !== [] => 'was_in_the_profile',
                    default => 'no_longer',
                }), $market->needs)];
            }

            $market->fill(['because' => $reasons, 'needs' => WithReasons::needs($reasons)])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $what  kind, and as the kind asks: country, jurisdiction_id, name, about, countries, parent_id
     * @return StrategyMarket|list<string> the market, or what stands in the way
     */
    public function name(Knowledge $who, array $what, User $by): StrategyMarket|array
    {
        $problems = $this->problems($what);

        if ($problems !== []) {
            return $problems;
        }

        $market = $this->write($who, $what, StrategyMarket::FOLLOWED, self::BY_A_PERSON, [WithReasons::kept(Said::of(self::REASON.'named_by_a_person'))], [], $by);

        if ($market === null) {
            return ['market_is_there'];
        }

        $this->audit->log('strategy.market.named', $market, ['kind' => $market->kind], actor: $by);

        return $market;
    }

    /**
     * Something worked out that a market may be worth a look. What a person decided about it stays.
     *
     * @param  array<string, mixed>  $what
     * @param  list<array<string, mixed>>  $because  {@see WithReasons::kept()}
     */
    public function suggest(Knowledge $who, array $what, array $because): StrategyMarket
    {
        return $this->write($who, $what, StrategyMarket::SUGGESTED, self::WORKED_OUT, $because, WithReasons::needs($because));
    }

    /** @param  array<string, mixed>  $says  buyers, models, offer_keys, about, name_ar */
    public function change(StrategyMarket $market, array $says, User $by): void
    {
        $before = $market->getAttributes();
        $market->fill($says)->save();
        $this->audit->logChange('strategy.market.changed', $market, $before, $by, unsaid: ['about', 'name_ar']);
    }

    /** @return list<string> what stands in the way */
    public function decide(Knowledge $who, StrategyMarket $market, string $state, ?string $because, User $by): array
    {
        if ($state === StrategyMarket::SET_ASIDE && $market->kind === StrategyMarket::COUNTRY && $this->relation($who, $market) === self::PRESENT) {
            return ['is_in_the_profile'];
        }

        $was = $market->state;
        $market->forceFill(['state' => $state, 'decided_by' => $by->id, 'decided_at' => now(), 'decided_because' => $because])->save();
        $this->audit->log('strategy.market.decided', $market, ['state' => ['from' => $was, 'to' => $state]], actor: $by);

        return [];
    }

    /** @return list<string> every country it lies in or sells into; one that names none lies where the market it belongs to does */
    public function placesOf(StrategyMarket $market): array
    {
        $own = array_values(array_unique(array_filter([$market->country, ...$market->countries])));

        return $own !== [] || $market->parent_id === null || $market->parent === null ? $own : $this->placesOf($market->parent);
    }

    /** The part of a country it is, or lies in. */
    public function areaOf(StrategyMarket $market): ?Jurisdiction
    {
        return match (true) {
            $market->kind === StrategyMarket::AREA => $market->place,
            $market->parent_id === null || $market->parent === null => null,
            default => $this->areaOf($market->parent),
        };
    }

    /** @return list<string> the countries of a market that the profile leaves out */
    public function leftOut(Knowledge $who, StrategyMarket $market): array
    {
        return array_values(array_filter($this->placesOf($market), fn (string $country): bool => $this->isLeftOut($who, $country)));
    }

    /** Whether the profile says that the company sells there, wants to, or says nothing of it. */
    public function relation(Knowledge $who, StrategyMarket $market): string
    {
        $at = $this->placesOf($market);
        $states = array_map(static fn (Statement $one): mixed => is_array($one->value) ? $one->value['state'] ?? null : null, array_filter(
            $who->markets(), static fn (Statement $one): bool => $one->saysSomething() && in_array(is_array($one->value) ? $one->value['country'] ?? $one->market : $one->market, $at, true),
        ));

        // Selling in a country does not say that one sells in this part of it, or to these buyers.
        return match (true) {
            $states === [] => self::NEW,
            in_array(self::PLANNED, $states, true) && count(array_unique($states)) === 1 => self::PLANNED,
            default => self::PRESENT,
        };
    }

    /** @return array{en: string, ar: string} */
    public function nameOf(StrategyMarket $market): array
    {
        if ($market->kind === StrategyMarket::AREA && $market->place !== null) {
            return ['en' => $market->place->name, 'ar' => $market->place->name_ar ?? $market->place->name];
        }

        return trim((string) $market->name) === '' ? $this->places->name((string) $market->country) : ['en' => $market->name, 'ar' => trim((string) $market->name_ar) === '' ? $market->name : $market->name_ar];
    }

    /** Whether the profile leaves a country out. */
    public function isLeftOut(Knowledge $who, string $country): bool
    {
        $names = $this->places->name($country);

        return array_any($who->exclusions(), static fn (Statement $one): bool => is_array($one->value) && ($one->value['kind'] ?? null) === 'market'
            && (($one->value['country'] ?? $one->market) === $country || in_array(SameThing::fold((string) ($one->value['name'] ?? '')), [strtolower($country), SameThing::fold($names['en']), SameThing::fold($names['ar'])], true)));
    }

    /** @return array<string, list<array<string, mixed>>> the countries the profile names, each with that as its reason */
    private function inTheProfile(Knowledge $who): array
    {
        $named = [];

        foreach ($who->markets() as $one) {
            $country = is_array($one->value) ? ($one->value['country'] ?? $one->market) : $one->market;

            if ($one->saysSomething() && PlaceBook::isACountry($country)) {
                $named[$country] = [WithReasons::kept(Said::of(self::REASON.'in_the_profile'), $one->needs)];
            }
        }

        return $named;
    }

    /**
     * @param  array<string, mixed>  $what
     * @return list<string>
     */
    private function problems(array $what): array
    {
        $kind = $what['kind'];
        $place = isset($what['jurisdiction_id']) ? Jurisdiction::query()->inUse()->find($what['jurisdiction_id']) : null;
        $parent = isset($what['parent_id']) ? StrategyMarket::query()->find($what['parent_id']) : null;

        return array_keys(array_filter([
            'country_unknown' => (isset($what['country']) || $kind === StrategyMarket::COUNTRY) && ! PlaceBook::isACountry($what['country'] ?? null)
                || array_filter($what['countries'] ?? [], static fn (string $one): bool => ! PlaceBook::isACountry($one)) !== [],
            'place_not_on_the_register' => $kind === StrategyMarket::AREA && ($place === null || in_array($place->level, ['country', 'economic_bloc'], true)),
            'name_it' => in_array($kind, [StrategyMarket::SEGMENT, StrategyMarket::NICHE, StrategyMarket::ONLINE], true) && trim((string) ($what['name'] ?? '')) === '',
            'say_what_is_in_it' => in_array($kind, [StrategyMarket::SEGMENT, StrategyMarket::NICHE], true) && trim((string) ($what['about'] ?? '')) === '',
            'parent_not_found' => isset($what['parent_id']) && $parent === null,
        ]));
    }

    /**
     * @param  array<string, mixed>  $what
     * @param  list<array<string, mixed>>  $because
     * @param  list<string>  $needs
     * @return StrategyMarket|null null where a person named one they can see on the list already
     */
    private function write(Knowledge $who, array $what, string $state, string $foundBy, array $because, array $needs, ?User $by = null): ?StrategyMarket
    {
        $place = isset($what['jurisdiction_id']) ? Jurisdiction::query()->find($what['jurisdiction_id']) : null;
        $country = $place?->country_code ?? $what['country'] ?? null;
        $countries = array_values(array_unique($what['countries'] ?? []));
        sort($countries);

        // A country is a row of the register as soon as somebody entered it there.
        $placeId = $place?->id ?? ($what['kind'] === StrategyMarket::COUNTRY ? $this->places->countries()->get((string) $country)?->id : null);
        $identity = hash('sha256', json_encode([
            $what['kind'], $country, $what['kind'] === StrategyMarket::AREA ? $placeId : null, SameThing::fold((string) ($what['name'] ?? '')), $what['parent_id'] ?? null,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return DB::transaction(static function () use ($who, $what, $state, $foundBy, $because, $needs, $by, $country, $countries, $placeId, $identity): ?StrategyMarket {
            $market = StrategyMarket::query()->whateverItNeeds()->createOrFirst(['legal_entity_id' => $who->company->id, 'identity' => $identity], $new = [
                'kind' => $what['kind'], 'country' => $country, 'jurisdiction_id' => $placeId, 'parent_id' => $what['parent_id'] ?? null, 'name' => $what['name'] ?? null,
                'name_ar' => $what['name_ar'] ?? null, 'about' => $what['about'] ?? null, 'buyers' => $what['buyers'] ?? null, 'countries' => $countries, 'models' => $what['models'] ?? [],
                'offer_keys' => $what['offer_keys'] ?? [], 'state' => $state, 'found_by' => $foundBy, 'because' => $because, 'needs' => $needs, 'profile_version_id' => $who->versionId,
                'decided_by' => $by?->id, 'decided_at' => $by === null ? null : now(),
            ]);

            if ($market->wasRecentlyCreated) {
                return $market;
            }

            // Named by somebody who cannot see that it is there: for them it is new, and nothing says that it was not.
            // What spoke for it before stays with it for whoever may read that.
            if ($by !== null) {
                if ($market->state !== StrategyMarket::GONE && $market->mayBeReadBy($by)) {
                    return null;
                }

                $market->forceFill([...$market->askedAgain($market->state), ...$new, 'because' => WithReasons::together($market->state === StrategyMarket::SUGGESTED ? $market->because : [], $because)])->save();

                return $market;
            }

            // Found again: what a person decided about it stays, and what the profile says outranks a suggestion.
            if ($market->state !== StrategyMarket::SET_ASIDE) {
                $isTaken = $foundBy === MarketBook::FOUND_IN_THE_PROFILE;
                $reasons = $market->state === StrategyMarket::GONE ? $because : WithReasons::together($market->because, $because);
                $market->fill([...($market->state === StrategyMarket::GONE ? $market->askedAgain($market->state) : []), 'because' => $reasons, 'needs' => WithReasons::needs($reasons), 'state' => $isTaken || $market->state === StrategyMarket::GONE ? $state : $market->state])->save();
            }

            return $market;
        });
    }
}
