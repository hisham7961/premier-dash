<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Hub;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Hooks\HubHealth;
use App\Domain\Fabric\Events\Again;
use App\Domain\Fabric\Events\AgainRefused;
use App\Domain\Fabric\Events\EventType;
use App\Domain\Fabric\Events\Foreseen;
use App\Domain\Fabric\Events\Hearers;
use App\Domain\Fabric\Events\HubWords;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Hub\PlayAgainRequest;
use App\Http\Requests\Enterprise\Hub\WhichEventsRequest;
use App\Http\Support\Refusal;
use App\Models\ConnectDelivery;
use App\Models\ConnectSource;
use App\Models\FabricEvent;
use App\Models\FabricEventReplay;
use App\Models\FabricEventReplayed;
use App\Models\FabricEventTurn;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** What happened at the sources of a company, who heard of it and what came of it, and events played again. */
final class EventsController extends Controller
{
    private const WITH = ['turns', 'connectSource:id,name'];

    public function __construct(private readonly EventAnswer $answer, private readonly Again $again, private readonly Hearers $hearers, private readonly HubHealth $health) {}

    public function index(WhichEventsRequest $request, LegalEntity $entity, EntityClock $clock): JsonResponse
    {
        $zone = $clock->zoneOf($entity)['zone'];
        $day = static fn (?string $given, int $add): ?CarbonImmutable => $given === null ? null : CarbonImmutable::parse($given, $zone)->addDays($add)->utc();
        $page = FabricEvent::query()->with(self::WITH)
            ->when($request->validated('type'), static fn ($all, $type) => $all->where('type', $type))
            ->when($request->validated('severity'), static fn ($all, $severity) => $all->where('severity', $severity))
            ->when($request->validated('source'), static fn ($all, $source) => $all->where('connect_source_id', $source))
            ->when($request->validated('turn'), static fn ($all, $state) => $all->whereHas('turns', static fn ($turns) => $turns->where('state', $state)))
            ->when($day($request->validated('from'), 0), static fn ($all, $from) => $all->where('occurred_at', '>=', $from))
            ->when($day($request->validated('to'), 1), static fn ($all, $to) => $all->where('occurred_at', '<', $to))
            ->orderByDesc('occurred_at')->orderByDesc('id')->paginate(50);

        return response()->json([
            'data' => $page->getCollection()->map(fn (FabricEvent $one): array => $this->answer->line($one, $request->user()))->all(),
            'meta' => [
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
                'types' => array_map(static fn (string $type): array => ['code' => $type] + EventType::names($type), EventType::all()),
                'severities' => array_map(static fn (string $one): array => HubWords::of('severity', $one), FabricEvent::SEVERITIES),
                'turns' => array_map(static fn (string $one): array => HubWords::of('turn', $one), [FabricEventTurn::SET_ASIDE, FabricEventTurn::HELD_BACK, FabricEventTurn::WAITING, FabricEventTurn::DROPPED]),
                'hearers' => $this->who(),
                'sources' => ConnectSource::query()->where('state', ConnectSource::GIVEN)->orderBy('name')->get(['id', 'name'])->map(static fn (ConnectSource $one): array => ['id' => (int) $one->id, 'name' => $one->name])->all(),
                'health' => $this->health->now(),
                'may' => $this->answer->may($request->user(), (int) $entity->id),
            ],
        ]);
    }

    /** One event with the whole of its trace: the message or the reading it came by, the fact, who heard of it, what came of that, and whether it was played again. */
    public function show(Request $request, int $entity, FabricEvent $event): JsonResponse
    {
        $event->load(self::WITH);
        // What a reading brought carries the number of the reading, and only a message has a name of its own.
        $message = Str::isUuid($event->correlation) ? ConnectDelivery::query()->where('correlation', $event->correlation)->first() : null;
        $run = preg_match('/^run:(\d+)$/D', $event->correlation, $found) === 1 ? (int) $found[1] : null;
        $again = FabricEventReplayed::query()->with('replay.asker:id,name')->where('fabric_event_id', $event->id)->orderByDesc('id')->limit(50)->get();

        return response()->json(['data' => $this->answer->line($event, $request->user()) + [
            'version' => $event->version,
            'message' => $message === null ? null : $this->answer->message($message, $request->user(), false),
            'run_id' => $run,
            'record_id' => $event->fabric_record_id === null ? null : (int) $event->fabric_record_id,
            'together' => FabricEvent::query()->where('correlation', $event->correlation)->whereKeyNot($event->id)->count(),
            'again' => $again->groupBy('fabric_event_replay_id')->map(fn ($its): array => $this->answer->replay($its->first()->replay, $its))->values()->all(),
            'hearers' => $this->who(),
            'may' => $this->answer->may($request->user(), (int) $event->legal_entity_id),
        ]]);
    }

    /** What would happen, were these played again. Nothing does. */
    public function foresee(PlayAgainRequest $request, LegalEntity $entity): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $entity): JsonResponse {
            $all = $this->again->foresee((int) $entity->id, $this->ids($request), $request->validated('hearer'));

            return response()->json(['data' => [
                'happens' => count(array_filter($all, static fn (Foreseen $one): bool => $one->happens())),
                'each' => array_map(static fn (Foreseen $one): array => ['event_id' => $one->event, 'hearer' => HubWords::of('hearers', $one->hearer), 'what' => HubWords::of('foreseen', $one->what)], $all),
            ]]);
        });
    }

    public function again(PlayAgainRequest $request, LegalEntity $entity): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $entity): JsonResponse {
            $replay = $this->again->of((int) $entity->id, $this->ids($request), $request->validated('why'), $request->user(), $request->validated('hearer'));

            return response()->json(['data' => $this->answer->replay($replay->load('asker:id,name'), $replay->items()->get())], 202);
        });
    }

    /** The last fifty times something was played again, by whom and why, and what came of it. */
    public function replays(): JsonResponse
    {
        return response()->json(['data' => FabricEventReplay::query()->with(['asker:id,name', 'items'])->orderByDesc('id')->limit(50)->get()->map(fn (FabricEventReplay $one): array => $this->answer->replay($one, $one->items, false))->all()]);
    }

    /** How the hub does in the whole installation, for those who run it. */
    public function everywhere(LegalEntityContext $entities): JsonResponse
    {
        return response()->json(['data' => $entities->runUnscoped(fn (): array => $this->health->now())]);
    }

    /** @return list<int> */
    private function ids(PlayAgainRequest $request): array
    {
        return array_map(intval(...), $request->validated('events'));
    }

    /** @return list<array{code: string, en: string, ar: string}> */
    private function who(): array
    {
        return array_map(static fn (string $one): array => HubWords::of('hearers', $one), array_keys($this->hearers->all()));
    }

    /** @param  \Closure(): JsonResponse  $does */
    private function unlessRefused(\Closure $does): JsonResponse
    {
        try {
            return $does();
        } catch (AgainRefused $refused) {
            return $refused->status === 404 ? Refusal::notFound('enterprise_hub') : Refusal::because([$refused->why], 'enterprise_hub', $refused->status);
        }
    }
}
