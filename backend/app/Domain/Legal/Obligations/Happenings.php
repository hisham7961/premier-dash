<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\CrossBorder\RelatedDealings;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Products\ProductSafetyVocabulary;
use App\Domain\Legal\Rules\DutyEvent;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\WindowOfBooks;
use App\Models\Invoice;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\LegalGovernanceAct;
use App\Models\LegalRuleVersion;
use App\Models\ProductAdverseEvent;
use App\Models\ProductRecall;
use App\Models\ProductRecallMarket;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What happened to a company that a law may attach a duty to, read off the records already kept.
 *
 * Nobody types an event in. A company was formed on the day its own record says, a licence ends on
 * the day written on it, a first sale into a country is the earliest invoice the books hold for a
 * customer there, and a report that a product harmed somebody is the one recorded with the product.
 * Reading them again finds the same things under the same keys.
 *
 * The books are read only where an approved rule asks about them, and one company's are read with
 * nobody else's. They say who was invoiced and when; no amount is read and none is added.
 */
final class Happenings
{
    /** @var array<int, list<int>> what each place lies in, as it was looked up */
    private array $lines = [];

    /** The books are not held far enough back to say that a sale was the first. */
    public const BOOKS_DO_NOT_GO_BACK = 'the_books_do_not_go_back_far_enough';

    /** An earlier invoice went to somebody whose country nobody recorded, and it may be this one. */
    public const A_SALE_WITH_NO_COUNTRY = 'a_sale_says_no_country';

    /** A report or a recall that names no market may be about any of them. */
    public const A_CASE_WITH_NO_MARKET = 'the_case_names_no_market';

    /** Nobody has said how serious a harm was, so a rule about serious ones may or may not speak of it. */
    public const NOBODY_SAID_HOW_SERIOUS = 'nobody_has_said_how_serious_it_was';

    /** How long after its day a duty from something that happened is still put on the register. */
    public const LOOKED_AT_FOR_MONTHS = 12;

    /** @var list<string> */
    public const DOUBTS = [
        self::BOOKS_DO_NOT_GO_BACK, self::A_SALE_WITH_NO_COUNTRY, self::A_CASE_WITH_NO_MARKET, self::NOBODY_SAID_HOW_SERIOUS,
    ];

    /**
     * Everything on record up to a day, and what is known to be coming.
     *
     * @param  bool  $renewedToo  whether a licence that was renewed since is said to have ended as well. It
     *                            did, and nobody has anything left to do about it
     * @return list<Happening>
     */
    public function of(LegalEntity $entity, CarbonImmutable $asOf, bool $renewedToo = false): array
    {
        $asked = self::askedAbout();

        if ($asked === []) {
            return [];
        }

        $found = [
            ...$this->formation($entity),
            ...$this->registrations($entity),
            ...$this->licences($entity, $asOf, $renewedToo),
            ...$this->transfers($entity),
            ...(in_array(DutyEvent::FIRST_SALE_INTO_A_MARKET, $asked, true) ? $this->firstSales($entity, $asOf) : []),
            ...(in_array(DutyEvent::FIRST_DEALING_WITHIN_THE_GROUP, $asked, true) ? $this->firstDealings($entity, $asOf) : []),
            ...(array_intersect(DutyEvent::ABOUT_A_PRODUCT, $asked) === [] ? [] : [...$this->reportsOfHarm($entity), ...$this->recalls($entity)]),
        ];

        // By the day and not by the moment: the day begins earlier east of Greenwich, and what happened
        // today would otherwise be of tomorrow there.
        $today = $asOf->toDateString();

        return array_values(array_filter($found, static fn (Happening $one): bool => in_array($one->event, $asked, true)
            && ($one->isAnnounced() || $one->on->toDateString() <= $today)));
    }

    /**
     * The ends a renewal rule speaks of, on each licence or registration it is about.
     *
     * The day written on it, or, where no end is written, every time the rule's own cycle comes
     * round since the day it was given: those since a day and the next one.
     *
     * @param  array<string, mixed>  $cycle  what the rule says: `RuleOutcome::RENEWAL_CYCLE`
     * @param  bool  $renewedToo  as for {@see self::of()}
     * @return list<Happening>
     */
    public function endings(LegalEntity $entity, array $cycle, CarbonImmutable $asOf, CarbonImmutable $since, bool $renewedToo = false): array
    {
        $found = [];

        if (($cycle['renews'] ?? null) === 'registration') {
            $rows = LegalEntityRegistration::query()->where('legal_entity_id', $entity->id)->active()
                ->whereNotNull('jurisdiction_id')->orderBy('id')->get();

            foreach ($rows as $row) {
                foreach (self::ends($row->effective_to, $row->registered_on, $cycle, $asOf, $since) as $day) {
                    $found[] = new Happening(
                        DutyEvent::REGISTRATION_ENDING, $day, DutyEvent::REGISTRATION_ENDING.':'.$row->id,
                        (int) $row->jurisdiction_id, ['table' => 'legal_entity_registrations', 'id' => (int) $row->id], $row->tax_domain,
                        isCounted: $row->effective_to === null,
                    );
                }
            }

            return $found;
        }

        foreach (self::thatEnd($entity, $asOf, $renewedToo) as $licence) {
            if ($licence->fact_key !== ($cycle['renews'] ?? null) || ! self::isNamed($licence, $cycle['names'] ?? null)) {
                continue;
            }

            $end = LicencesOnRecord::endOf($licence);

            foreach (self::ends($end, LicencesOnRecord::beginOf($licence), $cycle, $asOf, $since) as $day) {
                $found[] = new Happening(
                    DutyEvent::LICENCE_ENDING, $day,
                    DutyEvent::LICENCE_ENDING.':'.self::firstRowOf($licence, $end === null ? 'issued_on' : 'expires_on'),
                    LicencesOnRecord::placeOf($licence, $entity), ['table' => 'legal_entity_facts', 'id' => (int) $licence->id],
                    isCounted: $end === null,
                );
            }
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $cycle
     * @return list<CarbonImmutable>
     */
    private static function ends(mixed $stated, mixed $given, array $cycle, CarbonImmutable $asOf, CarbonImmutable $from): array
    {
        $months = (int) ($cycle['every_months'] ?? 0);

        if ($stated !== null) {
            return [self::day($stated)];
        }

        if ($given === null || $months < 1) {
            return [];
        }

        $first = self::day($given);
        // Counted from the first day each time, so that a licence given on the 31st does not slip
        // to the 28th for good after its first February.
        $round = max(1, intdiv((int) max(0, $first->diffInMonths($from)), $months));
        $days = [];

        do {
            $day = $first->addMonthsNoOverflow($round++ * $months);

            if (! $day->lessThan($from)) {
                $days[] = $day;
            }
        } while ($day->lessThan($asOf));

        return $days;
    }

    private static function isNamed(LegalEntityFact $licence, mixed $name): bool
    {
        return $name === null || LicencesOnRecord::plain($licence->value['label'] ?? '') === LicencesOnRecord::plain($name);
    }

    /**
     * The markets among them, as places a rule may be asked for: each one, and whatever it lies in,
     * because the law of a country is also the law of its parts.
     *
     * @param  list<Happening>  $happenings
     * @return array<int, list<string>> the events, by the jurisdiction they happened in
     */
    public function reach(array $happenings): array
    {
        $reached = [];

        foreach ($happenings as $one) {
            if (in_array($one->event, DutyEvent::IN_A_MARKET, true)) {
                foreach ($this->line($one->place) as $place) {
                    $reached[$place][$one->event] = $one->event;
                }
            }
        }

        return array_map(array_values(...), $reached);
    }

    /**
     * Whether something happened where a place's rules may speak of it.
     *
     * In the place itself or anywhere inside it. Where the company is, everything about the company
     * as such; and at its home, each new country it sells into, because a law at home may ask for
     * something when its companies begin to sell abroad.
     *
     * @param  bool  $abroadToo  the rule says that it speaks of what happened in other countries as well
     */
    public function isWithin(Happening $one, Jurisdiction $jurisdiction, LegalEntity $entity, bool $onlyDealsThere, bool $abroadToo = false): bool
    {
        $id = (int) $jurisdiction->id;

        if ($abroadToo || ($one->place === null && $one->event !== DutyEvent::FIRST_SALE_INTO_A_MARKET)) {
            return ! $onlyDealsThere || ($one->place !== null && in_array($id, $this->line($one->place), true));
        }

        return in_array($id, $this->line($one->place), true)
            || ($one->event === DutyEvent::FIRST_SALE_INTO_A_MARKET && in_array($id, $this->line($entity->jurisdiction_id), true));
    }

    /** @return list<int> the place and everything it lies in */
    private function line(?int $place): array
    {
        return $place === null ? [] : $this->lines[$place] ??= array_map(
            static fn (Jurisdiction $node): int => (int) $node->id, Jurisdiction::query()->find($place)?->lineage() ?? [],
        );
    }

    /**
     * The events some approved rule speaks of. Where there is none, nothing has to be read.
     *
     * @return list<string>
     */
    private static function askedAbout(): array
    {
        return LegalRuleVersion::query()->whereIn('status', LegalRuleVersion::READABLE)
            ->whereHas('rule', static fn ($rule) => $rule->where('kind', RuleOutcome::EVENT_DUTY))
            ->whereHas('packVersion.pack', static fn ($pack) => $pack->real())
            ->toBase()->selectRaw("DISTINCT outcome->>'on_event' as event")
            ->pluck('event')->filter()->map(strval(...))->values()->all();
    }

    /** @return list<Happening> */
    private function formation(LegalEntity $entity): array
    {
        return $entity->formation_date === null || $entity->jurisdiction_id === null ? [] : [new Happening(
            DutyEvent::FORMATION, self::day($entity->formation_date), DutyEvent::FORMATION,
            (int) $entity->jurisdiction_id, ['table' => 'legal_entities', 'id' => (int) $entity->id],
        )];
    }

    /** @return list<Happening> */
    private function registrations(LegalEntity $entity): array
    {
        $found = [];
        $rows = LegalEntityRegistration::query()->where('legal_entity_id', $entity->id)
            ->whereNotNull('jurisdiction_id')->where('status', '!=', 'pending')->orderBy('id')->get();

        foreach ($rows as $row) {
            $about = [(int) $row->jurisdiction_id, ['table' => 'legal_entity_registrations', 'id' => (int) $row->id], $row->tax_domain];

            if ($row->registered_on !== null) {
                $found[] = new Happening(DutyEvent::REGISTRATION, self::day($row->registered_on), DutyEvent::REGISTRATION.':'.$row->id, ...$about);
            }

            // One that was given up has ended already, and nobody has to be told in time.
            if ($row->status === 'active' && $row->effective_to !== null) {
                $ends = self::day($row->effective_to);
                $found[] = new Happening(DutyEvent::REGISTRATION_ENDING, $ends, DutyEvent::REGISTRATION_ENDING.':'.$row->id, ...$about);
            }
        }

        return $found;
    }

    /** @return list<Happening> */
    private function licences(LegalEntity $entity, CarbonImmutable $asOf, bool $renewedToo): array
    {
        $found = [];
        $about = static fn (LegalEntityFact $licence): array => [
            LicencesOnRecord::placeOf($licence, $entity), ['table' => 'legal_entity_facts', 'id' => (int) $licence->id],
        ];

        // One that was renewed since was given all the same.
        foreach (LicencesOnRecord::everHeldBy((int) $entity->id)->unique(LicencesOnRecord::says(...)) as $licence) {
            if (($begins = LicencesOnRecord::beginOf($licence)) !== null) {
                $key = DutyEvent::LICENCE.':'.self::firstRowOf($licence, 'issued_on');
                $found[$key.$begins] = new Happening(DutyEvent::LICENCE, self::day($begins), $key, ...$about($licence));
            }
        }

        foreach (self::thatEnd($entity, $asOf, $renewedToo) as $licence) {
            if (($ends = LicencesOnRecord::endOf($licence)) !== null) {
                $key = DutyEvent::LICENCE_ENDING.':'.self::firstRowOf($licence, 'expires_on');
                $found[$key.$ends] = new Happening(DutyEvent::LICENCE_ENDING, self::day($ends), $key, ...$about($licence));
            }
        }

        return array_values($found);
    }

    /** @return Collection<int, LegalEntityFact> each licence once, whichever rows say it */
    private static function thatEnd(LegalEntity $entity, CarbonImmutable $asOf, bool $renewedToo): Collection
    {
        return ($renewedToo ? LicencesOnRecord::everHeldBy((int) $entity->id) : LicencesOnRecord::heldBy((int) $entity->id, $asOf->toDateString()))
            ->unique(LicencesOnRecord::says(...));
    }

    /**
     * The first row that said this of the licence. Correcting how its number was typed makes a new
     * row and not a new licence.
     */
    private static function firstRowOf(LegalEntityFact $licence, string $field): int
    {
        $first = $licence;

        for ($steps = 0; $steps < 50; $steps++) {
            $before = LegalEntityFact::query()->where('legal_entity_id', $licence->legal_entity_id)
                ->where('superseded_by_id', $first->id)->orderBy('id')->first();

            if ($before === null || ($before->value[$field] ?? null) !== ($licence->value[$field] ?? null)) {
                break;
            }

            $first = $before;
        }

        return (int) $first->id;
    }

    /**
     * Decisions by which shares passed to somebody, from the day they say they work.
     *
     * @return list<Happening>
     */
    private function transfers(LegalEntity $entity): array
    {
        return LegalGovernanceAct::query()->where('legal_entity_id', $entity->id)
            ->where('kind', GovernanceActKind::SHARE_TRANSFER)->where('record_state', LegalGovernanceAct::RECORDED)
            ->whereRaw('coalesce(operative_from, decided_on) IS NOT NULL')
            ->orderBy('id')->get(['id', 'legal_entity_id', 'operative_from', 'decided_on'])
            ->map(static fn (LegalGovernanceAct $act): Happening => new Happening(
                DutyEvent::SHARE_TRANSFER, self::day($act->operative_from ?? $act->decided_on), DutyEvent::SHARE_TRANSFER.':'.$act->id,
                null, ['table' => 'legal_governance_acts', 'id' => (int) $act->id],
            ))->values()->all();
    }

    /**
     * The earliest invoice to a customer in each country that is not the company's own.
     *
     * @return list<Happening>
     */
    private function firstSales(LegalEntity $entity, CarbonImmutable $asOf): array
    {
        $companies = EntityBooks::verifiedCompanies($entity);

        if ($companies === []) {
            return [];
        }

        $sales = DB::table('invoices as sale')
            ->leftJoin('partners as customer', 'customer.id', '=', 'sale.partner_id')
            ->whereIn('sale.company_id', $companies)
            ->where('sale.state', 'posted')->where('sale.move_type', Invoice::CUSTOMER_TYPES[0])
            ->whereNull('sale.removed_at')->whereNotNull('sale.invoice_date')
            ->whereDate('sale.invoice_date', '<=', $asOf->toDateString())
            ->groupByRaw('upper(customer.country_code)')
            ->selectRaw('upper(customer.country_code) as country, min(sale.invoice_date) as first_day,
                (array_agg(sale.id ORDER BY sale.invoice_date, sale.id))[1] as first_id')
            ->get();
        $inDoubt = self::firstDayInDoubt($entity, $companies, $asOf);
        $nowhere = $sales->first(static fn (object $row): bool => $row->country === null);
        $places = Jurisdiction::query()->where('level', 'country')
            ->whereIn('country_code', $sales->pluck('country')->filter()->all())->pluck('id', 'country_code');
        $home = $entity->country_code === null ? null : strtoupper((string) $entity->country_code);

        return $sales
            ->filter(static fn (object $row): bool => $row->country !== null && $row->country !== $home)
            ->sortBy('country')
            ->map(static fn (object $row): Happening => new Happening(
                DutyEvent::FIRST_SALE_INTO_A_MARKET, self::day($row->first_day),
                DutyEvent::FIRST_SALE_INTO_A_MARKET.':'.$row->country,
                isset($places[$row->country]) ? (int) $places[$row->country] : null,
                ['table' => 'invoices', 'id' => (int) $row->first_id],
                doubt: ($inDoubt !== null && $inDoubt < self::day($row->first_day)->toDateString() ? self::BOOKS_DO_NOT_GO_BACK : null) ?? ($nowhere !== null && $nowhere->first_day < $row->first_day ? self::A_SALE_WITH_NO_COUNTRY : null),
                country: (string) $row->country,
            ))->values()->all();
    }

    /**
     * The earliest posted movement with each of the owner's other entities, as far as this company's
     * own register of related parties names them.
     *
     * @return list<Happening>
     */
    private function firstDealings(LegalEntity $entity, CarbonImmutable $asOf): array
    {
        $companies = EntityBooks::verifiedCompanies($entity);

        if ($companies === []) {
            return [];
        }

        $inDoubt = self::firstDayInDoubt($entity, $companies, $asOf);

        return DB::query()
            ->fromSub(RelatedDealings::rows((int) $entity->id, $companies, CarbonImmutable::parse('1900-01-01'), $asOf)
                ->where('state', RelatedDealings::POSTED), 'dealing')
            ->join('related_parties as party', 'party.id', '=', 'dealing.party_id')
            ->where('party.legal_entity_id', $entity->id)
            ->whereNotNull('party.counterparty_legal_entity_id')
            ->groupBy('party.counterparty_legal_entity_id')->orderBy('party.counterparty_legal_entity_id')
            ->selectRaw('party.counterparty_legal_entity_id as other, min(dealing.on_day) as first_day, min(party.id) as party_id')
            ->get()
            ->map(static fn (object $row): Happening => new Happening(
                DutyEvent::FIRST_DEALING_WITHIN_THE_GROUP, self::day($row->first_day),
                DutyEvent::FIRST_DEALING_WITHIN_THE_GROUP.':'.$row->other, null,
                ['table' => 'related_parties', 'id' => (int) $row->party_id],
                doubt: $inDoubt !== null && $inDoubt < self::day($row->first_day)->toDateString() ? self::BOOKS_DO_NOT_GO_BACK : null,
            ))->values()->all();
    }

    /**
     * The first day on which something like it may have happened without these books showing it, because
     * they were not read so far back or lack something. Null where they show everything.
     *
     * @param  list<int>  $companies
     */
    private static function firstDayInDoubt(LegalEntity $entity, array $companies, CarbonImmutable $asOf): ?string
    {
        $ever = '1900-01-01';

        return EntityBooks::readBackTo($companies) !== null
            ? $ever
            : collect(WindowOfBooks::of($entity)->lacking($ever, $asOf->toDateString()))->min('from');
    }

    /**
     * Reports that a product harmed somebody, on the day each reached the company.
     *
     * One that was serious is also that. Nothing about a person is read: the day, the market and how
     * serious it was are all a rule can ask of a report.
     *
     * @return list<Happening>
     */
    private function reportsOfHarm(LegalEntity $entity): array
    {
        $found = [];
        // Whatever companies whoever asked may see, the duty is the entity's own.
        $rows = ProductAdverseEvent::query()->withoutCompanyScope()->where('legal_entity_id', $entity->id)
            ->orderBy('id')->get(['id', 'legal_entity_id', 'jurisdiction_id', 'severity', 'reported_on']);

        foreach ($rows as $row) {
            $isUnweighed = $row->severity === ProductSafetyVocabulary::NOT_KNOWN;
            $kinds = $isUnweighed || in_array($row->severity, ProductSafetyVocabulary::SERIOUS, true)
                ? [DutyEvent::PRODUCT_REPORT, DutyEvent::SERIOUS_PRODUCT_REPORT]
                : [DutyEvent::PRODUCT_REPORT];

            foreach ($kinds as $kind) {
                $found[] = self::ofACase(
                    $kind, self::day($row->reported_on), 'product_adverse_events', (int) $row->id, $row->jurisdiction_id,
                    $isUnweighed && $kind === DutyEvent::SERIOUS_PRODUCT_REPORT ? self::NOBODY_SAID_HOW_SERIOUS : null,
                );
            }
        }

        return $found;
    }

    /**
     * Cases to take a product back or to put it right where it is, in each market they reach, from the
     * day they reached it. One that was found not to be needed did not happen.
     *
     * @return list<Happening>
     */
    private function recalls(LegalEntity $entity): array
    {
        $found = [];
        $rows = ProductRecall::query()->withoutCompanyScope()->where('legal_entity_id', $entity->id)
            ->where('state', '!=', ProductSafetyVocabulary::RECALL_NOT_NEEDED)
            ->with('markets:id,legal_entity_id,product_recall_id,jurisdiction_id,created_at')->orderBy('id')->get();
        $zone = $rows->isEmpty() ? '' : (new EntityClock)->zoneOf($entity)['zone'];

        foreach ($rows as $row) {
            $kind = $row->kind === ProductSafetyVocabulary::RECALL ? DutyEvent::PRODUCT_RECALL : DutyEvent::PRODUCT_CORRECTION;
            $opened = BusinessTime::dayOf($row->opened_at, $zone);
            $markets = $row->markets->sortBy('id')->map(static fn (ProductRecallMarket $market): array => [
                (int) $market->jurisdiction_id, max($opened, BusinessTime::dayOf($market->created_at ?? $row->opened_at, $zone)),
            ]);

            foreach ($markets->isEmpty() ? [[null, $opened]] : $markets as [$place, $day]) {
                $found[] = self::ofACase($kind, self::day($day), 'product_recalls', (int) $row->id, $place);
            }
        }

        return $found;
    }

    /**
     * The market is part of what tells one of these apart, so that a report recorded for the wrong
     * country and put right takes back the duty of the one and begins that of the other.
     */
    private static function ofACase(string $kind, CarbonImmutable $on, string $table, int $id, mixed $place, ?string $doubt = null): Happening
    {
        return new Happening(
            $kind, $on, $kind.':'.$id.':'.($place ?? 0), $place === null ? null : (int) $place, ['table' => $table, 'id' => $id],
            doubt: $doubt ?? ($place === null ? self::A_CASE_WITH_NO_MARKET : null),
        );
    }

    private static function day(mixed $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date instanceof DateTimeInterface ? $date->format('Y-m-d') : substr((string) $date, 0, 10))->startOfDay();
    }
}
