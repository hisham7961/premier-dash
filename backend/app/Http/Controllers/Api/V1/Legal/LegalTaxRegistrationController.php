<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Approvals\OpenApprovals;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\DeterminationView;
use App\Domain\Legal\CrossBorder\EstablishmentConclusions;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tax\DomainCoverage;
use App\Domain\Legal\Tax\FormsAskedFor;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxRegistrations;
use App\Domain\Legal\Tax\TaxStanding;
use App\Domain\Legal\Tax\UsClassification;
use App\Domain\Tax\TaxConsistency;
use App\Http\Controllers\Controller;
use App\Http\Support\ListAcross;
use App\Http\Support\Refusal;
use App\Models\Company;
use App\Models\CrossBorderDetermination;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Where an entity is registered for which tax, how far each matter of the tax centre is covered, and
 * the questions about its standing that only a qualified person may answer.
 *
 * The registrations are read here and written where the entity's own record is. What Odoo posted
 * beside them is compared for a reader who may see tax, and said to be withheld from one who may not.
 */
final class LegalTaxRegistrationController extends Controller
{
    private const CATALOGUE = LegalCrossingController::CATALOGUE;

    public function __construct(
        private readonly TaxRegistrations $registrations,
        private readonly DomainCoverage $coverage,
        private readonly FormsAskedFor $forms,
        private readonly ReadableBooks $books,
        private readonly EntityClock $clock,
    ) {}

    public function show(Request $request, LegalEntity $entity, TaxConsistency $consistency): JsonResponse
    {
        $data = $request->validate(['as_of' => ['sometimes', 'date_format:Y-m-d'], 'jurisdiction_id' => ['sometimes', 'nullable', 'integer']]);
        $on = $this->clock->asked($entity, $data['as_of'] ?? null);
        $within = isset($data['jurisdiction_id']) ? Jurisdiction::idsWithin((int) $data['jurisdiction_id']) : null;
        // Odoo names a country and no place inside it, so a state is answered with its whole country.
        $countries = $within === null ? null : Jurisdiction::query()->whereKey($within)->pluck('country_code')->filter()->map(strtoupper(...))->unique()->all();
        $only = static fn (array $rows, ?array $among, \Closure $placeOf): array => array_values(array_filter(
            $rows, static fn (array $row): bool => $among === null || in_array($placeOf($row), $among, true),
        ));
        $reader = $request->user();
        // What Odoo posted costs what every amount in the books costs, on this page as on the others.
        $may = TaxDisclosure::visibleTo($reader);
        // Nothing found is said only where there was something to look in.
        $onOdoo = EntityBooks::verifiedCompanies($entity) !== [];
        $forms = $this->forms->of($entity, $on);

        return response()->json([
            'data' => [
                'registrations' => $only($this->registrations->of($entity, $on), $within, static fn (array $row): ?int => $row['jurisdiction']['id'] ?? null),
                // One whose country nobody recorded may be in the chosen one, so it stays.
                'companies' => $only($this->registrations->statedByTheOwner($entity, $on), $countries === null ? null : ['', ...$countries], static fn (array $row): string => strtoupper((string) $row['country_code'])),
                'domains' => $this->coverage->of($entity, $on),
                'us_classification' => UsClassification::of($entity, $on),
                'forms' => $forms['forms'],
                'determinations' => $this->answers($entity, $reader),
                'findings' => $may->recorded && $onOdoo ? $only($this->findings($entity, $consistency, $on), $countries, static fn (array $row): ?string => $row['evidence']['country'] ?? null) : null,
            ],
            'meta' => [
                'as_of' => $on->toDateString(),
                'reads_every_book' => $this->registrations->readsEveryBook($entity),
                'may_read_recorded' => $may->recorded,
                'recorded_withheld_because' => $may->whyNotTheRecord() ?? ($onOdoo ? null : [
                    'en' => (string) __('legal_books.read_from.nothing_to_compare', locale: 'en'),
                    'ar' => (string) __('legal_books.read_from.nothing_to_compare', locale: 'ar'),
                ]),
                'may_ask' => $reader->hasPermission(Permissions::TAX_PREPARE_CALCULATIONS),
                'may_conclude' => $reader->hasPermission(Permissions::TAX_REVIEW_CALCULATIONS),
                'rules_contested' => $forms['ambiguous'],
                'asks_us_classification' => UsClassification::isAskedOf($entity),
                'us_classifications' => array_map(static fn (string $one): array => [
                    'key' => $one, 'label' => UsClassification::label($one), 'label_ar' => UsClassification::labelAr($one),
                ], UsClassification::ALL),
                'findings_period' => ['from' => $on->addDay()->subYearNoOverflow()->toDateString(), 'to' => $on->toDateString()],
                'coverage_note' => __('legal.tax_domains_not_covered_is_not_not_required', locale: 'en'),
                'coverage_note_ar' => __('legal.tax_domains_not_covered_is_not_not_required', locale: 'ar'),
                'standing_note' => __('legal.tax_standing_is_for_a_person_to_conclude', locale: 'en'),
                'standing_note_ar' => __('legal.tax_standing_is_for_a_person_to_conclude', locale: 'ar'),
            ],
        ]);
    }

    /**
     * Where each company that was asked about is registered for which tax. How far each matter is covered
     * and what somebody has to conclude is about one company, and stays on its own page.
     */
    public function across(Request $request, ListAcross $lists): JsonResponse
    {
        $data = $request->validate(['as_of' => ['sometimes', 'date_format:Y-m-d'], 'jurisdiction_id' => ['sometimes', 'nullable', 'integer']]);
        $within = isset($data['jurisdiction_id']) ? Jurisdiction::idsWithin((int) $data['jurisdiction_id']) : null;

        return $lists->answer(
            $request,
            function (LegalEntity $entity) use ($data, $within): array {
                $on = $this->clock->asked($entity, $data['as_of'] ?? null);
                $rows = array_values(array_filter(
                    $this->registrations->of($entity, $on),
                    static fn (array $row): bool => $within === null || in_array($row['jurisdiction']['id'] ?? null, $within, true),
                ));

                return ['data' => $rows, 'meta' => [
                    'as_of' => $on->toDateString(),
                    'count' => count($rows),
                    'standing' => count(array_filter($rows, static fn (array $row): bool => $row['stands'] === TaxRegistrations::IN_FORCE)),
                    'unverified' => count(array_filter($rows, static fn (array $row): bool => ! $row['verified'])),
                ]];
            },
            static fn (array $row): array => [mb_strtolower($row['legal_entity']), $row['legal_entity_id'], (string) ($row['jurisdiction']['name'] ?? ''), $row['domain'], $row['id']],
            counts: ['as_of', 'count', 'standing', 'unverified'],
        );
    }

    /**
     * Put a question to the approved rules and keep what they indicate: one question about one
     * country or one supplier, or residence and nexus everywhere the entity is or deals.
     */
    public function ask(Request $request, LegalEntity $entity, TaxStanding $standing): JsonResponse
    {
        $today = $this->clock->date($entity);
        $data = $request->validate([
            'question' => ['sometimes', 'string', 'in:'.implode(',', CrossBorderVocabulary::STANDING)],
            'jurisdiction_id' => ['required_if:question,'.implode(',', TaxStanding::OF_A_COUNTRY), 'prohibits:partner_id', 'integer'],
            'partner_id' => ['required_if:question,'.CrossBorderVocabulary::TREATY_ENTITLEMENT, 'integer'],
            // A treaty gives a rate for each kind of payment, and a claim is made from a day.
            'payment_kind' => ['sometimes', 'string', 'in:'.implode(',', CrossBorderVocabulary::PAYMENT_KINDS)],
            'covers_from' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString()],
        ]);

        if (! isset($data['question'])) {
            $standing->askEverywhere($entity, $today, $request->user());

            return response()->json(['data' => $this->answers($entity, $request->user())]);
        }

        $about = (int) ($data['question'] === CrossBorderVocabulary::TREATY_ENTITLEMENT ? $data['partner_id'] : $data['jurisdiction_id']);
        [, $problems] = $standing->ask($entity, $data['question'], $about, $today, $request->user(), $data['payment_kind'] ?? null, $data['covers_from'] ?? null);

        return $problems !== []
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->answers($entity, $request->user())]);
    }

    /**
     * Every standing answer, with the supplier each treaty claim is about for whoever may read names.
     *
     * @return list<array<string, mixed>>
     */
    private function answers(LegalEntity $entity, User $reader): array
    {
        $rows = CrossBorderDetermination::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('question', [...CrossBorderVocabulary::STANDING, CrossBorderVocabulary::PERMANENT_ESTABLISHMENT])
            ->standing()->orderBy('question')->orderBy('jurisdiction_id')->orderBy('id')->get();

        $suppliers = $rows->where('subject_type', CrossBorderVocabulary::ABOUT_A_SUPPLIER)->pluck('subject_id')->all();
        $mayReadNames = $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);
        $names = ! $mayReadNames || $suppliers === [] ? collect()
            : $this->books->counterparties($entity)->whereKey($suppliers)->pluck('name', 'id');
        $open = OpenApprovals::of(CrossBorderDetermination::class, $rows->modelKeys());

        // Whoever records a conclusion records the words that were approved, so they are given those.
        if ($reader->hasPermission(Permissions::TAX_REVIEW_CALCULATIONS)) {
            $open = EstablishmentConclusions::withTheirWords($open);
        }

        return array_map(static fn (array $row): array => [
            ...$row,
            'approval' => $open[$row['id']] ?? null,
            'supplier' => $row['about']['type'] !== CrossBorderVocabulary::ABOUT_A_SUPPLIER ? null : [
                'id' => $row['about']['id'], 'name' => $names->get($row['about']['id']), 'name_withheld' => ! $mayReadNames,
            ],
        ], DeterminationView::many($rows));
    }

    /**
     * What Odoo posted that a registration does not explain, over the year behind the day.
     *
     * @return list<array<string, mixed>>
     */
    private function findings(LegalEntity $entity, TaxConsistency $consistency, CarbonImmutable $on): array
    {
        $range = DateRange::of($on->addDay()->subYearNoOverflow(), $on);

        return $this->books->companies($entity)
            ->flatMap(static fn (Company $company): array => $consistency->registrationFindings((int) $company->id, (string) $company->name, $range))
            ->values()->all();
    }
}
