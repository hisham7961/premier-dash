<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Models\ProductAdverseEvent;
use App\Models\ProductRecall;
use App\Models\User;

/**
 * What follows inside this business the moment a report of harm or a recall is on record.
 *
 * The people who answer for it hear of it at once where somebody was seriously hurt or product is
 * taken back, and what the law asks is worked out again, because its days may count from today. It is
 * answered outside the product code, which reaches nobody by itself. Nobody outside hears of it either
 * way.
 */
interface ProductCaseNews
{
    /** A report was recorded, or what it says about the harm was put right. */
    public function ofAReport(ProductAdverseEvent $event, User $by): void;

    /** A recall was opened, widened to more markets, or found not to be needed. */
    public function ofARecall(ProductRecall $recall, User $by): void;
}
