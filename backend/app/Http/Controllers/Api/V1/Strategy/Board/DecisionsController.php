<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Board;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Feasibility\InvalidProjectPlan;
use App\Domain\Intelligence\WhatIf\Lever;
use App\Domain\Strategy\Board\Criteria;
use App\Domain\Strategy\Board\DecisionDesk;
use App\Domain\Strategy\Board\Holder;
use App\Domain\Strategy\Board\Measures;
use App\Domain\Strategy\Board\OutcomeDesk;
use App\Domain\Strategy\Board\Packet;
use App\Domain\Strategy\Board\PacketMaker;
use App\Domain\Strategy\Board\WhatChanged;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Discovery\WhatWasRead;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Support\Redactor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Board\ChangeDecisionRequest;
use App\Http\Requests\Strategy\Board\CompareVersionsRequest;
use App\Http\Requests\Strategy\Board\DeferDecisionRequest;
use App\Http\Requests\Strategy\Board\GiveWorkRequest;
use App\Http\Requests\Strategy\Board\LessonRequest;
use App\Http\Requests\Strategy\Board\ListDecisionsRequest;
use App\Http\Requests\Strategy\Board\MaySayWhyRequest;
use App\Http\Requests\Strategy\Board\OpenDecisionRequest;
use App\Http\Requests\Strategy\Board\SayWhyRequest;
use App\Http\Requests\Strategy\Board\SubmitDecisionRequest;
use App\Http\Requests\Strategy\Board\TellOutcomeRequest;
use App\Http\Requests\Strategy\Board\WriteDecisionRequest;
use App\Http\Resources\Strategy\BoardAnswer;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Http\Support\GateWords;
use App\Http\Support\Refusal;
use App\Models\AiConversation;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionVersion;
use App\Models\StrategyEvidence;
use App\Models\User;
use App\Providers\Strategy\BoardProvider;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The questions of a company: what is asked, what was chosen, who carries it out and what came of it. */
final class DecisionsController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(private readonly DecisionDesk $desk, private readonly CompanyKnowledge $knowledge) {}

    public function index(ListDecisionsRequest $request, LegalEntity $entity): JsonResponse
    {
        $state = $request->validated('state', 'live');
        $nobodys = $request->validated('whose') === 'nobody';
        $lost = $nobodys ? Holder::lost(StrategyDecision::query()->whateverItNeeds()->where('legal_entity_id', $entity->id)) : [];
        $of = static fn (bool $evenHidden) => StrategyDecision::query()->when($evenHidden, static fn ($all) => $all->whateverItNeeds())->where('legal_entity_id', $entity->id)
            ->when($state === 'live', static fn ($all) => $all->whereNotIn('state', StrategyDecision::OVER))
            ->when(! in_array($state, ['live', 'all'], true), static fn ($all) => $all->where('state', $state))
            ->when($request->validated('kind'), static fn ($all, string $kind) => $all->where('kind', $kind))
            ->when($request->validated('severity'), static fn ($all, string $severity) => $all->where('severity', $severity))
            ->when($request->validated('whose') === 'mine', static fn ($all) => $all->where('holder_id', $request->user()->id))
            ->when($nobodys, static fn ($all) => $all->where(static fn ($either) => $either->whereNull('holder_id')->orWhereIn('id', $lost)));
        $found = $of(false)->with(['holder', 'askedBy'])->orderByRaw("array_position(array['critical','high','medium','low'], severity::text)")->orderByRaw('decide_by asc nulls last')->orderByDesc('id')->paginate((int) $request->validated('per_page', self::PER_PAGE));

        return response()->json([
            'data' => array_map(BoardAnswer::decision(...), $found->items()),
            'meta' => ['total' => $found->total(), 'current_page' => $found->currentPage(), 'per_page' => $found->perPage(), 'last_page' => $found->lastPage(), 'some_are_withheld' => $of(true)->count() !== $found->total()],
        ]);
    }

    /** What a form about a decision chooses from. */
    public function material(Request $request, LegalEntity $entity, CompanyFigures $figures, ScoreDesk $scores, BooksOfACompany $books): JsonResponse
    {
        $reader = $request->user();
        $who = $this->knowledge->of($entity)->without($reader);
        [$model, $version] = $scores->inForce(Criteria::MODEL, $entity);
        $named = static fn (string $words, array $keys): array => array_map(static fn (string $one): array => ['key' => $one, 'name' => Said::of($words.'.'.$one)], $keys);

        return response()->json(['data' => [
            'kinds' => $named('strategy_board.kinds', StrategyDecision::KINDS), 'states' => $named('strategy_board.states', StrategyDecision::STATES),
            'goals' => array_values(array_map(static fn (Statement $one): array => ['key' => $one->key, 'name' => ['en' => $one->name('en') ?? $one->name('ar') ?? $one->key, 'ar' => $one->name('ar') ?? $one->name('en') ?? $one->key]], array_filter($who->goals(), static fn (Statement $one): bool => $one->saysSomething()))),
            'criteria' => array_map(static fn (string $one): array => ['key' => $one, 'name' => Said::of('strategy_board.criteria.'.$one), 'weight' => $model->weights[$one] ?? null], Criteria::ALL), 'weights_version' => $version,
            'levers' => array_map(static fn (string $one): array => ['key' => $one, 'name' => ['en' => (string) __('strategy_board.levers.'.$one, [], 'en'), 'ar' => (string) __('strategy_board.levers.'.$one, [], 'ar')]], Lever::MODELLED),
            'measures' => array_map(static fn (string $one): array => ['key' => $one, 'name' => $one === Measures::OWN ? Said::of('strategy_board.outcome.own_figure') : PacketMaker::nameOf($one)],
                [...array_values(array_filter(CompanyFigures::ids(), static fn (string $one): bool => Packet::mayRead($reader, (int) $entity->id, $figures->needs($entity, [$one])))), Measures::OWN]),
            'currency' => $books->of($entity)->currency, 'may_see_money' => BoardAnswer::hasFinance($reader, (int) $entity->id),
        ]]);
    }

    /** Whoever could hold a decision or answer for it. */
    public function people(LegalEntity $entity): JsonResponse
    {
        return response()->json(['data' => User::query()->where('is_active', true)->with(['role.permissions', 'permissionOverrides'])->orderBy('name')->get()
            ->filter(static fn (User $one): bool => CompaniesInReach::whyNot($one, (int) $entity->id) === null && CompanyAuthority::holdsForEntity($one, Permissions::STRATEGY_VIEW, (int) $entity->id))
            ->map(static fn (User $one): array => ['id' => (int) $one->id, 'name' => $one->name, 'may_approve' => CompanyAuthority::holdsForEntity($one, Permissions::STRATEGY_APPROVE, (int) $entity->id)])->values()->all()]);
    }

    public function store(OpenDecisionRequest $request, LegalEntity $entity): JsonResponse
    {
        return $this->written(function () use ($request, $entity): JsonResponse {
            $given = $request->validated();

            if (isset($given['holder_id']) && ! $this->mayHold((int) $given['holder_id'], $entity)) {
                return Refusal::because(['holder_may_not_see_it'], 'strategy_board');
            }

            if (isset($given['conversation_id'])) {
                abort_unless(AiConversation::query()->whereKey($given['conversation_id'])->where('user_id', $request->user()->id)->exists(), 404);
            }

            [$decision, $problems] = $this->desk->open($this->knowledge->of($entity), $given, $request->user());

            return $decision === null ? Refusal::because($problems, 'strategy_board') : response()->json(['data' => BoardAnswer::wholeDecision($decision, $request->user())], 201);
        });
    }

    public function show(Request $request, LegalEntity $entity, StrategyDecision $decision, StrategyTasks $tasks): JsonResponse
    {
        return response()->json(['data' => [...BoardAnswer::wholeDecision($decision, $request->user()), 'tasks' => $tasks->about($decision, $request->user())]]);
    }

    public function change(ChangeDecisionRequest $request, LegalEntity $entity, StrategyDecision $decision): JsonResponse
    {
        $holder = $request->validated('holder_id');
        $person = $holder === null ? null : User::query()->find($holder);

        if ($holder !== null && ! $this->mayHold((int) $holder, $entity)) {
            return Refusal::because(['holder_may_not_see_it'], 'strategy_board');
        }

        return $this->after($this->desk->assign($decision, $person, $request->safe()->only(['severity', 'decide_by', 'why']), $request->user()), $decision, $request);
    }

    public function write(WriteDecisionRequest $request, LegalEntity $entity, StrategyDecision $decision): JsonResponse
    {
        return $this->written(fn (): JsonResponse => $this->after($this->desk->write($this->knowledge->of($entity), $decision, (int) $request->validated('revision'), $request->safe()->except('revision'), $request->user()), $decision, $request));
    }

    public function submit(SubmitDecisionRequest $request, LegalEntity $entity, StrategyDecision $decision): JsonResponse
    {
        return $this->after($this->desk->submit($decision, (int) $request->validated('revision'), $request->user(), $request->validated('note')), $decision, $request);
    }

    public function withdraw(MaySayWhyRequest $request, LegalEntity $entity, StrategyDecision $decision): JsonResponse
    {
        return $this->after($this->desk->withdraw($decision, $request->user(), $request->validated('note')), $decision, $request);
    }

    public function defer(DeferDecisionRequest $request, LegalEntity $entity, StrategyDecision $decision): JsonResponse
    {
        return $this->after($this->desk->defer($decision, $request->validated('until'), $request->validated('note'), $request->user()), $decision, $request);
    }

    public function resume(Request $request, LegalEntity $entity, StrategyDecision $decision): JsonResponse
    {
        return $this->after($this->desk->resume($decision, $request->user()), $decision, $request);
    }

    public function begin(Request $request, LegalEntity $entity, StrategyDecision $decision): JsonResponse
    {
        return $this->after($this->desk->begin($decision, $request->user()), $decision, $request);
    }

    public function close(SayWhyRequest $request, LegalEntity $entity, StrategyDecision $decision): JsonResponse
    {
        return $this->after($this->desk->close($decision, $request->validated('note'), $request->user()), $decision, $request);
    }

    public function reopen(SayWhyRequest $request, LegalEntity $entity, StrategyDecision $decision): JsonResponse
    {
        return $this->after($this->desk->reopen($decision, $request->validated('note'), $request->user()), $decision, $request);
    }

    /** Measured by the books, or told by a person where no book holds the figure. */
    public function measure(TellOutcomeRequest $request, LegalEntity $entity, StrategyDecision $decision, OutcomeDesk $outcomes): JsonResponse
    {
        return $this->after($outcomes->measure($this->knowledge->of($entity), $decision, $request->user(), $request->validated('value'), $request->validated('note')), $decision, $request);
    }

    /** What the last version rested on and says something else today. */
    public function changed(Request $request, LegalEntity $entity, StrategyDecision $decision, WhatChanged $changed): JsonResponse
    {
        $version = DecisionDesk::approvedOf($decision) ?? DecisionDesk::lastOf($decision);

        if ($version?->session_id === null) {
            return Refusal::because(['the_board_was_not_heard'], 'strategy_board');
        }

        $told = $changed->since($this->knowledge->of($entity), $version);
        $mayRead = Packet::mayRead($request->user(), (int) $entity->id, $told['needs']);

        return response()->json(['data' => [
            'version' => $version->version, 'is_the_same' => $mayRead ? $told['changed'] === [] && $told['unanswered'] === [] : null, 'changed' => $mayRead ? $told['changed'] : [], 'cannot_be_checked' => $mayRead ? $told['unanswered'] : [], 'withheld' => ! $mayRead,
        ]]);
    }

    public function version(Request $request, LegalEntity $entity, StrategyDecision $decision, int $version): JsonResponse
    {
        $its = $decision->versions()->where('version', $version)->first();

        return $its === null ? Refusal::notFound('strategy_board', 'no_such_version') : response()->json(['data' => BoardAnswer::version($its, $request->user())]);
    }

    /** Field by field what differs between two versions, as this reader may see both. */
    public function compare(CompareVersionsRequest $request, LegalEntity $entity, StrategyDecision $decision): JsonResponse
    {
        [$from, $to] = array_map(static fn (string $one): ?StrategyDecisionVersion => $decision->versions()->where('version', $request->integer($one))->first(), ['from', 'to']);

        if ($from === null || $to === null) {
            return Refusal::notFound('strategy_board', 'no_such_version');
        }

        [$before, $after] = array_map(static fn (StrategyDecisionVersion $one): array => json_decode((string) json_encode(BoardAnswer::version($one, $request->user())), true), [$from, $to]);
        $told = [];

        foreach (['question', 'scope', 'baseline', 'options', 'weights', 'weights_because', 'assumptions', 'chosen', 'because', 'responsible', 'holds_until', 'measure'] as $field) {
            if ($before[$field] !== $after[$field]) {
                $told[] = ['field' => $field, 'name' => Said::of('strategy_board.fields.'.$field), 'before' => $before[$field], 'after' => $after[$field]];
            }
        }

        return response()->json(['data' => ['from' => $from->version, 'to' => $to->version, 'differences' => $told, 'some_are_withheld' => $before['measure_withheld'] || $after['measure_withheld'] || array_any([...$before['options'], ...$after['options']], static fn (array $one): bool => $one['money_withheld'] ?? false)]]);
    }

    public function evidence(Request $request, LegalEntity $entity, StrategyDecision $decision, EvidenceDesk $evidence): JsonResponse
    {
        $version = DecisionDesk::lastOf($decision);

        if ($version === null) {
            return Refusal::notFound('strategy_board', 'no_such_version');
        }

        $rests = $evidence->of($version, $request->user());

        return response()->json(['data' => EvidenceAnswer::of($rests, WhatWasRead::addresses($rests->rows->map(static fn (StrategyEvidence $one): int => (int) ($one->source['version_id'] ?? 0))->filter()->unique()->values()->all()))]);
    }

    public function work(GiveWorkRequest $request, LegalEntity $entity, StrategyDecision $decision, StrategyTasks $tasks): JsonResponse
    {
        if (in_array($decision->state, StrategyDecision::OVER, true)) {
            return Refusal::because(['not_in_this_state'], 'strategy_board');
        }

        $day = $request->validated('target_on');

        if ($day !== null && $day < app(EntityClock::class)->today($entity)->toDateString()) {
            return Refusal::because(['the_day_has_gone'], 'strategy_board');
        }

        $for = $request->validated('for_id') === null ? null : User::query()->where('is_active', true)->find($request->validated('for_id'));

        if ($request->validated('for_id') !== null && $for === null) {
            return Refusal::because(['holder_may_not_see_it'], 'strategy_board');
        }

        [$id, $problems] = $tasks->open($decision, BoardProvider::WORK, new TaskAsk($request->validated('title'), $request->validated('detail'), $day), $request->user(), $for);

        return $id === null ? Refusal::because($problems, 'strategy_bridges') : response()->json(['data' => $tasks->about($decision, $request->user())], 201);
    }

    public function lesson(LessonRequest $request, LegalEntity $entity, StrategyDecision $decision, OutcomeDesk $outcomes): JsonResponse
    {
        [$lesson, $problems] = $outcomes->learn($decision, $request->validated('text'), $request->validated('language'), $request->user());

        return $lesson === null ? Refusal::because($problems, 'strategy_board') : response()->json(['data' => BoardAnswer::lesson($lesson->refresh())], 201);
    }

    private function mayHold(int $person, LegalEntity $entity): bool
    {
        $one = User::query()->where('is_active', true)->find($person);

        return $one !== null && CompanyAuthority::holdsForEntity($one, Permissions::STRATEGY_VIEW, (int) $entity->id);
    }

    /** @param  Closure(): JsonResponse  $write */
    private function written(Closure $write): JsonResponse
    {
        try {
            return $write();
        } catch (InvalidProjectPlan $e) {
            $why = Redactor::string($e->getMessage());

            return response()->json(['message' => $why, 'message_ar' => $e->arabic, 'problems' => ['project_is_not_right'], 'errors' => ['project.'.$e->field => [$why]]], 422);
        }
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, StrategyDecision $decision, Request $request): JsonResponse
    {
        if ($problems !== []) {
            $approval = DecisionDesk::lastOf($decision)?->approval_id;

            return GateWords::refusal($problems, 'strategy_board', null, $approval === null ? null : Approval::query()->find($approval));
        }

        return response()->json(['data' => BoardAnswer::wholeDecision($decision->refresh(), $request->user())]);
    }
}
