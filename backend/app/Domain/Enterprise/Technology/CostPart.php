<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use Brick\Math\BigDecimal;

/** Charges of one service that belong together: whose they are and how that is known, and whether they grow with use. */
final readonly class CostPart
{
    /** The source itself names the project. */
    public const string TOLD = 'told';

    /** A mark or a service stands for it, by a rule. */
    public const string LABEL = 'label';

    /** @param  ?BigDecimal  $amount  in the currency that was asked for; null where there is no rate for it */
    public function __construct(public int $source, public ?int $project, public ?string $how, public string $service, public string $category, public string $kind, public string $grows, public ?BigDecimal $amount, public string $charged, public string $currency, public bool $isEstimate, public int $lines) {}
}
