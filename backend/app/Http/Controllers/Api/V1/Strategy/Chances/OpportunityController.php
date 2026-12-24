<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Chances;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Strategy\Chances\ChanceDesk;
use App\Domain\Strategy\Chances\ChanceScore;
use App\Domain\Strategy\Chances\ChanceType;
use App\Domain\Strategy\Chances\ChanceWords as Words;
use App\Domain\Strategy\Chances\FollowUp;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Scoring\Score;
use App\Domain\Strategy\Watching\WhoCanOwn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Chances\AddOpportunityEvidenceRequest;
use App\Http\Requests\Strategy\Chances\AnswerOpportunityMoveRequest;
use App\Http\Requests\Strategy\Chances\BeginOpportunityRequest;
use App\Http\Requests\Strategy\Chances\ChangeOpportunityRequest;
use App\Http\Requests\Strategy\Chances\CountedReadingRequest;
use App\Http\Requests\Strategy\Chances\GiveOpportunityTaskRequest;
use App\Http\Requests\Strategy\Chances\JoinOpportunityRequest;
use App\Http\Requests\Strategy\Chances\ListOpportunitiesRequest;
use App\Http\Requests\Strategy\Chances\MoveOpportunityRequest;
use App\Http\Requests\Strategy\Chances\ReviewOpportunityRequest;
use App\Http\Requests\Strategy\Chances\SayOfOpportunityRequest;
use App\Http\Resources\Strategy\ChanceAnswer;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyEvidence;
use App\Models\StrategyOpportunity as One;
use App\Models\StrategyOpportunityLook;
use App\Models\StrategyOpportunityMove as Move;
use App\Models\StrategyOpportunityReading;
use App\Models\StrategyOpportunityReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What a company could do next: what was found, what is known of it, its stages, and what came of it. */
final class OpportunityController extends Controller
{
    private const PER_PAGE = 25;

    /** Ranked by priority as each reader sees it, which only works over all of them at once. */
    public const RANKED_AT_MOST = 1000;

    public const ON_A_BOARD = 12;

    /** Somebody else was there first, or it waits for somebody: look again and save again. */
    private const CONFLICTS = ['somebody_was_faster', 'somebody_wrote_a_newer_one', 'waits_for_an_answer', 'look_is_under_way', 'is_known_already'];

    public function __construct(
        private readonly ChanceAnswer $answer, private readonly ChanceDesk $desk, private readonly CompanyKnowledge $knowledge, private readonly ChanceScore $score, private readonly FollowUp $follow, private readonly ApprovalGate $gate,
    ) {}

    public function index(ListOpportunitiesRequest $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validated();
        $reader = $request->user();
        $perPage = (int) ($asked['per_page'] ?? self::PER_PAGE);
        $page = (int) ($asked['page'] ?? 1);
        $found = $this->asked($asked, $reader);
        $total = (clone $found)->count();

        if (($asked['sort'] ?? 'priority') === 'priority') {
            $ranked = $this->ranked($found->limit(self::RANKED_AT_MOST)->get()->all(), $entity, $reader);
            $rows = array_map(fn (array $one): array => $this->answer->row($one[0], $entity, $reader, $one[1]), array_slice($ranked, ($page - 1) * $perPage, $perPage));
        } else {
            $found = $asked['sort'] === 'due' ? $found->reorder()->orderByRaw('least(next_step_on, next_review_on) nulls last')->orderByDesc('id') : $found;
            $rows = $found->forPage($page, $perPage)->get()->map(fn (One $one): array => $this->answer->row($one, $entity, $reader))->all();
        }

        return response()->json(['data' => $rows, 'meta' => ['total' => $total, 'current_page' => $page, 'per_page' => $perPage, 'last_page' => max(1, (int) ceil($total / $perPage)), 'withheld' => $this->answer->isWithheld($reader, $entity), ...$this->aboutTheList($entity, $reader)]]);
    }

    /** The same by stages, the first of each. */
    public function board(ListOpportunitiesRequest $request, LegalEntity $entity): JsonResponse
    {
        $reader = $request->user();
        $byStage = $this->asked([...array_diff_key($request->validated(), ['stage' => 1]), 'stage' => 'all'], $reader)->limit(self::RANKED_AT_MOST)->get()->groupBy('stage');

        return response()->json(['data' => array_map(fn (string $stage): array => [
            'stage' => Words::coded('stages', $stage), 'total' => $byStage->get($stage)?->count() ?? 0,
            'rows' => array_map(fn (array $one): array => $this->answer->row($one[0], $entity, $reader, $one[1]), array_slice($this->ranked($byStage->get($stage)?->all() ?? [], $entity, $reader), 0, self::ON_A_BOARD)),
        ], One::STAGES), 'meta' => ['withheld' => $this->answer->isWithheld($reader, $entity), ...$this->aboutTheList($entity, $reader)]]);
    }

    /** What may be chosen in the forms. */
    public function choices(Request $request, LegalEntity $entity): JsonResponse
    {
        $who = $this->knowledge->of($entity)->without($request->user());

        return response()->json(['data' => [
            'types' => Words::list('types', ChanceType::ALL), 'scopes' => Words::list('scopes', ChanceType::SCOPES), 'stages' => Words::list('stages', One::STAGES), 'fields' => Words::list('fields', ChanceDesk::FIELDS),
            'levels' => Words::list('levels', array_keys(ChanceScore::LEVELS)), 'abilities' => Words::list('levels', ['none', 'partly', 'enough']), 'basis' => Words::list('basis', ['verified', 'quoted', 'observed', 'assumed']),
            'ways' => Words::list('ways', FollowUp::WAYS), 'outcomes' => Words::list('outcomes', StrategyOpportunityReview::OUTCOMES), 'people' => WhoCanOwn::of($who),
            'offers' => array_map(static fn ($one): array => ['key' => $one->key, 'name' => $one->name('en'), 'name_ar' => $one->name('ar')], $who->offers()),
        ]]);
    }

    /** What is kept for the company already and may stand behind something, the newest first. Nothing that was corrected since. */
    public function atHand(Request $request, LegalEntity $entity, EvidenceDesk $evidence): JsonResponse
    {
        $asked = $request->validate(['words' => ['nullable', 'string', 'max:100']]);
        $found = StrategyEvidence::query()->when(isset($asked['words']), static fn (Builder $query): Builder => $query->whereRaw('(said::text ilike ? or source::text ilike ?)', array_fill(0, 2, '%'.addcslashes($asked['words'], '%_\\').'%')))
            ->whereNotIn('id', StrategyEvidence::query()->whateverItNeeds()->whereNotNull('supersedes_id')->select('supersedes_id'))->orderByDesc('id')->limit(25)->pluck('id');

        return response()->json(['data' => EvidenceAnswer::of($evidence->among($entity, $found->all(), $request->user()))['rows']]);
    }

    public function show(Request $request, LegalEntity $entity, One $opportunity): JsonResponse
    {
        return $this->told($opportunity, $entity, $request->user());
    }

    public function store(BeginOpportunityRequest $request, LegalEntity $entity): JsonResponse
    {
        $made = $this->desk->begin($this->knowledge->of($entity), ['title' => null, 'title_ar' => null, ...$request->validated()], app()->getLocale(), $request->user());

        return is_array($made) ? $this->refused($made) : $this->told($made, $entity, $request->user(), 201);
    }

    public function update(ChangeOpportunityRequest $request, LegalEntity $entity, One $opportunity): JsonResponse
    {
        return $this->after($this->desk->change($this->knowledge->of($entity), $opportunity, array_diff_key($request->validated(), ['revision' => 1]), $request->integer('revision'), $request->user()), $opportunity, $entity, $request->user());
    }

    public function say(SayOfOpportunityRequest $request, LegalEntity $entity, One $opportunity, string $field): JsonResponse
    {
        return $this->after($this->desk->say($this->knowledge->of($entity), $opportunity, $field, $request->validated(), app()->getLocale(), $request->integer('revision'), $request->user()), $opportunity, $entity, $request->user());
    }

    public function evidence(AddOpportunityEvidenceRequest $request, LegalEntity $entity, One $opportunity): JsonResponse
    {
        return $this->after($this->desk->addEvidence($this->knowledge->of($entity), $opportunity, $request->validated('text'), $request->validated('role'), app()->getLocale(), $request->user()), $opportunity, $entity, $request->user());
    }

    public function move(MoveOpportunityRequest $request, LegalEntity $entity, One $opportunity): JsonResponse
    {
        $made = $this->desk->move($this->knowledge->of($entity), $opportunity, $request->validated(), app()->getLocale(), $request->integer('revision'), $request->user());

        return $this->after(is_array($made) ? $made : [], $opportunity, $entity, $request->user());
    }

    public function approve(AnswerOpportunityMoveRequest $request, LegalEntity $entity, One $opportunity, Move $move): JsonResponse
    {
        return $this->answered($request, $entity, $opportunity, $move, true);
    }

    public function refuse(AnswerOpportunityMoveRequest $request, LegalEntity $entity, One $opportunity, Move $move): JsonResponse
    {
        return $this->answered($request, $entity, $opportunity, $move, false);
    }

    public function withdraw(Request $request, LegalEntity $entity, One $opportunity, Move $move): JsonResponse
    {
        abort_unless((int) $move->opportunity_id === (int) $opportunity->id, 404);
        $problems = $move->state !== Move::WAITING || $move->approval_id === null ? ['not_waiting'] : $this->gate->withdraw((int) $move->approval_id, $request->user())[1];

        return $this->after($problems, $opportunity, $entity, $request->user());
    }

    public function join(JoinOpportunityRequest $request, LegalEntity $entity, One $opportunity): JsonResponse
    {
        $into = One::query()->where('legal_entity_id', $entity->id)->find($request->integer('into'));

        return $this->after($into === null ? ['not_into_this_one'] : $this->desk->join($opportunity, $into, $request->validated('because'), $request->integer('revision'), $request->user()), $opportunity, $entity, $request->user());
    }

    public function task(GiveOpportunityTaskRequest $request, LegalEntity $entity, One $opportunity): JsonResponse
    {
        $for = $request->validated('for');
        $person = $for === null ? null : User::query()->where('is_active', true)->find($for);
        $problems = $for !== null && $person === null ? ['person_not_here'] : $this->desk->giveTask($this->knowledge->of($entity), $opportunity, $request->validated('title'), $request->validated('detail'), $request->validated('on'), $person, $request->user());

        return $this->after($problems, $opportunity, $entity, $request->user());
    }

    public function followUp(Request $request, LegalEntity $entity, One $opportunity): JsonResponse
    {
        return response()->json(['data' => $this->answer->followUp($opportunity, $entity, $request->user())]);
    }

    public function counted(CountedReadingRequest $request, LegalEntity $entity, One $opportunity): JsonResponse
    {
        $kept = $this->follow->counted($this->knowledge->of($entity), $opportunity, $request->validated('measure'), $request->validated('on'), $request->validated('value'), $request->validated('how'), app()->getLocale(), $request->user());

        return $kept instanceof StrategyOpportunityReading ? response()->json(['data' => $this->answer->followUp($opportunity, $entity, $request->user())], 201) : $this->refused($kept);
    }

    public function review(ReviewOpportunityRequest $request, LegalEntity $entity, One $opportunity): JsonResponse
    {
        $kept = $this->follow->review($this->knowledge->of($entity), $opportunity, $request->validated(), app()->getLocale(), $request->integer('revision'), $request->user());

        return $kept instanceof StrategyOpportunityReview ? response()->json(['data' => $this->answer->followUp($opportunity, $entity, $request->user())], 201) : $this->refused($kept);
    }

    /** What was learned, the newest first, with what it was said about before it began. */
    public function lessons(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $page = StrategyOpportunityReview::query()->where('kind', StrategyOpportunityReview::OUTCOME)->whereHas('opportunity')->with(['opportunity.owner', 'opportunity.legalEntity', 'writtenBy'])->orderByDesc('id')->paginate((int) ($asked['per_page'] ?? self::PER_PAGE));

        return response()->json([
            'data' => array_map(fn (StrategyOpportunityReview $one): array => [...ChanceAnswer::review($one), 'opportunity' => $this->answer->row($one->opportunity, $entity, $request->user())], $page->items()),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(), 'withheld' => $this->answer->isWithheld($request->user(), $entity)],
        ]);
    }

    public function looks(Request $request, LegalEntity $entity): JsonResponse
    {
        return response()->json(['data' => StrategyOpportunityLook::query()->orderByDesc('id')->limit(14)->get()->map(fn (StrategyOpportunityLook $one): array => $this->answer->look($one, $entity, $request->user()))->all()]);
    }

    /** It is looked at the next turn, among the others that wait. */
    public function lookNow(Request $request, LegalEntity $entity): JsonResponse
    {
        $look = $this->desk->askForALook($this->knowledge->of($entity), $request->user());

        return is_array($look) ? $this->refused($look) : response()->json(['data' => $this->answer->look($look, $entity, $request->user())], 202);
    }

    private function answered(AnswerOpportunityMoveRequest $request, LegalEntity $entity, One $opportunity, Move $move, bool $isYes): JsonResponse
    {
        abort_unless((int) $move->opportunity_id === (int) $opportunity->id, 404);
        $seen = $request->validated('digest');
        $problems = match (true) {
            $move->state !== Move::WAITING || $move->approval_id === null => ['not_waiting'],
            $isYes => $this->gate->approve((int) $move->approval_id, $request->user(), $seen, $request->validated('note'))[1],
            default => $this->gate->reject((int) $move->approval_id, $request->user(), $seen, $request->validated('note'))[1],
        };

        return $this->after($problems, $opportunity, $entity, $request->user());
    }

    /**
     * @param  array<string, mixed>  $asked
     * @return Builder<One>
     */
    private function asked(array $asked, User $reader): Builder
    {
        $stage = $asked['stage'] ?? 'open';
        $like = '%'.addcslashes(mb_strtolower(trim((string) ($asked['words'] ?? ''))), '%_\\').'%';

        return One::query()->with(['owner', 'legalEntity'])
            ->when($stage === 'open', static fn (Builder $all): Builder => $all->whereIn('stage', One::OPEN))
            ->when($stage === 'settled', static fn (Builder $all): Builder => $all->whereIn('stage', One::SETTLED)->whereNull('joined_to_id'))
            ->when(in_array($stage, One::STAGES, true), static fn (Builder $all): Builder => $all->where('stage', $stage))
            ->when($asked['type'] ?? null, static fn (Builder $all, string $type): Builder => $all->where('type', $type))
            ->when($asked['country'] ?? null, static fn (Builder $all, string $country): Builder => $all->where('country', $country))
            ->when(($asked['whose'] ?? null) === 'mine', static fn (Builder $all): Builder => $all->where('owner_id', $reader->id))
            ->when(($asked['whose'] ?? null) === 'nobody', static fn (Builder $all): Builder => $all->whereNull('owner_id'))
            ->when($like !== '%%', static fn (Builder $all): Builder => $all->where(static fn (Builder $either): Builder => $either->whereRaw("lower(titled->>'en') like ?", [$like])->orWhereRaw("lower(titled->>'ar') like ?", [$like])))
            ->orderByDesc('found_on')->orderByDesc('id');
    }

    /**
     * @param  list<One>  $all
     * @return list<array{0: One, 1: Score}> the highest first, and those nobody can score yet after them
     */
    private function ranked(array $all, LegalEntity $entity, User $reader): array
    {
        $scored = array_map(fn (One $one): array => [$one, $this->score->forReader($one, $reader)], array_values($all));
        usort($scored, static fn (array $a, array $b): int => match (true) {
            $a[1]->value === null && $b[1]->value === null => bccomp($b[1]->coverage, $a[1]->coverage, 4),
            $a[1]->value === null => 1,
            $b[1]->value === null => -1,
            default => bccomp($b[1]->value, $a[1]->value, 4),
        });

        return $scored;
    }

    /** @return array<string, mixed>|null */
    /** What a list is narrowed by, and when somebody looked last. */
    private function aboutTheList(LegalEntity $entity, User $reader): array
    {
        return ['look' => $this->newestLook($entity, $reader), 'types' => Words::list('types', ChanceType::ALL), 'stages' => Words::list('stages', One::STAGES)];
    }

    private function newestLook(LegalEntity $entity, User $reader): ?array
    {
        $look = StrategyOpportunityLook::query()->orderByDesc('id')->first();

        return $look === null ? null : $this->answer->look($look, $entity, $reader);
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, One $one, LegalEntity $entity, User $reader): JsonResponse
    {
        return $problems === [] ? $this->told($one->refresh(), $entity, $reader) : $this->refused($problems);
    }

    private function told(One $one, LegalEntity $entity, User $reader, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->answer->whole($one->load('owner'), $this->knowledge->of($entity)->without($reader), $reader)], $status);
    }

    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        return Refusal::because($problems, 'strategy_chances', array_intersect($problems, self::CONFLICTS) === [] ? 422 : 409);
    }
}
