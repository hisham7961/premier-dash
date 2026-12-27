<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf;

use App\Models\User;
use App\Models\WhatIfScenario;
use Illuminate\Support\Collection;

/**
 * Saving, finding, editing and removing a supposition. V3 §36's library.
 *
 * Two rules decide everything here, and both are borrowed from `SavedAnalysis`, which solved the
 * same problem for saved questions a milestone earlier:
 *
 * **Visible is not the same as owned.** A reader may run their own scenarios and any that somebody
 * chose to share; only the author may rename, redefine, share or delete one. Running a shared
 * scenario resolves every company and every guard against the reader running it, so sharing shares
 * the supposition and never the money.
 *
 * **A name is a slot.** Saving again under a name the author has used overwrites that scenario
 * rather than accumulating a second copy, because the alternative is a library of "margin test",
 * "margin test 2" and "margin test final" that nobody can tell apart a month later.
 */
final class ScenarioLibrary
{
    /** More than this in one comparison and the answer is a wall rather than a comparison. */
    public const COMPARISON_LIMIT = 5;

    /**
     * Whether a name is taken by a question of the other kind.
     *
     * The legal simulator and the models of the business keep their scenarios in the same table, and a
     * name is one slot across all. Saving a financial supposition over a legal one would change what an approved plan says
     * without touching the approval, so the name is refused and nothing is overwritten.
     */
    public function nameIsTaken(User $author, string $name): bool
    {
        return WhatIfScenario::query()
            ->where('user_id', $author->id)
            ->where('name', $name)
            ->where(static fn ($other) => $other->whereNotNull('legal_scenario_type')->orWhereNotNull('model'))
            ->exists();
    }

    public function save(
        User $author,
        string $name,
        ?string $description,
        bool $shared,
        ScenarioDefinition $definition,
    ): WhatIfScenario {
        return WhatIfScenario::query()->updateOrCreate(
            ['user_id' => $author->id, 'name' => $name],
            [
                'description' => $description,
                'definition' => $definition->toArray(),
                'definition_version' => WhatIfScenario::DEFINITION_VERSION,
                'shared' => $shared,
            ],
        )->fresh(['user:id,name']) ?? throw new \RuntimeException('the scenario vanished as it was saved');
    }

    /**
     * Everything this reader may run: their own first, then what others shared.
     *
     * @return Collection<int, WhatIfScenario>
     */
    public function all(User $reader): Collection
    {
        return WhatIfScenario::query()
            ->with(['user:id,name'])
            // A legal question is opened where its legal half can be read, and one of a model where its companies are.
            ->whereNull('legal_scenario_type')->whereNull('model')
            ->where(fn ($query) => $query->where('user_id', $reader->id)->orWhere('shared', true))
            ->orderByRaw('(user_id = ?) desc', [$reader->id])
            ->orderByDesc('updated_at')
            ->get();
    }

    /** One scenario this reader may run, or null — a scenario they may not see is not found. */
    public function find(int $id, User $reader): ?WhatIfScenario
    {
        $scenario = WhatIfScenario::query()->with(['user:id,name'])->whereNull('legal_scenario_type')->whereNull('model')->find($id);

        return $scenario !== null && $scenario->isVisibleTo($reader) ? $scenario : null;
    }

    /**
     * Several at once, in the order asked for, skipping any this reader may not run.
     *
     * @param  array<int, int>  $ids
     * @return array<int, WhatIfScenario>
     */
    public function findMany(array $ids, User $reader): array
    {
        $found = WhatIfScenario::query()
            ->with(['user:id,name'])
            ->whereNull('legal_scenario_type')->whereNull('model')
            ->whereIn('id', $ids)
            ->get()
            ->filter(static fn (WhatIfScenario $s): bool => $s->isVisibleTo($reader))
            ->keyBy('id');

        $ordered = [];

        foreach ($ids as $id) {
            if ($found->has($id)) {
                $ordered[] = $found->get($id);
            }
        }

        return $ordered;
    }

    /**
     * Change what a scenario supposes. Only the author may, and only what is passed changes.
     *
     * Unlike a cash planning assumption, whose amount is frozen the moment somebody approves it,
     * a scenario is nobody's approval — it is a question with no authority attached — so editing it
     * in place is the right behaviour rather than a withdrawal and a new row.
     *
     * @param  array<string, mixed>  $changes
     */
    public function update(WhatIfScenario $scenario, User $author, array $changes): ?WhatIfScenario
    {
        if (! $scenario->isOwnedBy($author)) {
            return null;
        }

        if (($changes['definition'] ?? null) instanceof ScenarioDefinition) {
            $changes['definition'] = $changes['definition']->toArray();
            $changes['definition_version'] = WhatIfScenario::DEFINITION_VERSION;
        }

        $scenario->fill($changes)->save();

        return $scenario->fresh(['user:id,name']);
    }

    public function forget(WhatIfScenario $scenario, User $author): bool
    {
        if (! $scenario->isOwnedBy($author)) {
            return false;
        }

        return (bool) $scenario->delete();
    }

    /** Record that somebody ran it, so a library can be sorted by what is actually used. */
    public function markRun(WhatIfScenario $scenario): void
    {
        $scenario->forceFill(['last_run_at' => now()])->saveQuietly();
    }

    /**
     * One scenario as the API publishes it: the question, its state, and who wrote it.
     *
     * No figure from a run is in here. A saved row holds a supposition and the answer is computed
     * for whoever asks, which is the whole of why sharing one is safe.
     *
     * @return array<string, mixed>
     */
    public function present(WhatIfScenario $scenario, User $reader): array
    {
        $definition = ScenarioDefinition::fromRow((array) $scenario->definition);

        return [
            'id' => $scenario->id,
            'name' => $scenario->name,
            'description' => $scenario->description,
            'shared' => $scenario->shared,
            'is_mine' => $scenario->isOwnedBy($reader),
            'may_edit' => $scenario->isOwnedBy($reader),
            'author' => $scenario->user?->name,
            'definition' => $definition,
            'definition_version' => $scenario->definition_version,
            'last_run_at' => $scenario->last_run_at?->toIso8601String(),
            'updated_at' => $scenario->updated_at?->toIso8601String(),
        ];
    }
}
