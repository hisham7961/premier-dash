<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Risk\PenaltyExposure;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Domain\Legal\Tax\OtherTaxPosition;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Models\CrossBorderDetermination;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What each of the owner's legal entities owes, one beside another.
 *
 * Everything here belongs to the one entity it stands under. The law asks each of them for its own,
 * so there is no total: nobody owes one, and two of them may keep their books in two currencies.
 * What they owe each other has not been taken out either. Reading them together consolidates nothing.
 *
 * Each figure is the one its own page gives for that entity and that period. None is worked out here.
 */
final readonly class EntitiesSideBySide
{
    public function __construct(
        private TaxPosition $salesTax,
        private OtherTaxPosition $otherTaxes,
        private PenaltyExposure $penalties,
    ) {}

    /**
     * @param  Collection<int, LegalEntity>  $entities  as this reader may see them
     * @return list<array<string, mixed>>
     */
    public function of(Collection $entities, string $from, string $to, User $reader, CarbonImmutable $now): array
    {
        $tax = TaxDisclosure::visibleTo($reader);
        $risk = RiskDisclosure::visibleTo($reader);
        $ids = $entities->map(static fn (LegalEntity $entity): int => (int) $entity->id)->all();
        $duties = self::duties($ids, $now);
        $questions = self::questions($ids);
        // By the law of its seat an entity's own taxes are worked out.
        $entities->load('jurisdiction');

        return array_values($entities->map(function (LegalEntity $entity) use ($from, $to, $tax, $risk, $duties, $questions): array {
            $id = (int) $entity->id;
            $sales = $this->salesTax->for($entity, $from, $to, $tax);
            $others = $this->otherTaxes->for($entity, $from, $to, $tax);
            $penalties = $this->penalties->for($entity, $from, $to, $risk);

            return [
                'id' => $id,
                'name' => $entity->name,
                'name_ar' => $entity->name_ar,
                'country_code' => $entity->country_code,
                'currency' => $others['currency'],
                'duties' => $duties[$id] ?? self::noneOnRecord(),
                'sales_tax' => [
                    'recorded' => self::recorded($sales['figures']),
                    'estimated' => $sales['credits']['liability_after_credits'],
                ],
                'other_taxes' => array_map(
                    static fn (array $one): Metric => $one['credits']['liability_after_credits'],
                    $others['taxes'],
                ),
                'penalties' => ['imposed' => $penalties['imposed'], 'potential' => $penalties['potential']],
                'questions_open' => $questions[$id] ?? self::nobodyAsked(),
            ];
        })->all());
    }

    /**
     * The tax the books recorded, collected less paid. Where one of the two is missing there is no net,
     * and the reason given is why that one is missing.
     *
     * @param  array<string, Metric>  $figures
     */
    public static function recorded(array $figures): Metric
    {
        if ($figures['tax_net']->reason !== Unavailable::NOTHING_TO_COMPARE) {
            return $figures['tax_net'];
        }

        return $figures['tax_collected']->isAvailable() ? $figures['tax_paid'] : $figures['tax_collected'];
    }

    /**
     * The questions about business across borders that are still open, of the entities something was
     * asked about.
     *
     * @param  list<int>  $ids
     * @return array<int, Metric>
     */
    private static function questions(array $ids): array
    {
        $count = static fn (Builder $query): array => $query->whereIn('legal_entity_id', $ids)
            ->groupBy('legal_entity_id')->selectRaw('legal_entity_id, count(*) as questions')->pluck('questions', 'legal_entity_id')->all();

        $open = $count(CrossBorderDetermination::query()->standing()->open());
        $asked = $count(CrossBorderDetermination::query()->standing());

        return array_map(static fn (int $id): Metric => Metric::ok((int) ($open[$id] ?? 0)), array_combine(array_keys($asked), array_keys($asked)));
    }

    /** No question asked is not every question settled. */
    private static function nobodyAsked(): Metric
    {
        return Metric::missing(
            Unavailable::NOT_YET_MEASURED,
            (string) __('legal_cross_border.figures.nothing_was_asked', locale: 'en'),
            (string) __('legal_cross_border.figures.nothing_was_asked', locale: 'ar'),
        );
    }

    /**
     * How many duties of each entity are in breach, past their day, or of unknown standing, among
     * those not closed: what the page that says how one entity stands counts, and each leads there.
     *
     * @param  list<int>  $ids
     * @return array<int, array<string, Metric>>
     */
    private static function duties(array $ids, CarbonImmutable $now): array
    {
        $count = static fn (Builder $query): array => $query->whereIn('legal_entity_id', $ids)
            ->groupBy('legal_entity_id')->selectRaw('legal_entity_id, count(*) as duties')->pluck('duties', 'legal_entity_id')->all();

        $live = static fn (): Builder => LegalObligation::query()->where('lifecycle_state', '<>', LegalObligation::CLOSED);

        $onRecord = $count($live());
        $counted = [
            'in_breach' => $count($live()->where('compliance_status', LegalObligation::NON_COMPLIANT)),
            'overdue' => $count($live()->where('applicability', 'yes')->pastDueAt($now)
                ->whereNotIn('compliance_status', [LegalObligation::COMPLIANT, LegalObligation::NOT_APPLICABLE])),
            'unknown' => $count($live()->where('compliance_status', LegalObligation::UNKNOWN)),
        ];

        return array_map(
            static fn (int $id): array => array_map(static fn (array $of): Metric => Metric::ok((int) ($of[$id] ?? 0)), $counted),
            array_combine(array_keys($onRecord), array_keys($onRecord)),
        );
    }

    /**
     * Nothing on record is not nothing owed: nobody has worked out what this entity has to do.
     *
     * @return array<string, Metric>
     */
    private static function noneOnRecord(): array
    {
        $none = Metric::unavailable(Unavailable::NO_OBLIGATIONS_ON_RECORD);

        return ['in_breach' => $none, 'overdue' => $none, 'unknown' => $none];
    }
}
