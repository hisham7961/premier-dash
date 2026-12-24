<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Group;

use App\Domain\Access\MissingPermission;
use App\Domain\Strategy\Center\GroupInView;
use App\Domain\Strategy\Group\BetweenThem;
use App\Domain\Strategy\Group\Comparison;
use App\Domain\Strategy\Group\GroupDesk;
use App\Domain\Strategy\Group\Scenario;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Group\GroupRecordRequest;
use App\Http\Requests\Strategy\Group\MoveRequest;
use App\Http\Resources\Strategy\GroupAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyGroupView;
use App\Models\StrategyGroupViewVersion;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** What was written about several companies at once. It is there where every one of them is in view. */
final class GroupRecordsController extends Controller
{
    private const PER_PAGE = 25;

    private const CONFLICT = ['changed_meanwhile'];

    public function __construct(private readonly GroupInView $group, private readonly GroupDesk $desk) {}

    public function index(Request $request): JsonResponse
    {
        $asked = $request->validate(['kind' => ['sometimes', Rule::in(StrategyGroupView::KINDS)], 'set_aside' => ['sometimes', 'boolean'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $page = StrategyGroupView::query()->with('writer')->when(isset($asked['kind']), static fn ($of) => $of->where('kind', $asked['kind']))
            ->when(! ($asked['set_aside'] ?? false), static fn ($of) => $of->where('state', '!=', StrategyGroupView::SET_ASIDE))->latest('updated_at')->latest('id')->paginate(self::PER_PAGE);

        return response()->json([
            'data' => array_map(static fn (StrategyGroupView $one): array => GroupAnswer::record($one), $page->items()),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()],
            'scope' => GroupAnswer::scope($this->group),
        ]);
    }

    public function store(GroupRecordRequest $request, string $kind): JsonResponse
    {
        $lacks = $request->user()->firstMissing(GroupDesk::needs($kind));

        if ($lacks !== null) {
            throw MissingPermission::of($lacks, $request->user());
        }

        $ids = array_map(intval(...), $request->validated('company_ids'));
        $companies = $this->group->companies->whereIn('id', $ids)->values();

        // One that is not in view, not theirs or not there is refused in the same words.
        if ($companies->count() !== count($ids)) {
            return Refusal::because(['unknown_company'], 'strategy_group');
        }

        [$record, $problems] = $this->desk->open($kind, $companies, $request->validated('name'), $request->validated('language'), $request->content(), $request->user(), $request->validated('request_key'));

        return $record === null ? Refusal::because($problems, 'strategy_group') : response()->json(['data' => $this->whole($record, $request->user()), 'scope' => GroupAnswer::scope($this->group)], $record->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, StrategyGroupView $record): JsonResponse
    {
        return response()->json(['data' => $this->whole($record, $request->user()), 'scope' => GroupAnswer::scope($this->group)]);
    }

    public function update(GroupRecordRequest $request, StrategyGroupView $record): JsonResponse
    {
        return $this->after($this->desk->change($record, $request->validated('name'), $request->validated('language'), $request->content(), $request->validated('because'), (int) $request->validated('version'), $request->user()), $record, $request->user());
    }

    public function move(MoveRequest $request, StrategyGroupView $record): JsonResponse
    {
        return $this->after($this->desk->move($record, $request->validated('to'), $request->validated('because'), $request->validated('despite'), (int) $request->validated('version'), $request->user()), $record, $request->user());
    }

    public function versions(StrategyGroupView $record): JsonResponse
    {
        return response()->json(['data' => $record->versions()->with('maker')->limit(100)->get()->map(static fn (StrategyGroupViewVersion $one): array => GroupAnswer::version($one))->all()]);
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, StrategyGroupView $record, User $reader): JsonResponse
    {
        return $problems === []
            ? response()->json(['data' => $this->whole($record->refresh(), $reader), 'scope' => GroupAnswer::scope($this->group)])
            : Refusal::because($problems, 'strategy_group', array_intersect($problems, self::CONFLICT) === [] ? 422 : 409);
    }

    /** @return array<string, mixed> */
    private function whole(StrategyGroupView $record, User $reader): array
    {
        $companies = GroupDesk::companiesOf($record);
        $content = $record->content;

        return [...GroupAnswer::record($record, $companies), 'content' => array_diff_key($content, ['proposal' => 1]), ...match ($record->kind) {
            StrategyGroupView::COMPARISON => $this->compared($companies, $content, $reader),
            StrategyGroupView::SCENARIO => ['companies_then' => array_map(static fn (array $one): array => [
                ...$one, 'options' => array_map(GroupAnswer::choice(...), $one['options']),
            ], app(Scenario::class)->of($companies, $content['choices'], $reader)), 'said' => Said::of('strategy_group.scenario.beside')],
            StrategyGroupView::COLLABORATION => ['between' => app(BetweenThem::class)->all($companies), 'said' => Said::of('strategy_group.collaboration.signs_nothing')],
            default => [],
        }];
    }

    /**
     * @param  Collection<int, LegalEntity>  $companies
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    private function compared(Collection $companies, array $content, User $reader): array
    {
        $comparison = app(Comparison::class);
        $worked = $comparison->worked($companies, $content, $reader);

        return [
            'worked' => GroupAnswer::worked($worked, $content['currency'], $content['available']),
            'proposal' => ! isset($content['proposal']) ? null : [
                ...$content['proposal'], 'by' => User::query()->withTrashed()->find($content['proposal']['by'])?->name,
                'since' => $comparison->since($companies, $content, $worked, $reader),
            ],
        ];
    }
}
