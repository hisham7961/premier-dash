<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/**
 * Grafana keeps no incidents but every step a rule took: from normal to alerting and back. Several things can stand under
 * one rule, so one incident lasts from the first of them that alerts until none does any more. A step to "no data" or to
 * an error is neither: then nobody was watching.
 */
final class Grafana implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        $rules = [];

        foreach ($told as $step) {
            if (is_array($step) && is_string($step['alertUID'] ?? null) && $step['alertUID'] !== '' && is_int($step['time'] ?? null)) {
                $rules[$step['alertUID']][] = $step;
            }
        }

        $all = [];

        foreach ($rules as $uid => $steps) {
            usort($steps, static fn (array $one, array $other): int => [$one['time'], $one['id'] ?? 0] <=> [$other['time'], $other['id'] ?? 0]);
            [$alerting, $open] = [0, null];

            foreach ($steps as $step) {
                [$was, $is] = [self::isAlerting($step['prevState'] ?? null), self::isAlerting($step['newState'] ?? null)];

                if ($was === $is) {
                    continue;
                }

                if ($is) {
                    $open ??= ['uid' => $uid, 'name' => Charge::code((string) ($step['alertName'] ?? '')), 'began' => $step['time'], 'ended' => null, 'state' => 'open', 'count' => 0];
                    $open['count']++;
                    $alerting++;
                } elseif ($open !== null && --$alerting === 0) {
                    // One that began before the time asked for has no beginning here, and what ends it says nothing alone.
                    $all[] = ['ended' => $step['time'], 'state' => 'closed'] + $open;
                    $open = null;
                }
            }

            $all = $open === null ? $all : [...$all, $open];
        }

        return $all;
    }

    private static function isAlerting(mixed $state): bool
    {
        return is_string($state) && preg_match('/^Alerting(?!.*(?:NoData|Error))/i', $state) === 1;
    }
}
