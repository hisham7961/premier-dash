<?php

declare(strict_types=1);

namespace App\Http\Resources\Strategy;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Board\BoardPages;
use App\Domain\Strategy\Board\BoardTold;
use App\Domain\Strategy\Board\Criteria;
use App\Domain\Strategy\Board\DecisionDigest;
use App\Domain\Strategy\Board\DecisionWriting;
use App\Domain\Strategy\Board\Lifecycle;
use App\Domain\Strategy\Board\Measures;
use App\Domain\Strategy\Board\Packet;
use App\Domain\Strategy\Board\PacketMaker;
use App\Domain\Strategy\Board\Voices;
use App\Domain\Strategy\Center\InboxEntry;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Officer\OfficerPages;
use App\Domain\Strategy\Planning\PlanLinks;
use App\Domain\Strategy\Board\Calibrations;
use App\Domain\Strategy\Said;
use App\Http\Support\Refusal;
use App\Models\StrategyBoardResult;
use App\Models\StrategyBoardSession;
use App\Models\StrategyBoardVoice;
use App\Models\StrategyBoardWords;
use App\Models\StrategyCalibration;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionStep;
use App\Models\StrategyDecisionVersion;
use App\Models\StrategyLesson;
use App\Models\StrategyOutcome;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/** Every answer of the war room and the decision center. What a reader may not see is named as withheld and left out. */
final class BoardAnswer
{
    /** The act each kind of entry is answered with on its own piece, where that piece is there: [address, its parameter, method]. */
    private const ANSWERS = [
        'board.approval' => ['approve' => ['requests.approve', 'approval', 'POST'], 'refuse' => ['requests.refuse', 'approval', 'POST']],
        'spend.budget' => ['approve' => ['budgets.approve', 'budget', 'POST'], 'refuse' => ['budgets.refuse', 'budget', 'POST']],
        'bridges.task' => ['update' => ['bridges.tasks.update', 'task', 'PATCH']],
        'bridges.task_nobody_holds' => ['give' => ['bridges.tasks.assign', 'task', 'PUT']],
        'guard.incident' => ['close' => ['guard.incidents.close', 'incident', 'POST'], 'snooze' => ['guard.incidents.snooze', 'incident', 'POST']],
        'guard.incident_nobody_took' => ['take' => ['guard.incidents.take', 'incident', 'POST']],
        'guard.remedy_approved' => ['start' => ['guard.remedies.start', 'remedy', 'POST']],
        'look.candidate' => ['confirm' => ['finds.confirm', 'find', 'POST'], 'reject' => ['finds.reject', 'find', 'POST'], 'exclude' => ['finds.exclude', 'find', 'POST']],
        'presence.finding' => ['decide' => ['presence.findings.decide', 'finding', 'POST']],
        'presence.mention' => ['decide' => ['presence.mentions.decide', 'mention', 'POST']],
        'presence.advice' => ['decide' => ['presence.advice.move', 'advice', 'POST']],
        'markets.suggested' => ['decide' => ['markets.decide', 'market', 'POST']],
        'markets.gap' => ['decide' => ['markets.gaps.decide', 'gap', 'POST']],
        'group.capital_option' => ['decide' => ['capital_options.move', 'option', 'POST']],
        'rivals.suggested' => ['decide' => ['rivals.decide', 'party', 'POST']],
        'rivals.response' => ['update' => ['rivals.responses.update', 'response', 'PATCH']],
        'board.lesson' => ['review' => ['lessons.review', 'lesson', 'PUT']],
        'board.calibration' => ['decide' => ['calibrations.decide', 'calibration', 'PUT']],
    ];

    /** @return array<string, mixed> */
    public static function entry(InboxEntry $one, int $company, User $reader): array
    {
        return [
            'kind' => $one->first->kind, 'record_id' => $one->first->recordId, 'title' => $one->first->title, 'severity' => $one->severity, 'since' => $one->first->since, 'due_on' => $one->dueOn,
            'is_overdue' => $one->isOverdue, 'is_yours' => $one->isTheirs, 'link' => $one->first->link, 'seen_at' => $one->seenAt, 'put_off_until' => $one->putOffUntil, 'note' => $one->note,
            'also' => array_map(static fn (Waiting $other): array => ['kind' => $other->kind, 'record_id' => $other->recordId, 'title' => $other->title, 'link' => $other->link], $one->also),
            'answers' => self::answers([$one->first, ...$one->also], $company, $reader),
        ];
    }

    /**
     * @param  list<Waiting>  $things
     * @return list<array{act: string, method: string, address: string}>
     */
    private static function answers(array $things, int $company, User $reader): array
    {
        $told = [];

        foreach ($things as $one) {
            foreach (self::ANSWERS[$one->kind] ?? [] as $act => [$route, $parameter, $method]) {
                $its = Route::getRoutes()->getByName('api.v1.strategy.companies.'.$route);

                if ($its === null || isset($told[$act]) || ($one->kind === 'board.approval' && ! $one->isTheirs) || self::lacks($its->gatherMiddleware(), $company, $reader)) {
                    continue;
                }

                $told[$act] = ['act' => $act, 'method' => $method, 'address' => route($its->getName(), ['entity' => $company, $parameter => $one->recordId], false)];
            }
        }

        return array_values($told);
    }

    /** @param  array<int, mixed>  $middleware */
    private static function lacks(array $middleware, int $company, User $reader): bool
    {
        return array_any($middleware, static fn (mixed $one): bool => is_string($one) && str_starts_with($one, 'permission:')
            && array_any(explode(',', substr($one, 11)), static fn (string $permission): bool => ! CompanyAuthority::holdsForEntity($reader, $permission, $company)));
    }

    /** @return array<string, mixed> */
    public static function decision(StrategyDecision $one): array
    {
        return [
            'id' => (int) $one->id, 'kind' => $one->kind, 'kind_name' => Said::of('strategy_board.kinds.'.$one->kind), 'title' => BoardTold::titleOf($one), 'language' => $one->language, 'why' => $one->why,
            'state' => $one->state, 'state_name' => Said::of('strategy_board.states.'.$one->state), 'severity' => $one->severity, 'decide_by' => $one->decide_by?->toDateString(), 'deferred_until' => $one->deferred_until?->toDateString(),
            'holder' => self::person($one->holder), 'asked_by' => self::person($one->askedBy), 'origin' => $one->origin === null ? null : ['kind' => $one->origin['kind'], 'link' => $one->origin['link'] ?? null],
            'began_on' => $one->began_on?->toDateString(), 'closed_on' => $one->closed_on?->toDateString(), 'opened_at' => $one->created_at?->toIso8601String(), 'changed_at' => $one->updated_at?->toIso8601String(),
            'has_to_be_looked_at' => $one->look_again !== [], 'link' => BoardPages::decision($one),
        ];
    }

    /**
     * The conversation it was offered in. Only its owner is told that there is one, and can go back to it.
     *
     * @return array{link: string|null, gone_at: string|null}|null
     */
    private static function conversation(StrategyDecision $one, User $reader): ?array
    {
        if ((int) $one->asked_by !== (int) $reader->id || ($one->ai_conversation_id === null && $one->conversation_gone_at === null)) {
            return null;
        }

        return [
            'link' => $one->ai_conversation_id === null ? null : OfficerPages::WORKSPACE.'?entity='.(int) $one->legal_entity_id.'&conversation='.$one->ai_conversation_id,
            'gone_at' => $one->conversation_gone_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function wholeDecision(StrategyDecision $one, User $reader): array
    {
        $company = (int) $one->legal_entity_id;
        $versions = $one->versions()->with(['responsible', 'submittedBy', 'decidedBy'])->orderByDesc('version')->get();
        $sessions = $one->sessions()->with('calledBy')->orderByDesc('id')->limit(20)->get();
        $outcomes = $one->outcomes()->with('toldBy')->orderByDesc('id')->get();

        return [
            ...self::decision($one),
            'conversation' => self::conversation($one, $reader),
            'closed_note' => $one->closed_note,
            'look_again' => self::changes($one->look_again, $company, $reader), 'looked_again_at' => $one->looked_again_at?->toIso8601String(),
            'waits_for' => $one->waits === null ? null : Said::fromKept($one->waits),
            'may_become' => array_values(array_filter(StrategyDecision::STATES, static fn (string $to): bool => Lifecycle::leadsTo($one, $to))),
            'version' => $versions->isEmpty() ? null : self::version($versions->first(), $reader),
            'versions' => $versions->map(static fn (StrategyDecisionVersion $its): array => [
                'version' => $its->version, 'state' => $its->state, 'chosen' => $its->chosen, 'submitted_at' => $its->submitted_at?->toIso8601String(), 'decided_at' => $its->decided_at?->toIso8601String(), 'decided_by' => self::person($its->decidedBy),
            ])->all(),
            'sessions' => $sessions->map(self::session(...))->all(),
            'outcomes' => $outcomes->map(static fn (StrategyOutcome $its): array => self::outcome($its, $reader))->all(),
            'outcomes_withheld' => $one->outcomes()->whateverItNeeds()->count() - $outcomes->count(),
            'plans' => app(PlanLinks::class)->of($one),
            'lessons' => $one->lessons()->with('writtenBy')->orderBy('id')->get()->map(self::lesson(...))->all(),
            'steps' => $one->steps()->with('by')->orderByDesc('id')->limit(100)->get()->map(self::step(...))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function version(StrategyDecisionVersion $one, User $reader): array
    {
        $company = (int) $one->legal_entity_id;
        $hidesMoney = DecisionWriting::hidesMoney($one->options, $reader, $company);
        $hidesMeasure = $one->measure !== null && ! Packet::mayRead($reader, $company, $one->measure['needs']);

        return [
            'version' => $one->version, 'revision' => $one->revision, 'state' => $one->state, 'state_name' => Said::of('strategy_board.version_states.'.$one->state), 'question' => $one->question, 'scope' => $one->scope, 'baseline' => $one->baseline,
            'options' => array_map(static fn (array $option): array => $hidesMoney ? [...array_diff_key($option, ['cost' => 0, 'project' => 0]), 'money_withheld' => isset($option['cost']) || isset($option['project'])] : $option, $one->options),
            'weights' => (object) $one->weights, 'weights_because' => $one->weights_because, 'assumptions' => $one->assumptions, 'chosen' => $one->chosen, 'because' => $one->because,
            'responsible' => self::person($one->responsible), 'holds_until' => $one->holds_until?->toDateString(), 'measure' => $hidesMeasure || $one->measure === null ? null : self::measure($one->measure), 'measure_withheld' => $hidesMeasure,
            'approval_id' => $one->approval_id === null ? null : (int) $one->approval_id, 'submitted_by' => self::person($one->submittedBy), 'submitted_at' => $one->submitted_at?->toIso8601String(),
            'decided_by' => self::person($one->decidedBy), 'decided_at' => $one->decided_at?->toIso8601String(), 'decided_note' => $one->decided_note,
            'void_because' => $one->void_because === null ? null : self::changes($one->void_because, $company, $reader),
            'lacks_for_approval' => $one->state === StrategyDecisionVersion::DRAFT ? Refusal::notes(DecisionWriting::notReadyForApproval($one, app(EntityClock::class)->today($one->legalEntity()->firstOrFail())->toDateString()), 'strategy_board') : [],
        ];
    }

    /**
     * What changed or was found, each sentence to whoever may read what it is about. That there is more is said.
     *
     * @param  list<array<string, mixed>>  $kept
     * @return array{said: list<Said>, withheld: bool}
     */
    private static function changes(array $kept, int $company, User $reader): array
    {
        $open = array_values(array_filter($kept, static fn (array $one): bool => Packet::mayRead($reader, $company, $one['needs'] ?? [])));

        return ['said' => Said::allFromKept($open), 'withheld' => count($open) !== count($kept)];
    }

    /** @param  array<string, mixed>  $measure @return array<string, mixed> */
    private static function measure(array $measure): array
    {
        return [
            'metric' => $measure['metric'], 'name' => $measure['metric'] === Measures::OWN ? ['en' => $measure['name'], 'ar' => $measure['name']] : PacketMaker::nameOf($measure['metric']), 'unit' => $measure['unit'],
            'expected' => $measure['expected'], 'currency' => $measure['currency'], 'higher_is_better' => $measure['higher_is_better'], 'tolerance' => $measure['tolerance'], 'from' => $measure['from'], 'to' => $measure['to'],
            'before' => $measure['before'] === null ? null : self::reading($measure['before']),
        ];
    }

    /** @param  array<string, mixed>  $kept @return array<string, mixed> */
    private static function reading(array $kept): array
    {
        return ['value' => $kept['value'], 'figure' => $kept['metric'] === null ? null : Metric::fromKept($kept['metric']), 'why_none' => $kept['waits'] === null ? null : Said::fromKept($kept['waits']), 'from' => $kept['from'], 'to' => $kept['to']];
    }

    /** @return array<string, mixed> */
    public static function session(StrategyBoardSession $one): array
    {
        return [
            'id' => (int) $one->id, 'decision_id' => (int) $one->decision_id, 'state' => $one->state, 'state_name' => Said::of('strategy_board.session.'.$one->state), 'because' => $one->because, 'because_name' => Said::of('strategy_board.because.'.$one->because),
            'called_by' => self::person($one->calledBy), 'called_at' => $one->created_at?->toIso8601String(), 'finished_at' => $one->finished_at?->toIso8601String(), 'link' => BoardPages::session($one),
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $seats
     * @return array<string, mixed>
     */
    public static function wholeSession(StrategyBoardSession $one, array $seats, User $reader): array
    {
        $company = (int) $one->legal_entity_id;
        $packet = Packet::fromKept($one->packet, $one->missing);
        $open = $packet->without($reader, $company);
        $voices = $one->voices()->orderBy('id')->get();
        $result = $one->result()->first();
        $hears = $voices->keyBy('voice');
        $all = $one->voices()->whateverItNeeds()->count();
        $chosen = $voices->pluck('option_key')->filter()->unique();
        $isOpen = $chosen->count() > 1 || $voices->contains(static fn (StrategyBoardVoice $its): bool => array_intersect($its->against, $chosen->all()) !== []);
        $version = $one->version()->firstOrFail();

        return [
            ...self::session($one),
            'decision' => self::decision($one->decision),
            'version' => self::version($version, $reader),
            'asks_the_same_still' => DecisionDigest::ofTheQuestion($version) === $one->asked_digest,
            'facts' => array_values($open->facts), 'facts_withheld' => count($open->facts) !== count($packet->facts),
            'missing' => $open->missing,
            'voices' => array_map(static fn (string $voice): array => self::voice($voice, $seats[$voice], $hears->get($voice), $open, $one->state === StrategyBoardSession::HEARD), array_keys($seats)),
            'voices_withheld' => $all !== $voices->count(),
            // Of voices this reader may not hear, nobody can say that they agree. The audit speaks for and against nothing.
            'do_they_disagree' => $isOpen ? true : ($one->voices()->whateverItNeeds()->whereNotIn('voice', [Voices::AUDIT, ...$voices->pluck('voice')])->exists() ? null : false),
            'agreement_note' => Said::of('strategy_board.voice.agreement_is_no_proof'),
            'result' => $result === null ? null : self::result($result, $reader),
            'result_withheld' => $result === null && $one->result()->whateverItNeeds()->exists(),
            'words' => $one->words()->with('askedBy')->orderBy('id')->get()->map(self::words(...))->all(),
            'marks' => $one->marks()->with('by')->whereNull('taken_back_at')->orderBy('id')->get()->map(static fn ($its): array => ['mark' => $its->mark, 'because' => $its->because, 'by' => self::person($its->by), 'is_yours' => (int) $its->by_id === (int) $reader->id, 'at' => $its->created_at?->toIso8601String()])->all(),
        ];
    }

    /** @param  array<string, mixed>  $seat @return array<string, mixed> */
    private static function voice(string $voice, array $seat, ?StrategyBoardVoice $its, Packet $open, bool $isHeard): array
    {
        return [
            'voice' => $voice, 'name' => Said::of('strategy_board.voices.'.$voice.'.name'), 'answers_for' => Said::of('strategy_board.voices.'.$voice.'.for'), 'seat' => $seat, 'withheld' => $its === null && $isHeard,
            ...($its === null ? [] : [
                'position' => $its->position, 'option' => $its->option_key, 'against' => $its->against, 'scores' => $its->scores, 'reasons' => Said::allFromKept($its->reasons), 'challenges' => Said::allFromKept($its->challenges),
                'alternatives' => Said::allFromKept($its->alternatives), 'confidence' => $its->confidence === null ? null : Confidence::fromKept($its->confidence), 'rests_on' => $its->rests_on,
                // Of what was laid before it, only what this reader may open.
                'given' => array_values(array_filter($its->given, static fn (string $key): bool => $open->get($key) !== null)),
            ]),
        ];
    }

    /** @return array<string, mixed> */
    private static function result(StrategyBoardResult $one, User $reader): array
    {
        $names = array_column($one->matrix, 'name', 'key');
        $checks = self::changes($one->checks, (int) $one->legal_entity_id, $reader);

        return [
            'options' => array_map(static fn (array $row): array => [
                ...array_diff_key($row, ['marks' => 0, 'blockers' => 0]), 'blockers' => Said::allFromKept($row['blockers']),
                'marks' => array_map(static fn (string $criterion, array $mark): array => [
                    'criterion' => $criterion, 'name' => Said::of('strategy_board.criteria.'.$criterion), 'value' => $mark['value'], 'why' => Said::fromKept($mark['why']), 'rests_on' => $mark['rests_on'], 'stands_in_the_way' => $mark['blocks'] !== null,
                ], array_keys($sorted = array_replace(array_intersect_key(array_flip(Criteria::ALL), $row['marks']), $row['marks'])), array_values($sorted)),
            ], $one->matrix),
            'weights' => $one->weights, 'weights_version' => $one->weights_version,
            'sensitivity' => array_map(static fn (array $row): array => [...$row, 'first_name' => $row['first'] === null ? null : $names[$row['first']] ?? null], $one->sensitivity),
            'recommended' => $one->recommended, 'recommended_name' => $names[$one->recommended] ?? null, 'why' => Said::allFromKept($one->why), 'confidence' => Confidence::fromKept($one->confidence),
            'gaps' => array_map(static fn (array $row): array => [...$row, 'said' => Said::fromKept($row['said'])], $one->gaps), 'checks' => $checks['said'], 'checks_withheld' => $checks['withheld'],
        ];
    }

    /** @return array<string, mixed> */
    public static function words(StrategyBoardWords $one): array
    {
        return ['voice' => $one->voice, 'language' => $one->language, 'text' => $one->text, 'model' => $one->model, 'provider' => $one->provider, 'written_at' => $one->written_at->toIso8601String(), 'asked_by' => self::person($one->askedBy)];
    }

    /** @return array<string, mixed> */
    public static function outcome(StrategyOutcome $one, User $reader): array
    {
        $open = array_values(array_filter($one->beside, static fn (array $its): bool => Packet::mayRead($reader, (int) $one->legal_entity_id, $its['needs'])));

        return [
            'decision_id' => (int) $one->decision_id, 'measure' => self::measure($one->measure), 'from' => $one->days_from->toDateString(), 'to' => $one->days_to->toDateString(), 'expected' => $one->expected,
            'before' => $one->before === null ? null : self::reading($one->before), 'after' => self::reading($one->after), 'variance' => $one->variance, 'off_percent' => $one->off_percent, 'outcome' => $one->outcome,
            'outcome_name' => Said::of('strategy_board.outcomes.'.$one->outcome), 'beside' => array_map(static fn (array $its): int => $its['decision_id'], $open), 'beside_withheld' => count($open) !== count($one->beside),
            'is_no_proof' => Said::of('strategy_board.outcome.is_no_proof'), 'could_not_say' => Said::allFromKept($one->could_not_say), 'note' => $one->note, 'told_by' => self::person($one->toldBy), 'measured_at' => $one->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function lesson(StrategyLesson $one): array
    {
        return [
            'id' => (int) $one->id, 'decision_id' => (int) $one->decision_id, 'kind' => $one->kind, 'text' => $one->text, 'language' => $one->language, 'state' => $one->state, 'state_name' => Said::of('strategy_board.lessons.'.$one->state),
            'written_by' => self::person($one->writtenBy), 'written_at' => $one->created_at?->toIso8601String(), 'reviewed_by' => self::person($one->reviewedBy), 'reviewed_at' => $one->reviewed_at?->toIso8601String(), 'review_note' => $one->review_note,
        ];
    }

    /** @return array<string, mixed> */
    public static function step(StrategyDecisionStep $one): array
    {
        return [
            'step' => $one->step, 'said' => Said::of('strategy_board.steps.'.$one->step, array_map(static fn (mixed $its): mixed => is_array($its) && isset($its['key']) ? Said::fromKept($its) : $its, $one->with)),
            'from' => $one->from_state, 'to' => $one->to_state, 'version' => $one->version, 'note' => $one->note, 'by' => self::person($one->by), 'at' => $one->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function calibration(StrategyCalibration $one): array
    {
        return [
            'id' => (int) $one->id, 'kind' => $one->kind, 'kind_name' => Calibrations::called($one->kind), 'state' => $one->state, 'state_name' => Said::of('strategy_board.calibration.states.'.$one->state), 'counts' => $one->counts, 'does' => Said::of('strategy_board.calibration.does', ['kind' => Said::of('strategy_board.kinds.'.$one->kind)]),
            'reviewed_by' => self::person($one->reviewedBy), 'reviewed_at' => $one->reviewed_at?->toIso8601String(), 'review_note' => $one->review_note, 'suggested_at' => $one->created_at?->toIso8601String(),
        ];
    }

    /** @return array{id: int, name: string}|null */
    public static function person(?User $one): ?array
    {
        return $one === null ? null : ['id' => (int) $one->id, 'name' => $one->name];
    }

    /** What the money of a company takes to be read, for a page that says why it is not there. */
    public static function hasFinance(User $reader, int $company): bool
    {
        return CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_VIEW_FINANCE, $company);
    }
}
