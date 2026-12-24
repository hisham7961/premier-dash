<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyParty;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Where the strategies of several companies meet: a market both are in, one that both would open, somebody both
 * buy from, somebody who sells to one and competes with the other.
 *
 * Out of what each company says of itself and of the people in its own book, as far as its reader may see
 * either. That two of them meet is no proof that they ought to work together, and that nothing is found between
 * two of which one is hardly described says nothing.
 */
final readonly class CommonGround
{
    private const SUPPLY = [PartyRole::SUPPLIER, PartyRole::MANUFACTURER, PartyRole::DISTRIBUTOR];

    private const PARTIES = 500;

    public function __construct(private InTurn $inTurn, private CompanyKnowledge $knowledge, private WhereItStands $places) {}

    /**
     * @param  Collection<int, LegalEntity>  $companies
     * @return array{groups: array<string, list<array<string, mixed>>>, findings: list<array<string, mixed>>, not_known: list<array{company_id: int, said: Said}>}
     */
    public function of(Collection $companies, User $reader): array
    {
        $stands = $parties = $notKnown = [];

        foreach ($companies as $company) {
            $id = (int) $company->id;
            $read = $this->inTurn->orElse($company, $reader, fn (): array => [$this->places->of($company, $this->knowledge->of($company)->without($reader)), self::partiesOf()], static fn (): null => null);

            if ($read === null) {
                $notKnown[] = ['company_id' => $id, 'said' => Said::of('strategy_group.did_not_answer')];

                continue;
            }

            [$stands[$id], $parties[$id]] = $read;
            $why = match (true) {
                ! $stands[$id]['is_known'] => 'strategy_group.ground.no_profile',
                $stands[$id]['withheld'] !== [] => 'strategy_group.ground.partly_withheld',
                default => null,
            };
            $why === null || $notKnown[] = ['company_id' => $id, 'said' => Said::of($why)];
        }

        return [
            'groups' => ['country' => self::grouped($stands, 'countries'), 'activity' => self::grouped($stands, 'activities'), 'model' => self::grouped($stands, 'models')],
            'findings' => [...self::markets($stands), ...self::activities($stands), ...self::people($parties)],
            'not_known' => $notKnown,
        ];
    }

    /**
     * Who the company deals with or competes with, by where they can be told apart in public: their own site, their
     * page on a network, a public number. Never by a name.
     *
     * @return array<string, array{name: string, name_ar: ?string, roles: array<string, bool>}> each role with whether somebody confirmed it
     */
    private static function partiesOf(): array
    {
        $known = [];

        foreach (StrategyParty::query()->whereIn('state', [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED])->with('roles')->orderBy('id')->limit(self::PARTIES)->get() as $party) {
            $place = PublicPlace::of($party->address);
            $marks = [$place?->ownDomain() ?? ($place?->saysWho() === true ? $place->whole : null)];

            foreach ($party->identifiers ?? [] as $kind => $number) {
                // A number of a register means something inside its country alone, and is no mark over two companies.
                $marks[] = $kind === 'register' ? null : $kind.':'.$number;
            }

            foreach (array_filter($marks) as $mark) {
                $roles = $known[$mark]['roles'] ?? [];

                foreach ($party->roles as $its) {
                    $roles[$its->role] = ($roles[$its->role] ?? false) || $party->state === StrategyParty::CONFIRMED;
                }

                $known[$mark] = ['name' => $party->name, 'name_ar' => $party->name_ar, 'roles' => $roles];
            }
        }

        return $known;
    }

    /**
     * @param  array<int, array<string, mixed>>  $stands
     * @return list<array<string, mixed>> by how each is told, with the companies in it and no amount of them
     */
    private static function grouped(array $stands, string $by): array
    {
        $groups = [];

        foreach ($stands as $id => $one) {
            foreach ($one[$by] as $named) {
                // A country is its code, and every client has its name.
                $named = is_array($named) ? $named : ['key' => $named, 'name' => $named, 'name_ar' => null];
                $key = $named['key'] ?? WhereItStands::fold($named['name']);
                $groups[$key] ??= ['key' => $key, 'name' => $named['name'], 'name_ar' => $named['name_ar'], 'company_ids' => []];
                $groups[$key]['name_ar'] ??= $named['name_ar'];
                $groups[$key]['company_ids'] = array_values(array_unique([...$groups[$key]['company_ids'], $id]));
            }
        }

        ksort($groups, SORT_STRING);

        return array_values($groups);
    }

    /**
     * @param  array<int, array<string, mixed>>  $stands
     * @return list<array<string, mixed>>
     */
    private static function markets(array $stands): array
    {
        $present = array_column(self::grouped($stands, 'countries'), 'company_ids', 'key');
        $planned = array_column(self::grouped($stands, 'planned_countries'), 'company_ids', 'key');
        $found = [];

        foreach ($present as $country => $ids) {
            count($ids) < 2 || $found[] = self::finding('same_market', $ids, $country);
        }

        foreach ($planned as $country => $ids) {
            $there = $present[$country] ?? [];
            count(array_unique([...$ids, ...$there])) < 2 || $there === [] || $found[] = self::finding('one_is_there', array_values(array_unique([...$there, ...$ids])), $country, ['there' => $there, 'planning' => $ids]);
            count($ids) < 2 || $found[] = self::finding('both_would_open', $ids, $country);
        }

        return $found;
    }

    /**
     * @param  array<int, array<string, mixed>>  $stands
     * @return list<array<string, mixed>>
     */
    private static function activities(array $stands): array
    {
        return array_values(array_map(
            static fn (array $one): array => self::finding('same_activity', $one['company_ids'], null, ['name' => $one['name'], 'name_ar' => $one['name_ar']]),
            array_filter(self::grouped($stands, 'activities'), static fn (array $one): bool => count($one['company_ids']) > 1),
        ));
    }

    /**
     * @param  array<int, array<string, array{name: string, name_ar: ?string, roles: array<string, bool>}>>  $parties
     * @return list<array<string, mixed>>
     */
    private static function people(array $parties): array
    {
        $byMark = $found = [];

        foreach ($parties as $id => $known) {
            foreach ($known as $mark => $party) {
                $byMark[$mark][$id] = $party;
            }
        }

        foreach ($byMark as $in) {
            $first = $in[array_key_first($in)];
            $named = ['name' => $first['name'], 'name_ar' => $first['name_ar']];
            $sells = array_keys(array_filter($in, static fn (array $one): bool => array_intersect_key($one['roles'], array_flip(self::SUPPLY)) !== []));
            $rivals = array_keys(array_filter($in, static fn (array $one): bool => isset($one['roles'][PartyRole::COMPETITOR])));
            // Sure only where somebody confirmed it in every company it is told of.
            $isSure = static fn (array $ids, array $roles): bool => array_filter($ids, static fn (int $id): bool => ! in_array(true, array_intersect_key($in[$id]['roles'], array_flip($roles)), true)) === [];
            $sellsSurely = $isSure($sells, self::SUPPLY);
            $rivalsSurely = $isSure($rivals, [PartyRole::COMPETITOR]);

            count($sells) < 2 || $found[] = self::finding('same_supply', $sells, null, $named, $sellsSurely);
            count($rivals) < 2 || $found[] = self::finding('same_rival', $rivals, null, $named, $rivalsSurely);

            if ($sells !== [] && $rivals !== [] && count(array_unique([...$sells, ...$rivals])) > 1) {
                $found[] = self::finding('supplies_one_rivals_other', array_values(array_unique([...$sells, ...$rivals])), null, [...$named, 'supplies' => $sells, 'rivals' => $rivals], $sellsSurely && $rivalsSurely);
            }
        }

        // Somebody known by a site and by a number is one finding and not two.
        return array_values(collect($found)->unique(static fn (array $one): string => json_encode($one, JSON_THROW_ON_ERROR))->all());
    }

    /**
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $more
     * @param  bool  $isConfirmed  whether it rests only on what somebody approved or confirmed
     * @return array<string, mixed>
     */
    private static function finding(string $kind, array $ids, ?string $country, array $more = [], bool $isConfirmed = true): array
    {
        sort($ids);

        return ['kind' => $kind, 'reads_as' => self::READS_AS[$kind], 'said' => Said::of('strategy_group.ground.'.($isConfirmed ? '' : 'not_confirmed.').$kind), 'is_confirmed' => $isConfirmed, 'company_ids' => $ids, 'country' => $country, ...$more];
    }

    /** What each may turn out to be. None of them is settled by being found. */
    private const READS_AS = [
        'same_market' => 'chance', 'one_is_there' => 'chance', 'both_would_open' => 'double', 'same_activity' => 'spread',
        'same_supply' => 'dependency', 'same_rival' => 'chance', 'supplies_one_rivals_other' => 'conflict',
    ];
}
