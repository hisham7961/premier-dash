<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Strategy\Profile\Knowledge;

/** The countries the profile names, present and planned, by their two letters. */
final class OurMarkets
{
    /** @return list<string> */
    public static function of(Knowledge $who, ?string $state = null): array
    {
        $found = [];

        foreach ($who->markets($state) as $one) {
            $country = is_array($one->value) ? ($one->value['country'] ?? null) : null;

            if ($one->saysSomething() && is_string($country) && preg_match('/^[A-Za-z]{2}$/D', $country) === 1) {
                $found[] = strtoupper($country);
            }
        }

        return array_values(array_unique($found));
    }
}
