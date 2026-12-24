<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Feasibility\InvalidProjectPlan;
use App\Domain\Intelligence\Feasibility\ProjectPlan;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Models\StrategyDecisionVersion;
use App\Models\StrategyEvidence;
use App\Models\User;
use Illuminate\Support\Str;

/** Turns what somebody wrote into the content of a version, with the option that changes nothing always in it. */
final readonly class DecisionWriting
{
    public const MOST_OPTIONS = 6;

    private const AS_WRITTEN = ['question', 'scope', 'baseline', 'weights', 'weights_because', 'because', 'chosen', 'holds_until'];

    public function __construct(private EvidenceDesk $evidence, private Measures $measures) {}

    /**
     * @param  array<string, mixed>  $given  only what is to change
     * @param  User|null  $by  nobody where a part of the center brought the options
     * @return array{0: array<string, mixed>, 1: list<string>}
     *
     * @throws InvalidProjectPlan
     */
    public function content(Knowledge $who, StrategyDecisionVersion $version, array $given, string $language, ?User $by): array
    {
        $company = (int) $who->company->id;
        $content = array_intersect_key($given, array_flip(self::AS_WRITTEN));
        $problems = [];

        // Whoever is not shown a part of it would wipe that part away by writing the rest again.
        if ($by !== null && ((isset($given['options']) && self::hidesMoney($version->options, $by, $company)) || (isset($given['measure']) && $version->measure !== null && ! Packet::mayRead($by, $company, $version->measure['needs'])))) {
            return [[], ['part_not_shown']];
        }

        if (isset($given['options'])) {
            [$content['options'], $problems] = self::options($who, $given['options'], $language, $by);
        }

        if (isset($given['assumptions'])) {
            $content['assumptions'] = self::assumptions($given['assumptions']);

            if (array_any($content['assumptions'], static fn (array $one): bool => $one['basis'] !== 'assumed' && $one['evidence_ids'] === [] && $one['source'] === null)) {
                $problems[] = 'basis_needs_a_source';
            }
        }

        if (isset($given['weights'])) {
            if (array_diff(array_keys($given['weights']), Criteria::ALL) !== []) {
                $problems[] = 'criterion_is_not_known';
            }

            if ($given['weights'] !== [] && trim((string) ($given['weights_because'] ?? $version->weights_because)) === '') {
                $problems[] = 'weights_need_a_reason';
            }

            $content['weights'] = array_map(strval(...), $given['weights']);
        }

        if (array_key_exists('responsible_id', $given)) {
            $responsible = $given['responsible_id'] === null ? null : User::query()->where('is_active', true)->find($given['responsible_id']);
            $content['responsible_id'] = $responsible?->id;

            if ($given['responsible_id'] !== null && ($responsible === null || ! CompanyAuthority::holdsForEntity($responsible, Permissions::STRATEGY_VIEW, $company))) {
                $problems[] = 'responsible_may_not_see_it';
            }
        }

        if ($by !== null && array_key_exists('measure', $given)) {
            [$content['measure'], $its] = $given['measure'] === null ? [null, []] : $this->measures->plan($who, $given['measure'], $by);
            array_push($problems, ...$its);
        }

        $ids = PacketMaker::evidenceIdsOf((new StrategyDecisionVersion)->forceFill(['options' => $content['options'] ?? [], 'assumptions' => $content['assumptions'] ?? []]));

        $here = $ids === [] ? 0 : ($by === null ? StrategyEvidence::query()->whateverItNeeds()->where('legal_entity_id', $company)->whereKey($ids)->count() : $this->evidence->among($who->company, $ids, $by)->rows->count());

        if ($here !== count($ids)) {
            $problems[] = 'evidence_is_not_here';
        }

        return [$content, array_values(array_unique($problems))];
    }

    /** @param  list<array<string, mixed>>  $options */
    public static function hidesMoney(array $options, User $reader, int $company): bool
    {
        return array_any($options, static fn (array $one): bool => isset($one['cost']) || isset($one['project'])) && ! CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_VIEW_FINANCE, $company);
    }

    /**
     * @param  list<array<string, mixed>>  $given
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    private static function options(Knowledge $who, array $given, string $language, ?User $by): array
    {
        $goals = array_map(static fn (Statement $one): string => $one->key, $who->goals());
        $problems = $options = $taken = [];
        $nothing = null;

        foreach (array_values($given) as $one) {
            $isNothing = (bool) ($one['is_nothing'] ?? false) || ($one['key'] ?? null) === StrategyDecisionVersion::NOTHING;

            if ($isNothing) {
                $nothing = ['key' => StrategyDecisionVersion::NOTHING, 'name' => $one['name'] ?? null, 'what' => $one['what'] ?? null, 'is_nothing' => true];

                continue;
            }

            $key = $one['key'] ?? null;

            if ($key === null || isset($taken[$key])) {
                $key = 'o'.Str::lower(Str::random(10));
            }

            $taken[$key] = true;

            if (array_diff($one['serves'] ?? [], $goals) !== []) {
                $problems[] = 'goal_is_not_known';
            }

            if (isset($one['project'])) {
                ProjectPlan::of($one['project']);
            }

            $options[] = array_filter([
                'key' => $key, 'name' => $one['name'], 'what' => $one['what'] ?? null, 'is_nothing' => false,
                'countries' => array_values(array_unique($one['countries'] ?? [])), 'serves' => array_values(array_unique($one['serves'] ?? [])),
                'ability' => $one['ability'] ?? null, 'reaction' => $one['reaction'] ?? null,
                'risks' => array_values($one['risks'] ?? []), 'levers' => array_values(array_map(static fn (array $lever): array => ['lever' => $lever['lever'], 'percent' => (string) $lever['percent']], $one['levers'] ?? [])),
                'cost' => isset($one['cost']) ? [...$one['cost'], 'amount' => (string) $one['cost']['amount']] : null, 'project' => $one['project'] ?? null,
                'evidence_ids' => array_values(array_map(intval(...), $one['evidence_ids'] ?? [])),
            ], static fn (mixed $value): bool => $value !== null);
        }

        if ($by !== null && self::hidesMoney($options, $by, (int) $who->company->id)) {
            $problems[] = 'money_is_not_open_to_you';
        }

        $nothing ??= ['key' => StrategyDecisionVersion::NOTHING, 'name' => null, 'what' => null, 'is_nothing' => true];
        $nothing['name'] ??= (string) __('strategy_board.leave_it', [], $language);

        return [[$nothing, ...$options], $problems];
    }

    /**
     * @param  list<array<string, mixed>>  $given
     * @return list<array<string, mixed>>
     */
    private static function assumptions(array $given): array
    {
        return array_values(array_map(static fn (array $one, int $at): array => [
            'key' => 'a'.($at + 1), 'text' => $one['text'], 'basis' => $one['basis'], 'source' => $one['source'] ?? null, 'evidence_ids' => array_values(array_map(intval(...), $one['evidence_ids'] ?? [])),
        ], $given, array_keys(array_values($given))));
    }

    /** @return list<string> what a version still lacks before the board can be asked about it */
    public static function notReadyForTheBoard(StrategyDecisionVersion $version): array
    {
        $others = array_filter($version->options, static fn (array $one): bool => ! ($one['is_nothing'] ?? false));

        return $others === [] ? ['no_option_to_weigh'] : [];
    }

    /** @return list<string> what it still lacks before somebody can say yes to it */
    public static function notReadyForApproval(StrategyDecisionVersion $version, string $today): array
    {
        return array_values(array_filter([
            match (true) {
                DecisionDesk::sits($version) => 'the_board_is_sitting',
                $version->sessionHeard() === null => 'the_board_was_not_heard',
                default => null,
            },
            $version->chosen === null || ! in_array($version->chosen, array_column($version->options, 'key'), true) ? 'nothing_is_chosen' : null,
            trim((string) $version->because) === '' ? 'no_reason_for_the_choice' : null,
            $version->responsible_id === null ? 'nobody_is_responsible' : (Holder::may($version->responsible, $version->decision()->whateverItNeeds()->firstOrFail()) ? null : 'responsible_may_not_see_it'),
            $version->holds_until === null ? 'no_day_it_holds_until' : null,
            $version->holds_until !== null && $version->holds_until->toDateString() < $today ? 'the_day_has_gone' : null,
            $version->measure === null ? 'nothing_it_is_judged_by' : null,
            // What is known already is no expectation.
            $version->measure !== null && $version->measure['to'] < $today ? 'its_days_have_gone' : null,
        ]));
    }

    /** @return list<StrategyEvidence> */
    public static function evidenceOf(StrategyDecisionVersion $version): array
    {
        return StrategyEvidence::query()->whateverItNeeds()->where('legal_entity_id', $version->legal_entity_id)->whereKey(PacketMaker::evidenceIdsOf($version))->get()->all();
    }
}
