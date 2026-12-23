<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Cost\LegalCostLedger;
use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Domain\Legal\Modules\Due\DueItem;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Risk\PenaltyExposure;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Domain\Legal\Risk\RiskMoney;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Money\Money;
use App\Models\LegalCost;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use Carbon\CarbonImmutable;

/**
 * What one company's amount is made of: every part that was added, the day it counts on, what it is
 * about, and the rules, duties, papers, places and lines it rests on.
 *
 * Each part is read from the engine the amount itself came from, over the same days and for the same
 * reader. It is read when somebody opens the amount, and not with every opening of the tower.
 *
 * The records are given by their numbers. What each may be called to this reader is for whoever
 * answers the request to say.
 */
final readonly class MadeOf
{
    /** Every amount of the tower, and the part of the centre that keeps it. */
    public const AMOUNTS = [
        'tax_recorded' => 'taxPosition',
        'estimated_tax_liability' => 'taxPosition',
        'penalties_imposed' => 'risks',
        'potential_penalty_exposure' => 'risks',
        'legal_cost_incurred' => 'cases',
        'legal_cost_committed' => 'cases',
        'legal_cost_forecast' => 'cases',
    ];

    /** How many parts are listed, the latest first. The others are counted, and read where they are kept. */
    public const LISTED = 12;

    public function __construct(
        private TaxInScope $tax,
        private PenaltyExposure $penalties,
        private LegalCostLedger $costs,
    ) {}

    /**
     * A tax or a penalty of the one company in view.
     *
     * @return array<string, mixed>
     */
    public function of(string $amount, TowerScope $scope): array
    {
        return match ($amount) {
            'tax_recorded', 'estimated_tax_liability' => $this->tax($scope, $amount === 'tax_recorded'),
            'penalties_imposed', 'potential_penalty_exposure' => $this->penalties($scope, $amount === 'penalties_imposed'),
        };
    }

    /**
     * The entries behind what was spent or what is owed.
     *
     * A projection is not made of anything. What it was fitted to is what was spent, so those entries
     * are given with the amount they come to, and it is said which of the two they are.
     *
     * @param  Metric  $figure  what the entries come to, as the tower reads it
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $days
     * @return array<string, mixed>
     */
    public function costs(string $amount, TowerScope $scope, Metric $figure, array $days): array
    {
        $entity = $scope->entities->first();
        $page = DueItem::page(ComplianceModuleRegistry::LEGAL_COST_FORECAST, '', 0);

        if ($entity === null || ! GroupMoney::hasAmount($figure)) {
            return self::answer($figure, [], 0, $page, $entity);
        }

        $state = $amount === 'legal_cost_committed' ? LegalCostVocabulary::COMMITTED : LegalCostVocabulary::INCURRED;
        $on = LegalCostLedger::datedOn($state);
        $entries = $this->costs->entriesOf($state, $days[0], $days[1], (int) $entity->id);
        $called = array_column(LegalCostVocabulary::categoryLabels(), null, 'value');
        $all = (int) $entries->clone()->count();

        $parts = $entries->with('fine:id,legal_risk_id')->orderByDesc($on)->orderByDesc('id')->limit(self::LISTED)->get()
            ->map(static fn (LegalCost $cost): array => self::part(
                [$called[$cost->category]['label'], $called[$cost->category]['label_ar']],
                Metric::ok($cost->money()),
                on: $cost->{$on}->toDateString(),
                dated: $state === LegalCostVocabulary::COMMITTED ? 'made_of.falls_due' : 'made_of.spent',
                said: $cost->description ?? $cost->reference,
                saidAr: $cost->description_ar ?? $cost->reference,
                about: ['case' => $cost->legal_case_id, 'risk' => $cost->fine?->legal_risk_id, 'registration' => $cost->legal_entity_registration_id],
                references: [References::OBLIGATIONS => array_filter([$cost->legal_obligation_id])],
            ))->all();

        return self::answer($figure, $parts, $all - count($parts), $page, $entity, $amount === 'legal_cost_forecast' ? 'made_of.a_projection' : null);
    }

    /** @return array<string, mixed> */
    private function tax(TowerScope $scope, bool $recorded): array
    {
        $entity = $scope->entities->first();

        if ($entity === null) {
            return self::nobody();
        }

        $read = $this->tax->ofOne($entity, $scope);
        $may = $scope->tax();
        $in = '?period='.$read['period']['key'];
        // Every line of the books is read on one page, beside what was worked out from it.
        $lines = RecordPage::of('/legal/tax-position/reconciliation'.$in, (int) $entity->id);
        $place = [References::JURISDICTIONS => array_filter([$entity->jurisdiction_id])];

        if ($recorded) {
            $sides = ['collected' => $read['collected'], 'paid' => $read['paid']];
            $parts = ! GroupMoney::hasAmount($read['recorded']) ? [] : array_map(
                static fn (string $side, Metric $amount): array => self::part(TowerWords::pair('made_of.'.$side), $amount, link: $lines, references: $place),
                array_keys($sides),
                $sides,
            );

            return ['period' => $read['period'], ...self::answer($read['recorded'], $parts, 0, '/legal/tax-position'.$in, $entity)];
        }

        if (! $may->modelled) {
            return self::answer(GroupMoney::withheld(
                AmountState::ESTIMATED, $scope->now->toDateString(), $may->withheldFromTheEstimate(),
            ), [], 0, null, $entity);
        }

        $worked = array_filter($read['taxes'], static fn (array $one): bool => $one[0]->money() !== null);
        $parts = ! GroupMoney::hasAmount($read['estimated']) ? [] : array_map(
            static fn (string $tax, array $one): array => self::part(
                [ucfirst(TaxInScope::named($tax)['name']), TaxInScope::named($tax)['name_ar']],
                $one[0],
                link: RecordPage::of(($tax === TaxType::VAT ? '/legal/tax-position' : '/legal/other-taxes').$in, (int) $entity->id),
                references: $place + [
                    References::RULE_VERSIONS => $one[1],
                    References::TRANSACTIONS => $may->recorded ? ['count' => $one[2], 'ids' => []] : null,
                ],
                lines: $lines,
            ),
            array_keys($worked),
            $worked,
        );

        return ['period' => $read['period'], ...self::answer($read['estimated'], $parts, 0, '/legal/tax-ledger', $entity)];
    }

    /** @return array<string, mixed> */
    private function penalties(TowerScope $scope, bool $imposed): array
    {
        // A risk names a place of its own, so the company need not be present in the one chosen.
        $entity = $scope->everyone->first();

        if ($entity === null) {
            return self::nobody();
        }

        if (! $scope->seesExposure) {
            return self::answer(GroupMoney::withheld(
                $imposed ? AmountState::IMPOSED : AmountState::POSSIBLE_PENALTY, $scope->now->toDateString(),
            ), [], 0, null, $entity);
        }

        $which = $imposed ? 'imposed' : 'potential';
        $page = rtrim(RecordPage::PAGES[LegalRisk::class], '/');
        $until = $scope->dayOf($entity);
        $figure = $this->penalties->for(
            $entity, PenaltiesInScope::SINCE, $until, new RiskDisclosure(exposure: true, parties: false), $scope->placeId,
        )[$which];

        if (! GroupMoney::hasAmount($figure)) {
            return self::answer($figure, [], 0, $page, $entity);
        }

        $counted = $this->penalties->counted($entity, PenaltiesInScope::SINCE, $until, $scope->placeId)[$which];
        usort($counted, static fn (array $one, array $other): int => [$other['date'], $other['risk_ids'][0]] <=> [$one['date'], $one['risk_ids'][0]]);
        $listed = array_slice($counted, 0, self::LISTED);
        $risks = LegalRisk::query()->with('evidence:id,legal_risk_id,legal_document_id')
            ->whereKey(array_merge(...array_column($listed, 'risk_ids')))->get()->keyBy('id');

        $parts = array_map(static function (array $one) use ($risks, $imposed): array {
            $behind = $risks->only($one['risk_ids']);
            $evidence = $behind->pluck('evidence')->flatten();
            $ids = static fn (string ...$columns): array => array_merge(...array_map(
                static fn (string $column): array => $behind->pluck($column)->filter()->all(), $columns,
            ));

            return self::part(
                TowerWords::pair($imposed ? 'made_of.imposed' : (count($one['risk_ids']) === 1 ? 'made_of.possible' : 'made_of.one_of_several')),
                count($one['risk_ids']) === 1 ? RiskMoney::penalty($behind->first()) : self::between($one),
                on: $one['date'],
                // A penalty nobody dated counts from the day it was found.
                dated: $risks[$one['risk_ids'][0]]->penalty_imposed_on === null ? 'made_of.found' : 'made_of.imposed_on',
                about: ['risk' => $one['risk_ids']],
                references: [
                    References::JURISDICTIONS => $ids('jurisdiction_id'),
                    References::OBLIGATIONS => $ids('legal_obligation_id'),
                    References::EVIDENCE => $evidence->pluck('id')->all(),
                    References::RULE_VERSIONS => $ids('legal_rule_version_id', 'penalty_rule_version_id'),
                ],
                papers: $evidence->pluck('legal_document_id')->filter()->all(),
            );
        }, $listed);

        return self::answer($figure, $parts, count($counted) - count($listed), $page, $entity);
    }

    /**
     * Several penalties of which the law lets one apply: what the least and the greatest of them come to.
     *
     * @param  array{low: string, high: string, currency: string}  $one
     */
    private static function between(array $one): Metric
    {
        [$low, $high] = [Money::of($one['low'], $one['currency']), Money::of($one['high'], $one['currency'])];
        [$en, $ar] = TowerWords::pair('made_of.nobody_decided');

        return $low->amount->isEqualTo($high->amount) ? Metric::estimated($low, $en, [], $ar) : Metric::range($low, $high, $en, [], $ar);
    }

    /**
     * @param  array{0: string, 1: string}  $named
     * @param  string|null  $dated  what its day is: a sentence's key
     * @param  array<string, int|list<int>|null>  $about  what it is for, by kind of record
     * @param  array<string, list<int>|array{count: int, ids: list<int>}|null>  $references
     * @param  list<int>  $papers  those of its evidence that are on file
     * @param  string|null  $lines  where the lines of the books it was worked out from are read
     * @return array<string, mixed>
     */
    private static function part(
        array $named,
        Metric $amount,
        ?string $on = null,
        ?string $dated = null,
        ?string $said = null,
        ?string $saidAr = null,
        array $about = [],
        ?string $link = null,
        array $references = [],
        array $papers = [],
        ?string $lines = null,
    ): array {
        $behind = References::of($references);

        if ($papers !== []) {
            $behind[References::EVIDENCE]['papers'] = array_values(array_unique(array_map(intval(...), $papers)));
        }

        if ($lines !== null && $behind[References::TRANSACTIONS]['state'] === References::NAMED) {
            $behind[References::TRANSACTIONS]['link'] = $lines;
        }

        return [
            'name' => $named[0],
            'name_ar' => $named[1],
            'said' => $said,
            'said_ar' => $saidAr,
            'on' => $on,
            'dated' => $dated === null ? null : self::inBoth($dated),
            'amount' => $amount,
            'about' => array_filter(array_map(static fn (int|array|null $ids): array => array_map(intval(...), array_filter((array) $ids)), $about)),
            'link' => $link,
            'references' => $behind,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $parts
     * @param  string|null  $note  what has to be said of all of them: a sentence's key
     * @return array{figure: Metric, note: array{en: string, ar: string}|null, parts: list<array<string, mixed>>, more: int, link: string|null}
     */
    private static function answer(Metric $figure, array $parts, int $more, ?string $page, ?LegalEntity $entity, ?string $note = null): array
    {
        return [
            'figure' => $figure,
            'note' => $note === null || $parts === [] ? null : self::inBoth($note),
            'parts' => $parts,
            'more' => $more,
            'link' => $entity === null ? null : RecordPage::of($page, (int) $entity->id),
        ];
    }

    /** @return array{en: string, ar: string} */
    private static function inBoth(string $key): array
    {
        return array_combine(['en', 'ar'], TowerWords::pair($key));
    }

    /** @return array<string, mixed> */
    private static function nobody(): array
    {
        [$en, $ar] = TowerWords::pair('nobody_in_view');

        return self::answer(Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE, $en, [], $ar), [], 0, null, null);
    }
}
