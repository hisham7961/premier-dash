<?php

declare(strict_types=1);

namespace App\Domain\Ai\Agents;

use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\ToolContext;

/**
 * One runtime specialist: what it is for, what it may touch, and what it owes the reader.
 *
 * Not a development review role. The thirty files under `.claude/agents/` are reviewers worked
 * through one at a time while building this; these are the personas the *running application*
 * answers with, dispatched server-side from the question rather than chosen by the client.
 *
 * ## Why these are not fourteen model calls
 *
 * §15 is explicit that the fourteen specialists "do not require fourteen separate external
 * model calls", and they do not get them. A profile is a **configuration of one call**: the
 * system prompt it carries, the subset of tools it may reach, the model capabilities it
 * demands, the privacy ceiling it cannot exceed, and the turn, time and budget limits it runs
 * under. `TaskClassifier` picks exactly one, deterministically, in PHP, before anything leaves
 * the building. A question costs the same number of model calls as it did before this existed.
 *
 * Writing them as data rather than as fourteen classes is deliberate too: every one of the ten
 * things §15 requires a specialist to declare is a property here, so a profile cannot be added
 * that forgets one, and `AgentRegistryTest` reads the list rather than a hand-kept copy of it.
 *
 * ## The two limits that are ceilings, not settings
 *
 * `sensitivityCeiling` and `tools` only ever narrow. A profile cannot raise the reader's own
 * privacy ceiling (that is computed from the tools their permissions unlock) and cannot grant a
 * tool their permissions do not already allow — `ToolRegistry::definitions()` re-filters by
 * permission after the subset is applied, and `invoke()` re-authorises on every call. A profile
 * is a smaller door into the same room, never a second door.
 */
final class AgentProfile
{
    /**
     * @param  string  $key  stable identifier, in the payload and the execution history
     * @param  string  $label  English name, shown in the Control Center
     * @param  string  $labelAr  Arabic name
     * @param  string  $purpose  one sentence: what this specialist is for
     * @param  list<string>  $tasks  the `TaskClassifier` task keys this profile answers
     * @param  list<string>  $permissions  every one of these is required of the reader
     * @param  list<string>  $tools  the only tool keys it may reach, narrowing the registry
     * @param  list<string>  $capabilities  `AiModel::CAPABILITIES` the model must declare
     * @param  Classification::*  $sensitivityCeiling  the most sensitive data it may be sent
     * @param  int  $maxTurns  tool-calling rounds before it must answer with what it has
     * @param  int  $deadlineSeconds  wall-clock ceiling for the whole answer
     * @param  string  $budgetKind  the budget bucket its spend is counted against
     * @param  string  $outputSchema  the shape its answer takes: see `SCHEMAS`
     * @param  list<string>  $evidence  what it must cite before it may state a figure
     * @param  string  $routingPurpose  the `AiRoutingProfile` purpose it routes through
     * @param  string  $instructions  appended to the base system prompt, in place of a persona class
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $labelAr,
        public readonly string $purpose,
        public readonly array $tasks,
        public readonly array $permissions,
        public readonly array $tools,
        public readonly array $capabilities,
        public readonly string $sensitivityCeiling,
        public readonly int $maxTurns,
        public readonly int $deadlineSeconds,
        public readonly string $budgetKind,
        public readonly string $outputSchema,
        public readonly array $evidence,
        public readonly string $routingPurpose,
        public readonly string $instructions,
    ) {}

    /** The answer shapes a specialist may be asked for. */
    public const SCHEMAS = ['prose', 'table', 'ranking', 'report', 'verdict', 'checklist'];

    /** Whether this reader holds every permission the profile requires. */
    public function permits(ToolContext $context): bool
    {
        foreach ($this->permissions as $permission) {
            if (! $context->user->hasPermission($permission)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The ceiling this answer actually runs under: the stricter of the profile's and the
     * reader's.
     *
     * The reader's comes from the tools their permissions unlock and is the one that may not be
     * exceeded; the profile's may only pull it down further. A Statistics specialist declares
     * `internal` because a distribution needs no names, so it is sent none even for an owner
     * whose permissions would have allowed it.
     *
     * @param  Classification::*  $readerCeiling
     * @return Classification::*
     */
    public function ceilingWith(string $readerCeiling): string
    {
        return Classification::exceeds($readerCeiling, $this->sensitivityCeiling)
            ? $this->sensitivityCeiling
            : $readerCeiling;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'label_ar' => $this->labelAr,
            'purpose' => $this->purpose,
            'tasks' => $this->tasks,
            'permissions' => $this->permissions,
            'tools' => $this->tools,
            'capabilities' => $this->capabilities,
            'sensitivity_ceiling' => $this->sensitivityCeiling,
            'max_turns' => $this->maxTurns,
            'deadline_seconds' => $this->deadlineSeconds,
            'budget_kind' => $this->budgetKind,
            'output_schema' => $this->outputSchema,
            'evidence' => $this->evidence,
            'routing_purpose' => $this->routingPurpose,
        ];
    }
}
