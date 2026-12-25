<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Work\Methods;
use App\Domain\Workforce\Work\PlanStep;
use App\Models\WorkforceOrder;

/**
 * Whether steps can be a plan at all, whoever proposed them: a playbook, a person or a model. It names what is wrong and
 * mends nothing.
 */
final readonly class PlanCheck
{
    /** As many steps may stand one behind the other. */
    private const LONGEST = 6;

    public function __construct(private SkillCatalogue $skills) {}

    /**
     * @param  list<PlanStep>  $steps
     * @return list<string>
     */
    public function problems(array $steps): array
    {
        $keys = array_map(static fn (PlanStep $one): string => $one->key, $steps);
        $same = array_map(static fn (PlanStep $one): string => (string) json_encode([$one->method, $one->skill, $one->input, $one->deployment ?? $one->role]), $steps);
        $lengths = self::lengths($steps);

        return array_keys(array_filter([
            'plan_has_no_steps' => $steps === [],
            'plan_has_too_many_steps' => count($steps) > (int) config('premier.workforce.ceilings.children'),
            'a_step_stands_twice' => count(array_unique($keys)) !== count($keys) || count(array_unique($same)) !== count($same),
            'a_step_has_no_name' => array_any($steps, static fn (PlanStep $one): bool => preg_match('/^[a-z][a-z0-9_]{0,59}$/D', $one->key) !== 1 || trim($one->title['en'] ?? '') === '' || trim($one->title['ar'] ?? '') === '' || mb_strlen($one->title['en'].$one->title['ar']) > 400),
            'a_step_waits_for_what_is_not_there' => array_any($steps, static fn (PlanStep $one): bool => array_diff($one->after, $keys) !== []),
            'plan_goes_in_a_circle' => $lengths === null,
            'plan_is_too_long' => $lengths !== null && $lengths !== [] && max($lengths) > self::LONGEST,
            'a_step_has_no_way_to_be_done' => array_any($steps, fn (PlanStep $one): bool => ($one->method === null) === ($one->skill === null)
                || ($one->method !== null && (($method = Methods::all()[$one->method] ?? null) === null || $method->steps === [])) || ($one->skill !== null && $this->skills->get($one->skill) === null)),
            'a_step_names_no_known_role' => array_any($steps, static fn (PlanStep $one): bool => $one->role !== null && TemplateCatalogue::get($one->role) === null),
            'risk_not_known' => array_any($steps, static fn (PlanStep $one): bool => ! in_array($one->risk, WorkforceOrder::RISKS, true)),
            'risk_is_put_too_low' => array_any($steps, static fn (PlanStep $one): bool => in_array($one->risk, WorkforceOrder::RISKS, true) && self::atLeast($one->risk, $one->method) !== $one->risk),
        ]));
    }

    /** What somebody says of the risk of a step, and never less than its kind of work has. */
    public static function atLeast(string $said, ?string $method): string
    {
        $least = Methods::all()[$method ?? '']->risk ?? 'routine';
        $at = array_flip(WorkforceOrder::RISKS);

        return ($at[$least] ?? 0) > ($at[$said] ?? PHP_INT_MAX) ? $least : $said;
    }

    /**
     * How many stand before each step, itself among them. Null: it goes in a circle.
     *
     * @param  list<PlanStep>  $steps
     * @return array<string, int>|null
     */
    public static function lengths(array $steps): ?array
    {
        $after = array_column(array_map(static fn (PlanStep $one): array => [$one->key, $one->after], $steps), 1, 0);
        $length = [];

        for ($round = 0; $round <= count($after) && count($length) < count($after); $round++) {
            foreach ($after as $key => $before) {
                $before = array_intersect($before, array_keys($after));
                array_diff($before, array_keys($length)) === [] && $length[$key] = 1 + max([0, ...array_map(static fn (string $one): int => $length[$one], $before)]);
            }
        }

        return count($length) === count($after) ? $length : null;
    }

    /**
     * The steps so that each stands behind what it waits for.
     *
     * @param  list<PlanStep>  $steps
     * @return list<PlanStep>
     */
    public static function inOrder(array $steps): array
    {
        $length = self::lengths($steps) ?? [];
        usort($steps, static fn (PlanStep $one, PlanStep $other): int => ($length[$one->key] ?? 0) <=> ($length[$other->key] ?? 0));

        return $steps;
    }

    /**
     * What each step rests on, what stands before it included. The same in another version, and what it gave still fits.
     *
     * @param  list<PlanStep>  $steps
     * @return array<string, string>
     */
    public static function digests(array $steps): array
    {
        $digests = [];

        foreach (self::inOrder($steps) as $one) {
            $before = array_map(static fn (string $key): string => $digests[$key] ?? $key, $one->after);
            sort($before);
            $digests[$one->key] = hash('sha256', $one->digest().implode('|', $before));
        }

        return $digests;
    }
}
