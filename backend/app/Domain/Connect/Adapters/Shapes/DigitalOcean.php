<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/** DigitalOcean tells of a product on a day what it cost and, beside it, what was taken off. Each stands here on its own. */
final class DigitalOcean implements ShapesARow
{
    private const PARTS = ['gross' => 'usage', 'discount' => 'discount', 'credit' => 'credit'];

    public function shape(string $dataset, array $told): array
    {
        if ($dataset === 'resources') {
            return [(isset($told['droplet_ids']) ? ['@used' => $told['droplet_ids'] === [] ? 'free' : 'used'] : []) + $told];
        }

        $rows = [];

        foreach (self::PARTS as $part => $kind) {
            // What was taken off is told as a nought where nothing was. What it cost stands there always.
            if ($part === 'gross' || self::isSomething($told[$part] ?? null)) {
                $rows[] = ['@part' => $kind, '@amount' => $told[$part] ?? null, '@category' => $part === 'gross' ? ByName::of((string) ($told['name'] ?? '')) : 'credit'] + $told;
            }
        }

        return $rows;
    }

    private static function isSomething(mixed $amount): bool
    {
        try {
            return $amount !== null && ! BigDecimal::of((string) $amount)->isZero();
        } catch (MathException) {
            // No amount at all: it goes on and is laid aside aloud.
            return true;
        }
    }
}
