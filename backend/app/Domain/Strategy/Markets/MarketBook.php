<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Access\AuditLogger;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Models\Jurisdiction;
use App\Models\StrategyMarket;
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

    public function __construct(private PlaceBook $places, private AuditLogger $audit) {}

    /** Every market of the profile has its row, so that something can be written down of it. */
    public function draw(Knowledge $who): int
    {
        $new = 0;

        foreach ($who->markets() as $one) {
            $country = is_array($one->value) ? ($one->value['country'] ?? $one->market) : $one->market;

            if ($one->saysSomething() && PlaceBook::isACountry($country)) {
                $new += $this->write($who, ['kind' => StrategyMarket::COUNTRY, 'country' => $country], StrategyMarket::FOLLOWED, self::FOUND_IN_THE_PROFILE, [
                    WithReasons::kept(Said::of('strategy_markets.because.in_the_profile'), $one->needs),
                ], $one->needs)->wasRecentlyCreated ? 1 : 0;
            }
        }

        return $new;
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

        $market = $this->write($who, $what, StrategyMarket::FOLLOWED, self::BY_A_PERSON, [WithReasons::kept(Said::of('strategy_markets.because.named_by_a_person'))], [], $by);

        if (! $market->wasRecentlyCreated) {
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
        if ($state === StrategyMarket::SET_ASIDE && $this->relation($who, $market) === self::PRESENT) {
            return ['is_in_the_profile'];
        }

        $was = $market->state;
        $market->forceFill(['state' => $state, 'decided_by' => $by->id, 'decided_at' => now(), 'decided_because' => $because])->save();
        $this->audit->log('strategy.market.decided', $market, ['state' => ['from' => $was, 'to' => $state]], actor: $by);

        return [];
    }

    /** Whether the profile says that the company sells there, wants to, or says nothing of it. */
    public function relation(Knowledge $who, StrategyMarket $market): string
    {
        $at = array_filter([$market->country, ...$market->countries]);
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

        return $market->name === null ? $this->places->name((string) $market->country) : ['en' => $market->name, 'ar' => $market->name_ar ?? $market->name];
    }

    /** Whether the profile leaves a country out. */
    public function isLeftOut(Knowledge $who, string $country): bool
    {
        $names = $this->places->name($country);

        return array_any($who->exclusions(), static fn (Statement $one): bool => is_array($one->value) && ($one->value['kind'] ?? null) === 'market'
            && (($one->value['country'] ?? $one->market) === $country || in_array(SameThing::fold((string) ($one->value['name'] ?? '')), [strtolower($country), SameThing::fold($names['en']), SameThing::fold($names['ar'])], true)));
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
     */
    private function write(Knowledge $who, array $what, string $state, string $foundBy, array $because, array $needs, ?User $by = null): StrategyMarket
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

        return DB::transaction(static function () use ($who, $what, $state, $foundBy, $because, $needs, $by, $country, $countries, $placeId, $identity): StrategyMarket {
            $market = StrategyMarket::query()->whateverItNeeds()->createOrFirst(['legal_entity_id' => $who->company->id, 'identity' => $identity], [
                'kind' => $what['kind'], 'country' => $country, 'jurisdiction_id' => $placeId, 'parent_id' => $what['parent_id'] ?? null, 'name' => $what['name'] ?? null,
                'name_ar' => $what['name_ar'] ?? null, 'about' => $what['about'] ?? null, 'buyers' => $what['buyers'] ?? null, 'countries' => $countries, 'models' => $what['models'] ?? [],
                'offer_keys' => $what['offer_keys'] ?? [], 'state' => $state, 'found_by' => $foundBy, 'because' => $because, 'needs' => $needs, 'profile_version_id' => $who->versionId,
                'decided_by' => $by?->id, 'decided_at' => $by === null ? null : now(),
            ]);

            if ($market->wasRecentlyCreated) {
                return $market;
            }

            // Found again: what speaks for it now stands with what did, and what the profile says outranks a suggestion.
            $isTaken = $foundBy === MarketBook::FOUND_IN_THE_PROFILE && $market->state === StrategyMarket::SUGGESTED;
            $reasons = WithReasons::together($market->because, $because);

            if ($market->state !== StrategyMarket::SET_ASIDE) {
                $market->fill(['because' => $reasons, 'needs' => WithReasons::needs($reasons), 'state' => $isTaken ? StrategyMarket::FOLLOWED : $market->state])->save();
            }

            return $market;
        });
    }
}
