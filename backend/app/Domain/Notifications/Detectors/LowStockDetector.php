<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;

/**
 * A product has fallen to or below its low-stock rule.
 *
 * Only products that *have* a rule. A product with no threshold is not healthy stock and it
 * is not an alert either — it is unconfigured, and the dashboard says so in its own panel.
 * Raising an alert for it would be inventing a rule the owner never set; staying silent
 * about it in a channel that exists for exceptions is the honest half of that bargain.
 *
 * The dedupe key carries the day, so a product that stays low is mentioned once a day rather
 * than once ever: stock that is still short tomorrow is still a problem tomorrow, and an
 * alert that never repeats would be read once and forgotten.
 */
final class LowStockDetector implements Detector
{
    use BidiText;
    use ReadsTheMirror;

    public function __construct(private readonly InventoryMetrics $inventory) {}

    public function type(): string
    {
        return NotificationTypes::LOW_STOCK;
    }

    public function detect(DetectionWindow $window): iterable
    {
        $today = $window->businessToday()->toDateString();

        foreach ($this->activeCompanyIds($window) as $companyId) {
            $rows = $this->inventory->lowStockForCompanies([$companyId], 100);

            foreach ($rows as $row) {
                $name = $row['name'];
                $sku = $row['sku'] !== null && $row['sku'] !== '' ? " ({$row['sku']})" : '';
                $quantity = $this->trimQuantity($row['quantity']);
                $threshold = $this->trimQuantity($row['threshold']);

                yield new Candidate(
                    type: $this->type(),
                    companyId: $companyId,
                    dedupeKey: "low_stock:{$companyId}:{$row['product_id']}:{$today}",
                    severity: 'warning',
                    title: 'Stock low: '.self::isolated($name),
                    titleAr: 'انخفاض المخزون: '.self::isolated($name),
                    body: "{$quantity} on hand{$sku}, at or below the {$threshold} you set.",
                    bodyAr: "{$quantity} متوفرة{$sku}، عند الحد {$threshold} الذي حددته أو أقل.",
                    data: [
                        'product_id' => $row['product_id'],
                        'product' => $name,
                        'sku' => $row['sku'],
                        'quantity' => $row['quantity'],
                        'threshold' => $row['threshold'],
                    ],
                    deepLink: "/products/{$row['product_id']}",
                    quantity: $row['quantity'],
                    // A person's own rule narrows this further: "only when it drops below 5".
                    quantityComparison: 'at_most',
                    ageExempt: true,
                    announceOnFirstRun: true,
                );
            }
        }
    }
}
