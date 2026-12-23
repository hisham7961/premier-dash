<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Access\Permissions;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\RuleExpression;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use App\Models\WhatIfScenario;
use App\Models\WhatIfScenarioRun;
use Illuminate\Support\Collection;

/**
 * Keeping what a scenario was answered from, and saying whether it can be answered again.
 *
 * Asking a question twice and getting the same number is what makes the number worth anything a year
 * later. So a run keeps the question, the rule versions with what they said, and every figure and
 * recorded fact it read. Reproducing it feeds those back through the same code and compares digests:
 * equal, or not equal and said so.
 */
final class ScenarioRuns
{
    /** How a run names a company whose books it read, beside the permissions it needed. */
    private const COMPANY = 'company:';

    /**
     * How much an answer says, as a number. Raised whenever one comes to say more or to say it
     * otherwise: a run kept under an earlier one can be worked out again, and cannot be compared with
     * what comes out to the last character.
     */
    private const ANSWERED_AS = 2;

    /** The permissions an answer's figures depend on. */
    private const GRANTS = [
        Permissions::FINANCE_VIEW,
        Permissions::FINANCE_VIEW_PROFIT,
        Permissions::FINANCE_VIEW_EXPENSES,
        Permissions::FINANCE_VIEW_SIMULATIONS,
        Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
        Permissions::TAX_VIEW_EXPOSURE,
        Permissions::REPORTS_VIEW_COMBINED,
    ];

    /**
     * Every rule that governed is kept, so that the run can be worked out again from the same set.
     * The ones the answer actually read are named apart: they are what it rested on.
     *
     * @param  array<string, mixed>  $rules  as `GoverningRules::kept()` gives them
     * @param  list<LegalRuleVersion>  $consulted
     * @param  array<string, mixed>  $readings  as `ScenarioRecord::all()` gives them
     * @param  array<string, mixed>  $answer
     */
    public function keep(WhatIfScenario $scenario, User $runner, array $rules, array $consulted, array $readings, array $answer): WhatIfScenarioRun
    {
        $rules['consulted'] = array_map(static fn (LegalRuleVersion $version): int => (int) $version->id, $consulted);
        sort($rules['consulted']);
        $rules['answered_as'] = self::ANSWERED_AS;

        $question = self::questionOf($scenario);
        $grants = [...self::grantsOf($runner), ...self::booksBehind($question, $readings)];
        $digest = self::digestOf($answer);
        $fingerprint = self::digestOf([$question, $rules, $readings, $grants, $digest]);
        $now = now();

        /** @var WhatIfScenarioRun $run */
        $run = WhatIfScenarioRun::query()->firstOrCreate(
            ['what_if_scenario_id' => $scenario->id, 'user_id' => $runner->id, 'fingerprint' => $fingerprint],
            [
                'question' => $question,
                'rules' => $rules,
                'readings' => $readings,
                'grants' => $grants,
                'answer_digest' => $digest,
                'first_ran_at' => $now,
                'last_ran_at' => $now,
            ],
        );

        if (! $run->wasRecentlyCreated) {
            $run->forceFill(['last_ran_at' => $now, 'times' => $run->times + 1])->save();
        }

        return $run;
    }

    /** @return Collection<int, WhatIfScenarioRun> */
    public function of(WhatIfScenario $scenario, User $runner): Collection
    {
        return WhatIfScenarioRun::query()
            ->where('what_if_scenario_id', $scenario->id)
            ->where('user_id', $runner->id)
            ->orderByDesc('last_ran_at')
            ->limit(50)
            ->get();
    }

    /**
     * One of this reader's own runs, or null.
     *
     * A run about an entity the reader no longer reaches is not found, like the entity itself. Its
     * question is asked and not the scenario's, which may have been changed since.
     */
    public function find(WhatIfScenario $scenario, int $id, User $runner): ?WhatIfScenarioRun
    {
        $run = WhatIfScenarioRun::query()->where('what_if_scenario_id', $scenario->id)->find($id);

        if (! $run instanceof WhatIfScenarioRun || ! $run->belongsToRunner($runner)) {
            return null;
        }

        $named = self::entitiesNamedIn($run->question);

        return LegalEntity::query()->whereKey($named)->count() === count($named) ? $run : null;
    }

    /**
     * What stands in the way of working a run out again, for this reader, today.
     *
     * @return list<array{code: string, en: string, ar: string}>
     */
    public function problemsWith(WhatIfScenarioRun $run, User $runner): array
    {
        $problems = (new RecordedRules($run->rules))->problems();
        $books = array_filter($run->grants, static fn (string $grant): bool => str_starts_with($grant, self::COMPANY));
        $companies = array_values(array_map(static fn (string $grant): int => (int) substr($grant, strlen(self::COMPANY)), $books));

        // The figures are in the run, so nothing further on would ask whose they are.
        if (array_diff($run->grants, $books, self::grantsOf($runner)) !== [] || EntityBooks::whyNotReadable($companies) !== null) {
            $problems[] = [
                'code' => 'this_run_rested_on_figures_you_may_no_longer_see',
                'en' => 'This run was answered from figures you had permission to see then and do not now.',
                'ar' => 'أُجيب هذا التشغيل من أرقام كان يحقّ لك الاطلاع عليها حينها ولم يعد كذلك الآن.',
            ];
        }

        return $problems;
    }

    /**
     * Whether a run came to the same answer, to the last character, when it was worked out again.
     * Null where it was kept before answers said as much as they do now, so the two differ for a
     * reason that is neither the rules nor the figures.
     *
     * @param  array<string, mixed>  $answer  as it came out this time
     */
    public function cameToTheSame(WhatIfScenarioRun $run, ScenarioRecord $record, array $answer): ?bool
    {
        if (($run->rules['answered_as'] ?? 1) !== self::ANSWERED_AS) {
            return null;
        }

        return $record->strayed() === [] && hash_equals((string) $run->answer_digest, self::digestOf($answer));
    }

    /** @return array<string, mixed> */
    public function present(WhatIfScenarioRun $run): array
    {
        $versions = $run->rules['versions'] ?? [];
        $consulted = $run->rules['consulted'] ?? array_column($versions, 'id');

        return [
            'id' => (int) $run->id,
            'first_ran_at' => $run->first_ran_at?->toJSON(),
            'last_ran_at' => $run->last_ran_at?->toJSON(),
            'times' => $run->times,
            'as_of' => $run->question['legal_definition']['as_of'] ?? null,
            'rule_versions' => array_map(
                static fn (array $kept): array => array_diff_key($kept, ['digest' => true]),
                array_values(array_filter($versions, static fn (array $kept): bool => in_array($kept['id'], $consulted, true))),
            ),
            'answer_digest' => $run->answer_digest,
        ];
    }

    /**
     * The scenario's own words, as they stood.
     *
     * @return array<string, mixed>
     */
    public static function questionOf(WhatIfScenario $scenario): array
    {
        return [
            'scenario_type' => (string) $scenario->legal_scenario_type,
            'legal_definition' => is_array($scenario->legal_definition) ? $scenario->legal_definition : [],
            'legal_definition_version' => (int) $scenario->legal_definition_version,
            'legal_entity_id' => $scenario->legal_entity_id === null ? null : (int) $scenario->legal_entity_id,
            'definition' => is_array($scenario->definition) ? $scenario->definition : [],
        ];
    }

    /** @return list<string> */
    public static function grantsOf(User $reader): array
    {
        return array_values(array_filter(self::GRANTS, static fn (string $key): bool => $reader->hasPermission($key)));
    }

    /**
     * The companies whose books the answer was read out of: every company of an entity, or none where
     * the reader did not hold them all and was given no figure of it; and those it was read out of
     * because they were the ones in view.
     *
     * @param  array<string, mixed>  $question
     * @param  array<string, mixed>  $readings
     * @return list<string>
     */
    private static function booksBehind(array $question, array $readings): array
    {
        $read = [];

        foreach (array_keys($readings) as $name) {
            if (str_starts_with((string) $name, 'baseline|')) {
                $read = [...$read, ...array_map(intval(...), explode(',', explode('|', (string) $name)[1]))];
            }
        }

        foreach (LegalEntity::query()->whereKey(self::entitiesNamedIn($question))->orderBy('id')->get() as $entity) {
            $companies = EntityBooks::verifiedCompanies($entity);
            $read = EntityBooks::whyNotReadable($companies) === null ? [...$read, ...$companies] : $read;
        }

        sort($read);

        return array_map(static fn (int $company): string => self::COMPANY.$company, array_values(array_unique($read)));
    }

    /**
     * The entity a question is about and any it names besides, such as both sides of a move.
     *
     * @param  array<string, mixed>  $question
     * @return list<int>
     */
    private static function entitiesNamedIn(array $question): array
    {
        $fields = [...($question['legal_definition'] ?? []), 'legal_entity_id' => $question['legal_entity_id'] ?? null];
        $named = array_filter($fields, static fn (mixed $value, string $field): bool => str_ends_with($field, 'legal_entity_id') && $value !== null && $value !== '', ARRAY_FILTER_USE_BOTH);

        return array_values(array_unique(array_map(intval(...), $named)));
    }

    /**
     * One answer, or one set of readings, as a string two of them can be compared by.
     *
     * @param  array<array-key, mixed>  $content
     */
    public static function digestOf(array $content): string
    {
        // Through JSON first, so that a figure still in hand and one read back from a column are the
        // same text; then with its keys sorted, because the column does not keep their order.
        return RuleExpression::digest(json_decode((string) json_encode($content), true));
    }
}
