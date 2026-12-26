<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Runs;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Connect\Runs\InWords;
use App\Domain\Connect\Runs\RunDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Runs\WhichRunsRequest;
use App\Models\ConnectRun;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Each reading with what came of it. */
final class RunsController extends Controller
{
    use SaysWhyNotRead;

    public const WITH = ['stream', 'connectSource', 'asker', 'stopper'];

    public function __construct(private readonly RunDesk $desk) {}

    public function index(WhichRunsRequest $request): JsonResponse
    {
        $page = ConnectRun::query()->with(self::WITH)
            ->when($request->validated('source'), static fn ($query, $source) => $query->where('connect_source_id', $source))
            ->when($request->validated('account'), static fn ($query, $account) => $query->where('connect_account_id', $account))
            ->when($request->validated('state'), static fn ($query, $state) => $query->where('state', $state))
            ->when($request->validated('dataset'), static fn ($query, $dataset) => $query->whereHas('stream', static fn ($stream) => $stream->where('dataset', $dataset)))
            ->orderByDesc('id')->paginate(50);

        return response()->json([
            'data' => $page->getCollection()->map(static fn (ConnectRun $run): array => self::told($run, $request->user()))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, int $entity, ConnectRun $run): JsonResponse
    {
        return response()->json(['data' => self::told($run->loadMissing(self::WITH), $request->user())]);
    }

    public function stop(Request $request, int $entity, ConnectRun $run): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => response()->json(['data' => self::told($this->desk->stop($run, $request->user())->fresh(self::WITH), $request->user())]));
    }

    public function goOn(Request $request, int $entity, ConnectRun $run): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => response()->json(['data' => self::told($this->desk->goOn($run, $request->user())->fresh(self::WITH), $request->user())]));
    }

    /** @return array<string, mixed> */
    public static function told(ConnectRun $run, User $reader): array
    {
        $may = CompanyAuthority::holdsForEntity($reader, Permissions::ENTERPRISE_CONNECT, (int) $run->legal_entity_id);
        $told = (array) $run->told;

        return [
            'id' => (int) $run->id,
            'source' => ['id' => (int) $run->connect_source_id, 'name' => $run->connectSource?->name],
            'dataset' => ['code' => $run->stream->dataset] + InWords::both("enterprise_facts.datasets.{$run->stream->dataset}"),
            'mode' => InWords::of('mode', $run->mode),
            'from' => $run->from_day?->toDateString(), 'to' => $run->to_day?->toDateString(), 'since_at' => $run->since_at?->utc()->toIso8601ZuluString(),
            'state' => InWords::of('run', $run->state), 'why' => InWords::why($run->why, $run->detail),
            // Nobody asked for it: the clock did.
            'asked_by' => self::person($run->asker), 'stopped_by' => self::person($run->stopper),
            'asked_at' => $run->created_at?->utc()->toIso8601ZuluString(), 'began_at' => $run->began_at?->utc()->toIso8601ZuluString(), 'ended_at' => $run->ended_at?->utc()->toIso8601ZuluString(),
            'next_at' => $run->state === ConnectRun::QUEUED ? $run->due_at?->utc()->toIso8601ZuluString() : null,
            'tries' => $run->tries, 'pages' => $run->pages, 'seconds' => $run->seconds,
            'rows' => ['told' => $run->told_total] + array_combine($what = ['seen', 'fresh', 'changed', 'same', 'older', 'gone', 'refused'], array_map(static fn (string $one): int => (int) $run->getAttribute("rows_{$one}"), $what)),
            // Words and fields the provider told that nobody described yet, and fields a new reading could not fill.
            'unknown' => ['words' => (object) ($told['words'] ?? []), 'left' => (object) ($told['left'] ?? [])],
            'connector_version' => $run->manifest_version,
            'may' => $may && $run->isLive() ? [$run->state === ConnectRun::STOPPED ? 'go_on' : 'stop'] : [],
        ];
    }
}
