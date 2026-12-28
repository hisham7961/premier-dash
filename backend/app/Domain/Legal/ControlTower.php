<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Modules\Cost\LegalCostLedger;
use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Status\ComplianceScore;
use App\Domain\Legal\Status\ConfirmedCritical;
use App\Domain\Legal\Status\StatusJudgement;
use App\Domain\Legal\Tower\AmountState;
use App\Domain\Legal\Tower\CasesInScope;
use App\Domain\Legal\Tower\ChangesInLaw;
use App\Domain\Legal\Tower\CoverageByKind;
use App\Domain\Legal\Tower\DutiesInScope;
use App\Domain\Legal\Tower\GroupMoney;
use App\Domain\Legal\Tower\KeptParts;
use App\Domain\Legal\Tower\LicencesInScope;
use App\Domain\Legal\Tower\MadeOf;
use App\Domain\Legal\Tower\PenaltiesInScope;
use App\Domain\Legal\Tower\ReadinessForAudit;
use App\Domain\Legal\Tower\RecordCompleteness;
use App\Domain\Legal\Tower\References;
use App\Domain\Legal\Tower\StandingOfEach;
use App\Domain\Legal\Tower\StateOfAffairs;
use App\Domain\Legal\Tower\TowerScope;
use App\Domain\Legal\Tower\TowerWords;
use App\Domain\Legal\Tower\WaitingToday;
use App\Domain\Legal\Tower\WantsAttention;
use App\Domain\Legal\Tower\WhichOnes;
use App\Domain\Legal\Tower\WorkInScope;
use App\Domain\Legal\Work\Inbox;
use App\Models\Approval;
use App\Models\CrossBorderDetermination;
use App\Models\Jurisdiction;
use App\Models\LegalCost;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\LegalRiskEvidence;
use App\Models\LegalSource;
use App\Models\LegalSourceCheck;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * How the companies in view stand with the law: what waits for somebody, what is owed, what it may
 * cost, and how much of all that nobody knows.
 *
 * It decides nothing itself. Each figure is read from the engine that owns it, for the companies,
 * places and permissions of whoever asks, and this puts them beside each other. That is why nothing
 * here is stored: a share written down last Tuesday goes on saying what was true last Tuesday while
 * the page presents it as today's.
 *
 * A company in a country nobody has researched owes nothing on record. To divide what is met by what
 * is on record would call that clean, so without approved rules there is no share at all, and with
 * some of the places covered it is an estimate that names what it left out.
 *
 * Two kinds of amount are never one figure, and amounts out of two Odoo accounts are never added.
 *
 * A part of the centre can be turned off for everybody, a place or one company. Its figure is then
 * missing with that reason, for whoever it is off for.
 */
final readonly class ControlTower
{
    /** How many records a figure names, so that its list cannot become an export. Said beside every list. */
    public const LINK_LIMIT = References::CAP;

    /** A deadline this many days out or nearer is "due soon" rather than merely upcoming. */
    public const DUE_SOON_DAYS = 30;

    /** Where the whole of it is read. */
    public const PAGE = '/legal';

    /** How many of the things that want somebody are named on a page about something else. */
    private const SHORT_LIST = 4;

    /** How many months back the recorded legal cost figures are read over. */
    public const COST_WINDOW_MONTHS = 12;

    public function __construct(
        private LegalCostLedger $costs,
        private KeptParts $kept,
        private PenaltiesInScope $penalties,
        private LicencesInScope $licences,
        private CasesInScope $cases,
        private ChangesInLaw $changes,
        private RecordCompleteness $completeness,
        private StateOfAffairs $affairs,
        private CoverageByKind $coverageByKind,
        private WaitingToday $today,
        private WorkInScope $work,
        private WantsAttention $attention,
        private MadeOf $madeOf,
        private CapabilityStates $states,
        private LegalEntityContext $entities,
    ) {}

    /**
     * What wants somebody and nothing else, for a page that only leads here: the findings that are confirmed and the
     * counts of what is late or soon, by the same rules as the whole page. Requests, tasks and pages of law to read again
     * have their own places and are not asked for.
     *
     * @return array{as_of: string, confirmed_critical: array<string, mixed>, attention: list<array<string, mixed>>, which: array<string, array<int, list<array{id: int|string, on: ?string}>>>}
     */
    public function wants(User $reader): array
    {
        $scope = TowerScope::read(CarbonImmutable::now(), $reader, false);
        $duties = new DutiesInScope($scope, self::DUE_SOON_DAYS);
        $licences = $this->licences->of($scope);
        $cases = $this->keptBy('cases', $scope, $this->cases->of(...));
        $watched = $this->keptBy('monitoring', $scope, fn (TowerScope $on): array => ['changes' => $this->changes->of($on)]);
        $critical = new ConfirmedCritical;
        $notAsked = Metric::unavailable(Unavailable::NOT_YET_MEASURED)->withMeta(['yours_to_decide' => 0]);
        $risks = $this->keptBy('risks', $scope, fn (TowerScope $on): array => ['critical' => $this->suspected($on)])['critical'];
        $crossings = $this->keptBy('crossBorder', $scope, fn (TowerScope $on): array => ['open' => $this->crossBorderToReview($on)])['open'];

        return [
            'as_of' => $scope->now->toIso8601String(),
            'confirmed_critical' => $critical->findings(),
            'attention' => $this->attention->of([
                'obligations_overdue' => $duties->figure($duties->isLate(...), StandingOfEach::ASKS['overdue']),
                'licences_to_renew' => $licences['figure'],
                'cases_open' => $cases['figure'],
                'critical_legal_risks' => $risks,
                'regulatory_changes' => $watched['changes'],
                'source_changes_to_review' => $notAsked,
                'cross_border_to_review' => $crossings,
                'approvals_pending' => $notAsked,
                'tasks_blocked' => $notAsked,
            ], (new StandingOfEach($scope, $duties))->companies([], ['licences' => $licences['companies'], 'cases' => $cases['companies']], array_keys(array_filter(
                $scope->everyone->all(), static fn (int $id): bool => ($cases['companies'][$id]['open'] ?? 0) > 0 || $licences['companies'][$id]['on_record'] > 0, ARRAY_FILTER_USE_KEY,
            ))), 0)['rows'],
            'which' => WhichOnes::of($duties, $licences['figure'], $cases['figure'], $risks, $watched['changes'], $crossings),
        ];
    }

    /**
     * Every figure, each with its state, what it was read from and the reason where there is none.
     *
     * `$maySeeFinancialExposure` is `legal.view_financial_exposure`. The amounts are withheld by
     * name from a reader without it, and in the same words whether there is an amount or not. The
     * two on tax need `tax.view_exposure` as well.
     *
     * `$legalCostForecast` comes from outside: this module may not reach the forecast engine, so
     * whoever may hands the projection in. No object holds both it and the costs on record, and so
     * none can add them into one number.
     *
     * `$whole` is false for a page that shows only what wants somebody. The amounts, the readiness for an
     * audit, how whole the records are and the state of affairs take most of the work, and no line of such
     * a page is made of them: they are then not asked, and say so.
     *
     * @return array<string, mixed>
     */
    public function figures(
        ?CarbonImmutable $asOf = null,
        bool $maySeeFinancialExposure = true,
        ?Metric $legalCostForecast = null,
        ?User $reader = null,
        ?int $placeId = null,
        bool $whole = true,
    ): array {
        $asOf ??= CarbonImmutable::now();
        $scope = TowerScope::read($asOf, $reader, $maySeeFinancialExposure, $placeId);
        $duties = new DutiesInScope($scope, self::DUE_SOON_DAYS);
        $notAsked = Metric::unavailable(Unavailable::NOT_YET_MEASURED);

        $places = array_values($scope->places());
        $covered = array_values(array_filter($places, static fn (Jurisdiction $place): bool => $place->hasCoverage()));
        $uncovered = array_values(array_filter($places, static fn (Jurisdiction $place): bool => ! $place->hasCoverage()));

        $tax = $whole ? $this->keptBy('taxPosition', $scope, $this->kept->tax(...))
            : ['estimated' => $notAsked, 'recorded' => $notAsked, 'companies' => []];
        $penalties = $whole ? $this->keptBy('risks', $scope, $this->penalties->of(...))
            : ['possible' => $notAsked, 'imposed' => $notAsked, 'companies' => []];
        $risks = $this->keptBy('risks', $scope, fn (TowerScope $on): array => ['critical' => $this->criticalRisks($on)]);
        $licences = $this->licences->of($scope);
        $cases = $this->keptBy('cases', $scope, $this->cases->of(...));
        $crossings = $this->keptBy('crossBorder', $scope, fn (TowerScope $on): array => ['open' => $this->crossBorderToReview($on)]);
        $watched = $this->keptBy('monitoring', $scope, fn (TowerScope $on): array => [
            'changes' => $this->changes->of($on), 'checks' => $this->sourceChanges($on),
        ]);
        $completeness = $whole ? $this->completeness->of($scope) : ['figure' => $notAsked, 'companies' => []];
        $readiness = $whole ? $this->keptBy('closing', $scope, $this->kept->readiness(...))
            : ['figure' => $notAsked, 'companies' => []];
        $affairs = ! $whole ? ['figure' => $notAsked, 'companies' => []] : $this->affairs->of($scope, $duties, $licences['companies'], $cases['companies'], [
            StateOfAffairs::RISKS => $this->offFor('risks', $scope),
            StateOfAffairs::DECISIONS => $this->offFor('governance', $scope),
        ]);
        $costs = $this->keptBy('cases', $scope, fn (TowerScope $on): array => $this->costsOf($on, $legalCostForecast));
        $today = $this->today->of($scope);
        $work = $this->work->of($scope);

        $critical = new ConfirmedCritical;
        $each = new StandingOfEach($scope, $duties);
        $status = static fn (string $status): Closure => static fn (object $duty): bool => $duty->compliance_status === $status;
        $applies = static fn (string ...$answers): Closure => static fn (object $duty): bool => in_array($duty->applicability, $answers, true);
        $everyPlace = ['references' => References::of([References::JURISDICTIONS => array_keys($scope->places())])];

        $figures = [
            'legal_entities_live' => Metric::ok($scope->entities->count(), $everyPlace),
            'coverage' => $this->coverage($places, $covered)->withMeta($everyPlace),
            'data_completeness' => $completeness['figure'],
            'compliance_score' => ComplianceScore::of($duties->counts(), count($covered), count($uncovered))
                ->withMeta(['references' => $duties->references()]),
            'audit_readiness' => $readiness['figure'],
            'legal_health' => $affairs['figure'],

            'obligations_on_record' => $duties->figure(static fn (): bool => true),
            'obligations_applicable' => $duties->figure($applies('yes')),
            'obligations_not_applicable' => $duties->figure($applies('no', 'exempt')),
            'obligations_applicability_unknown' => $duties->figure($applies('unknown')),
            'obligations_compliant' => $duties->figure($status(LegalObligation::COMPLIANT), 'status='.LegalObligation::COMPLIANT),
            // A breach stays visible whatever the share says. A day that is near with the work
            // unfinished is counted apart: to call it a breach would cry wolf.
            'obligations_in_breach' => $duties->figure($status(LegalObligation::NON_COMPLIANT), StandingOfEach::ASKS['in_breach'], ['stays_visible' => true]),
            'obligations_at_risk' => $duties->figure($status(LegalObligation::AT_RISK), StandingOfEach::ASKS['at_risk']),
            // Each against the day it is where it is owed, not against one clock for all.
            'obligations_overdue' => $duties->figure($duties->isLate(...), StandingOfEach::ASKS['overdue'], [
                'definition' => 'applicable, dated, past its date, and not compliant',
                ...self::defined('overdue'),
                'as_of' => $asOf->toDateString(),
            ]),
            'obligations_due_soon' => $duties->figure($duties->isSoon(...), StandingOfEach::ASKS['due_soon'], [
                ...self::defined('due_soon', ['days' => self::DUE_SOON_DAYS]),
                'window_days' => self::DUE_SOON_DAYS,
                'from' => $asOf->toDateString(),
                'to' => $asOf->addDays(self::DUE_SOON_DAYS)->toDateString(),
            ]),
            'obligations_compliance_unknown' => $duties->figure($status(LegalObligation::UNKNOWN), StandingOfEach::ASKS['unknown']),
            // Duties that apply under a rule that was withdrawn, never approved or out of its
            // dates. Counted by name, because they look like work and are really a gap in the law.
            'obligations_uncovered' => $duties->figure(static fn (object $duty): bool => $duty->applicability === 'yes'
                && in_array($duty->status_because, StatusJudgement::UNCOVERED, true)),

            'licences_to_renew' => $licences['figure'],
            'regulatory_changes' => $watched['changes'],
            'cases_open' => $cases['figure'],
            'critical_legal_risks' => $risks['critical'],
            'cross_border_to_review' => $crossings['open'],
            'source_changes_to_review' => $watched['checks'],
            'tasks_open' => $work['open'],
            'tasks_blocked' => $work['stopped'],
            'approvals_pending' => $this->pendingApprovals($scope, $today['counts']),

            // Seven amounts, each of one kind, and no key that adds two of them.
            'estimated_tax_liability' => $scope->tax()->modelled
                ? $tax['estimated']
                : GroupMoney::withheld(AmountState::ESTIMATED, $asOf->toDateString(), $scope->tax()->withheldFromTheEstimate()),
            'tax_recorded' => $tax['recorded'],
            'potential_penalty_exposure' => $maySeeFinancialExposure
                ? $penalties['possible'] : GroupMoney::withheld(AmountState::POSSIBLE_PENALTY, $asOf->toDateString()),
            'penalties_imposed' => $maySeeFinancialExposure
                ? $penalties['imposed'] : GroupMoney::withheld(AmountState::IMPOSED, $asOf->toDateString()),
            ...array_filter($costs, static fn (mixed $said): bool => $said instanceof Metric),
        ];
        // One that could not be read rests on nothing, and says so under the same names as the rest.
        $figures = array_map(static fn (Metric $figure): Metric => isset($figure->meta['references'])
            ? $figure : $figure->withMeta(['references' => References::of([])]), $figures);
        $confirmed = $critical->perEntity();
        $companies = $each->companies($confirmed, [
            'complete' => $completeness['companies'],
            'ready' => $readiness['companies'],
            'affairs' => $affairs['companies'],
            'licences' => $licences['companies'],
            'cases' => $cases['companies'],
            'tax_estimated' => StandingOfEach::part($tax['companies'], 'estimated'),
            'tax_recorded' => StandingOfEach::part($tax['companies'], 'recorded'),
            'penalties_possible' => StandingOfEach::part($penalties['companies'], 'possible'),
            'penalties_imposed' => StandingOfEach::part($penalties['companies'], 'imposed'),
            ...$costs['companies'],
        ], array_keys(array_filter(
            $scope->everyone->all(),
            static fn (int $id): bool => ($cases['companies'][$id]['open'] ?? 0) > 0 || $licences['companies'][$id]['on_record'] > 0
                || array_filter($penalties['companies'][$id] ?? [], GroupMoney::hasAmount(...)) !== [],
            ARRAY_FILTER_USE_KEY,
        )));

        return [
            'as_of' => $asOf->toIso8601String(),
            // Ahead of every figure, and present when it is empty. No reader of the score below can
            // have it without this.
            'confirmed_critical' => $critical->findings(),
            'today' => $today,
            'attention' => $this->attention->of($figures, $companies, array_sum($confirmed)),
            'scope' => [
                'place' => TowerScope::placed($placeId === null ? null : Jurisdiction::query()->find($placeId)),
                ...$placeId === null ? [] : self::defined('of_the_whole_company', as: 'of_the_whole_company'),
                'legal_entities' => $scope->entities->count(),
                'jurisdictions' => count($places),
                'jurisdictions_covered' => count($covered),
                'jurisdictions_without_a_pack' => array_map(
                    static fn (Jurisdiction $place): array => [
                        ...TowerScope::placed($place),
                        'coverage_status' => (string) $place->coverage_status,
                    ],
                    array_slice($uncovered, 0, self::LINK_LIMIT),
                ),
            ],
            'figures' => $figures,
            'companies' => $companies,
            'places' => $each->places(),
            'coverage_by_kind' => $whole ? $this->coverageByKind->of($scope) : [],
        ];
    }

    /**
     * What wants somebody, in as few lines as there are, for a page that is about something else.
     *
     * Picked out of the answer the tower's own page shows, so that the two cannot differ. The share
     * of duties met is never here without what is confirmed wrong, nor without its own reason where
     * there is none.
     *
     * @return array<string, mixed>
     */
    public function inShort(User $reader, ?CarbonImmutable $asOf = null): array
    {
        $whole = $this->figures($asOf, false, null, $reader, whole: false);
        $confirmed = count($whole['confirmed_critical']['items']);
        ['rows' => $rows, 'none' => $none] = $whole['attention'];

        return [
            'as_of' => $whole['as_of'],
            'companies' => $whole['scope']['legal_entities'],
            'confirmed' => $confirmed === 0 ? null : TowerWords::count('confirmed', $confirmed),
            // Several companies' things are told apart on the tower's own page.
            'rows' => array_map(static fn (array $row): array => [
                ...Arr::only($row, ['key', 'pressing', 'said']),
                'link' => $row['link'] ?? (count($row['companies']) === 1 ? $row['companies'][0]['link'] : null) ?? self::PAGE,
            ], array_slice($rows, 0, self::SHORT_LIST)),
            'more' => max(0, count($rows) - self::SHORT_LIST),
            'none' => $rows === [] && $confirmed === 0 ? $none : null,
            'met' => Arr::except($whole['figures']['compliance_score']->jsonSerialize(), ['meta']),
            'link' => self::PAGE,
        ];
    }

    /**
     * What one amount of one company is made of, over the same days and under the same switches as the
     * figure the reader opened.
     *
     * @param  string  $amount  a key of {@see MadeOf::AMOUNTS}
     * @return array<string, mixed>
     */
    public function behind(string $amount, LegalEntity $entity, bool $maySeeFinancialExposure, ?User $reader, ?int $placeId = null, ?CarbonImmutable $asOf = null): array
    {
        $asOf ??= CarbonImmutable::now();
        $scope = TowerScope::read($asOf, $reader, $maySeeFinancialExposure, $placeId);
        $scope = $scope->without(array_values(array_diff($scope->everybodysIds(), [(int) $entity->id])));
        $part = MadeOf::AMOUNTS[$amount];
        // A projection is opened on what it was fitted to.
        $read = $amount === 'legal_cost_forecast' ? 'legal_cost_incurred' : $amount;

        return [
            'amount' => $amount,
            'company' => TowerScope::named($entity),
            ...$this->keptBy($part, $scope, fn (TowerScope $on): array => $part === 'cases'
                ? $this->madeOf->costs($amount, $on, $this->costsOf($on, null)[$read], self::costsOver($read, $asOf))
                : $this->madeOf->of($amount, $on)),
        ];
    }

    /**
     * What the records of these companies lack, by company, without the figures around it.
     *
     * For the page that says how good the data is. These are the readings the figures above are made
     * of, under the same switches, so that the two pages cannot tell two stories.
     *
     * @return array{
     *     companies: list<array{
     *         id: int, name: string, name_ar: string, books: list<int>,
     *         duties: array<string, int>,
     *         places: list<Jurisdiction>,
     *         asked: int, missing: list<array<string, string>>,
     *         closing: array{held_back: int, not_known: int}|null,
     *     }>,
     *     changes: Metric,
     * }
     */
    public function lacking(User $reader, ?CarbonImmutable $asOf = null): array
    {
        $scope = TowerScope::read($asOf ?? CarbonImmutable::now(), $reader, false);
        $duties = new DutiesInScope($scope, self::DUE_SOON_DAYS);
        $record = $this->completeness->of($scope);
        $missing = array_column($record['figure']->meta['missing_fields'], 'missing_fields', 'id');
        $readiness = $this->keptBy('closing', $scope, $this->kept->readiness(...))['companies'];
        $companies = [];

        foreach ($scope->entities as $id => $entity) {
            // Proof is asked of every duty above, and not only of those that came due in the year.
            $books = array_filter(
                isset($readiness[$id]) ? $readiness[$id]->meta['inputs'] : [],
                static fn (array $one): bool => $one['id'] !== ReadinessForAudit::PROOF,
            );

            $companies[] = [
                ...TowerScope::named($entity),
                'books' => EntityBooks::verifiedCompanies($entity),
                'duties' => $duties->told(entityId: (int) $id),
                'places' => $scope->placesOf($entity),
                'asked' => (int) $record['companies'][$id]->meta['denominator'],
                'missing' => $missing[$id] ?? [],
                'closing' => $books === [] ? null : [
                    'held_back' => array_sum(array_column($books, 'of')) - array_sum(array_column($books, 'met')),
                    'not_known' => array_sum(array_column($books, 'unknown')),
                ],
            ];
        }

        return [
            'companies' => $companies,
            'changes' => $this->keptBy('monitoring', $scope, fn (TowerScope $on): array => ['changes' => $this->changes->of($on)])['changes'],
        ];
    }

    /**
     * What one part of the centre keeps, read for the companies it is turned on for.
     *
     * A company it is off for has nothing in the answer, and where it is off for all of them each
     * figure says that it is not turned on. A nought there would say that somebody had looked.
     *
     * @param  Closure(TowerScope): array<string, mixed>  $read  figures by name, with what each company has under `companies`
     * @return array<string, mixed>
     */
    private function keptBy(string $part, TowerScope $scope, Closure $read): array
    {
        $off = $this->offFor($part, $scope);

        if ($off === []) {
            return $read($scope);
        }

        $kept = $this->entities->runWithout($off, static fn (): array => $read($scope->without($off)));

        if (array_diff($scope->ids(), $off) !== []) {
            return $kept;
        }

        $said = static fn (string $locale): string => (string) __(
            'legal_modules.not_turned_on', ['part' => __('legal_modules.name.'.$part, locale: $locale)], $locale,
        );
        $notOn = Metric::unavailable(Unavailable::NOT_YET_MEASURED, $said('en'), ['part_off' => $part], $said('ar'));

        return array_map(static fn (mixed $figure): mixed => $figure instanceof Metric ? $notOn : $figure, $kept);
    }

    /** @return list<int> the companies a part of the centre is turned off for */
    private function offFor(string $part, TowerScope $scope): array
    {
        return array_values(array_diff($scope->everybodysIds(), $this->states->awake($part, $scope->everybodysIds())));
    }

    // ------------------------------------------------------------------ figures

    /**
     * @param  list<Jurisdiction>  $places
     * @param  list<Jurisdiction>  $covered
     */
    private function coverage(array $places, array $covered): Metric
    {
        if ($places === []) {
            [$en, $ar] = TowerWords::pair('coverage.no_place');

            return Metric::unavailable(Unavailable::NO_LEGAL_COVERAGE, $en, ['jurisdictions_in_scope' => 0], $ar);
        }

        [$numerator, $numeratorAr] = TowerWords::pair('coverage.numerator');
        [$denominator, $denominatorAr] = TowerWords::pair('coverage.denominator');

        return Metric::ok(BigDecimal::of(count($covered))->multipliedBy(100)->dividedBy(count($places), 2, RoundingMode::HalfUp), [
            'numerator' => count($covered),
            'denominator' => count($places),
            'numerator_is' => $numerator, 'numerator_is_ar' => $numeratorAr,
            'denominator_is' => $denominator, 'denominator_is_ar' => $denominatorAr,
        ]);
    }

    /**
     * What waits in the one approval store for the companies this reader can open, and how many of
     * those are this reader's to decide.
     *
     * @param  array<string, int>  $inbox
     */
    private function pendingApprovals(TowerScope $scope, array $inbox): Metric
    {
        // An approval names a company and no place.
        $waiting = Approval::query()->pending()->when($scope->within !== null, static fn ($all) => $all->whereIn('legal_entity_id', $scope->ids()));

        return Metric::ok((int) $waiting->count(), [
            ...self::defined('approvals'),
            'yours_to_decide' => $inbox[Inbox::DECISION] ?? 0,
            'link' => '/legal/approvals',
            'references' => References::of([]),
        ]);
    }

    /**
     * Pages whose text differed from the version on record and that nobody has looked at.
     *
     * `changed` has three answers, and only a definite yes is counted. A check that could not tell is
     * counted beside it, because uncertainty reported as change is one the reader learns to ignore.
     */
    private function sourceChanges(TowerScope $scope): Metric
    {
        $checks = LegalSourceCheck::query()
            ->when($scope->within !== null, static fn ($all) => $all->whereHas('source', static fn ($source) => $scope->narrow($source)));
        $waiting = $checks->clone()->where('changed', true)->whereNull('reviewed_at');

        return Metric::ok((int) $waiting->count(), [
            ...self::defined('source_checks'),
            'undetermined' => (int) $checks->clone()->whereNull('changed')->count(),
            ...self::defined('source_checks_undetermined', as: 'undetermined_is'),
            'references' => References::of([
                References::JURISDICTIONS => LegalSource::query()->whereIn('id', $waiting->clone()->select('legal_source_id'))
                    ->whereNotNull('jurisdiction_id')->distinct()->pluck('jurisdiction_id')->all(),
            ]),
        ]);
    }

    /** Questions about a crossing, a presence or a payment that no rule settled and no person has. */
    private function crossBorderToReview(TowerScope $scope): Metric
    {
        $open = $scope->narrow(CrossBorderDetermination::query())->standing()->open()->get(['id', 'jurisdiction_id', 'rule_version_ids']);

        return Metric::ok($open->count(), [
            ...self::defined('cross_border'),
            'ids' => $open->pluck('id')->map(intval(...))->all(),
            'references' => References::of([
                References::JURISDICTIONS => $open->pluck('jurisdiction_id')->filter()->all(),
                References::RULE_VERSIONS => $open->pluck('rule_version_ids')->flatten()->filter()->all(),
            ]),
        ]);
    }

    /**
     * Open critical risks: what somebody confirmed, what this platform suspects and what a model
     * proposed, as three counts.
     *
     * The figure is the confirmed count, so that a reader of one number gets the one that is true.
     * Added together they would read as four critical risks where one is established and three are
     * suspicions.
     */
    private function criticalRisks(TowerScope $scope): Metric
    {
        $critical = $scope->narrow(LegalRisk::query())->where('severity', RiskVocabulary::CRITICAL)->stillOpen();
        $confirmed = $critical->clone()->authoritative()->whereIn('determination', RiskVocabulary::SETTLED);
        $modelled = $critical->clone()->authoritative()->where('determination', RiskVocabulary::POSSIBLE);
        $count = (int) $confirmed->clone()->count();
        $behind = $confirmed->clone()->orderByDesc('id')->get(['id', 'legal_entity_id', 'jurisdiction_id', 'legal_obligation_id', 'legal_rule_version_id']);

        return Metric::ok($count, [
            ...self::defined('critical_risks', as: 'value_is'),
            'confirmed' => $count,
            'modelled' => (int) $modelled->clone()->count(),
            ...self::defined('critical_risks_suspected', as: 'modelled_is'),
            'suspected_by_company' => $modelled->clone()->toBase()->selectRaw('legal_entity_id as id, count(*) as count')->groupBy('legal_entity_id')->get()
                ->map(static fn (object $row): array => ['id' => (int) $row->id, 'count' => (int) $row->count])->all(),
            'ai_proposed' => (int) $critical->clone()->proposals()->count(),
            ...self::defined('critical_risks_proposed', as: 'ai_proposed_is'),
            'severity' => RiskVocabulary::CRITICAL,
            'confirmed_risks' => $this->riskRows($confirmed->clone()),
            'modelled_risks' => $this->riskRows($modelled->clone()),
            'ids_are_capped_at' => self::LINK_LIMIT,
            'links' => $behind->take(self::LINK_LIMIT)
                ->map(static fn (LegalRisk $risk): string => (string) RecordPage::of(RecordPage::about($risk), (int) $risk->legal_entity_id))->all(),
            'references' => References::of([
                References::JURISDICTIONS => $behind->pluck('jurisdiction_id')->filter()->all(),
                References::OBLIGATIONS => $behind->pluck('legal_obligation_id')->filter()->all(),
                References::EVIDENCE => LegalRiskEvidence::query()->whereIn('legal_risk_id', $behind->modelKeys())->pluck('id')->all(),
                References::RULE_VERSIONS => $behind->pluck('legal_rule_version_id')->filter()->all(),
            ]),
        ]);
    }

    /** The critical risks that are thought possible, by company, and nothing more of them. */
    private function suspected(TowerScope $scope): Metric
    {
        $by = $scope->narrow(LegalRisk::query())->where('severity', RiskVocabulary::CRITICAL)->stillOpen()->authoritative()->where('determination', RiskVocabulary::POSSIBLE)
            ->toBase()->orderBy('id')->get(['id', 'legal_entity_id', 'detected_on'])->groupBy('legal_entity_id');

        return Metric::ok(0, [
            'modelled' => $by->flatten(1)->count(), 'suspected_by_company' => $by->map(static fn (Collection $its, int $id): array => ['id' => $id, 'count' => $its->count()])->values()->all(),
            'suspected' => $by->map(static fn (Collection $its): array => $its->map(static fn (object $row): array => ['id' => (int) $row->id, 'on' => $row->detected_on])->values()->all())->all(),
        ]);
    }

    /**
     * Numbers and codes only. The register's own page serves the words and the amounts, under the
     * permissions that gate them.
     *
     * @param  Builder<LegalRisk>  $query
     * @return list<array<string, mixed>>
     */
    private function riskRows(Builder $query): array
    {
        $number = static fn (mixed $id): ?int => $id === null ? null : (int) $id;

        return $query
            ->orderByDesc('id')
            ->limit(self::LINK_LIMIT)
            ->get(['id', 'determination', 'legal_obligation_id', 'legal_rule_version_id', 'jurisdiction_id'])
            ->map(static fn (LegalRisk $risk): array => [
                'id' => (int) $risk->id,
                'determination' => (string) $risk->determination,
                'legal_obligation_id' => $number($risk->legal_obligation_id),
                'legal_rule_version_id' => $number($risk->legal_rule_version_id),
                'jurisdiction_id' => $number($risk->jurisdiction_id),
            ])
            ->values()
            ->all();
    }

    // ------------------------------------------------------------------ legal costs

    /**
     * What a projection of legal costs is fitted to, for whoever may run the forecast engine.
     *
     * Null where the companies in view share no one currency: a line through two currencies would be
     * a projection of neither.
     *
     * @return array{currency: string, history: array<string, string>, months_without_a_rate: list<string>}|null
     */
    public function legalCostHistory(?CarbonImmutable $asOf = null, ?int $placeId = null): ?array
    {
        $asOf ??= CarbonImmutable::now();
        $scope = TowerScope::read($asOf, null, true, $placeId);
        $scope = $scope->without($this->offFor('cases', $scope));
        $currency = self::sharedCurrency($scope->entities->values()->all());

        if ($currency === null) {
            return null;
        }

        $from = self::costsFrom($asOf);

        return [
            'currency' => $currency,
            'history' => $this->costs->monthlyIncurredHistory($currency, $from, $asOf, $scope->ids()),
            'months_without_a_rate' => $this->costs->monthsWithoutARate($currency, $from, $asOf, $scope->ids()),
        ];
    }

    /**
     * What was spent, what is owed and what may come, as three figures and never one. The first two
     * are read for each company as well, in the currency of its own books.
     *
     * @return array{legal_cost_incurred: Metric, legal_cost_committed: Metric, legal_cost_forecast: Metric, companies: array<string, array<int, Metric>>}
     */
    private function costsOf(TowerScope $scope, ?Metric $forecast): array
    {
        $on = $scope->now->toDateString();
        $entities = $scope->entities->all();

        if (! $scope->seesExposure) {
            $kept = GroupMoney::withheld(AmountState::RECORDED, $on);
            $each = array_map(static fn (): Metric => $kept, $entities);

            return [
                'legal_cost_incurred' => $kept,
                'legal_cost_committed' => $kept,
                'legal_cost_forecast' => GroupMoney::withheld(AmountState::ESTIMATED, $on),
                'companies' => ['cost_incurred' => $each, 'cost_committed' => $each],
            ];
        }

        $companies = ['cost_incurred' => [], 'cost_committed' => []];

        foreach ($entities as $id => $entity) {
            [$companies['cost_incurred'][$id], $companies['cost_committed'][$id]] = $this->recordedCosts([$entity], $scope->now);
        }

        [$incurred, $committed] = $this->recordedCosts(array_values($entities), $scope->now);

        return [
            'legal_cost_incurred' => $incurred,
            'legal_cost_committed' => $committed,
            'legal_cost_forecast' => $this->forecast($scope, $forecast),
            'companies' => $companies,
        ];
    }

    /**
     * @param  list<LegalEntity>  $entities
     * @return array{0: Metric, 1: Metric}
     */
    private function recordedCosts(array $entities, CarbonImmutable $asOf): array
    {
        $currency = self::sharedCurrency($entities);
        $ids = array_map(static fn (LegalEntity $entity): int => (int) $entity->id, $entities);
        $answers = [];

        foreach (['legal_cost_incurred' => LegalCostVocabulary::INCURRED, 'legal_cost_committed' => LegalCostVocabulary::COMMITTED] as $key => $state) {
            if ($currency === null) {
                [$en, $ar] = TowerWords::pair($entities === [] ? 'costs.nobody_in_view' : 'costs.two_currencies');
                $figure = Metric::unavailable(
                    Unavailable::DATA_NOT_AVAILABLE, $en, ['legal_entities_in_scope' => count($entities), 'state' => $state], $ar,
                );
            } else {
                [$from, $until] = self::costsOver($key, $asOf);
                $figure = $this->costs->inState($state, $currency, $from, $until, $ids);
            }

            $answers[] = $figure->withMeta([
                ...AmountState::said(AmountState::RECORDED),
                'as_of' => $asOf->toDateString(),
                'currency' => $currency,
                'conversion' => self::costsWereConverted($figure, $currency),
                'references' => References::of([References::JURISDICTIONS => array_values(array_filter(array_map(
                    static fn (LegalEntity $entity): ?int => $entity->jurisdiction_id === null ? null : (int) $entity->jurisdiction_id,
                    $entities,
                )))]),
            ]);
        }

        return $answers;
    }

    /** The projection where one was handed in, or which of the two reasons there is none. */
    private function forecast(TowerScope $scope, ?Metric $supplied): Metric
    {
        if ($supplied === null) {
            $spent = LegalCost::query()->incurred()->whereIn('legal_entity_id', $scope->ids())->exists();
            [$en, $ar] = TowerWords::pair($spent ? 'costs.not_projected' : 'costs.nothing_to_forecast_from');
            $supplied = Metric::unavailable(Unavailable::NOT_YET_MEASURED, $en, [], $ar);
        }

        return $supplied->withMeta([
            ...AmountState::said(AmountState::ESTIMATED),
            'as_of' => $scope->now->toDateString(),
            'currency' => $supplied->money()?->currency,
            'conversion' => GroupMoney::conversion('nothing_to_convert'),
            'references' => References::of([]),
        ]);
    }

    /** @return array<string, mixed> */
    private static function costsWereConverted(Metric $figure, ?string $currency): array
    {
        $oldest = $figure->meta['oldest_rate_age_days'] ?? null;

        if ($oldest === null) {
            return GroupMoney::conversion($figure->reason === Unavailable::MISSING_EXCHANGE_RATE ? 'a_rate_is_missing' : 'nothing_to_convert');
        }

        [$en, $ar] = TowerWords::pair('costs.each_on_its_own_day');

        return ['state' => 'converted', 'said' => $en, 'said_ar' => $ar, 'to' => $currency, 'oldest_rate_age_days' => $oldest];
    }

    private static function costsFrom(CarbonImmutable $asOf): CarbonImmutable
    {
        return $asOf->startOfMonth()->subMonths(self::COST_WINDOW_MONTHS);
    }

    /**
     * Spent up to today, and owed up to a year ahead: a renewal that falls due next quarter is owed
     * already, and a window that stopped today would leave it out.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private static function costsOver(string $figure, CarbonImmutable $asOf): array
    {
        return [self::costsFrom($asOf), $figure === 'legal_cost_committed' ? $asOf->addMonths(self::COST_WINDOW_MONTHS)->endOfMonth() : $asOf];
    }

    /**
     * The one currency every one of them keeps its books in, or null where they do not share one.
     * Two that each have an answer and a different one have no shared answer, and none is picked.
     *
     * @param  list<LegalEntity>  $entities
     */
    private static function sharedCurrency(array $entities): ?string
    {
        $currencies = array_map(
            static fn (LegalEntity $entity): ?string => EntityBooks::currencyFor($entity, EntityBooks::verifiedCompanies($entity)),
            $entities,
        );

        return count(array_unique($currencies)) === 1 ? reset($currencies) : null;
    }

    /**
     * What a figure counts, said in both languages.
     *
     * @param  array<string, int>  $with
     * @return array<string, string>
     */
    private static function defined(string $figure, array $with = [], string $as = 'counts'): array
    {
        [$en, $ar] = TowerWords::pair('definitions.'.$figure, $with);

        return [$as => $en, $as.'_ar' => $ar];
    }
}
