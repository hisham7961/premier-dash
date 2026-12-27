<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/**
 * Grafana keeps no incidents but every step a thing under a rule took: from normal to alerting and back. An incident is one
 * thing under one rule, from the step at which it alerts until the step at which it is seen well again, so it is the same
 * one whatever else stands under the rule and wherever the time that was asked for begins. A step to "no data" or to an
 * error neither begins nor ends one: then nobody was watching.
 */
final class Grafana implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        $things = [];

        foreach ($told as $step) {
            if (is_array($step) && is_string($step['alertUID'] ?? null) && $step['alertUID'] !== '' && is_int($step['time'] ?? null)) {
                $things[$step['alertUID']][self::thing($step)][] = $step;
            }
        }

        $all = [];

        foreach ($things as $uid => $ofRule) {
            foreach ($ofRule as $of => $steps) {
                usort($steps, static fn (array $one, array $other): int => [$one['time'], $one['id'] ?? 0] <=> [$other['time'], $other['id'] ?? 0]);
                $all = [...$all, ...self::incidents(['uid' => $uid, 'of' => $of], $steps)];
            }
        }

        return $all;
    }

    /**
     * @param  array<string, string>  $of
     * @param  list<array<string, mixed>>  $steps  of one thing, or of all under a rule where Grafana does not say which, in their order
     * @return list<array<string, mixed>>
     */
    private static function incidents(array $of, array $steps): array
    {
        [$all, $open, $alerting] = [[], null, 0];

        foreach ($steps as $step) {
            $is = self::plain($step['newState'] ?? null);

            if ($is === 'alerting') {
                $open ??= $of + ['name' => Charge::code((string) ($step['alertName'] ?? '')), 'number' => implode('|', array_filter([$of['of'], (string) $step['time']])), 'began' => $step['time'], 'ended' => null, 'state' => 'open'];
                // Where the things are not told apart, each that leaves the normal is one more that has to come back.
                $alerting = $of['of'] !== '' ? 1 : $alerting + (in_array(self::plain($step['prevState'] ?? null), ['normal', 'pending'], true) || $alerting === 0 ? 1 : 0);
            } elseif ($open !== null && $is === 'normal' && --$alerting === 0) {
                $all[] = ['ended' => $step['time'], 'state' => 'closed'] + $open;
                $open = null;
            } elseif ($open !== null && $of['of'] !== '' && str_starts_with((string) $is, 'normal ')) {
                // Called normal because the thing or its rule is no more. Whether it was well again nobody saw.
                $all[] = ['state' => 'unknown'] + $open;
                $open = null;
            }
        }

        return $open === null ? $all : [...$all, $open];
    }

    /** Which of the things under a rule it was, by a digest of the labels that stand in the sentence of the step. The labels themselves are not kept. */
    private static function thing(array $step): string
    {
        [$text, $name] = [is_string($step['text'] ?? null) ? $step['text'] : '', (string) ($step['alertName'] ?? '')];
        $text = $name !== '' && str_starts_with($text, $name) ? substr($text, strlen($name)) : $text;

        return preg_match('/^\s*\{(.*)\}(?:\s+-\s|\s*$)/s', $text, $labels) === 1 ? substr(hash('sha256', $labels[1]), 0, 12) : '';
    }

    /** `Normal`, `Alerting`; and with a reason behind it, `Alerting (NoData)`, it is neither. */
    private static function plain(mixed $state): ?string
    {
        return is_string($state) ? strtolower(trim($state)) : null;
    }
}
