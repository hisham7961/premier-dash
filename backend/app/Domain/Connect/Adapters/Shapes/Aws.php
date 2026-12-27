<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/** AWS names what an amount is by the service and by the type of the charge, and writes the types in more than one way. */
final class Aws implements ShapesARow
{
    private const KINDS = [
        'usage' => 'usage', 'discountedusage' => 'usage', 'savingsplancoveredusage' => 'usage', 'savingsplannegation' => 'usage',
        'credit' => 'credit', 'bundleddiscount' => 'credit', 'discount' => 'credit', 'edpdiscount' => 'credit', 'privateratediscount' => 'credit', 'sppdiscount' => 'credit', 'solutionproviderprogramdiscount' => 'credit',
        'refund' => 'refund', 'tax' => 'tax',
        'fee' => 'fixed', 'rifee' => 'fixed', 'recurring' => 'fixed', 'savingsplanupfrontfee' => 'fixed', 'savingsplanrecurringfee' => 'fixed', 'support' => 'fixed', 'otheroutofcyclecharges' => 'fixed',
    ];

    public function shape(string $dataset, array $told): array
    {
        [$service, $type] = array_pad(array_values((array) ($told['Keys'] ?? [])), 2, null);

        if (! is_string($service) || ! is_string($type)) {
            return [$told];
        }

        $kind = self::KINDS[strtolower((string) preg_replace('/[^A-Za-z]/', '', $type))] ?? $type;
        $category = in_array($kind, ['tax', 'credit'], true) ? $kind : ByName::of($service);

        return [['@kind' => $kind, '@category' => $category] + $told];
    }
}
