<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Memory;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Knowledge\KnowledgeDesk;
use App\Domain\Workforce\Knowledge\OfficeDay;
use App\Domain\Workforce\Knowledge\ReadsLog;
use App\Domain\Workforce\Knowledge\Recalling;
use App\Domain\Workforce\Knowledge\Sight;
use App\Domain\Workforce\Knowledge\SourceAsk;
use App\Domain\Workforce\Knowledge\Sources;
use App\Domain\Workforce\Knowledge\WhatItRestsOn;
use App\Domain\Workforce\Knowledge\Words;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\KeepKnowledgeRequest;
use App\Http\Resources\Workforce\KnowledgeView;
use App\Http\Support\Refusal;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceKnowledge;
use App\Models\WorkforceKnowledgeRead;
use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What an office keeps, looked through and put right by people. */
final class KnowledgeController extends Controller
{
    public const VIEWS = ['holds', 'coming', 'waiting', 'outdated', 'past', 'forgotten', 'all'];

    /** Whether a source moved on or is closed is asked of the source, so this many are looked at and the answer says when there were more. */
    private const ASKED_OF_THEIR_SOURCE = 500;

    public function __construct(private readonly KnowledgeDesk $desk, private readonly WhatItRestsOn $restsOn, private readonly Sources $sources, private readonly OfficeDay $day, private readonly ReadsLog $log) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        $asked = $request->validate([
            'view' => ['nullable', 'string', Rule::in(self::VIEWS)],
            'layer' => ['nullable', 'string', Rule::in(WorkforceKnowledge::LAYERS)],
            'kind' => ['nullable', 'string', Rule::in(WorkforceKnowledge::KINDS)],
            'department_id' => ['nullable', 'integer'],
            'deployment_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'integer', 'between:1,1000'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);
        $reader = $request->user();
        $today = $this->day->of($office);
        $sight = Sight::of($me = ActingFor::person($reader, $office), $today);
        $view = $asked['view'] ?? 'holds';
        [$page, $perPage] = [(int) ($asked['page'] ?? 1), (int) ($asked['per_page'] ?? 25)];
        $query = self::inView($sight->narrow(WorkforceKnowledge::query()), $view, $today)->with(KnowledgeView::WITH);

        foreach (['layer', 'kind', 'department_id', 'deployment_id'] as $by) {
            isset($asked[$by]) && $query->where($by, $asked[$by]);
        }

        $words = Words::asked($asked['q'] ?? '');
        $ask = $this->sources->ask($me, [], $today);
        $isWhole = true;

        if ($words !== []) {
            Words::narrow($query, $words);
            $isWhole = $this->leaveOutWhatIsClosed($query, $ask, $sight);
        } elseif (trim($asked['q'] ?? '') !== '') {
            $query->whereRaw('1 = 0');
        }

        if ($view === 'outdated') {
            $some = $query->orderByDesc('id')->limit(self::ASKED_OF_THEIR_SOURCE + 1)->get();
            $isWhole = $isWhole && $some->count() <= self::ASKED_OF_THEIR_SOURCE;
            $stand = $this->restsOn->of($some->all(), $ask, $sight);
            $late = $some->filter(static fn (WorkforceKnowledge $one): bool => $one->isOver($today) || $stand[(int) $one->id]->outOfDate !== null)->values();
            [$total, $rows] = [$late->count(), $late->forPage($page, $perPage)->values()];
        } else {
            $total = (clone $query)->count();
            $rows = $query->orderByDesc($view === 'forgotten' ? 'forgotten_at' : 'observed_on')->orderByDesc('id')->forPage($page, $perPage)->get();
            $stand = $this->restsOn->of($rows->all(), $ask, $sight);
        }

        $shown = new KnowledgeView($office, $reader, $sight, $today);
        $this->log->leave($me, WorkforceKnowledgeRead::SEARCH, $asked['q'] ?? '', $rows->map(Recalling::key(...))->values()->all());
        $counts = static fn (string $of): array => array_replace(array_fill_keys(WorkforceKnowledge::LAYERS, 0), self::inView($sight->narrow(WorkforceKnowledge::query()), $of, $today)->groupBy('layer')->selectRaw('layer, count(*) as many')->pluck('many', 'layer')->map(static fn (mixed $many): int => (int) $many)->all());

        return response()->json([
            'data' => $rows->map(static fn (WorkforceKnowledge $one): array => $shown->of($one, $stand[(int) $one->id]))->all(),
            'meta' => [
                'total' => $total, 'current_page' => $page, 'per_page' => $perPage, 'last_page' => max(1, (int) ceil($total / $perPage)), 'is_whole' => $isWhole, 'today' => $today,
                'counts' => ['holds' => $counts('holds'), 'waiting' => $counts('waiting')],
                'departments' => WorkforceDepartment::query()->whereNull('archived_at')->when(! $sight->keeps, static fn (Builder $its): Builder => $its->whereKey($sight->departments))->orderBy('position')->orderBy('id')->get()
                    ->map(static fn (WorkforceDepartment $one): array => ['id' => (int) $one->id, 'name' => $one->name_en, 'name_ar' => $one->name_ar])->all(),
                // Whose memory one may look through, write to or preview: all of them for who manages it, otherwise those one answers for.
                'employees' => WorkforceDeployment::query()->with('employee')->where('state', '!=', WorkforceDeployment::RETIRED)->when(! $sight->keeps, static fn (Builder $its): Builder => $its->whereKey($sight->employees))->orderBy('id')->get()
                    ->map(KnowledgeView::employee(...))->filter()->values()->all(),
                'may' => self::may($office, $reader, $sight),
            ],
        ]);
    }

    public function show(Request $request, WorkforceOffice $office, WorkforceKnowledge $knowledge): JsonResponse
    {
        $me = ActingFor::person($request->user(), $office);
        $this->log->leave($me, WorkforceKnowledgeRead::OPENED, '', [Recalling::key($knowledge)]);

        return $this->told($me, $knowledge);
    }

    public function store(KeepKnowledgeRequest $request, WorkforceOffice $office): JsonResponse
    {
        return $this->kept($request, $office);
    }

    public function correct(KeepKnowledgeRequest $request, WorkforceOffice $office, WorkforceKnowledge $knowledge): JsonResponse
    {
        return $this->kept($request, $office, (int) $knowledge->id);
    }

    public function decide(Request $request, WorkforceOffice $office, WorkforceKnowledge $knowledge): JsonResponse
    {
        $said = $request->validate([
            'agrees' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
            'kind' => ['nullable', 'string', Rule::in(WorkforceKnowledge::KINDS)],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
            'has_read_it' => ['nullable', 'boolean'],
        ]);

        return $this->answered($this->desk->decide($knowledge, $request->boolean('agrees'), $request->user(), $said['note'] ?? null, $said['kind'] ?? null, $said['valid_until'] ?? null, $request->boolean('has_read_it')), $request->user(), $office, $knowledge);
    }

    public function end(Request $request, WorkforceOffice $office, WorkforceKnowledge $knowledge): JsonResponse
    {
        $said = $request->validate(['why' => ['required', 'string', 'max:1000']]);

        return $this->answered($this->desk->end($knowledge, $said['why'], $request->user()), $request->user(), $office, $knowledge);
    }

    public function forget(Request $request, WorkforceOffice $office, WorkforceKnowledge $knowledge): JsonResponse
    {
        $said = $request->validate(['why' => ['required', 'string', Rule::in(KnowledgeDesk::WHY_FORGOTTEN)]]);

        return $this->answered($this->desk->forget($knowledge, $said['why'], $request->user()), $request->user(), $office, $knowledge);
    }

    public function hold(Request $request, WorkforceOffice $office, WorkforceKnowledge $knowledge): JsonResponse
    {
        $said = $request->validate(['on' => ['required', 'boolean'], 'why' => ['nullable', 'string', 'max:1000']]);

        return $this->answered($this->desk->hold($knowledge, $request->boolean('on'), $said['why'] ?? null, $request->user()), $request->user(), $office, $knowledge);
    }

    /** @param  list<string>  $problems */
    public static function refused(array $problems): JsonResponse
    {
        return $problems === ['not_found'] ? Refusal::notFound('workforce_memory') : Refusal::because($problems, 'workforce_memory', $problems === ['not_permitted'] ? 403 : 422);
    }

    private function kept(KeepKnowledgeRequest $request, WorkforceOffice $office, ?int $replaces = null): JsonResponse
    {
        $me = ActingFor::person($request->user(), $office);
        [$id, $problems] = $this->desk->remember($me, $request->toKeep($replaces));

        return $problems === [] ? $this->told($me, Sight::of($me, $this->day->of($office))->narrow(WorkforceKnowledge::query())->findOrFail($id), 201) : self::refused($problems);
    }

    /**
     * What is withheld is not found by its words either. An item with no source of its own needs no asking.
     *
     * @param  Builder<WorkforceKnowledge>  $found
     * @return bool whether all of them could be asked; those that were not are left out
     */
    private function leaveOutWhatIsClosed(Builder $found, SourceAsk $ask, Sight $sight): bool
    {
        $some = (clone $found)->whereNotNull('source_kind')->orderByDesc('observed_on')->orderByDesc('id')->limit(self::ASKED_OF_THEIR_SOURCE + 1)->get();
        $asked = $some->take(self::ASKED_OF_THEIR_SOURCE);
        $stand = $this->restsOn->of($asked->all(), $ask, $sight);
        $open = $asked->reject(static fn (WorkforceKnowledge $one): bool => $stand[(int) $one->id]->isGone)->modelKeys();
        $found->where(static fn (Builder $any): Builder => $any->whereNull('source_kind')->orWhereKey($open));

        return $some->count() === $asked->count();
    }

    /** @param  list<string>  $problems */
    private function answered(array $problems, User $by, WorkforceOffice $office, WorkforceKnowledge $item): JsonResponse
    {
        return $problems === [] ? $this->told(ActingFor::person($by, $office), $item) : self::refused($problems);
    }

    private function told(ActingFor $me, WorkforceKnowledge $item, int $status = 200): JsonResponse
    {
        $today = $this->day->of($me->office);
        $sight = Sight::of($me, $today);
        $chain = $this->chain($item, $sight);
        $stand = $this->restsOn->of($chain, $this->sources->ask($me, [], $today), $sight);
        $shown = new KnowledgeView($me->office, $me->user, $sight, $today);
        $its = array_find($chain, static fn (WorkforceKnowledge $one): bool => $one->id === $item->id) ?? $item->fresh(KnowledgeView::WITH) ?? $item;
        $made = $sight->narrow(WorkforceKnowledge::query())->where('source_kind', WhatItRestsOn::KNOWLEDGE)->where('source_id', (string) $item->id)->orderBy('id')->get(['id', 'kind', 'about', 'forgotten_at'])
            ->map(static fn (WorkforceKnowledge $one): array => ['id' => (int) $one->id, 'kind' => $one->kind, 'about' => $one->forgotten_at !== null || ($stand[(int) $item->id]->isGone ?? true) ? null : $one->about])->all();

        return response()->json(['data' => $shown->of($its, $stand[(int) $its->id] ?? $this->restsOn->of([$its], $this->sources->ask($me, [], $today), $sight)[(int) $its->id]) + [
            // The oldest first, with those that waited or were refused left out.
            'history' => array_map(static fn (WorkforceKnowledge $one): array => $shown->of($one, $stand[(int) $one->id]), $chain),
            'made_from_it' => $made,
            'use' => $sight->keeps || OfficesInReach::holdsFor($me->user, Permissions::WORKFORCE_VIEW_AUDIT, $me->office) ? $this->use($item) : null,
        ]], $status);
    }

    /** @return list<WorkforceKnowledge> its former versions, itself and those after it, as far as this reader may read them */
    private function chain(WorkforceKnowledge $item, Sight $sight): array
    {
        $chain = [];

        foreach (['replaces_id' => 'array_unshift', 'replaced_by_id' => 'array_push'] as $to => $put) {
            for ($id = $to === 'replaces_id' ? $item->id : $item->fresh()?->replaced_by_id; $id !== null && count($chain) < 50; $id = $one->{$to}) {
                $one = $sight->narrow(WorkforceKnowledge::query())->with(KnowledgeView::WITH)->find($id);

                if ($one === null) {
                    break;
                }

                $put($chain, $one);
            }
        }

        return $chain;
    }

    /** @return array{times: int, last_at: string|null, last: list<array<string, mixed>>} who was told it, of what the log still holds */
    private function use(WorkforceKnowledge $item): array
    {
        $reads = WorkforceKnowledgeRead::query()->whereJsonContains('items', Recalling::key($item))->whereIn('purpose', [WorkforceKnowledgeRead::RECALL, WorkforceKnowledgeRead::PREVIEW]);
        $last = (clone $reads)->with(['reader', 'deployment.employee'])->orderByDesc('read_at')->orderByDesc('id')->limit(10)->get();

        return ['times' => $reads->count(), 'last_at' => $last->first()?->read_at->toIso8601String(), 'last' => $last->map(static fn (WorkforceKnowledgeRead $one): array => [
            'at' => $one->read_at->toIso8601String(), 'purpose' => $one->purpose, 'by' => KnowledgeView::person($one->reader), 'through' => KnowledgeView::employee($one->deployment), 'order_id' => $one->order_id === null ? null : (int) $one->order_id,
        ])->all()];
    }

    /**
     * @param  Builder<WorkforceKnowledge>  $items
     * @return Builder<WorkforceKnowledge>
     */
    private static function inView(Builder $items, string $view, string $today): Builder
    {
        $holds = static fn (Builder $its): Builder => $its->where(static fn (Builder $any): Builder => $any->whereNull('valid_until')->orWhere('valid_until', '>=', $today));

        return match ($view) {
            'holds' => $holds($items->where('state', WorkforceKnowledge::APPROVED))->where(static fn (Builder $any): Builder => $any->whereNull('valid_from')->orWhere('valid_from', '<=', $today)),
            // Agreed on, and its first day is still to come.
            'coming' => $holds($items->where('state', WorkforceKnowledge::APPROVED))->where('valid_from', '>', $today),
            'waiting' => $holds($items->where('state', WorkforceKnowledge::PROPOSED)),
            'outdated' => $items->where('state', WorkforceKnowledge::APPROVED)->where(static fn (Builder $any): Builder => $any->where('valid_until', '<', $today)->orWhereNotNull('source_kind')),
            'past' => $items->whereNull('forgotten_at')->where(static fn (Builder $any): Builder => $any->whereIn('state', [WorkforceKnowledge::REFUSED, WorkforceKnowledge::EXPIRED, WorkforceKnowledge::REPLACED])->orWhere('valid_until', '<', $today)),
            'forgotten' => $items->whereNotNull('forgotten_at'),
            default => $items,
        };
    }

    /** @return list<string> */
    private static function may(WorkforceOffice $office, User $reader, Sight $sight): array
    {
        return array_keys(array_filter([
            'propose' => true,
            'keep' => $sight->keeps,
            'preview' => $sight->keeps,
            'agree_on_terms' => OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_GOVERN, $office),
            'read_the_log' => OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_VIEW_AUDIT, $office),
        ]));
    }
}
