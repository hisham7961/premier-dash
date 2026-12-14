<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Money owed, and whether it is being collected.
 *
 * `outstanding_balance` is a **semi-additive** metric: it is a balance at a moment, so it adds
 * across companies and not across dates. The detector therefore compares two points in time —
 * the balance now against the balance at the end of the previous period — and never sums a
 * series of balances, which is the mistake that turns a steady debt into an alarming trend.
 *
 * The second half is the collection rate, a ratio the registry recalculates from the totals.
 * A balance that grows while collections keep pace is a growing business; a balance that grows
 * while collections do not is the thing worth a sentence.
 */
final class Receivables implements Detector
{
    /** A tenth more owed than a period ago. */
    private const GROWTH = '10';

    public function __construct(private readonly Reading $reading) {}

    public function key(): string
    {
        return 'receivables_growth';
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW_RECEIVABLES;
    }

    public function detect(MetricContext $context, User $user): array|Unavailable
    {
        $now = $this->reading->total('outstanding_balance', $context, $user);

        if (! $now->isAvailable()) {
            return Unavailable::metricUnavailable('outstanding_balance');
        }

        $before = $this->reading->previous('outstanding_balance', $context, $user);

        if (! $before->isAvailable()) {
            return Unavailable::tooLittleHistory(2, 1, 'comparable periods', 'فترة قابلة للمقارنة');
        }

        $current = $this->reading->amount($now);
        $earlier = $this->reading->amount($before);
        $change = $this->reading->change($current, $earlier);

        if ($current === null || $earlier === null || $change === null) {
            return [];
        }

        if ($change->isLessThan(BigDecimal::of(self::GROWTH))) {
            // Falling or steady. Nothing to say; the finance screen already shows the figure.
            return [];
        }

        $currency = $context->reportingCurrency;
        $now = Figures::inline(Figures::money($current, $currency));
        $before = Figures::inline(Figures::money($earlier, $currency));
        $percent = $change->toScale(1, RoundingMode::HalfUp);

        // The collection rate decides whether this is growth or a problem.
        $collection = $this->reading->total('collection_rate', $context, $user);
        $rate = $collection->isAvailable() ? $this->reading->amount($collection) : null;

        $body = [
            'en' => 'Owed now: '.$now.'. A period ago: '.$before.'.',
            'ar' => 'المستحق الآن: '.$now.'. قبل فترة: '.$before.'.',
        ];

        if ($rate !== null) {
            $body['en'] .= ' Collection rate this period: '.$rate->toScale(1, RoundingMode::HalfUp).'%.';
            $body['ar'] .= ' نسبة التحصيل هذه الفترة: '.$rate->toScale(1, RoundingMode::HalfUp).'%.';
        }

        return [new Insight(
            kind: $this->key(),
            severity: $change->isGreaterThanOrEqualTo(BigDecimal::of('25')) ? Insight::URGENT : Insight::NOTABLE,
            title: [
                'en' => 'Receivables grew '.$percent.'%',
                'ar' => 'الذمم المدينة نمت '.$percent.'%',
            ],
            body: $body,
            figures: [
                'current' => Figures::money($current, $currency),
                'previous' => Figures::money($earlier, $currency),
                'change_percent' => Figures::percent($percent),
                'collection_rate' => Figures::percent($rate),
            ],
            where: ['route' => '/finance', 'query' => ['view' => 'receivables']],
            method: [
                'en' => 'Outstanding balance as at the end of each period — a balance, compared at two '
                    .'points and never summed across dates. Reported at '.self::GROWTH.'% growth or more.',
                'ar' => 'الرصيد المستحق في نهاية كل فترة — رصيد يُقارَن عند نقطتين ولا يُجمع عبر '
                    .'التواريخ. يُعرض عند نمو '.self::GROWTH.'% فأكثر.',
            ],
            direction: Insight::UP,
            companyIds: $context->companyIds,
            weight: (float) $percent->__toString(),
        )];
    }
}
