<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Workforce\Contracts\Playbooks;
use App\Domain\Workforce\Work\PlanStep;
use App\Domain\Workforce\Work\Playbook;

/**
 * The playbooks of `resources/workforce/playbooks.php`: `name, for, words, takes, decides, kind, period, fits, result,
 * version` and the steps of each. They are the same for every office; who does a step is found in the office.
 */
final class WrittenPlaybooks implements Playbooks
{
    /** @var array<string, Playbook>|null */
    private static ?array $all = null;

    public function all(): array
    {
        if (self::$all === null) {
            self::$all = [];

            foreach (require resource_path('workforce/playbooks.php') as $key => $one) {
                $takes = $one['takes'] ?? [];
                self::$all[$key] = new Playbook(
                    $key, $one['version'] ?? 1, self::both($one['name']), self::both($one['for']),
                    ['type' => 'object', 'properties' => array_map(static fn (): array => [], $takes), 'required' => array_keys(array_filter($takes))],
                    array_map(static fn (array $step, string $at): PlanStep => new PlanStep(
                        $at, self::both($step[0]), null, $step['with'] ?? [], $step['after'] ?? [], role: $step[1], risk: PlanCheck::atLeast($step['risk'] ?? 'routine', $step[2]), method: $step[2], mayBeMissing: $step['may_be_missing'] ?? false,
                    ), array_values($one['steps']), array_keys($one['steps'])),
                    self::both($one['result']), $one['fits'] ?? [], $one['words'], $takes, $one['decides'], $one['kind'] ?? null, $one['period'] ?? null,
                );
            }
        }

        return self::$all;
    }

    public function get(string $key): ?Playbook
    {
        return $this->all()[$key] ?? null;
    }

    /** @return array{en: string, ar: string} */
    private static function both(array $words): array
    {
        return ['en' => $words[0], 'ar' => $words[1]];
    }
}
