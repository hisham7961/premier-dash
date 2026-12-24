<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Guard;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Guard\Course;
use App\Domain\Strategy\Guard\IncidentDesk;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Guard\CloseIncidentRequest;
use App\Http\Requests\Strategy\Guard\JudgeIncidentRequest;
use App\Http\Requests\Strategy\Guard\ListIncidentsRequest;
use App\Http\Requests\Strategy\Guard\SayWhyRequest;
use App\Http\Requests\Strategy\Guard\SnoozeIncidentRequest;
use App\Http\Requests\Strategy\Guard\TakeIncidentRequest;
use App\Http\Resources\Strategy\GuardAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyIncident;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What the guardians found, and what somebody does with it. */
final class IncidentsController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(private readonly IncidentDesk $desk) {}

    public function index(ListIncidentsRequest $request, LegalEntity $entity): JsonResponse
    {
        $state = $request->validated('state', 'live');
        $whose = $request->validated('whose');
        $found = StrategyIncident::query()->with('holder')
            ->when($state === 'live', static fn ($all) => $all->whereIn('state', StrategyIncident::LIVE))
            ->when(! in_array($state, ['live', 'all'], true), static fn ($all) => $all->where('state', $state))
            ->when($request->validated('guardian'), static fn ($all, string $guardian) => $all->where('guardian', $guardian))
            ->when($request->validated('severity'), static fn ($all, string $severity) => $all->where('severity', $severity))
            ->when($whose === 'mine', static fn ($all) => $all->where('holder_id', $request->user()->id))
            ->when($whose === 'nobody', static fn ($all) => $all->whereNull('holder_id'))
            ->orderByRaw("array_position(array['critical','high','medium','low'], severity::text)")->orderByDesc('last_changed_at')->orderByDesc('id')->paginate((int) $request->validated('per_page', self::PER_PAGE));

        return response()->json([
            'data' => array_map(GuardAnswer::incident(...), $found->items()),
            'meta' => ['total' => $found->total(), 'current_page' => $found->currentPage(), 'per_page' => $found->perPage(), 'last_page' => $found->lastPage(), 'withheld' => self::withheld()],
        ]);
    }

    public function show(Request $request, LegalEntity $entity, StrategyIncident $incident): JsonResponse
    {
        return $this->answer($incident, $request->user());
    }

    /** The figure it is about, month after month. No figure is a kind of incident nothing is measured for, or one this reader may not see. */
    public function course(LegalEntity $entity, StrategyIncident $incident, Course $course, CompanyKnowledge $knowledge): JsonResponse
    {
        return response()->json(['data' => GuardAnswer::course($course->of($knowledge->of($entity), $incident))]);
    }

    /** Whoever could take it: they reach the company and may see every figure it rests on. */
    public function people(LegalEntity $entity, StrategyIncident $incident): JsonResponse
    {
        return response()->json(['data' => CompanyAuthority::peopleHoldingAt(Permissions::STRATEGY_VIEW, Book::ofEntity($entity))
            ->filter(static fn (User $one): bool => (bool) $one->is_active && IncidentDesk::maySee($one, $incident))
            ->sortBy('name')->map(static fn (User $one): array => ['id' => (int) $one->id, 'name' => $one->name])->values()->all()]);
    }

    public function take(TakeIncidentRequest $request, LegalEntity $entity, StrategyIncident $incident): JsonResponse
    {
        $holder = $request->has('holder_id') ? User::query()->where('is_active', true)->find($request->integer('holder_id')) : $request->user();

        // Somebody who is not there and somebody who may not see it are answered alike.
        return $this->after($holder === null ? ['may_not_see_it'] : $this->desk->take($incident, $request->user(), $holder), $incident, $request->user());
    }

    public function snooze(SnoozeIncidentRequest $request, LegalEntity $entity, StrategyIncident $incident): JsonResponse
    {
        return $this->after($this->desk->snooze($incident, $request->user(), CarbonImmutable::parse($request->validated('until')), $request->validated('note')), $incident, $request->user());
    }

    public function mute(SayWhyRequest $request, LegalEntity $entity, StrategyIncident $incident): JsonResponse
    {
        return $this->after($this->desk->mute($incident, $request->user(), $request->validated('note')), $incident, $request->user());
    }

    public function wake(Request $request, LegalEntity $entity, StrategyIncident $incident): JsonResponse
    {
        return $this->after($this->desk->wake($incident, $request->user()), $incident, $request->user());
    }

    public function close(CloseIncidentRequest $request, LegalEntity $entity, StrategyIncident $incident): JsonResponse
    {
        $quiet = (int) $incident->watcher()->value('quiet_days');

        return $this->after($this->desk->close($incident, $request->user(), $request->validated('verdict'), $request->validated('note'), $quiet), $incident, $request->user());
    }

    public function judge(JudgeIncidentRequest $request, LegalEntity $entity, StrategyIncident $incident): JsonResponse
    {
        return $this->after($this->desk->judge($incident, $request->user(), $request->validated('verdict'), $request->validated('note')), $incident, $request->user());
    }

    /** Open incidents that rest on figures this reader may not see: how many, and nothing else of them. */
    public static function withheld(): int
    {
        return StrategyIncident::query()->whateverItNeeds()->whereIn('state', StrategyIncident::LIVE)->count() - StrategyIncident::query()->whereIn('state', StrategyIncident::LIVE)->count();
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, StrategyIncident $incident, User $reader): JsonResponse
    {
        return $problems === [] ? $this->answer($incident->refresh(), $reader) : Refusal::because($problems, 'strategy_guard');
    }

    private function answer(StrategyIncident $incident, User $reader): JsonResponse
    {
        return response()->json(['data' => GuardAnswer::wholeIncident($incident->load('holder'), $reader)]);
    }
}
