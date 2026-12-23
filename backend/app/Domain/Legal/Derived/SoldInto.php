<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Legal\Rules\RuleReach;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The places an entity has customers in and nobody recorded, as its own books show them.
 *
 * A country can ask a company to register for no more than selling there, and nobody writes down as a
 * market what one customer did. So the books are asked, and only about places an approved rule asks
 * something of: which places those are is read first, and where there are none no book is opened.
 *
 * Only a sale that certainly went there counts. A customer whose address nobody completed may be
 * anywhere, and puts the entity nowhere: that some are like that is said instead.
 */
final readonly class SoldInto
{
    /** How far back the sales are looked at where no rule says over which days it does. */
    private const MONTHS = 12;

    public function __construct(private DerivedFigures $figures, private RulesInForce $rules = new RulesInForce) {}

    /**
     * @param  list<int>  $known  places whose rules are asked whatever the books say
     * @param  list<string>  $kinds  the kinds of rule that are being put
     * @param  bool  $onlyWhereAsked  whether a place counts only where one of its rules reads what is sold there
     * @param  bool  $mayLook  whether whoever is to be told may read the sales
     * @return array{places: list<int>, why: string|null} the places, and why there may be others: nobody
     *                                                    could look, or some of the sales say too little
     */
    public function places(LegalEntity $entity, CarbonImmutable $asOf, array $known, array $kinds, bool $onlyWhereAsked = true, bool $mayLook = true): array
    {
        $places = self::withRules($known, $kinds, $onlyWhereAsked);
        $versions = $this->inForce($places->modelKeys(), $asOf, $kinds);

        if ($versions === [] || ! $mayLook) {
            return ['places' => [], 'why' => $versions === [] ? null : Dealings::NOT_OPEN];
        }

        $sold = $this->figures->soldByPlace($entity, $this->firstDay($entity, $asOf, array_merge(...$versions)), $asOf);
        $found = [];
        $why = $sold['why'];

        foreach ($versions as $id => $rules) {
            $there = $this->hasCustomersIn($places->find($id), $rules, $sold['rows'] ?? [], $onlyWhereAsked);

            if ($there === true) {
                $found[] = $id;
            } elseif ($there !== false) {
                $why ??= $there;
            }
        }

        return ['places' => $found, 'why' => $why];
    }

    /**
     * Whether some of the sales went to a place: yes, no, or why the addresses do not say.
     *
     * @param  list<LegalRuleVersion>  $rules  those of the place
     * @param  list<array{country: string|null, state: string|null, invoices: int, ...}>  $sales
     */
    private function hasCustomersIn(Jurisdiction $place, array $rules, array $sales, bool $onlyWhereAsked): bool|string
    {
        $country = mb_strtoupper(trim((string) $place->country_code));
        $near = array_filter($sales, static fn (array $row): bool => $row['invoices'] > 0 && ($row['country'] === null || $row['country'] === $country));

        // Most places are settled here, before anybody works out what their rules look at.
        if ($near === []) {
            return false;
        }

        $looked = array_merge(...array_map(RuleReach::salesItReads(...), $rules));

        if ($looked === [] && ! $onlyWhereAsked) {
            $looked = self::asAnAddressNames($place, $country);
        }

        $open = false;

        foreach ($looked as ['country' => $inCountry, 'state' => $inState]) {
            $state = $inState === null ? null : StateInTheBooks::of($inState);

            foreach ($near as $row) {
                $is = self::isThere($row, $inCountry, $state);

                if ($is === true) {
                    return true;
                }

                $open = $open === false ? $is : $open;
            }
        }

        return $open;
    }

    /**
     * @param  array{country: string|null, state: string|null, ...}  $row
     */
    private static function isThere(array $row, ?string $country, ?StateInTheBooks $state): bool|string
    {
        return match (true) {
            $row['country'] === null => Dealings::NO_COUNTRY_ON_SOME,
            $state === null => $row['country'] === $country,
            $row['country'] !== $state->country => false,
            $row['state'] === null => Dealings::NO_STATE_ON_SOME,
            default => $state->is($row['state']),
        };
    }

    /**
     * Where a customer's address puts them in a place none of whose rules says what it looks at. No address
     * says that somebody is in a city or a free zone.
     *
     * @return list<array{country: string|null, state: string|null}>
     */
    private static function asAnAddressNames(Jurisdiction $place, string $country): array
    {
        return match (true) {
            StateInTheBooks::of((string) $place->code) !== null => [['country' => null, 'state' => (string) $place->code]],
            in_array($place->level, ['country', 'federal'], true) => [['country' => $country, 'state' => null]],
            default => [],
        };
    }

    /**
     * The rules in force there on the day, by place. One nobody can choose between two versions of is a rule
     * of that place all the same, and is said to be contested where the place is asked.
     *
     * @param  list<int>  $places
     * @param  list<string>  $kinds
     * @return array<int, list<LegalRuleVersion>>
     */
    private function inForce(array $places, CarbonImmutable $asOf, array $kinds): array
    {
        if ($places === []) {
            return [];
        }

        $law = $this->rules->governingOn($places, $asOf->toDateString(), $kinds);
        $contested = array_merge(...array_column($law['ambiguous'], 'version_ids'));
        $by = [];

        foreach ([
            ...array_column($law['governing'], 1),
            ...($contested === [] ? [] : LegalRuleVersion::query()->whereKey($contested)->with(['rule', 'packVersion.pack'])->get()),
        ] as $version) {
            $by[(int) $version->packVersion?->pack?->jurisdiction_id][] = $version;
        }

        return $by;
    }

    /**
     * The places, beside those already known, with an approved rule of these kinds. Read first and cheaply,
     * because for most entities there are none and nothing else has to be asked.
     *
     * @param  list<int>  $known
     * @param  list<string>  $kinds
     * @return Collection<int, Jurisdiction>
     */
    private static function withRules(array $known, array $kinds, bool $onlyWhereAsked): Collection
    {
        $soldThere = array_values(array_filter(DealingFigure::limits(), DealingFigure::isSoldThere(...)));
        $asks = static fn (Builder $version): Builder => $version->whereIn('outcome->measures', $soldThere)->orWhereRaw(
            "exists (select 1 from jsonb_each(case when jsonb_typeof(inputs) = 'object' then inputs else '{}'::jsonb end) as asked(name, said) where said->>'derived_key' in ("
            .implode(', ', array_fill(0, count($soldThere), '?')).'))',
            $soldThere,
        );

        return Jurisdiction::query()->whereNotIn('id', $known)->whereIn('id', CountryPack::query()->real()->select('jurisdiction_id')
            ->whereIn('id', LegalRule::query()->select('country_pack_id')->whereIn('kind', $kinds)
                ->whereIn('id', LegalRuleVersion::query()->select('legal_rule_id')->whereIn('status', LegalRuleVersion::READABLE)
                    ->when($onlyWhereAsked, static fn (Builder $version): Builder => $version->where($asks)))))
            ->orderBy('id')->get();
    }

    /**
     * The first day any of these rules looks back to. A window that cannot be placed is no reason not to
     * look at a year.
     *
     * @param  list<LegalRuleVersion>  $rules
     */
    private function firstDay(LegalEntity $entity, CarbonImmutable $asOf, array $rules): CarbonImmutable
    {
        $first = $asOf->subMonthsNoOverflow(self::MONTHS)->addDay();
        $windows = [];

        foreach ($rules as $rule) {
            $windows = [...$windows, $rule->outcome['measured_over'] ?? null, ...array_column(is_array($rule->inputs) ? $rule->inputs : [], 'period')];
        }

        foreach (array_unique(array_filter($windows, is_string(...))) as $window) {
            $first = $first->min($this->figures->windowStartOn($entity, $window, $asOf)[0] ?? $first);
        }

        return $first;
    }
}
