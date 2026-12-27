<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Marketing\AdAccounts;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\Attention;
use App\Domain\Enterprise\Marketing\Pace;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use Brick\Math\BigDecimal;

/** The advertising budget of the month against what was spent of it by now. */
final class SpendLeavesItsPlan extends OverAdvertising
{
    public function __construct(AdAccounts $accounts, private readonly Attention $attention)
    {
        parent::__construct($accounts);
    }

    public function key(): string
    {
        return 'ad_spend_leaves_its_plan';
    }

    public function alsoNeeds(Insight $found): array
    {
        return [Permissions::TARGETS_VIEW];
    }

    protected function look(AdFigures $figures): array|Unavailable
    {
        $told = $this->attention->pace($figures);

        if ($told !== [] && in_array($told[0]['of']['pace']->state, [Pace::UNKNOWN, Pace::NO_RATE], true)) {
            return self::notKnown($told[0]['said']);
        }

        return array_map(function (array $one) use ($figures): Insight {
            /** @var Pace $pace */
            $pace = $one['of']['pace'];
            $by = Pooled::moved($pace->byNow, $pace->spent) ?? BigDecimal::zero();

            return $this->found('pace', $one['said'], $pace->state === Pace::SPENT ? Insight::URGENT : Insight::NOTABLE, 'budget', ['percent' => (string) $by, 'days' => $pace->gone, 'of' => $pace->of], $by, substr($figures->days()->endDate(), 0, 7), $by->isNegative() ? Insight::DOWN : Insight::UP, self::doubts($pace->spent));
        }, $told);
    }
}
