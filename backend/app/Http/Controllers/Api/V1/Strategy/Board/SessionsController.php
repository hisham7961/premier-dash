<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Board;

use App\Domain\Access\AuditLogger;
use App\Domain\Strategy\Board\BoardPaper;
use App\Domain\Strategy\Board\BoardRoom;
use App\Domain\Strategy\Board\Calibrations;
use App\Domain\Strategy\Board\NumbersInWords;
use App\Domain\Strategy\Board\Packet;
use App\Domain\Strategy\Ports\PutsIntoWords;
use App\Domain\Strategy\Ports\SeatsOfTheBoard;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Board\GiveWorkRequest;
use App\Http\Requests\Strategy\Board\ListSessionsRequest;
use App\Http\Requests\Strategy\Board\MarkRecommendationRequest;
use App\Http\Requests\Strategy\Board\WordsRequest;
use App\Http\Resources\Strategy\BoardAnswer;
use App\Http\Support\Refusal;
use App\Jobs\Strategy\HoldTheBoard;
use App\Models\LegalEntity;
use App\Models\StrategyBoardSession;
use App\Models\StrategyBoardWords;
use App\Models\StrategyDecision;
use App\Models\User;
use App\Providers\Strategy\BoardProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The meetings of the board: calling one, reading what each voice said, and what somebody thought of it. */
final class SessionsController extends Controller
{
    private const PER_PAGE = 25;

    public function index(ListSessionsRequest $request, LegalEntity $entity): JsonResponse
    {
        $found = StrategyBoardSession::query()->where('legal_entity_id', $entity->id)->with(['calledBy', 'decision.holder', 'decision.askedBy'])
            ->when($request->validated('state'), static fn ($all, string $state) => $all->where('state', $state))
            ->orderByDesc('id')->paginate((int) $request->validated('per_page', self::PER_PAGE));

        return response()->json([
            'data' => array_map(static fn (StrategyBoardSession $one): array => [...BoardAnswer::session($one), 'decision' => BoardAnswer::decision($one->decision)], $found->items()),
            'meta' => ['total' => $found->total(), 'current_page' => $found->currentPage(), 'per_page' => $found->perPage(), 'last_page' => $found->lastPage()],
        ]);
    }

    public function convene(Request $request, LegalEntity $entity, StrategyDecision $decision, BoardRoom $room): JsonResponse
    {
        [$session, $problems] = $room->convene($decision, $request->user());

        if ($session === null) {
            return Refusal::because($problems, 'strategy_board');
        }

        // Asked for twice, it is one meeting, and the second is given the first.
        if ($problems === []) {
            HoldTheBoard::dispatch((int) $entity->id, (int) $session->id);
        }

        return response()->json(['data' => BoardAnswer::session($session->refresh())], $problems === [] ? 201 : 200);
    }

    public function show(Request $request, LegalEntity $entity, StrategyBoardSession $session, SeatsOfTheBoard $seats, StrategyTasks $tasks): JsonResponse
    {
        $result = $session->result()->first();

        return response()->json(['data' => [
            ...BoardAnswer::wholeSession($session, $seats->seats(), $request->user()),
            'work_to_settle' => $result === null ? [] : $tasks->about($result, $request->user()),
        ]]);
    }

    /** One piece of work out of what is missing, for one meeting. */
    public function settle(GiveWorkRequest $request, LegalEntity $entity, StrategyBoardSession $session, StrategyTasks $tasks): JsonResponse
    {
        $result = $session->result()->first();

        if ($result === null) {
            return Refusal::because([$session->state === StrategyBoardSession::HEARD ? 'part_not_shown' : 'the_board_was_not_heard'], 'strategy_board');
        }

        $for = $request->validated('for_id') === null ? null : User::query()->where('is_active', true)->find($request->validated('for_id'));

        if ($request->validated('for_id') !== null && $for === null) {
            return Refusal::because(['holder_may_not_see_it'], 'strategy_board');
        }

        [$id, $problems] = $tasks->open($result, BoardProvider::SETTLE, new TaskAsk($request->validated('title'), $request->validated('detail'), $request->validated('target_on')), $request->user(), $for);

        return $id === null ? Refusal::because($problems, 'strategy_bridges') : response()->json(['data' => $tasks->about($result, $request->user())], $problems === [] ? 201 : 200);
    }

    /**
     * A finished meeting in the words of a model. It is given what this reader may see and nothing more, and
     * where one number in its answer was not given to it, the answer is not kept and not shown.
     */
    public function words(WordsRequest $request, LegalEntity $entity, StrategyBoardSession $session, PutsIntoWords $words, AuditLogger $audit): JsonResponse
    {
        if ($session->state !== StrategyBoardSession::HEARD) {
            return Refusal::because(['the_board_was_not_heard'], 'strategy_board');
        }

        [$voice, $language, $reader] = [$request->validated('voice'), $request->validated('language'), $request->user()];
        $kept = $session->words()->where('voice', $voice)->where('language', $language)->orderByDesc('id')->first();

        if ($kept !== null) {
            return response()->json(['data' => BoardAnswer::words($kept)]);
        }

        $voices = $session->voices()->when($voice !== null, static fn ($all) => $all->where('voice', $voice))->orderBy('id')->get();
        $result = $voice === null ? $session->result()->first() : null;

        if ($voices->isEmpty() || ($voice === null && $result === null)) {
            return Refusal::because(['part_not_shown'], 'strategy_board');
        }

        $open = Packet::fromKept($session->packet)->without($reader, (int) $entity->id);
        // Only what these voices were given, or a model would tell one of them of facts it never had.
        $given = $voice === null ? $open : new Packet(array_intersect_key($open->facts, array_flip($voices->first()->given)));
        $paper = new BoardPaper((int) $session->id, (int) $entity->id, (string) $session->version()->value('question'), $given, $voices->all(), $result);
        $told = $words->about($paper, $reader, $language);

        if ($told === null) {
            return Refusal::because(['no_words_now'], 'strategy_board');
        }

        $strange = NumbersInWords::strange($told->text, $paper);

        if ($strange !== []) {
            $audit->log('strategy.board.words_refused', $session, [], ['model' => $told->model, 'numbers' => count($strange)], actor: $reader);

            return Refusal::because(['words_hold_other_numbers'], 'strategy_board');
        }

        $row = StrategyBoardWords::query()->create([
            'legal_entity_id' => $entity->id, 'session_id' => $session->id, 'voice' => $voice, 'language' => $told->language, 'text' => $told->text, 'model' => $told->model, 'provider' => $told->provider, 'written_at' => $told->writtenAt, 'asked_by' => $reader->id,
            // Whoever reads it reads everything it was made of.
            'needs' => Packet::together([$given->needsOf(array_keys($given->facts)), $result->needs ?? [], ...$voices->map(static fn ($one): array => $one->needs ?? [])->all()]),
        ]);

        $audit->log('strategy.board.words_kept', $session, [], ['model' => $told->model, 'voice' => $voice, 'language' => $told->language], actor: $reader);

        return response()->json(['data' => BoardAnswer::words($row)], 201);
    }

    public function mark(MarkRecommendationRequest $request, LegalEntity $entity, StrategyBoardSession $session, Calibrations $calibrations): JsonResponse
    {
        if ($session->state === StrategyBoardSession::HEARD && $session->result()->first() === null) {
            return Refusal::because(['part_not_shown'], 'strategy_board');
        }

        [$mark, $problems] = $calibrations->mark($session, $request->validated('mark'), $request->validated('because'), $request->user());

        return $mark === null ? Refusal::because($problems, 'strategy_board') : response()->json(['data' => ['mark' => $mark->mark, 'because' => $mark->because, 'at' => $mark->created_at?->toIso8601String()]]);
    }

    public function unmark(Request $request, LegalEntity $entity, StrategyBoardSession $session, Calibrations $calibrations): JsonResponse
    {
        return response()->json(['data' => ['taken_back' => $calibrations->takeBack($session, $request->user())]]);
    }
}
