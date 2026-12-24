<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Know;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Profile\Facts\FactDraft;
use App\Domain\Strategy\Profile\Facts\FactShape;
use App\Domain\Strategy\Profile\Facts\Origin;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Know\AskToCorrectRequest;
use App\Http\Requests\Strategy\Know\BecauseRequest;
use App\Http\Requests\Strategy\Know\DecideFactsRequest;
use App\Http\Requests\Strategy\Know\ShowOutsideRequest;
use App\Http\Requests\Strategy\Know\StateFactRequest;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Http\Resources\Strategy\KnowAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyEvidence;
use App\Models\StrategyProfileFact;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The single statements about a company: what waits, what holds, what became of it, and who said so. */
final class FactController extends Controller
{
    private const WORDS = 'strategy_know';

    public function __construct(private readonly FactBook $facts, private readonly EntityClock $clock, private readonly AuditLogger $audit) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'state' => ['sometimes', Rule::in([...StrategyProfileFact::STATES, 'conflicts', 'all'])],
            'section' => ['sometimes', Rule::in(FactShape::SECTIONS)],
            'origin' => ['sometimes', Rule::in([Origin::BOOKS, Origin::REGISTER, Origin::DERIVED, Origin::PERSON, Origin::IMPORT, Origin::PUBLIC, Origin::MODEL])],
        ]);
        $state = $asked['state'] ?? StrategyProfileFact::PROPOSED;
        $of = StrategyProfileFact::query()->where('legal_entity_id', $entity->id)->when(isset($asked['section']), static fn (Builder $some): Builder => $some->where('section', $asked['section']))
            ->when(isset($asked['origin']), static fn (Builder $some): Builder => $some->where('origin', $asked['origin']));
        $alive = (clone $of)->whereIn('state', [StrategyProfileFact::PROPOSED, StrategyProfileFact::CONFIRMED])->get();
        $conflicts = FactBook::conflicts($alive);
        $disputed = array_merge(...array_values($conflicts));

        $page = $of->with(['statedBy', 'decidedBy'])
            ->when($state === 'conflicts', static fn (Builder $some): Builder => $some->whereKey($disputed))
            ->when(in_array($state, StrategyProfileFact::STATES, true), static fn (Builder $some): Builder => $some->where('state', $state))
            ->orderBy('section')->orderBy('key')->orderBy('market')->orderByDesc('id')->paginate(50);

        return response()->json([
            'data' => array_map(static fn (StrategyProfileFact $one): array => [...KnowAnswer::fact($one), 'is_disputed' => in_array((int) $one->id, $disputed, true)], $page->items()),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'conflicts' => count($conflicts), 'waiting' => $alive->where('state', StrategyProfileFact::PROPOSED)->count()],
        ]);
    }

    public function show(Request $request, LegalEntity $entity, StrategyProfileFact $fact, EvidenceDesk $evidence, StrategyTasks $tasks): JsonResponse
    {
        $all = StrategyProfileFact::query()->atThePlaceOf($fact)->with(['statedBy', 'decidedBy'])->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => [
            ...KnowAnswer::fact($fact->load(['statedBy', 'decidedBy'])),
            'is_disputed' => in_array((int) $fact->id, array_merge(...array_values(FactBook::conflicts($all))), true),
            'evidence' => EvidenceAnswer::of($evidence->of($fact, $request->user())),
            'history' => $all->reject(static fn (StrategyProfileFact $one): bool => $one->id === $fact->id)->map(KnowAnswer::fact(...))->values()->all(),
            'tasks' => $tasks->about($fact, $request->user()),
        ]]);
    }

    /** What somebody says. Where something else holds, they name the statement they have seen and replace. */
    public function store(StateFactRequest $request, LegalEntity $entity): JsonResponse
    {
        $said = $request->validated();
        [$key, $value, $problems] = $this->read($said);
        $paper = isset($said['rests_on']) ? StrategyEvidence::query()->where('legal_entity_id', $entity->id)->where('kind', EvidenceKind::DOCUMENT)->find($said['rests_on']) : null;

        if (isset($said['rests_on']) && $paper === null) {
            $problems[] = 'paper_not_found';
        }

        if ($problems !== []) {
            return Refusal::because($problems, self::WORDS);
        }

        $by = $request->user();
        $needs = FactShape::needsOnceConfirmed($said['section'], []);
        $rests = $paper === null
            ? new EvidenceDraft(EvidenceKind::STATEMENT, ['text' => self::written($value), 'by' => (int) $by->id], Standing::OWNER_STATED, needs: $needs)
            : new EvidenceDraft(EvidenceKind::DOCUMENT, array_filter(['attachment_id' => (int) $paper->source['attachment_id'], 'page' => $said['page'] ?? null]), Standing::OWNER_STATED, said: Said::fromKept($paper->said), needs: $needs);

        [$fact, $problems] = $this->facts->state($entity, new FactDraft(
            section: $said['section'], key: (string) $key, value: $value, origin: Origin::PERSON, basis: 'person:'.$by->id.':'.now()->format('Uu'), on: $this->clock->today($entity)->toDateString(),
            evidence: [$rests], language: $said['language'] ?? null, needs: $needs,
        ), $by, isset($said['instead_of']) ? (int) $said['instead_of'] : null, (bool) ($said['is_public'] ?? false));

        if ($problems !== [] || $fact === null) {
            return Refusal::because($problems, self::WORDS);
        }

        $this->told('stated', $fact, $by);

        return response()->json(['data' => KnowAnswer::fact($fact->load(['statedBy', 'decidedBy']))], $fact->wasRecentlyCreated ? 201 : 200);
    }

    /** Each is decided for itself, so that one that was decided meanwhile keeps none of the others back. */
    public function decide(DecideFactsRequest $request, LegalEntity $entity): JsonResponse
    {
        $decisions = collect($request->validated('decisions'))->keyBy('id');
        $found = StrategyProfileFact::query()->where('legal_entity_id', $entity->id)->whereKey($decisions->keys())->orderBy('id')->get();

        if ($found->count() !== $decisions->count()) {
            return Refusal::notFound(self::WORDS);
        }

        [$done, $refused] = [[], []];

        foreach ($found as $fact) {
            $of = $decisions[$fact->id];
            $problems = $this->facts->decide($entity, $fact, (bool) $of['is_so'], $request->user(), (bool) ($of['is_public'] ?? false), $request->validated('because'));

            if ($problems === []) {
                $done[] = (int) $fact->id;
                $this->told($of['is_so'] ? 'confirmed' : 'refused', $fact, $request->user());
            } else {
                $refused[] = ['id' => (int) $fact->id, 'problems' => $problems, 'details' => Refusal::sentences($problems, self::WORDS)];
            }
        }

        return $done === [] ? Refusal::because(array_merge(...array_column($refused, 'problems')), self::WORDS) : response()->json(['data' => ['done' => $done, 'refused' => $refused]]);
    }

    public function withdraw(BecauseRequest $request, LegalEntity $entity, StrategyProfileFact $fact): JsonResponse
    {
        return $this->settled($this->facts->withdraw($entity, $fact, $request->user(), $request->validated('because')), 'withdrawn', $fact, $request->user());
    }

    public function outside(ShowOutsideRequest $request, LegalEntity $entity, StrategyProfileFact $fact): JsonResponse
    {
        $may = (bool) $request->validated('is_public');

        return $this->settled($this->facts->mayBeNamedOutside($entity, $fact, $may), $may ? 'opened' : 'closed', $fact, $request->user());
    }

    /** Give somebody the work of finding out what is right. */
    public function ask(AskToCorrectRequest $request, LegalEntity $entity, StrategyProfileFact $fact, StrategyTasks $tasks): JsonResponse
    {
        $to = $request->validated('to') === null ? null : User::query()->find($request->validated('to'));

        if ($request->validated('to') !== null && $to === null) {
            return Refusal::because(['this_person_cannot_hold_it'], 'strategy_bridges');
        }

        [$id, $problems] = $tasks->open($fact, 'strategy.know.correct', new TaskAsk((string) $request->validated('text'), targetOn: $request->validated('target_on')), $request->user(), $to);

        return $problems !== [] ? Refusal::because($problems, 'strategy_bridges') : response()->json(['data' => ['task_id' => $id, 'tasks' => $tasks->about($fact, $request->user())]], 201);
    }

    /**
     * @param  array<string, mixed>  $said
     * @return array{0: string|null, 1: string|array<string, mixed>|null, 2: list<string>}
     */
    private function read(array $said): array
    {
        if ($said['is_unknown'] ?? false) {
            $key = $said['key'] ?? FactShape::notKnown($said['section']);

            return FactShape::mayBeUnknown($said['section'], $key) || $key === FactShape::notKnown($said['section']) ? [$key, null, []] : [null, null, ['no_such_statement']];
        }

        // What replaces a statement stands where that one stood.
        return FactShape::read($said['section'], $said['value'], $said['key'] ?? null);
    }

    /** @param  list<string>  $problems */
    private function settled(array $problems, string $what, StrategyProfileFact $fact, User $by): JsonResponse
    {
        if ($problems !== []) {
            return Refusal::because($problems, self::WORDS);
        }

        $this->told($what, $fact, $by);

        return response()->json(['data' => KnowAnswer::fact(StrategyProfileFact::query()->whateverItNeeds()->with(['statedBy', 'decidedBy'])->findOrFail($fact->id))]);
    }

    /** What was said stays in the fact. The log names the place it was said at. */
    private function told(string $what, StrategyProfileFact $fact, User $by): void
    {
        $this->audit->log('strategy.profile.fact_'.$what, $fact, context: ['legal_entity_id' => (int) $fact->legal_entity_id, 'section' => $fact->section], actor: $by);
    }

    /** @param  string|array<string, mixed>|null  $value */
    private static function written(string|array|null $value): string
    {
        return match (true) {
            $value === null => '-',
            is_string($value) => $value,
            default => implode(', ', array_map(static fn (mixed $one): string => is_array($one) ? implode(', ', array_filter($one, is_scalar(...))) : (string) $one, array_values($value))),
        };
    }
}
