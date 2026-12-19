<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Abc;

use App\Domain\Analytics\Support\Metric;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonSerializable;

/**
 * The answer: the ranked entities, what each class came to, and what the shares are shares of.
 *
 * Carries its own unavailable state rather than throwing, on the precedent {@see \App\Domain\
 * Intelligence\Forecast\Projection} set for the same reason: a classification that cannot be
 * made has to say what it would have needed. §32's *"do not force an invalid classification"* is
 * not met by an empty table.
 */
final class AbcRanking implements JsonSerializable
{
    /**
     * @param  list<AbcEntry>  $entries  Every entity, ranked ones first. Paged by {@see self::paged()}.
     * @param  array<string, array{count: int, share: BigDecimal|null, contribution: Metric|null}>  $classes
     */
    private function __construct(
        public readonly bool $available,
        public readonly array $entries,
        public readonly array $classes,
        public readonly AbcThresholds $thresholds,
        public readonly ?Metric $positiveTotal,
        public readonly ?Metric $negativeTotal,
        public readonly ?Metric $netTotal,
        public readonly int $totalEntities,
        public readonly int $rankedEntities,
        public readonly ?string $reason = null,
        public readonly ?string $reasonAr = null,
    ) {}

    /**
     * @param  list<AbcEntry>  $entries
     * @param  array<string, array{count: int, share: BigDecimal|null, contribution: Metric|null}>  $classes
     */
    public static function made(
        array $entries,
        array $classes,
        AbcThresholds $thresholds,
        Metric $positiveTotal,
        Metric $negativeTotal,
        Metric $netTotal,
        int $totalEntities,
        int $rankedEntities,
    ): self {
        return new self(
            true,
            $entries,
            $classes,
            $thresholds,
            $positiveTotal,
            $negativeTotal,
            $netTotal,
            $totalEntities,
            $rankedEntities,
        );
    }

    /**
     * The same ranking with only one page of entities in it.
     *
     * Paging is a step of its own rather than an argument to the classification, because the
     * order of the two is the whole of §32's correctness here: a page classified on its own is
     * class A whatever the catalogue says. Keeping the slice out here means the engine cannot
     * accidentally be given a page to classify, and a comparison can pair two full rankings
     * before either is cut.
     */
    public function paged(int $offset, int $limit): self
    {
        return new self(
            $this->available,
            array_slice($this->entries, $offset, $limit),
            $this->classes,
            $this->thresholds,
            $this->positiveTotal,
            $this->negativeTotal,
            $this->netTotal,
            $this->totalEntities,
            $this->rankedEntities,
            $this->reason,
            $this->reasonAr,
        );
    }

    public static function unclassifiable(AbcThresholds $thresholds, string $reason, string $reasonAr, int $totalEntities = 0): self
    {
        return new self(false, [], [], $thresholds, null, null, null, $totalEntities, 0, $reason, $reasonAr);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        if (! $this->available) {
            return [
                'available' => false,
                'reason' => $this->reason,
                'reason_ar' => $this->reasonAr,
                'entities' => $this->totalEntities,
                'thresholds' => $this->thresholds,
            ];
        }

        return [
            'available' => true,
            'thresholds' => $this->thresholds,
            'entries' => $this->entries,
            'classes' => array_map(static fn (array $summary): array => [
                'count' => $summary['count'],
                'share' => $summary['share']?->toScale(4, RoundingMode::HalfUp)->__toString(),
                'contribution' => $summary['contribution'],
            ], $this->classes),
            'class_catalogue' => AbcClass::catalogue(),
            'entities' => $this->totalEntities,
            'ranked_entities' => $this->rankedEntities,
            // The three totals, because the share column is a share of the first of them and an
            // owner reading "class A is 80% of 1,000,000" beside a net figure of 850,000 is owed
            // the difference in the same breath rather than on another screen.
            'positive_total' => $this->positiveTotal,
            'negative_total' => $this->negativeTotal,
            'net_total' => $this->netTotal,
            'basis' => 'Every share is a share of the contribution that was positive. A cumulative share only runs from nought to a hundred when nothing in it subtracts, so entities that contributed nothing, took value out, or could not be measured are reported in classes of their own and are not part of the denominator. The net figure is given beside it.',
            'basis_ar' => 'كل حصة هي حصة من المساهمة الموجبة. فالحصة التراكمية لا تمتد من الصفر إلى المئة إلا إذا لم يطرح منها شيء، لذا تُعرض الكيانات التي لم تساهم أو سحبت قيمة أو تعذّر قياسها في فئات خاصة بها وليست جزءاً من المقام. ويُذكر الصافي إلى جانبها.',
        ];
    }
}
