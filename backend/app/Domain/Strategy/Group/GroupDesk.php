<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Models\LegalEntity;
use App\Models\StrategyCapitalOption;
use App\Models\StrategyGroupView;
use App\Models\StrategyGroupViewMember;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Records of several companies: a choice of them, a comparison, a scenario, a work they would do together.
 *
 * The companies of a record never change, because what was written while one of them was in it would be read by
 * whoever holds the rest. Other companies are another record. Each state of it is kept.
 */
final readonly class GroupDesk
{
    private const MOVES = [
        StrategyGroupView::SELECTION => ['kept' => ['set_aside'], 'set_aside' => ['kept']],
        StrategyGroupView::COMPARISON => ['draft' => ['proposed', 'set_aside'], 'proposed' => ['draft', 'set_aside'], 'set_aside' => ['draft']],
        StrategyGroupView::SCENARIO => ['draft' => ['set_aside'], 'set_aside' => ['draft']],
        StrategyGroupView::COLLABORATION => [
            'idea' => ['under_review', 'set_aside'], 'under_review' => ['idea', 'agreed', 'set_aside'], 'agreed' => ['under_review', 'running', 'set_aside'],
            'running' => ['under_review', 'ended'], 'ended' => [], 'set_aside' => ['idea'],
        ],
    ];

    /** Two companies do something together from here on, so the limits between them come first. */
    private const TOGETHER = ['agreed', 'running'];

    /** What was agreed or is over is not written over. It goes back to review first. */
    private const HOLDS = ['agreed', 'running', 'ended', 'proposed', 'set_aside'];

    public function __construct(private AuditLogger $audit, private Comparison $comparison, private BetweenThem $between) {}

    /**
     * @param  Collection<int, LegalEntity>  $companies  of the record: in view, and more than one
     * @param  array<string, mixed>  $content
     * @return array{0: StrategyGroupView|null, 1: list<string>}
     */
    public function open(string $kind, Collection $companies, string $name, string $language, array $content, User $by, ?string $requestKey = null): array
    {
        $problems = $this->whyNot($kind, $companies, $content);

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($kind, $companies, $name, $language, $content, $by, $requestKey): array {
            $of = ['created_by' => $by->id, 'request_key' => $requestKey];

            // The key is asked for before the record is written: until its companies stand beside it nobody finds it.
            if ($requestKey !== null) {
                DB::statement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['strategy_group_views:'.$by->id.':'.$requestKey]);
                $is = StrategyGroupView::query()->where($of)->first();

                if ($is !== null) {
                    return [$is, []];
                }

                if (StrategyGroupView::query()->withoutGlobalScopes()->where($of)->exists()) {
                    return [null, ['written_already']];
                }
            }

            $record = StrategyGroupView::query()->create([
                ...$of, 'kind' => $kind, 'name' => $name, 'language' => $language, 'state' => StrategyGroupView::BEGINS[$kind], 'version' => 1, 'content' => $content,
                'companies_count' => $companies->count(), 'needs' => self::needs($kind),
            ]);

            foreach ($companies->values() as $at => $company) {
                StrategyGroupViewMember::query()->create(['strategy_group_view_id' => $record->id, 'legal_entity_id' => $company->id, 'position' => $at + 1]);
            }

            $this->keep($record, null, $by, 'strategy.group.written');

            return [$record->refresh(), []];
        });
    }

    /**
     * @param  array<string, mixed>  $content
     * @return list<string>
     */
    public function change(StrategyGroupView $record, string $name, string $language, array $content, ?string $because, int $version, User $by): array
    {
        $problems = $this->whyNot($record->kind, self::companiesOf($record), $content);

        return $problems !== [] ? $problems : DB::transaction(function () use ($record, $name, $language, $content, $because, $version, $by): array {
            $held = StrategyGroupView::query()->lockForUpdate()->findOrFail($record->id);

            if ($held->version !== $version) {
                return ['changed_meanwhile'];
            }

            if (in_array($held->state, self::HOLDS, true)) {
                return ['holds_as_it_is'];
            }

            // The order of keys in the database is its own, so only what they hold is compared.
            if ($held->name === $name && $held->language === $language && array_diff_key($held->content, ['proposal' => 1]) == $content) {
                return ['nothing_changes'];
            }

            $held->forceFill(['name' => $name, 'language' => $language, 'content' => $content, 'version' => $version + 1, 'updated_by' => $by->id])->save();
            $this->keep($held, $because, $by, 'strategy.group.changed');

            return [];
        });
    }

    /**
     * @param  string|null  $despite  why it goes on although the law between the two was not looked into to the end
     * @return list<string>
     */
    public function move(StrategyGroupView $record, string $to, ?string $because, ?string $despite, int $version, User $by): array
    {
        $companies = self::companiesOf($record);
        // Read before the row is held: the law is asked for long enough to keep others waiting.
        $law = $record->kind === StrategyGroupView::COLLABORATION && in_array($to, self::TOGETHER, true) ? $this->whatTheLawSays($companies, $despite) : [];

        return DB::transaction(function () use ($record, $companies, $law, $to, $because, $despite, $version, $by): array {
            $held = StrategyGroupView::query()->lockForUpdate()->findOrFail($record->id);

            if ($held->state === $to) {
                return [];
            }

            if ($held->version !== $version) {
                return ['changed_meanwhile'];
            }

            if (! in_array($to, self::MOVES[$held->kind][$held->state] ?? [], true)) {
                return ['not_from_here'];
            }

            if ($law !== []) {
                return $law;
            }

            $content = $held->content;
            $needs = $held->needs;

            if ($to === StrategyGroupView::PROPOSED) {
                [$proposal, $rests] = $this->comparison->proposal($held, $companies, $by);

                if ($proposal['order'] === []) {
                    return ['nothing_to_propose'];
                }

                $content['proposal'] = $proposal;
                $needs = array_values(array_unique([...$needs, ...$rests]));
            }

            $held->forceFill(['state' => $to, 'content' => $content, 'needs' => $needs, 'version' => $version + 1, 'updated_by' => $by->id])->save();
            $this->keep($held, trim($because.($despite === null ? '' : "\n".$despite)) ?: null, $by, 'strategy.group.'.$to);

            return [];
        });
    }

    /** @return list<string> the states it may go to from here */
    public static function next(StrategyGroupView $record): array
    {
        return self::MOVES[$record->kind][$record->state] ?? [];
    }

    public static function mayBeWritten(StrategyGroupView $record): bool
    {
        return ! in_array($record->state, self::HOLDS, true);
    }

    /** @return Collection<int, LegalEntity> */
    public static function companiesOf(StrategyGroupView $record): Collection
    {
        return LegalEntity::query()->whereKey($record->members()->pluck('legal_entity_id'))->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, LegalEntity>  $companies
     * @return list<string>
     */
    private function whatTheLawSays(Collection $companies, ?string $despite): array
    {
        $states = array_map(static fn (array $pair): string => $pair['standing']->state, $this->between->all($companies));

        return match (true) {
            in_array(LegalStanding::BLOCKED, $states, true) => ['law_stands_in_the_way'],
            // Whoever may not read it would go past something they were not told of.
            in_array(LegalStanding::NOT_PERMITTED, $states, true) => ['law_has_to_be_read'],
            array_unique($states) === [LegalStanding::CLEAR] => [],
            trim((string) $despite) === '' => ['law_is_not_settled'],
            default => [],
        };
    }

    /**
     * @param  Collection<int, LegalEntity>  $companies
     * @param  array<string, mixed>  $content
     * @return list<string>
     */
    private function whyNot(string $kind, Collection $companies, array $content): array
    {
        $ids = $companies->modelKeys();
        $options = array_values(array_unique([...$content['option_ids'] ?? [], ...array_column($content['choices'] ?? [], 'option_id')]));
        $sides = [...array_column($content['sides'] ?? [], 'company_id'), ...array_column($content['dealings'] ?? [], 'from'), ...array_column($content['dealings'] ?? [], 'to')];

        return match (true) {
            count($ids) < 2 => ['name_two_companies'],
            array_diff($sides, $ids) !== [] => ['unknown_company'],
            array_filter($content['dealings'] ?? [], static fn (array $one): bool => $one['from'] === $one['to']) !== [] => ['dealing_with_itself'],
            StrategyCapitalOption::query()->whereKey($options)->whereIn('legal_entity_id', $ids)->count() !== count($options) => ['unknown_option'],
            default => [],
        };
    }

    /** @return list<string> what somebody has to hold for each of the companies to write or read one of this kind */
    public static function needs(string $kind): array
    {
        return $kind === StrategyGroupView::SELECTION ? [] : [Permissions::STRATEGY_VIEW_FINANCE];
    }

    private function keep(StrategyGroupView $record, ?string $because, User $by, string $action): void
    {
        DB::table('strategy_group_view_versions')->insert([
            'strategy_group_view_id' => $record->id, 'version' => $record->version, 'name' => $record->name, 'state' => $record->state,
            'content' => json_encode($record->content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'because' => $because, 'made_by' => $by->id, 'made_at' => now(),
        ]);

        // A line in the trail of each company. It covers all of them, so only whoever holds them all is told of it.
        $companies = $record->members()->pluck('legal_entity_id')->map(intval(...))->values()->all();

        foreach ($companies as $company) {
            $this->audit->log($action, context: ['legal_entity_id' => $company, 'legal_entity_ids' => $companies, 'record' => (int) $record->id, 'kind' => $record->kind, 'version' => $record->version], actor: $by);
        }
    }
}
