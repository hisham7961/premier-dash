<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Runs;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Connect\Runs\InWords;
use App\Domain\Connect\Runs\Refusals;
use App\Domain\Connect\Runs\RunDesk;
use App\Domain\Connect\Runs\RunRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Runs\PlayRefusedRequest;
use App\Http\Requests\Enterprise\Runs\WhichRefusedRequest;
use App\Http\Requests\Enterprise\Runs\WhyRequest;
use App\Models\ConnectRefused;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/** What could not be taken in, why, and what became of it. What it held is not shown, because it is not kept. */
final class RefusedController extends Controller
{
    use SaysWhyNotRead;

    private const WITH = ['connectSource', 'ender'];

    public function __construct(private readonly Refusals $refusals, private readonly RunDesk $desk) {}

    public function index(WhichRefusedRequest $request): JsonResponse
    {
        $page = ConnectRefused::query()->with(self::WITH)->where('state', $request->validated('state') ?? ConnectRefused::OPEN)
            ->when($request->validated('source'), static fn ($query, $source) => $query->where('connect_source_id', $source))
            ->when($request->validated('account'), static fn ($query, $account) => $query->whereIn('connect_source_id', ConnectSource::query()->where('connect_account_id', $account)->select('id')))
            ->when($request->validated('dataset'), static fn ($query, $dataset) => $query->where('dataset', $dataset))
            ->orderByDesc('last_at')->orderByDesc('id')->paginate(50);

        return response()->json([
            'data' => $page->getCollection()->map(static fn (ConnectRefused $one): array => self::told($one, $request->user()))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    /** Asked for again by their numbers, all of one source and one kind. */
    public function play(PlayRefusedRequest $request): JsonResponse
    {
        $ids = array_unique($request->validated('ids'));
        $rows = ConnectRefused::query()->whereKey($ids)->get();
        abort_if($rows->count() !== count($ids), 404);
        $stream = ConnectStream::query()->where('connect_source_id', $rows->first()->connect_source_id)->where('dataset', $rows->first()->dataset)->first();

        return $this->unlessRefused(function () use ($request, $rows, $stream): JsonResponse {
            if ($rows->contains(static fn (ConnectRefused $one): bool => $one->state !== ConnectRefused::OPEN)) {
                throw new RunRefused('it_is_settled');
            }

            if ($stream === null || $rows->unique(static fn (ConnectRefused $one): string => "{$one->connect_source_id}:{$one->dataset}")->count() !== 1) {
                throw new RunRefused('of_one_kind');
            }

            $keys = $rows->pluck('key')->filter()->unique()->values()->all();
            $run = $keys === [] ? throw new RunRefused('nothing_with_a_number') : $this->desk->askForThese($stream, $keys, $request->user());

            return response()->json(['data' => RunsController::told($run->fresh(RunsController::WITH), $request->user())], 202);
        });
    }

    public function giveUp(WhyRequest $request, int $entity, ConnectRefused $refused): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => response()->json(['data' => self::told($this->refusals->giveUp($refused, $request->validated('why'), $request->user())->load(self::WITH), $request->user())]));
    }

    /** @return array<string, mixed> */
    private static function told(ConnectRefused $one, User $reader): array
    {
        $may = $one->state === ConnectRefused::OPEN && CompanyAuthority::holdsForEntity($reader, Permissions::ENTERPRISE_REPROCESS, (int) $one->legal_entity_id);

        return [
            'id' => (int) $one->id,
            'source' => ['id' => (int) $one->connect_source_id, 'name' => $one->connectSource?->name],
            'dataset' => $one->dataset === null ? null : ['code' => $one->dataset] + InWords::both("enterprise_facts.datasets.{$one->dataset}"),
            'key' => $one->key, 'field' => $one->field, 'field_label' => $one->field === null || ! trans()->has("enterprise_facts.fields.{$one->field}", 'en', false) ? null : InWords::both("enterprise_facts.fields.{$one->field}"), 'why' => InWords::why($one->why),
            'times' => $one->times, 'first_at' => $one->first_at?->utc()->toIso8601ZuluString(), 'last_at' => $one->last_at?->utc()->toIso8601ZuluString(),
            'run_id' => $one->connect_run_id === null ? null : (int) $one->connect_run_id,
            'state' => InWords::of('refused', $one->state), 'ended_at' => $one->ended_at?->utc()->toIso8601ZuluString(), 'ended_by' => self::person($one->ender), 'ended_why' => $one->ended_why,
            'may' => $may ? [...($one->key === null ? [] : ['play']), 'give_up'] : [],
        ];
    }
}
