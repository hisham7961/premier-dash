<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Books\AccountsClosed;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\ActivityComparison;
use App\Domain\Legal\Profile\Completeness;
use App\Domain\Legal\Profile\EntityOnADay;
use App\Domain\Legal\Profile\FiscalCalendar;
use App\Domain\Legal\Profile\FiscalPeriod;
use App\Domain\Legal\Profile\Gap;
use App\Domain\Legal\Profile\MinimumEvidence;
use App\Domain\Legal\Profile\OwnershipRegister;
use App\Domain\Legal\Profile\PlaceRegister;
use App\Domain\Legal\Profile\RecordKind;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Money\Money;
use App\Models\ExpansionStudy;
use App\Models\Jurisdiction;
use App\Models\LegalAccountingEntry;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WhatIfScenario;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * One entity on one day: who it is, who owns it, where it stands with the law, the tax authority and
 * its own books, and what nobody has said.
 *
 * It is composed from the registers and works nothing out twice. Each part carries its own state and
 * its own counts. Nothing is averaged across parts, because a company whose ownership is unknown is
 * not nine tenths in order.
 */
final readonly class EntityTwin
{
    public function __construct(
        private DerivedFigures $figures,
        private TaxPosition $tax,
        private RulesInForce $rules,
        private CompanyContext $companies,
    ) {}

    /** @return array<string, mixed> */
    public function of(EntityOnADay $day, User $reader): array
    {
        $records = EntityRecords::for($reader);
        $gaps = Completeness::of($day, $records->mayReadParties());

        return [
            'as_of' => $day->date,
            'entity' => self::identity($day->entity, $records->taxes()),
            'record' => Completeness::counted($gaps),
            'sections' => array_map(
                fn (string $section): array => $this->section($day, $section, $gaps, $records),
                MinimumEvidence::SECTIONS,
            ),
            'obligations' => $this->obligations($day),
            'position' => $this->position($day, $reader),
            'evidence' => self::evidence($day),
            'records' => $this->records($day, $reader, $records),
        ];
    }

    /**
     * What is missing, by name, with the words for it.
     *
     * @param  list<Gap>  $gaps
     * @return list<array<string, mixed>>
     */
    public static function findings(array $gaps): array
    {
        return array_map(static fn (Gap $gap): array => [
            ...$gap->toArray(),
            ...Words::name('legal_entities.asked.'.$gap->about),
            ...Words::text('legal_entities.gaps.'.$gap->because),
        ], $gaps);
    }

    /**
     * Who the entity was that day.
     *
     * @return array<string, mixed>
     */
    private static function identity(LegalEntity $entity, RegistrationDisclosure $taxes): array
    {
        return [
            'id' => (int) $entity->id,
            'kind' => $entity->kind,
            'status' => $entity->status,
            'name' => $entity->name,
            'name_ar' => $entity->name_ar,
            'short_name' => $entity->short_name,
            'country_code' => $entity->country_code,
            'jurisdiction' => EntityRecords::where($entity->jurisdiction_id === null
                ? null
                : Jurisdiction::query()->whereKey($entity->jurisdiction_id)->first()),
            'entity_form' => $entity->entity_form,
            'registration_number' => $entity->registration_number,
            'tax_identification_number' => $taxes->opensAt((int) $entity->id) ? $entity->tax_identification_number : null,
            'tax_number_withheld_because' => $taxes->why((int) $entity->id),
            'formation_date' => $entity->formation_date?->toDateString(),
            'dissolution_date' => $entity->dissolution_date?->toDateString(),
            'functional_currency' => $entity->functional_currency,
            'tax_residency_country' => $entity->tax_residency_country,
        ];
    }

    /** @return array<string, mixed>|null null where nobody has said when the year opens */
    public static function year(LegalEntity $entity, string $on): ?array
    {
        $year = FiscalCalendar::of($entity)->yearOf($on);

        return $year === null ? null : $year->toArray() + (
            $year->because === null ? ['text' => null, 'text_ar' => null] : Words::text('legal_entities.period.'.$year->because)
        );
    }

    /**
     * When the tax year of each place it answers to opens, where that is on record about the place.
     *
     * It stands beside the company's own year and never in place of it: a company may keep another,
     * and when a return is due is for a rule to say.
     *
     * @return list<array{id: int, text: string, text_ar: string}>
     */
    public static function yearsOfPlaces(LegalEntity $entity, string $on): array
    {
        $said = static fn (Jurisdiction $place, string $language, ?string $name): string => (string) __('legal_entities.period.of_a_place', [
            'place' => $name,
            'day' => CarbonImmutable::create(2001, (int) $place->fiscal_year_start_month, (int) $place->fiscal_year_start_day)->locale($language)->isoFormat('D MMMM'),
        ], $language);

        return array_values(array_map(static fn (Jurisdiction $place): array => [
            'id' => (int) $place->id,
            'text' => $said($place, 'en', $place->name),
            'text_ar' => $said($place, 'ar', $place->name_ar ?? $place->name),
        ], array_filter(EntityJurisdictions::on($entity, $on), static fn (Jurisdiction $place): bool => $place->fiscal_year_start_month !== null)));
    }

    /**
     * @param  list<Gap>  $gaps
     * @return array<string, mixed>
     */
    private function section(EntityOnADay $day, string $section, array $gaps, EntityRecords $records): array
    {
        $mine = array_values(array_filter($gaps, static fn (Gap $gap): bool => $gap->section === $section));
        $kinds = MinimumEvidence::factsIn($section);

        return [
            'key' => $section,
            ...Words::name('legal_entities.sections.'.$section),
            ...Completeness::counted($mine),
            'findings' => self::findings($mine),
            'facts' => $records->facts($day->facts->whereIn('fact_key', $kinds)),
            'proposed' => $day->proposed->whereIn('fact_key', $kinds)->count(),
            ...match ($section) {
                MinimumEvidence::OWNERSHIP => ['register' => $records->ownership(OwnershipRegister::on((int) $day->entity->id, $day->date))],
                MinimumEvidence::PRESENCE => ['places' => $records->places($day->places)],
                MinimumEvidence::REGISTRATIONS => ['registrations' => $records->registrations($day->registrations)],
                MinimumEvidence::ACTIVITIES => ['compared' => self::activities($day)],
                MinimumEvidence::TAX => ['year' => self::year($day->entity, $day->date), 'years_of_places' => self::yearsOfPlaces($day->entity, $day->date)],
                MinimumEvidence::MONEY => ['books' => ['linked' => $day->linkedCompanies, 'to_confirm' => $day->companiesToConfirm]],
                default => [],
            },
        ];
    }

    /** @return array{actual: list<array{fact_id: int, standing: string, matched_id: ?int}>, licensed_only: list<int>} */
    private static function activities(EntityOnADay $day): array
    {
        $compared = ActivityComparison::of($day->facts);

        return [
            'actual' => array_map(static fn (array $row): array => [
                'fact_id' => (int) $row['fact']->id, 'standing' => $row['standing'], 'matched_id' => $row['matched_id'],
            ], $compared['actual']),
            'licensed_only' => array_map(static fn (LegalEntityFact $fact): int => (int) $fact->id, $compared['licensed_only']),
        ];
    }

    /**
     * Its duties by where they stand, and how much of the map they were worked out for.
     *
     * No duty on record is not a company with nothing to do. Where no approved rules exist for a
     * place, nobody has worked out what it asks for, and that is said beside the counts.
     *
     * @return array<string, mixed>
     */
    private function obligations(EntityOnADay $day): array
    {
        $duties = LegalObligation::query()->where('legal_entity_id', $day->entity->id)->get();
        $counts = array_merge(array_fill_keys(LegalObligation::STATUSES, 0), $duties->countBy('compliance_status')->all());
        $theirs = $duties->count() - $counts[LegalObligation::NOT_APPLICABLE];
        $places = $this->placesOf($day);
        $covered = array_values(array_filter($places, fn (Jurisdiction $place): bool => $this->isCovered($place, $day->date)));
        $without = array_values(array_udiff($places, $covered, static fn (Jurisdiction $one, Jurisdiction $other): int => (int) $one->id <=> (int) $other->id));
        $unanswered = $counts[LegalObligation::UNKNOWN] + $counts[LegalObligation::UNDER_REVIEW] + $counts[LegalObligation::PENDING];

        return [
            'state' => match (true) {
                $counts[LegalObligation::NON_COMPLIANT] > 0 => Gap::CONFIRMED,
                $theirs === 0, $unanswered > 0, $places === [], $without !== [] => Gap::UNKNOWN,
                $counts[LegalObligation::AT_RISK] > 0 => Gap::WARNING,
                default => Gap::HEALTHY,
            },
            'on_record' => $duties->count(),
            'counts' => $counts,
            'unanswered' => $unanswered,
            'next_due_on' => $duties->whereNotNull('due_on')
                ->filter(static fn (LegalObligation $duty): bool => $duty->due_on->toDateString() >= $day->date && ! in_array($duty->lifecycle_state, LegalObligation::FILED_STATES, true))
                ->min(static fn (LegalObligation $duty): string => $duty->due_on->toDateString()),
            'places' => count($places),
            'places_without_rules' => array_map(EntityRecords::where(...), $without),
        ];
    }

    /**
     * What it has turned over and the tax it has posted, over its own financial year so far.
     *
     * @return array<string, mixed>
     */
    private function position(EntityOnADay $day, User $reader): array
    {
        $on = CarbonImmutable::parse($day->date);
        $year = FiscalCalendar::of($day->entity)->yearOf($on);
        $mayReadBooks = $reader->hasPermission(Permissions::FINANCE_VIEW);
        $mayReadOwn = $mayReadBooks || OwnBooksDoor::may($reader, Permissions::BOOKS_VIEW_STATEMENTS, (int) $day->entity->id);
        $figures = [];

        foreach ([[DerivedFigure::TURNOVER, 'fiscal_year'], [DerivedFigure::TURNOVER, 'rolling_12_months'], [DerivedFigure::PURCHASES, 'rolling_12_months']] as [$figure, $window]) {
            $answer = $this->figures->for($day->entity, $figure, $window, $on);
            $figures[] = [
                'key' => $figure,
                // Purchases are counted from posted bills. Orders without a bill are not in them,
                // so beside a list of suppliers the figure is called what it counts.
                ...Words::name('legal_entities.figures.'.$figure),
                'window' => $window,
                'from' => $answer['from'],
                'to' => $answer['to'],
                'currency' => $answer['currency'],
                'metric' => $mayReadBooks
                    ? ($figure === DerivedFigure::TURNOVER ? AccountsClosed::whyNotTheTurnoverTo($reader, $day->entity, $answer['from'], $answer['to']) : null) ?? $answer['metric']
                    : TaxDisclosure::withheld(Permissions::FINANCE_VIEW),
            ];
        }

        $disclosure = TaxDisclosure::visibleTo($reader);
        $tax = $year === null
            ? array_fill_keys(['collected', 'paid', 'net'], Metric::unavailable(Unavailable::FINANCIAL_YEAR_NOT_RECORDED)) + ['currency' => null]
            : $this->tax->recorded($day->entity, $year->from->toDateString(), $day->date, $disclosure);

        return [
            'figures' => $figures,
            'tax' => ['from' => $year?->from->toDateString(), 'to' => $day->date] + $tax,
            // Two companies' books are added only where they are one entity's and one currency.
            'companies_counted' => $day->linkedCompanies,
            'companies_to_confirm' => $day->companiesToConfirm,
            // Which books the figures above were read from, and what is left out of them.
            'books' => OwnBooks::standing($day->entity, $mayReadOwn),
            // What the entries of the company's own books come to, in the currency of each.
            'own_books' => $this->ownBooks($day, $year, $mayReadOwn, OwnBooksDoor::whyNotTheExpenses($reader, $day->entity, null, $day->date), OwnBooksDoor::whyNotTheIncome($reader, $day->entity, null, $day->date)),
        ];
    }

    /** @return array{state: string, from: ?string, to: ?string, currencies: list<array<string, mixed>>} */
    private function ownBooks(EntityOnADay $day, ?FiscalPeriod $year, bool $mayRead, ?Metric $noExpenses, ?Metric $noIncome): array
    {
        $said = static fn (string $state, array $currencies = []): array => [
            'state' => $state, 'from' => $year?->from->toDateString(), 'to' => $year === null ? null : $day->date, 'currencies' => $currencies,
        ];

        if (! $mayRead) {
            return $said('withheld');
        }

        $any = LegalAccountingEntry::query()->accepted()->where('legal_entity_id', $day->entity->id);

        if ($year === null) {
            // There may be entries, and what year they belong to is not on record.
            return $said($any->exists() ? 'no_year' : 'none');
        }

        // The turnover beside them is read from the same months, and says the same of how complete they are.
        $read = OwnBooks::over($day->entity, $year->from->toDateString(), $day->date);
        $entered = static fn (BigDecimal $amount, string $currency): Metric => $read === null
            ? EntityBooks::whyThereAreNone() : $read->asEntered(Money::of($amount, $currency));

        $found = array_map(static fn (array $books): array => [
            'currency' => $books['currency'],
            'income' => $noIncome ?? $entered($books['income'], $books['currency']),
            'expenses' => $noExpenses ?? $entered($books['expenses'], $books['currency']),
            'net' => $noExpenses ?? $entered($books['income']->minus($books['expenses']), $books['currency']),
            'lines' => $books['lines'],
            'first_on' => $books['from'],
            'last_on' => $books['to'],
        ], OwnBooks::between((int) $day->entity->id, $year->from->toDateString(), $day->date));

        return $found === [] ? $said($any->exists() ? 'none_this_year' : 'none') : $said('read', $found);
    }

    /**
     * How much of the record rests on a paper, and how much on somebody's word.
     *
     * @return array<string, int|string>
     */
    private static function evidence(EntityOnADay $day): array
    {
        $rows = $day->facts->concat($day->places)->concat($day->registrations);
        $papered = $rows->whereNotNull('evidence_document_id')->count();

        return [
            'state' => match (true) {
                $rows->isEmpty() => Gap::UNKNOWN,
                $papered < $rows->count() => Gap::WARNING,
                default => Gap::HEALTHY,
            },
            'recorded' => $rows->count(),
            'with_a_paper' => $papered,
            'without_a_paper' => $rows->count() - $papered,
            'checked' => $rows->where('provenance', LegalFactKey::VERIFIED)->count(),
            'proposed_by_a_model' => $day->proposed->count(),
        ];
    }

    /**
     * The seven kinds of record, each under its own name, so that none is read as another.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function records(EntityOnADay $day, User $reader, EntityRecords $records): array
    {
        $id = (int) $day->entity->id;
        $links = LegalEntityCompany::query()->with(['company', 'connection'])->where('legal_entity_id', $id)->orderByDesc('id')->get();
        $nameable = $this->companies->nameableCompanyIds();
        $places = collect($day->places);
        $place = static fn (LegalEntityEstablishment $row): array => [
            'id' => (int) $row->id, 'name' => $row->name, 'name_ar' => $row->name_ar, 'use' => $row->kind,
            'where' => EntityRecords::where($row->jurisdiction), 'country_code' => $row->country_code,
        ];
        $scenario = static fn (string $of, int $id, string $name, ?string $nameAr): array => [
            'of' => $of, 'id' => $id, 'name' => $name, 'name_ar' => $nameAr,
        ];

        return [
            RecordKind::LEGAL_ENTITY => [[
                'id' => $id, 'name' => $day->entity->name, 'name_ar' => $day->entity->name_ar,
                'kind' => $day->entity->kind, 'status' => $day->entity->status,
            ]],
            // One this reader was not given is counted here and not named.
            RecordKind::ERP_COMPANY => $links->map(static fn (LegalEntityCompany $link): array => [
                'id' => (int) $link->company_id, 'name' => null, 'name_ar' => null, 'connection' => null,
                ...(in_array((int) $link->company_id, $nameable, true) ? ['name' => $link->company?->displayName(), 'connection' => $link->connection?->name] : []),
                'link_id' => (int) $link->id, 'link_state' => $link->link_state,
            ])->all(),
            RecordKind::BRANCH => $places->filter(static fn (LegalEntityEstablishment $row): bool => RecordKind::ofPlace($row) === RecordKind::BRANCH)->map($place)->values()->all(),
            RecordKind::ESTABLISHMENT => $places->filter(static fn (LegalEntityEstablishment $row): bool => RecordKind::ofPlace($row) === RecordKind::ESTABLISHMENT)->map($place)->values()->all(),
            // Under the reader's own companies. Where the ERP counts stock is evidence of a place
            // and is not one, so each says which recorded place it stands for, or that none does.
            RecordKind::WAREHOUSE => PlaceRegister::warehousesOf($day->entity)
                ->map(static fn (Warehouse $warehouse): array => [
                    'id' => (int) $warehouse->id, 'name' => $warehouse->name, 'name_ar' => null,
                    'company_id' => (int) $warehouse->company_id,
                    'stands_for' => $places->firstWhere('warehouse_id', $warehouse->id)?->id,
                ])->all(),
            RecordKind::TAX_REGISTRATION => array_map(static function (LegalEntityRegistration $row) use ($records): array {
                $shown = $records->taxes()->shown($row);

                return [
                    'id' => (int) $row->id, 'name' => $shown['number'], 'name_ar' => null, 'kind' => $shown['kind'],
                    'status' => $shown['kind'] === null ? null : $row->status,
                    'where' => $shown['kind'] === null ? null : EntityRecords::where($row->jurisdiction),
                    'withheld_because' => $shown['withheld_because'],
                ];
            }, $day->taxRegistrations()),
            // What the business is thinking of doing is opened by no engagement.
            RecordKind::PLANNED_SCENARIO => $reader->isFromOutside() ? [] : [
                ...ExpansionStudy::query()->whereDoesntHave('revisedBy')->where('legal_entity_id', $id)->orderByDesc('id')->get()
                    ->map(static fn (ExpansionStudy $study): array => $scenario('study', (int) $study->id, $study->title, $study->title_ar)),
                ...WhatIfScenario::query()->where('legal_entity_id', $id)->whereNotNull('legal_scenario_type')->orderByDesc('id')->get()
                    ->filter(static fn (WhatIfScenario $saved): bool => $saved->isVisibleTo($reader))
                    ->map(static fn (WhatIfScenario $saved): array => $scenario('simulation', (int) $saved->id, $saved->name, null)),
            ],
        ];
    }

    /** @return list<Jurisdiction> the places whose law reaches it: its own, and where it operates or is registered */
    private function placesOf(EntityOnADay $day): array
    {
        $ids = collect([$day->entity->jurisdiction_id])
            ->concat(array_map(static fn (LegalEntityEstablishment $place) => $place->jurisdiction_id, $day->places))
            ->concat(array_map(static fn (LegalEntityRegistration $row) => $row->jurisdiction_id, $day->registrations))
            ->filter()->unique();

        // Each on its own: `lineage()` climbs from it, and one read in a list may not load what is above it.
        return $ids->sort()->map(static fn ($id): ?Jurisdiction => Jurisdiction::query()->find($id))->filter()->values()->all();
    }

    /** Whether any approved rules speak for a place, there or in the country above it. */
    private function isCovered(Jurisdiction $place, string $date): bool
    {
        foreach ($place->lineage() as $node) {
            if ($this->rules->covers((int) $node->id, $date)) {
                return true;
            }
        }

        return false;
    }
}
