<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Hub;

use App\Domain\Access\Permissions;
use App\Domain\Connect\Hooks\MessageWork;
use App\Domain\Connect\Life\NotSo;
use App\Domain\Fabric\Events\HubWords;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Hub\WhichMessagesRequest;
use App\Http\Requests\Enterprise\Runs\WhyRequest;
use App\Http\Support\Refusal;
use App\Models\ConnectDelivery;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;

/** What providers told by themselves, and what became of it. What a message held is not shown, because it is not kept. */
final class MessagesController extends Controller
{
    public function __construct(private readonly EventAnswer $answer, private readonly MessageWork $work) {}

    public function index(WhichMessagesRequest $request, LegalEntity $entity): JsonResponse
    {
        $page = ConnectDelivery::query()->with('connectSource:id,name')
            ->when($request->validated('state'), static fn ($all, $state) => $all->where('state', $state))
            ->when($request->validated('source'), static fn ($all, $source) => $all->where('connect_source_id', $source))
            ->orderByDesc('received_at')->orderByDesc('id')->paginate(50);
        $may = $this->answer->holds($request->user(), Permissions::ENTERPRISE_REPROCESS, (int) $entity->id);

        return response()->json([
            'data' => $page->getCollection()->map(fn (ConnectDelivery $one): array => $this->answer->message($one, $request->user(), $may) + ['source' => ['id' => (int) $one->connect_source_id, 'name' => $one->connectSource?->name]])->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
                'states' => array_map(static fn (string $one): array => HubWords::of('message', $one), ConnectDelivery::STATES)],
        ]);
    }

    public function again(WhyRequest $request, int $entity, ConnectDelivery $message): JsonResponse
    {
        try {
            return response()->json(['data' => $this->answer->message($this->work->again($message, mb_substr($request->validated('why'), 0, 300), $request->user()), $request->user(), true)], 202);
        } catch (NotSo $not) {
            return Refusal::because($not->problems, 'enterprise_hub');
        }
    }
}
