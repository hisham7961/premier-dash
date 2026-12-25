<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Board;

use App\Domain\Strategy\Board\DecisionDesk;
use App\Domain\Strategy\Center\Inbox;
use App\Domain\Strategy\Center\InboxEntry;
use App\Domain\Strategy\Contracts\Proposal;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Board\InboxRequest;
use App\Http\Requests\Strategy\Board\MarkEntryRequest;
use App\Http\Requests\Strategy\Board\TakeToTheBoardRequest;
use App\Http\Resources\Strategy\BoardAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyDecision;
use Illuminate\Http\JsonResponse;

/** The one list of what waits for somebody in the strategic center, whichever part of it asks. */
final class InboxController extends Controller
{
    private const PER_PAGE = 50;

    public function __construct(private readonly Inbox $inbox) {}

    public function index(InboxRequest $request, LegalEntity $entity): JsonResponse
    {
        $reader = $request->user();
        $told = $this->inbox->of($entity, $reader);
        [$whose, $shown] = [$request->validated('whose', 'mine'), $request->validated('shown', 'now')];
        $all = array_values(array_filter($told['entries'], static fn (InboxEntry $one): bool => $whose === 'all' || $one->isTheirs === ($whose === 'mine')));
        $now = array_values(array_filter($all, static fn (InboxEntry $one): bool => match ($shown) {
            'now' => $one->putOffUntil === null,
            'put_off' => $one->putOffUntil !== null,
            default => true,
        }));
        $ofTheKind = array_values(array_filter($now, static fn (InboxEntry $one): bool => $request->validated('kind', $one->first->kind) === $one->first->kind));
        $open = array_values(array_filter($ofTheKind, static fn (InboxEntry $one): bool => $request->validated('severity', $one->severity) === $one->severity));
        $behind = static fn (array $entries): array => array_values(array_unique(array_merge(...array_map(static fn (InboxEntry $one): array => $one->moreBehind, $entries))));
        // Of what was chosen, and whatever its severity: what waits behind the last one told may press more than that one.
        $more = $shown === 'put_off' ? array_values(array_filter($told['put_off_behind'], static fn (string $kind): bool => $request->validated('kind', $kind) === $kind)) : $behind($ofTheKind);
        $moreOfAll = $behind($now);
        $per = (int) $request->validated('per_page', self::PER_PAGE);
        $page = (int) $request->validated('page', 1);
        $counted = static fn (array $entries, callable $by): array => array_count_values(array_map($by, $entries));

        return response()->json([
            'data' => array_map(static fn (InboxEntry $one): array => BoardAnswer::entry($one, (int) $entity->id, $reader), array_slice($open, ($page - 1) * $per, $per)),
            'meta' => [
                'total' => count($open), 'current_page' => $page, 'per_page' => $per, 'last_page' => max(1, (int) ceil(count($open) / $per)),
                'counts' => [
                    'by_severity' => array_replace(array_fill_keys(Severity::ALL, 0), $counted($now, static fn (InboxEntry $one): string => $one->severity)),
                    'by_kind' => array_map(static fn (string $kind, int $count): array => ['kind' => $kind, 'name' => self::kindName($kind), 'count' => $count, 'has_more' => in_array($kind, $moreOfAll, true)], array_keys($its = $counted($now, static fn (InboxEntry $one): string => $one->first->kind)), array_values($its)),
                    'overdue' => count(array_filter($now, static fn (InboxEntry $one): bool => $one->isOverdue)),
                    'put_off' => count(array_filter($all, static fn (InboxEntry $one): bool => $one->putOffUntil !== null)),
                ],
                // A part that failed, or that told only of the first of what waits in it, is said, or the list would read as all there is.
                'is_whole' => $told['could_not_say'] === 0 && $more === [],
                'could_not_say' => $told['could_not_say'] === 0 ? null : Said::of('strategy_board.inbox.could_not_say', ['count' => $told['could_not_say']]),
                'more' => $more === [] ? null : Said::of('strategy_board.inbox.more', ['kinds' => [
                    'en' => implode(', ', array_map(static fn (string $kind): string => self::kindName($kind)->in('en'), $more)),
                    'ar' => implode('، ', array_map(static fn (string $kind): string => self::kindName($kind)->in('ar'), $more)),
                ]]),
            ],
        ]);
    }

    public function mark(MarkEntryRequest $request, LegalEntity $entity): JsonResponse
    {
        $problems = $this->inbox->mark($entity, $request->user(), $request->validated('kind'), (int) $request->validated('record_id'), $request->validated('put_off_until'), $request->validated('note'));

        return $problems === [] ? $this->one($request, $entity, $request->validated('kind'), (int) $request->validated('record_id')) : Refusal::because($problems, 'strategy_board');
    }

    /** What waits is made a question of the board, with where it came from. The thing itself keeps waiting where it is. */
    public function take(TakeToTheBoardRequest $request, LegalEntity $entity, DecisionDesk $desk, CompanyKnowledge $knowledge): JsonResponse
    {
        $entry = $this->find($request, $entity, $request->validated('kind'), (int) $request->validated('record_id'));

        if ($entry === null) {
            return Refusal::because(['it_does_not_wait'], 'strategy_board');
        }

        if ($entry->first->kind === 'board.decision') {
            return Refusal::because(['it_is_a_decision_already'], 'strategy_board');
        }

        // The question names the thing in its own words, so whoever may not see the thing may not see the question.
        // Where nobody knows what the thing takes, it is not named.
        $needs = $this->inbox->needsOf($entity, $entry->first);
        $asked = $needs === null ? Said::of('strategy_board.asked.something', ['kind' => self::kindName($entry->first->kind)]) : $entry->first->title;
        $id = $desk->propose($knowledge->of($entity), new Proposal($request->validated('as'), $asked, $entry->severity, $entry->first->kind.':'.$entry->first->recordId, $entry->first->link, $entry->dueOn, needs: $needs ?? []), $request->user());

        return response()->json(['data' => BoardAnswer::decision(StrategyDecision::query()->whateverItNeeds()->findOrFail($id))], 201);
    }

    private function one(MarkEntryRequest $request, LegalEntity $entity, string $kind, int $record): JsonResponse
    {
        $entry = $this->find($request, $entity, $kind, $record);

        return response()->json(['data' => $entry === null ? null : BoardAnswer::entry($entry, (int) $entity->id, $request->user())]);
    }

    private function find(MarkEntryRequest|TakeToTheBoardRequest $request, LegalEntity $entity, string $kind, int $record): ?InboxEntry
    {
        return array_find($this->inbox->of($entity, $request->user())['entries'], static fn (InboxEntry $one): bool => $one->first->kind === $kind && $one->first->recordId === $record);
    }

    private static function kindName(string $kind): Said
    {
        $key = 'strategy_board.inbox.kinds.'.str_replace('.', '_', $kind);

        return Said::of(trans()->has($key, 'en', false) ? $key : 'strategy_board.inbox.kinds.other');
    }
}
