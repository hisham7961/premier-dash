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
 * Two that watch something of the same name are two: the number of each holds everything it is asked by.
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

            [$monitor, $project] = [$one['metric']['monitor_name'] ?? '', $one['metric']['project'] ?? null];
            $of = json_encode([$job, $instance, $monitor, $project]);
            $all[$of] = [$what => self::whole($one['value'][1] ?? null)] + ($all[$of] ?? []) + [
                'service' => self::named($job, $monitor, self::bare((string) $instance), $project), 'name' => self::named($job, $monitor === '' ? self::bare((string) $instance) : $monitor), 'project' => $project, 'at' => (string) (int) $one['value'][0],
            ];
        }

        $names = array_count_values(array_column($all, 'name'));
        $numbers = array_count_values(array_filter(array_column($all, 'service')));

        return array_values(array_map(static function (array $one) use ($names, $numbers): array {
            // Told apart only by what is not kept of an address. Neither is taken for the other, and both are laid aside.
            if ($one['service'] === null || $numbers[$one['service']] > 1) {
                return ['service' => null];
            }

            $one['name'] = $names[$one['name']] > 1 ? $one['service'] : $one['name'];
            [$watched, $up] = [$one['watched'] ?? null, $one['up'] ?? null];

            return $watched === null || $up === null || $up > $watched ? $one : [
                'checks' => $watched, 'failed' => $watched - $up, 'watched_seconds' => $watched * self::STEP, 'up_seconds' => $up * self::STEP, 'down_seconds' => ($watched - $up) * self::STEP,
            ] + $one;
        }, $all));
    }

    private static function named(mixed ...$parts): string
    {
        return implode(' ', array_filter($parts, static fn (mixed $one): bool => is_string($one) && $one !== ''));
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
