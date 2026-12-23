<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Support\PeriodName;
use App\Models\InventoryThreshold;
use App\Models\Scopes\CompanyScope;

/**
 * A lot is approaching its expiry date while stock of it is still on hand.
 *
 * The window searched is the widest `expiry_warning_days` any active rule sets, so a
 * company that wants 90 days' notice gets it; each recipient's own rule then narrows what
 * they actually hear about, through the days threshold.
 *
 * Lots with no quantity left are not raised: an expired lot that has been sold or scrapped
 * is history, not a decision waiting to be made.
 */
final class ExpiringStockDetector implements Detector
{
    use BidiText;
    use ReadsTheMirror;

    private const FALLBACK_WINDOW_DAYS = 30;

    public function __construct(private readonly InventoryMetrics $inventory) {}

    public function type(): string
    {
        return NotificationTypes::EXPIRING_STOCK;
    }

    public function detect(DetectionWindow $window): iterable
    {
        $today = $window->businessToday()->toDateString();
        $withinDays = $this->widestWarningWindow();

        foreach ($this->activeCompanyIds($window) as $companyId) {
            $rows = $this->inventory->expiringLotsForCompanies([$companyId], $withinDays, 200);

            foreach ($rows as $row) {
                $days = $row['days_remaining'];
                $quantity = $this->trimQuantity($row['quantity']);
                $expired = $days < 0;

                $product = self::isolated($row['product']);
                $title = $expired
                    ? 'Stock expired: '.$product
                    : "Stock expiring in {$days} days: ".$product;
                $titleAr = $expired
                    ? 'مخزون منتهي الصلاحية: '.$product
                    : "مخزون ينتهي خلال {$days} يوماً: ".$product;

                yield new Candidate(
                    type: $this->type(),
                    companyId: $companyId,
                    // Per lot per day: the days remaining change daily, and a stale alert
                    // saying "expiring in 14 days" three weeks later would be worse than none.
                    dedupeKey: "expiring_stock:{$row['lot_id']}:{$today}",
                    severity: $expired || $days <= 7 ? 'danger' : 'warning',
                    title: $title,
                    titleAr: $titleAr,
                    body: 'Lot '.self::isolated($row['lot']).", {$quantity} on hand, expiry "
                        .PeriodName::day($row['expiry_date'], 'en').'.',
                    bodyAr: 'الدفعة '.self::isolated($row['lot'])."، {$quantity} متوفرة، تنتهي في "
                        .PeriodName::day($row['expiry_date'], 'ar').'.',
                    data: [
                        'lot_id' => $row['lot_id'],
                        'lot' => $row['lot'],
                        'product_id' => $row['product_id'],
                        'product' => $row['product'],
                        'expiry_date' => $row['expiry_date'],
                        'days_remaining' => $days,
                        'quantity' => $row['quantity'],
                        // Which window this was judged against, and whether that window came
                        // from a rule the owner set or from the fallback.
                        'warning_days' => $row['warning_days'],
                        'warning_is_default' => $row['warning_is_default'],
                    ],
                    deepLink: '/inventory',
                    // A rule of "warn me 14 days out" means: tell me when there are at most
                    // 14 days left. Counting down, not up.
                    days: $days,
                    daysComparison: 'at_most',
                    ageExempt: true,
                    announceOnFirstRun: true,
                );
            }
        }
    }

    /**
     * The outer bound on the search: the longest notice any active rule asks for.
     *
     * Each lot is then measured against its own rule inside the query, so this only decides
     * how far ahead to look — never what is worth saying. A company that wants ninety days'
     * notice must not drag everybody else's alerts ninety days forward with it.
     */
    private function widestWarningWindow(): int
    {
        $widest = InventoryThreshold::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('is_active', true)
            ->max('expiry_warning_days');

        return max((int) ($widest ?? 0), self::FALLBACK_WINDOW_DAYS);
    }
}
