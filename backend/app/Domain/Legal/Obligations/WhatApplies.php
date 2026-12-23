<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\EntityClock;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Legal\Status\MissingFacts;
use App\Domain\Legal\Status\StatusView;
use App\Domain\Legal\Status\UncoveredRegister;
use App\Domain\Legal\Tower\TowerScope;
use App\Domain\Legal\Worded;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalMonitoringRun;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which duties the approved rules put on the companies in view, why, and where nobody can say.
 *
 * A duty is counted by the answer its rules gave, and one nobody closed is counted once. What could
 * not be decided has a count of its own. So has what a nought would hide: a place no approved rule
 * speaks for, and a company nobody has gone through yet.
 *
 * Whether a duty was met is another question, and is answered elsewhere.
 */
final readonly class WhatApplies
{
    public const ANSWERS = ApplicabilityMatrix::ANSWERS;

    public const PER_PAGE = 25;

    public function __construct(private EntityClock $clock, private UncoveredRegister $uncovered) {}

    /**
     * Every company that is registered and running, and every place one of them is in or owes
     * something in. Read once, so that the places and the companies add up to the same duties.
     *
     * @return array<string, mixed>
     */
    public function across(TowerScope $scope, ?string $activity): array
    {
        $rows = $scope->narrow(self::open($activity)->whereIn('legal_entity_id', $scope->everybodysIds()))
            ->reorder()
            ->selectRaw('legal_entity_id, jurisdiction_id, applicability, origin, count(*) as tally')
            ->groupBy('legal_entity_id', 'jurisdiction_id', 'applicability', 'origin')
            ->toBase()
            ->get();

        $places = $scope->places();
        $elsewhere = $rows->pluck('jurisdiction_id')->unique()->diff(array_keys($places));
        $places = collect($places)
            ->union(Jurisdiction::query()->whereKey($elsewhere->all())->get()->keyBy('id'))
            ->sortBy(static fn (Jurisdiction $place): string => (string) $place->code);
        $covered = $this->uncovered->subjectsSpokenFor($places->keys()->map(intval(...))->all(), $scope->now->toDateString());
        $switchedOff = array_fill_keys(Jurisdiction::idsSwitchedOff(), true);

        $companies = $scope->everyone->only([...$scope->ids(), ...$rows->pluck('legal_entity_id')->unique()->all()]);
        $passes = self::passesOver($companies->modelKeys());

        return [
            'counts' => self::tally($rows),
            'subjects' => count(CountryPack::TOPICS),
            'companies_never_gone_through' => $companies->filter(static fn (LegalEntity $entity): bool => ($passes[(int) $entity->id]['finished_at'] ?? null) === null)->count(),
            'places_without_rules' => count(array_filter($covered, static fn (int $subjects): bool => $subjects === 0)),
            'places' => $places->map(static fn (Jurisdiction $place): array => [
                'place' => [...(array) TowerScope::placed($place), 'level' => (string) $place->level],
                'companies' => $companies
                    ->only([
                        ...array_column($scope->entitiesIn((int) $place->id), 'id'),
                        ...$rows->where('jurisdiction_id', $place->id)->pluck('legal_entity_id')->all(),
                    ])
                    ->map(TowerScope::named(...))->values()->all(),
                'counts' => self::tally($rows->where('jurisdiction_id', $place->id)),
                'subjects_spoken_for' => $covered[(int) $place->id] ?? 0,
                'is_switched_off' => isset($switchedOff[(int) $place->id]),
            ])->values()->all(),
            'companies' => $companies->map(static fn (LegalEntity $entity): array => [
                'company' => TowerScope::named($entity),
                'places' => count($scope->placesOf($entity)),
                'places_without_rules' => count(array_filter(
                    $scope->placesOf($entity),
                    static fn (Jurisdiction $place): bool => ($covered[(int) $place->id] ?? 0) === 0,
                )),
                'counts' => self::tally($rows->where('legal_entity_id', $entity->id)),
                'pass' => $passes[(int) $entity->id] ?? null,
            ])->values()->all(),
        ];
    }

    /**
     * One company's duties, each with what its rules were told and answered, and what no rule here
     * speaks about.
     *
     * A place and an activity are what is asked about, so every count follows them. An answer and a
     * subject only narrow the list.
     *
     * @param  array{jurisdiction_id?: int|null, activity_code?: string|null, answer?: string|null, topic?: string|null, page?: int, per_page?: int}  $only
     * @return array<string, mixed>
     */
    public function to(LegalEntity $entity, array $only): array
    {
        $today = $this->clock->today($entity)->toDateString();
        $within = ($only['jurisdiction_id'] ?? null) === null ? null : Jurisdiction::idsWithin((int) $only['jurisdiction_id']);
        $duties = self::open($only['activity_code'] ?? null)
            ->where('legal_entity_id', $entity->id)
            ->when($within !== null, static fn (Builder $duties): Builder => $duties->whereIn('jurisdiction_id', $within));

        $listed = $duties->clone()
            ->when($only['answer'] ?? null, static fn (Builder $duties, string $answer): Builder => $duties->where('applicability', $answer))
            ->when($only['topic'] ?? null, static fn (Builder $duties, string $topic): Builder => $duties->where('topic', $topic))
            ->with([
                'jurisdiction:id,code,name,name_ar', 'rule:id,title,title_ar', 'recorder:id,name', 'dueDocument:id,legal_entity_id',
                'determinedByVersion.packVersion', 'determinedByVersion.sourceVersions.source:id,name,name_ar',
                'contributions' => static fn ($lines) => $lines
                    ->with(['rule:id,title,title_ar', 'ruleVersion.packVersion', 'ruleVersion.sourceVersions.source:id,name,name_ar'])
                    ->orderBy('id'),
            ])
            ->orderByRaw("case applicability when 'yes' then 0 when 'unknown' then 1 when 'exempt' then 2 else 3 end")
            ->orderByRaw('due_on asc nulls last')
            ->orderBy('id')
            ->paginate((int) ($only['per_page'] ?? self::PER_PAGE), page: (int) ($only['page'] ?? 1));

        $gaps = $this->uncovered->of($entity, $today, $within);

        return [
            'company' => [...TowerScope::named($entity), 'is_planned' => $entity->isPlanned()],
            'today' => $today,
            'counts' => self::tally($duties->clone()
                ->selectRaw('applicability, origin, count(*) as tally')->groupBy('applicability', 'origin')->toBase()->get()),
            'topics' => self::named($duties->clone()->distinct()->orderBy('topic')->pluck('topic')->all()),
            'places' => array_map(TowerScope::placed(...), array_values(array_filter(
                EntityJurisdictions::on($entity, $today),
                static fn (Jurisdiction $place): bool => $within === null || in_array((int) $place->id, $within, true),
            ))),
            'pass' => self::passesOver([(int) $entity->id])[(int) $entity->id] ?? null,
            'not_worked_out' => self::stoppedAt($entity),
            // What no approved rule speaks about, in the words of the page on what is met.
            'unspoken' => [
                'places' => array_values(array_filter($gaps['jurisdictions'], static fn (array $place): bool => $place['topics'] !== [])),
                'note' => $gaps['note'],
            ],
            'rows' => $listed->getCollection()->map(self::row(...))->all(),
            'total' => $listed->total(),
            'per_page' => $listed->perPage(),
            'current_page' => $listed->currentPage(),
            'last_page' => $listed->lastPage(),
        ];
    }

    /**
     * The duties nobody has closed. One a rule about an activity brought is found under it, and one
     * recorded by hand names no activity.
     *
     * @return Builder<LegalObligation>
     */
    private static function open(?string $activity): Builder
    {
        return LegalObligation::query()
            ->where('lifecycle_state', '<>', LegalObligation::CLOSED)
            // This page is about the rules of today. What was looked back at is on the company's own.
            ->exceptUntold()
            ->when($activity !== null, static fn (Builder $duties): Builder => $duties->whereHas(
                'contributions', static fn (Builder $lines): Builder => $lines->where('activity_code', $activity),
            ));
    }

    /**
     * How many were given each answer, and how many stand on somebody's word and not on a rule.
     *
     * @param  Collection<int, object>  $rows  each standing for as many duties as its `tally` says
     * @return array<string, int>
     */
    private static function tally(Collection $rows): array
    {
        $counts = array_fill_keys([...self::ANSWERS, 'in_all', 'by_a_person'], 0);

        foreach ($rows as $row) {
            $counts[(string) $row->applicability] += (int) $row->tally;
            $counts['in_all'] += (int) $row->tally;
            $counts['by_a_person'] += $row->origin === LegalObligation::DERIVED ? 0 : (int) $row->tally;
        }

        return $counts;
    }

    /**
     * When each company was last gone through, and how that went. One that did not finish says so
     * beside the day of the last that did.
     *
     * @param  list<int>  $ids
     * @return array<int, array{state: array{code: string, en: string, ar: string}, cause: array{code: string, en: string, ar: string}, started_at: string, finished_at: string|null}>
     */
    private static function passesOver(array $ids): array
    {
        $passes = static fn (): Builder => LegalMonitoringRun::query()
            ->whereIn('legal_entity_id', $ids)
            ->where('subject', LegalMonitoringRun::RE_EVALUATION);
        $finished = $passes()->where('state', LegalMonitoringRun::FINISHED)
            ->orderBy('finished_at')->orderBy('id')
            ->get(['id', 'legal_entity_id', 'finished_at'])
            ->keyBy('legal_entity_id');

        return LegalMonitoringRun::query()
            ->whereIn('id', $passes()->selectRaw('distinct on (legal_entity_id) id')
                ->orderBy('legal_entity_id')->orderByDesc('started_at')->orderByDesc('id'))
            ->get()
            ->mapWithKeys(static fn (LegalMonitoringRun $run): array => [(int) $run->legal_entity_id => [
                'state' => Worded::of('run_state', (string) $run->state),
                'cause' => Worded::of('run_cause', (string) $run->cause),
                'started_at' => $run->started_at->toIso8601String(),
                'finished_at' => $finished->get($run->legal_entity_id)?->finished_at?->toIso8601String(),
            ]])
            ->all();
    }

    /**
     * What the last pass that finished could not put to the company, each with its rule.
     *
     * @return list<array{code: string, en: string, ar: string}>
     */
    private static function stoppedAt(LegalEntity $entity): array
    {
        $run = LegalMonitoringRun::query()
            ->where('legal_entity_id', $entity->id)
            ->where('subject', LegalMonitoringRun::RE_EVALUATION)
            ->where('state', LegalMonitoringRun::FINISHED)
            ->orderByDesc('finished_at')->orderByDesc('id')
            ->first();
        $gaps = $run instanceof LegalMonitoringRun ? $run->not_looked : [];
        $rules = LegalRule::query()->whereKey(array_filter(array_column($gaps, 'rule_id')))->get(['id', 'title', 'title_ar'])->keyBy('id');

        return array_map(static fn (array $gap): array => NotWorkedOut::say((string) $gap['why'], $rules->get((int) ($gap['rule_id'] ?? 0))), $gaps);
    }

    /**
     * @param  array<int, mixed>  $topics
     * @return list<array{key: string, en: string, ar: string}>
     */
    private static function named(array $topics): array
    {
        $names = RuleCitation::topics();

        return array_values(array_map(static fn (mixed $topic): array => [
            'key' => (string) $topic, ...$names[$topic] ?? ['en' => (string) $topic, 'ar' => (string) $topic],
        ], $topics));
    }

    /** @return array<string, mixed> */
    private static function row(LegalObligation $duty): array
    {
        return [
            'id' => (int) $duty->id,
            'title' => $duty->called(),
            'topic' => self::named([$duty->topic])[0],
            'place' => TowerScope::placed($duty->jurisdiction),
            'period_key' => (string) $duty->period_key,
            'period_start' => $duty->period_start?->toDateString(),
            'period_end' => $duty->period_end?->toDateString(),
            'due_on' => $duty->due_on?->toDateString(),
            'due_timezone' => $duty->due_timezone,
            'answer' => (string) $duty->applicability,
            'because' => StatusView::appliesBecause($duty->applicability, $duty->applicability_reason, ! $duty->wasFoundByARule()),
            'rules' => self::rules($duty),
            'missing' => MissingFacts::of($duty),
            'how_it_came' => $duty->howItCame(),
            'came_from' => $duty->restsOnAPaperOutOfSight() ? null : $duty->cameFrom(),
            'recorded_by' => $duty->recorder?->name,
            'to' => RecordPage::PAGES[LegalObligation::class].$duty->id,
        ];
    }

    /**
     * Every rule that was asked about the duty, with what it was told, what it answered, its version
     * and the texts that version rests on.
     *
     * @return list<array<string, mixed>>
     */
    private static function rules(LegalObligation $duty): array
    {
        if ($duty->contributions->isEmpty()) {
            $version = $duty->determinedByVersion;

            return $version instanceof LegalRuleVersion && $duty->rule instanceof LegalRule
                ? [self::rule($duty->rule, $version, (string) $duty->applicability, $duty->applicability_reason)]
                : [];
        }

        return $duty->contributions
            ->filter(static fn (LegalObligationContribution $line): bool => $line->rule instanceof LegalRule && $line->ruleVersion instanceof LegalRuleVersion)
            ->map(static fn (LegalObligationContribution $line): array => self::rule(
                $line->rule, $line->ruleVersion, (string) $line->applicability, $line->applicability_reason,
            ))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>|null  $reason
     * @return array<string, mixed>
     */
    private static function rule(LegalRule $rule, LegalRuleVersion $version, string $answer, ?array $reason): array
    {
        return [
            'title' => ['en' => (string) $rule->title, 'ar' => (string) ($rule->title_ar ?: $rule->title)],
            'answer' => $answer,
            'because' => StatusView::appliesBecause($answer, $reason),
            'facts' => RuleWords::facts(is_array($reason['trace'] ?? null) ? $reason['trace'] : null, (array) ($version->inputs ?? [])),
            'version' => [...StatusView::version($version), 'to' => RecordPage::PAGES[LegalRuleVersion::class].$version->id],
            'texts' => RuleCitation::texts($version),
        ];
    }
}
