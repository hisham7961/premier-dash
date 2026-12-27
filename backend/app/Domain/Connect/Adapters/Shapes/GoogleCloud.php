<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * Google Cloud tells servers and disks by zone, each zone under its own name, and costs as a table without names whose
 * credits stand beside the amount they reduce.
 */
final class GoogleCloud implements ShapesARow
{
    private const COLUMNS = ['day', 'month', 'service', 'project', 'type', 'currency', 'cost', 'credits'];

    public function shape(string $dataset, array $told): array
    {
        return $dataset === 'cost_lines' ? $this->costs($told) : $this->things($told);
    }

    /**
     * @param  array<string, mixed>  $told
     * @return list<array<string, mixed>>
     */
    private function costs(array $told): array
    {
        $values = array_column((array) ($told['f'] ?? []), 'v');

        if (count($values) !== count(self::COLUMNS)) {
            return [$told];
        }

        $line = array_combine(self::COLUMNS, $values);
        $line['of_project'] = $line['project'] ?? 'none';
        $rows = [['kind' => $line['type'], 'amount' => $line['cost'], 'category' => $line['type'] === 'tax' ? 'tax' : ByName::of((string) $line['service'])] + $line];

        if (! self::isNothing($line['credits'])) {
            $rows[] = ['kind' => 'credit', 'amount' => $line['credits'], 'category' => 'credit'] + $line;
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $told
     * @return list<array<string, mixed>>
     */
    private function things(array $told): array
    {
        $all = [];

        foreach ((array) ($told['items'] ?? []) as $zone) {
            foreach ([...(array) ($zone['instances'] ?? []), ...(array) ($zone['disks'] ?? [])] as $one) {
                $all[] = ['@zone' => is_string($one['zone'] ?? null) ? basename($one['zone']) : null, '@used' => empty($one['users']) ? 'free' : 'used'] + (array) $one;
            }
        }

        return $all;
    }

    private static function isNothing(mixed $amount): bool
    {
        try {
            return $amount === null || BigDecimal::of((string) $amount)->isZero();
        } catch (MathException) {
            return false;
        }
    }
}
