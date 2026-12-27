<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;

/**
 * Prometheus answers with one number for each thing watched and each question. Here what was watched of one thing on one day
 * and how much of it went well stand in one row. What lies between them is down; what nobody watched is in neither.
 */
final class Prometheus implements ShapesARow
{
    /** The question looks once a minute. */
    private const STEP = 60;

    public function shape(string $dataset, array $told): array
    {
        $all = [];

        foreach ((array) ($told['result'] ?? []) as $one) {
            [$job, $instance, $what] = [$one['metric']['job'] ?? null, $one['metric']['instance'] ?? '', $one['metric']['told'] ?? null];

            if (! is_string($job) || ! in_array($what, ['watched', 'up'], true) || ! is_numeric($one['value'][0] ?? null)) {
                $all[] = ['service' => null];

                continue;
            }

            $monitor = $one['metric']['monitor_name'] ?? null;
            $service = is_string($monitor) && $monitor !== '' ? "{$job} {$monitor}" : trim("{$job} ".self::bare((string) $instance));
            $all[$service] = [$what => self::whole($one['value'][1] ?? null)] + ($all[$service] ?? []) + ['service' => $service, 'project' => $one['metric']['project'] ?? null, 'at' => (string) (int) $one['value'][0]];
        }

        return array_values(array_map(static function (array $one): array {
            [$watched, $up] = [$one['watched'] ?? null, $one['up'] ?? null];

            return $watched === null || $up === null || $up > $watched ? $one : [
                'checks' => $watched, 'failed' => $watched - $up, 'watched_seconds' => $watched * self::STEP, 'up_seconds' => $up * self::STEP, 'down_seconds' => ($watched - $up) * self::STEP,
            ] + $one;
        }, $all));
    }

    /** An address may bear a name, a password or a key: what stands before the host and behind the question mark is not kept. */
    private static function bare(string $instance): string
    {
        [$address, $asked] = explode('?', $instance, 2) + [1 => null];

        return preg_replace('~^([a-z][a-z0-9+.-]*://)?[^/@]*@~i', '$1', $address).($asked === null ? '' : '?'.substr(hash('sha256', $asked), 0, 6));
    }

    private static function whole(mixed $given): ?int
    {
        try {
            return BigDecimal::of((string) $given)->toScale(0, RoundingMode::HalfUp)->toInt();
        } catch (MathException) {
            return null;
        }
    }
}
