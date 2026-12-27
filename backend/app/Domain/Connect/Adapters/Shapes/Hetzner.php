<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Hetzner tells the price of a type for each place it is sold at, and whether a disk or an address is used by naming what uses it. */
final class Hetzner implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        $type = $told['server_type'] ?? $told['load_balancer_type'] ?? null;
        $place = $told['location']['name'] ?? null;

        foreach (is_array($type['prices'] ?? null) && is_string($place) ? $type['prices'] : [] as $price) {
            if (($price['location'] ?? null) === $place) {
                $told['@price'] = $price['price_monthly']['net'] ?? null;
            }
        }

        // Told in gigabytes, and half of one too.
        if (is_numeric($told['server_type']['memory'] ?? null)) {
            $told['@memory'] = (string) BigDecimal::of((string) $told['server_type']['memory'])->multipliedBy(1_024)->toScale(0, RoundingMode::HalfUp);
        }

        // Where neither stands in the answer nothing is said of it.
        foreach (['server', 'assignee_id'] as $user) {
            if (array_key_exists($user, $told)) {
                $told['@used'] = $told[$user] === null ? 'free' : 'used';
            }
        }

        return [$told];
    }
}
