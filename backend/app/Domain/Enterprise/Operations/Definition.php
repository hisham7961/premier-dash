<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Intelligence\Process\Template;

/**
 * How a company says a process goes, laid over how it usually goes. Of a process we know, its steps are ours and a person
 * says what was agreed on it; of one a source tells, a person says the steps as well.
 */
final class Definition
{
    /** What a person may say of a process we know. */
    private const OF_OURS = ['is', 'agreed', 'teams', 'fixed', 'optional'];

    private const LISTS = ['steps', 'starts', 'exits', 'loose', 'optional', 'repeats', 'fails'];

    /** So long is no agreement, it is a year. */
    private const MOST_HOURS = '8784';

    /**
     * @param  array<string, mixed>|null  $said
     * @param  list<string>  $unseen
     */
    public static function over(Template $usual, ?array $said, array $unseen = []): Template
    {
        $said ??= [];
        $steps = $said['steps'] ?? $usual->steps;
        $kept = static fn (string $what, array $else): array => $said[$what] ?? $else;

        return new Template($usual->key, $steps, $kept('starts', $usual->starts), $kept('ends', $usual->ends), $kept('exits', $usual->exits), $kept('loose', $usual->loose), $kept('optional', $usual->optional), $kept('repeats', $usual->repeats),
            array_values(array_intersect($unseen, $steps)), $kept('is', $usual->is), $kept('agreed', []), $kept('teams', []), $kept('fails', $usual->fails));
    }

    /**
     * What does not go together in what somebody proposes, as words of `enterprise_ops.problems`.
     *
     * @param  array<string, mixed>  $said
     * @return list<string>
     */
    public static function problems(array $said, Template $usual, bool $isTold): array
    {
        $steps = $isTold ? ($said['steps'] ?? []) : $usual->steps;
        $known = static fn (array $some): bool => array_diff($some, $steps) === [];
        $problems = [];

        if (! $isTold && array_diff(array_keys($said), self::OF_OURS) !== []) {
            $problems[] = 'steps_are_ours';
        }

        if ($steps === [] || count(array_unique($steps)) !== count($steps)) {
            $problems[] = 'steps_once_each';
        }

        foreach (self::LISTS as $one) {
            $known($said[$one] ?? []) || $problems[] = 'step_not_known';
        }

        $known(array_merge([], ...array_values($said['ends'] ?? []))) || $problems[] = 'step_not_known';

        if ($isTold && (($said['starts'] ?? []) === [] || array_filter($said['ends'] ?? []) === [])) {
            $problems[] = 'begin_and_end';
        }

        foreach ($said['agreed'] ?? [] as $one) {
            $isWhole = $one['from'] === Template::WHOLE && $one['to'] === Template::WHOLE;
            $isWhole || ($known([$one['from'], $one['to']]) && $one['from'] !== $one['to']) || $problems[] = 'step_not_known';
            (bccomp((string) $one['hours'], '0', 4) > 0 && bccomp((string) $one['hours'], self::MOST_HOURS, 4) <= 0) || $problems[] = 'time_unfit';
        }

        $pairs = array_map(static fn (array $one): string => $one['from'].'>'.$one['to'], $said['agreed'] ?? []);
        count(array_unique($pairs)) === count($pairs) || $problems[] = 'agreed_twice';

        foreach (array_keys($said['is'] ?? []) as $way) {
            $known(explode('>', (string) $way, 2)) || $problems[] = 'step_not_known';
        }

        return array_values(array_unique($problems));
    }
}
