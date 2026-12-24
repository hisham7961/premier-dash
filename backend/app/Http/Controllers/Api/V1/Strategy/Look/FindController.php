<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Look;

use App\Domain\Strategy\Discovery\AimKind;
use App\Domain\Strategy\Discovery\FindsDesk;
use App\Domain\Strategy\Discovery\Relevance;
use App\Domain\Strategy\Discovery\WhatWasRead;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Look\CorrectEvidenceRequest;
use App\Http\Requests\Strategy\Look\DecideAboutAFindRequest;
use App\Http\Requests\Strategy\Look\SameAsRequest;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Http\Support\ListQuery;
use App\Http\Support\LookView;
use App\Http\Support\Refusal;
use App\Jobs\Strategy\MatchFindsAgain;
use App\Models\LegalEntity;
use App\Models\StrategyFind;
use App\Models\StrategyParty;
use App\Models\StrategyWatchItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What was found, why it is believed to fit, what speaks against it, and what a person says to it. */
final class FindController extends Controller
{
    private const SORTABLE = ['relevance' => 'relevance', 'found_on' => 'found_on', 'seen_on' => 'seen_on', 'name' => 'name', 'id' => 'id'];

    public function __construct(private readonly FindsDesk $finds, private readonly PartyBook $parties, private readonly CompanyKnowledge $knowledge) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $said = $request->validate([
            ...ListQuery::rules(self::SORTABLE), 'kind' => ['nullable', Rule::in(AimKind::ALL)], 'strength' => ['nullable', Rule::in(StrategyFind::STRENGTHS)], 'decision' => ['nullable', Rule::in(StrategyFind::STATES)],
            'closeness' => ['nullable', Rule::in(StrategyFind::CLOSENESS)], 'run_id' => ['nullable', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:120'],
        ]);
        $any = StrategyFind::query()->where('strategy_finds.legal_entity_id', $entity->id)->with('party')
            ->when($said['kind'] ?? null, static fn (Builder $any, string $one): Builder => $any->where('kind', $one))
            ->when($said['closeness'] ?? null, static fn (Builder $any, string $one): Builder => $any->where('closeness', $one))
            ->when($said['run_id'] ?? null, static fn (Builder $any, int $one): Builder => $any->where('last_run_id', $one))
            ->when($said['search'] ?? null, static function (Builder $any, string $words): Builder {
                $like = '%'.addcslashes(trim($words), '%_\\').'%';

                return $any->where(static fn (Builder $one): Builder => $one->where('name', 'ilike', $like)->orWhere('host', 'ilike', $like));
            });
        $counts = (clone $any)->reorder()->selectRaw('strength, count(*) as n')->groupBy('strength')->pluck('n', 'strength');
        $any->when($said['strength'] ?? null, static fn (Builder $one, string $strength): Builder => $one->where('strength', $strength))
            ->when($said['decision'] ?? null, static fn (Builder $one, string $decision): Builder => $one->decided($decision));
        $found = ListQuery::apply($any, $request, self::SORTABLE, 'found_on');

        return response()->json(['data' => array_map(LookView::find(...), $found->items()), 'meta' => [
            ...ListQuery::meta($found, $request, self::SORTABLE, 'found_on'), 'kinds' => LookView::all('kinds', AimKind::ALL), 'decisions' => LookView::all('decisions', StrategyFind::STATES), 'closeness' => LookView::all('closeness', StrategyFind::CLOSENESS),
            'strengths' => array_map(static fn (string $one): array => [...(array) LookView::said('strengths', $one), 'count' => (int) ($counts[$one] ?? 0)], StrategyFind::STRENGTHS),
        ]]);
    }

    public function show(Request $request, LegalEntity $entity, int $find, EvidenceDesk $evidence, ScoreDesk $scores): JsonResponse
    {
        $one = $this->one($entity, $find);

        if ($one === null) {
            return Refusal::notFound('strategy_look');
        }

        /** @var User $reader */
        $reader = $request->user();
        $rests = $evidence->of($one, $reader);
        $same = $one->party === null ? [] : $this->parties->mayBeTheSame($one->party);
        $ours = $one->party === null ? [] : $this->parties->companiesOf($reader, [$one->party]);

        return response()->json(['data' => [
            ...LookView::find($one), 'score' => LookView::score($one->score), 'trend' => $scores->trend(Relevance::MODEL, $entity, $one), 'claims' => LookView::claims($one->claims ?? []),
            'evidence' => EvidenceAnswer::of($rests, WhatWasRead::addresses($rests->rows->map(static fn ($row): int => (int) ($row->source['version_id'] ?? 0))->filter()->unique()->values()->all())),
            'may_be_the_same' => array_map(static fn (array $other): array => ['party_id' => (int) $other['party']->id, 'name' => $other['party']->name, 'why' => $other['why']], $same),
            'is_company_of_the_group' => $ours === [] ? null : ['id' => (int) reset($ours)->id, 'name' => reset($ours)->displayName('en'), 'name_ar' => reset($ours)->displayName('ar')],
            'decided_by' => LookView::person($one->decidedBy), 'decided_at' => $one->decided_at?->toIso8601String(), 'decided_because' => $one->decided_because, 'profile_version_id' => $one->profile_version_id, 'last_run_id' => $one->last_run_id,
            'followed' => StrategyWatchItem::query()->where('legal_entity_id', $entity->id)->where('strategy_find_id', $one->id)->where('state', '!=', StrategyWatchItem::STOPPED)->with(['watchlist', 'owner', 'party'])->orderBy('id')->limit(20)->get()->map(static fn (StrategyWatchItem $any): array => LookView::item($any, $request->user()))->all(),
        ]]);
    }

    public function confirm(DecideAboutAFindRequest $request, LegalEntity $entity, int $find): JsonResponse
    {
        return $this->decide($request, $entity, $find, StrategyFind::CONFIRMED);
    }

    public function exclude(DecideAboutAFindRequest $request, LegalEntity $entity, int $find): JsonResponse
    {
        return $this->decide($request, $entity, $find, StrategyFind::EXCLUDED);
    }

    public function reject(DecideAboutAFindRequest $request, LegalEntity $entity, int $find): JsonResponse
    {
        return $this->decide($request, $entity, $find, StrategyFind::REJECTED);
    }

    /** It is the same as somebody who is in the book already. That one stays. */
    public function sameAs(SameAsRequest $request, LegalEntity $entity, int $find): JsonResponse
    {
        $one = $this->one($entity, $find);

        if ($one === null) {
            return Refusal::notFound('strategy_look');
        }

        if ($one->party === null) {
            return Refusal::because(['is_no_party'], 'strategy_look');
        }

        $stays = StrategyParty::query()->where('legal_entity_id', $entity->id)->where('state', '!=', StrategyParty::MERGED)->whereKeyNot($one->party->id)->find(StrategyParty::whichCountsFor((int) $request->validated('party_id')));

        if ($stays === null) {
            return Refusal::notFound('strategy_look');
        }

        $this->parties->merge($stays, $one->party, $request->user(), (string) $request->validated('because'));

        return response()->json(['data' => LookView::find($this->one($entity, $find))]);
    }

    public function correct(CorrectEvidenceRequest $request, LegalEntity $entity, int $find, EvidenceDesk $evidence): JsonResponse
    {
        $one = $this->one($entity, $find);

        if ($one === null) {
            return Refusal::notFound('strategy_look');
        }

        $wrong = $evidence->of($one, $request->user())->rows->firstWhere('id', $request->integer('evidence_id'));

        if ($wrong === null) {
            return Refusal::because(['evidence_not_of_this'], 'strategy_look');
        }

        $this->finds->correct($one, $this->knowledge->of($entity), $wrong, $request->validated('right'), (string) $request->validated('because'), $request->user());

        return $this->show($request, $entity, $find, $evidence, app(ScoreDesk::class));
    }

    public function matchAgain(Request $request, LegalEntity $entity): JsonResponse
    {
        MatchFindsAgain::dispatch((int) $entity->id, (int) $request->user()->id);

        return response()->json(['data' => ['is_queued' => true]], 202);
    }

    private function decide(DecideAboutAFindRequest $request, LegalEntity $entity, int $find, string $to): JsonResponse
    {
        $one = $this->one($entity, $find);

        if ($one === null) {
            return Refusal::notFound('strategy_look');
        }

        if ($one->decision() === $to) {
            return Refusal::because(['decided_already'], 'strategy_look', 409);
        }

        $this->finds->decide($one, $to, $request->user(), $request->because());

        return response()->json(['data' => LookView::find($this->one($entity, $find))]);
    }

    private function one(LegalEntity $entity, int $find): ?StrategyFind
    {
        return StrategyFind::query()->where('legal_entity_id', $entity->id)->with(['party', 'score', 'decidedBy'])->find($find);
    }
}
