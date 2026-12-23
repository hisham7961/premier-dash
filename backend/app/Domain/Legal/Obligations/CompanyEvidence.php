<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Packs\FormsOfCompany;
use App\Domain\Legal\Profile\EntityOnADay;
use App\Domain\Legal\Profile\PlaceRegister;
use App\Domain\Legal\Profile\RecordHistory;
use App\Domain\Legal\Rules\AskedPlace;
use App\Domain\Legal\Rules\EntityAttribute;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RulePlace;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxRegistrations;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\CompanyTaxSetting;
use App\Models\CompanyTaxSettingVersion;
use App\Models\CrossBorderPresence;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the record says of the company itself, as a rule may ask it: its form, the day it was formed,
 * what it is registered for and the places it keeps.
 *
 * Each is read as it stood on the day asked about, so that last year's duty is decided on last year's
 * form and registrations.
 *
 * The registers hold what somebody entered and nobody promised they were whole. One registration on
 * record says that there is one; none on record says nothing, until somebody has said that there is
 * none. How many places are on record is the least there can be.
 */
final class CompanyEvidence
{
    /** Where the register lists a kind of place, what the same thing is called among presences abroad. */
    private const PRESENCES = [EntityAttribute::WAREHOUSES => ['warehouse']];

    /**
     * One input that asks something of the company, answered or explained.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: mixed, 1: string|null} what it is, and why it is not known or may be more
     */
    public static function answer(LegalEntity $entity, array $input, CarbonImmutable $asOf, Jurisdiction|LegalRuleVersion|null $asking): array
    {
        $key = (string) ($input['entity_key'] ?? '');

        return match (true) {
            $key === EntityAttribute::LEGAL_FORM => self::form($entity, $asOf->toDateString(), $asking),
            $key === EntityAttribute::FORMATION_DATE => self::formed($entity, static fn (CarbonImmutable $on): string => $on->toDateString()),
            // A day before it was formed is in no month of its life, and not in a negative one.
            $key === EntityAttribute::MONTHS_SINCE_FORMATION => self::formed($entity, static fn (CarbonImmutable $on): int => max(0, (int) floor($on->diffInMonths($asOf->startOfDay())))),
            $key === EntityAttribute::COUNTRY_OF_FORMATION => self::country($entity, $asOf->toDateString()),
            $key === EntityAttribute::IS_REGISTERED => self::toldBesideADuty($input, self::registered($entity, self::meantBy((string) ($input['registration'] ?? '')), $asOf, AskedPlace::of($input, $entity, $asking))),
            EntityAttribute::counts($key) => self::places($entity, $key, $asOf->toDateString(), AskedPlace::of($input, $entity, $asking)),
            default => [null, 'nothing_on_record_answers_this_of_a_company'],
        };
    }

    /**
     * Whether it was registered for a tax in a place on some day of a period.
     *
     * Asked of the days on which the answer can be another one: the last, the first, and each between
     * them on which a registration began. One yes is a yes, and it takes a no on all of them to say no.
     *
     * @return array{0: bool|null, 1: string|null}
     */
    public static function registeredWithin(LegalEntity $entity, string $tax, Jurisdiction $place, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $kinds = in_array($tax, TaxType::VALUE_ADDED, true) ? TaxType::VALUE_ADDED : TaxDomain::kindsFor($tax);
        $where = AskedPlace::of(['where' => EntityAttribute::HERE], $entity, $place);
        $asked = static fn (string $day): array => self::registered($entity, $kinds, CarbonImmutable::parse($day), $where);
        [$first, $last] = [$from->toDateString(), $to->toDateString()];
        $answers = [$asked($last)];

        if ($answers[0][0] !== true) {
            $between = array_filter(self::beganOn($entity, $kinds, $last), static fn (string $day): bool => $day > $first && $day < $last);
            $answers = [...$answers, ...array_map($asked, array_values(array_diff(array_unique([$first, ...$between]), [$last])))];
        }

        $is = array_column($answers, 0);

        return match (true) {
            in_array(true, $is, true) => [true, null],
            ! in_array(null, $is, true) => [false, null],
            array_unique(array_column($answers, 1)) === ['nobody_recorded_it'] => [null, 'nobody_recorded_it'],
            // Of some of its days something is on record, and it does not settle the rest.
            default => [null, 'its_tax_registrations_do_not_settle_it'],
        };
    }

    /**
     * An answer as it is kept beside the duty, which more people open than may see tax registrations.
     *
     * That one is suspended, ended or stands for another place is told where registrations are. Beside the
     * duty it is only said that what is on record does not settle it.
     *
     * @param  array<string, mixed>  $input
     * @param  array{0: bool|null, 1: string|null}  $answer
     * @return array{0: bool|null, 1: string|null}
     */
    private static function toldBesideADuty(array $input, array $answer): array
    {
        return EntityAttribute::isProtected($input) && ! in_array($answer[1], [null, 'nobody_recorded_it'], true)
            ? [null, 'its_tax_registrations_do_not_settle_it']
            : $answer;
    }

    /**
     * Whether what somebody says the company has none of is on its record.
     *
     * @param  array<string, mixed>  $value  a recorded fact of the kind that says so
     */
    public static function isOnRecord(LegalEntity $entity, array $value, string $on): bool
    {
        $what = (string) ($value['what'] ?? '');
        $where = AskedPlace::stated($value, $entity);

        foreach (self::registrations($entity, self::meantBy($what), $on) as $row) {
            if (self::isHeld($row, $on) && $where->holds($row->jurisdiction?->code, $row->jurisdiction?->country_code) === true) {
                return true;
            }
        }

        $kinds = match ($what) {
            EntityAttribute::A_PLACE => null,
            EntityAttribute::A_BRANCH, EntityAttribute::A_WAREHOUSE => [$what],
            default => [],
        };

        return $kinds !== [] && self::countedIn($where, self::openPlaces($entity, $on), $kinds)[0] > 0;
    }

    /**
     * Which rows of the registers an input was answered from, by id.
     *
     * @param  array<string, mixed>  $input
     * @return array{input: string, entity_key: string, registration_ids: list<int>, establishment_ids: list<int>, withheld: bool}
     */
    public static function rowsRead(LegalEntity $entity, string $name, array $input, CarbonImmutable $asOf): array
    {
        $key = (string) ($input['entity_key'] ?? '');
        $withheld = EntityAttribute::isProtected($input);
        $on = $asOf->toDateString();
        $kinds = EntityAttribute::kindsOfPlace($key);

        return [
            'input' => $name,
            'entity_key' => $key,
            'registration_ids' => $withheld || $key !== EntityAttribute::IS_REGISTERED ? [] : array_map(
                static fn (LegalEntityRegistration $row): int => (int) $row->id,
                self::registrations($entity, self::meantBy((string) ($input['registration'] ?? '')), $on),
            ),
            'establishment_ids' => ! EntityAttribute::counts($key) ? [] : array_values(array_map(
                static fn (LegalEntityEstablishment $place): int => (int) $place->id,
                array_filter(
                    PlaceRegister::openOn((int) $entity->id, $on),
                    static fn (LegalEntityEstablishment $place): bool => $kinds === null || in_array($place->kind, $kinds, true),
                ),
            )),
            'withheld' => $withheld,
        ];
    }

    /**
     * Its form, by the code that the rules on forms of company give it.
     *
     * What is on record was typed or chosen by a person, and a code is what two rules can agree on.
     * The forms of one country's law are no forms of another's, so a rule from elsewhere is told that
     * and is not told no.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private static function form(LegalEntity $entity, string $on, Jurisdiction|LegalRuleVersion|null $asking): array
    {
        $then = EntityOnADay::asItStood($entity, $on);
        $place = $asking === null ? null : RulePlace::of($asking);

        if (trim((string) $then->entity_form) === '') {
            return [null, 'no_legal_form_is_recorded'];
        }

        if ($place?->country !== null && $then->country_code !== null && $place->country !== mb_strtoupper((string) $then->country_code)) {
            return [null, 'it_was_formed_under_the_law_of_another_country'];
        }

        $places = array_values(array_unique([
            ...$then->jurisdiction_id === null ? [] : LawOfAPlace::reaching((int) $then->jurisdiction_id),
            ...$place === null ? [] : Jurisdiction::query()->whereIn('code', $place->codes())->pluck('id')->map(intval(...))->all(),
        ]));

        ['named' => $named, 'settled' => $isSettled] = $places === [] ? ['named' => [], 'settled' => true] : FormsOfCompany::namedIn($places, $on);
        $forms = array_merge(...array_values($named));
        $codes = array_values(array_unique(array_column(FormsOfCompany::meantBy((string) $then->entity_form, $forms), 'code')));

        return match (true) {
            count($codes) === 1 => [$codes[0], null],
            $codes !== [] => [null, 'two_forms_answer_to_that_name'],
            ! $isSettled => [null, 'two_rules_on_forms_claim_the_day'],
            $forms === [] => [null, 'no_rule_in_force_names_the_forms_of_company'],
            default => [null, 'no_rule_in_force_names_this_form'],
        };
    }

    /**
     * @param  callable(CarbonImmutable): mixed  $asked
     * @return array{0: mixed, 1: string|null}
     */
    private static function formed(LegalEntity $entity, callable $asked): array
    {
        return $entity->formation_date === null
            ? [null, 'no_formation_date_is_recorded_for_this_entity']
            : [$asked(CarbonImmutable::parse($entity->formation_date->toDateString())), null];
    }

    /** @return array{0: string|null, 1: string|null} */
    private static function country(LegalEntity $entity, string $on): array
    {
        $country = mb_strtoupper(trim((string) EntityOnADay::asItStood($entity, $on)->country_code));

        return $country === '' ? [null, 'nobody_recorded_it'] : [$country, null];
    }

    /**
     * Whether it is registered, by the register first and by what else was said after it.
     *
     * @param  list<string>  $kinds
     * @return array{0: bool|null, 1: string|null}
     */
    private static function registered(LegalEntity $entity, array $kinds, CarbonImmutable $asOf, AskedPlace $where): array
    {
        $on = $asOf->toDateString();
        [$why, $around] = [[], []];

        foreach (self::registrations($entity, $kinds, $on) as $row) {
            $isThere = $where->holds($row->jurisdiction?->code, $row->jurisdiction?->country_code);
            $isInForce = TaxRegistrations::standsOn($row, $asOf) === TaxRegistrations::IN_FORCE;

            if ($isThere && $isInForce) {
                return [true, null];
            }

            if ($isThere === null && $isInForce) {
                $around[] = [$row->jurisdiction?->code, $row->jurisdiction?->country_code];
            }

            $why[] = match (true) {
                $isThere === false => 'it_is_recorded_only_for_another_place',
                $isThere === null => $isInForce ? 'it_is_recorded_only_for_a_wider_place' : null,
                // Whether a suspended registration still brings its duties is for the law to say.
                $row->status === 'suspended' => 'its_registration_is_suspended',
                // It ended, it begins later, or it is only applied for.
                default => 'none',
            };
        }

        $isStated = self::statedByTheOwner($entity, $kinds, $on, $where);

        return match (true) {
            in_array('its_registration_is_suspended', $why, true) => [null, 'its_registration_is_suspended'],
            in_array('none', $why, true) && $isStated === true => [null, 'its_tax_registrations_do_not_settle_it'],
            // One that ended there says nothing against one that stands for the whole country.
            in_array('none', $why, true) && $around === [] => [false, null],
            $isStated === true || ($isStated === false && $around === []) => [$isStated, null],
            self::saidToBeNone($entity, $kinds, $on, $where, $around) => [false, null],
            $around !== [] => [null, 'it_is_recorded_only_for_a_wider_place'],
            in_array('it_is_recorded_only_for_another_place', $why, true) => [null, 'it_is_recorded_only_for_another_place'],
            default => [null, 'nobody_recorded_it'],
        };
    }

    /**
     * What the tax settings of its companies say, for a tax on value added in the country of each.
     *
     * One of them registered is the entity registered. That it is not takes the word of every one of
     * them there, and only where nothing outside their country is asked about.
     *
     * @param  list<string>  $kinds
     */
    private static function statedByTheOwner(LegalEntity $entity, array $kinds, string $on, AskedPlace $where): ?bool
    {
        if (array_intersect($kinds, TaxType::VALUE_ADDED) === []) {
            return null;
        }

        $said = [];

        foreach (Company::query()->whereKey(EntityBooks::verifiedCompanies($entity))->get(['id', 'country_code']) as $company) {
            $settings = CompanyTaxSetting::forCompany((int) $company->id);
            $was = array_filter(
                CompanyTaxSettingVersion::registrationsBefore((int) $company->id, $settings),
                static fn (array $before): bool => ($before['from'] === null || $before['from'] <= $on) && $before['until'] !== null && $before['until'] >= $on,
            );
            $country = $company->country_code === null ? null : (string) $company->country_code;

            if ($where->holds($country, $country) === true && ($settings->registeredOn($on) || $was !== [])) {
                return true;
            }

            if (AskedPlace::stated(['country' => $country], $entity)->covers($where)) {
                $said[] = $settings->registration_state !== CompanyTaxSetting::UNKNOWN;
            }
        }

        return $said !== [] && ! in_array(false, $said, true) ? false : null;
    }

    /**
     * The days on which a registration of these kinds began, by the register and by the tax settings.
     *
     * @param  list<string>  $kinds
     * @return list<string>
     */
    private static function beganOn(LegalEntity $entity, array $kinds, string $on): array
    {
        $days = array_map(
            static fn (LegalEntityRegistration $row): ?string => ($row->effective_from ?? $row->registered_on)?->toDateString(),
            self::registrations($entity, $kinds, $on),
        );

        foreach (array_intersect($kinds, TaxType::VALUE_ADDED) === [] ? [] : EntityBooks::verifiedCompanies($entity) as $company) {
            $settings = CompanyTaxSetting::forCompany((int) $company);
            array_push($days, $settings->registered_from?->toDateString(), ...array_column(CompanyTaxSettingVersion::registrationsBefore((int) $company, $settings), 'from'));
        }

        return array_values(array_unique(array_filter($days)));
    }

    /**
     * How many places it keeps there: what is on record, and that there may be more.
     *
     * A place abroad may stand on the list of what it has abroad as well. The two lists are not added
     * up, because nothing says that a place on both of them is one place.
     *
     * @return array{0: int|array{value: int, up_to: null}|null, 1: string|null}
     */
    private static function places(LegalEntity $entity, string $key, string $on, AskedPlace $where): array
    {
        [$count, $around, $isElsewhere] = self::countedIn($where, self::openPlaces($entity, $on), EntityAttribute::kindsOfPlace($key));
        [$abroad, $aroundAbroad, $isElsewhereAbroad] = self::countedIn($where, self::premisesAbroad($entity, $key, $on), null);

        $count = max($count, $abroad);
        $around = [...$around, ...$aroundAbroad];
        $isElsewhere = $isElsewhere || $isElsewhereAbroad;

        if ($count > 0) {
            return [['value' => $count, 'up_to' => null], null];
        }

        return match (true) {
            self::saidToBeNone($entity, [match ($key) {
                EntityAttribute::BRANCHES => EntityAttribute::A_BRANCH,
                EntityAttribute::WAREHOUSES => EntityAttribute::A_WAREHOUSE,
                default => EntityAttribute::A_PLACE,
            }, EntityAttribute::A_PLACE], $on, $where, $around) => [0, null],
            $around !== [] => [null, 'it_is_recorded_only_for_a_wider_place'],
            $isElsewhere => [null, 'it_is_recorded_only_for_another_place'],
            default => [null, 'nobody_recorded_it'],
        };
    }

    /** @return list<LegalEntityEstablishment> each as it was described that day */
    private static function openPlaces(LegalEntity $entity, string $on): array
    {
        return (new Collection(PlaceRegister::openOn((int) $entity->id, $on)))->load('jurisdiction')->all();
    }

    /** @return list<CrossBorderPresence> */
    private static function premisesAbroad(LegalEntity $entity, string $key, string $on): array
    {
        return CrossBorderPresence::query()->with('jurisdiction')->where('legal_entity_id', $entity->id)
            ->authoritative()->standingOn($on)
            ->when(
                $key === EntityAttribute::PLACES,
                static fn (Builder $any) => $any->where('has_premises', true),
                static fn (Builder $kind) => $kind->whereIn('kind', self::PRESENCES[$key] ?? []),
            )
            ->get()->all();
    }

    /**
     * @param  iterable<LegalEntityEstablishment|CrossBorderPresence>  $places
     * @param  list<string>|null  $kinds
     * @return array{0: int, 1: list<array{0: string|null, 1: string|null}>, 2: bool} how many lie there, those that name only what lies around it, and whether one lies elsewhere
     */
    private static function countedIn(AskedPlace $where, iterable $places, ?array $kinds): array
    {
        [$count, $around, $isElsewhere] = [0, [], false];

        foreach ($places as $place) {
            if ($kinds !== null && ! in_array($place->kind, $kinds, true)) {
                continue;
            }

            // A place of its own may be known by its country alone. One abroad always names its place.
            $country = $place->jurisdiction->country_code ?? ($place instanceof LegalEntityEstablishment ? $place->country_code : null);
            $isThere = $where->holds($place->jurisdiction?->code, $country);
            $count += $isThere === true ? 1 : 0;
            $isElsewhere = $isElsewhere || $isThere === false;

            if ($isThere === null) {
                $around[] = [$place->jurisdiction?->code, $country];
            }
        }

        return [$count, $around, $isElsewhere];
    }

    /**
     * Whether somebody said that it has none of these there.
     *
     * That there is none in a country says nothing any more once one stands on record for the country,
     * and leaves open which part of it that one is in.
     *
     * @param  list<string>  $what
     * @param  list<array{0: string|null, 1: string|null}>  $around  what is on record for a wider place: its code and its country
     */
    private static function saidToBeNone(LegalEntity $entity, array $what, string $on, AskedPlace $where, array $around): bool
    {
        return LegalEntityFact::query()->where('legal_entity_id', $entity->id)
            ->ofKind(LegalFactKey::HAS_NONE)->conclusive(LegalFactKey::HAS_NONE)->effectiveOn($on)
            ->get()
            ->contains(static function (LegalEntityFact $fact) use ($what, $where, $around, $entity): bool {
                $said = AskedPlace::stated((array) $fact->value, $entity);

                return in_array($fact->value['what'] ?? null, $what, true) && $said->covers($where)
                    && array_filter($around, static fn (array $one): bool => $said->holds(...$one) === true) === [];
            });
    }

    /**
     * The registrations of these kinds, each as it stood that day.
     *
     * @param  list<string>  $kinds
     * @return list<LegalEntityRegistration>
     */
    private static function registrations(LegalEntity $entity, array $kinds, string $on): array
    {
        $then = RecordHistory::differencesForAll((int) $entity->id, LegalEntityChange::REGISTRATION, $on);

        return LegalEntityRegistration::query()->where('legal_entity_id', $entity->id)->orderBy('id')->get()
            ->each(static fn (LegalEntityRegistration $row) => $row->forceFill($then[(int) $row->id] ?? []))
            ->filter(static fn (LegalEntityRegistration $row): bool => in_array((string) $row->kind, $kinds, true))
            ->values()->load('jurisdiction')->all();
    }

    private static function isHeld(LegalEntityRegistration $row, string $on): bool
    {
        return in_array($row->status, ['active', 'suspended'], true) && $row->coveredOn($on);
    }

    /** @return list<string> the kinds of registration one word means: a tax on value added goes by two names */
    private static function meantBy(string $kind): array
    {
        return in_array($kind, TaxType::VALUE_ADDED, true) ? TaxType::VALUE_ADDED : [$kind];
    }
}
