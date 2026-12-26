<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Hub;

use App\Domain\Fabric\Events\EventType;
use App\Domain\Fabric\Events\HubWords;
use App\Domain\Fabric\Events\WhatFollows;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Hub\ChooseFollowsRequest;
use App\Models\FabricEvent;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What each kind of event sets off in a company. */
final class FollowsController extends Controller
{
    public function __construct(private readonly WhatFollows $follows, private readonly EventAnswer $answer) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        return response()->json(['data' => $this->all(), 'choices' => array_map(static fn (string $one): array => HubWords::of('follows', $one), WhatFollows::ALL),
            'severities' => array_map(static fn (string $one): array => HubWords::of('severity', $one), FabricEvent::SEVERITIES), 'may' => array_values(array_intersect(['choose'], $this->answer->may($request->user(), (int) $entity->id)))]);
    }

    public function update(ChooseFollowsRequest $request, LegalEntity $entity, string $type): JsonResponse
    {
        abort_unless(EventType::isKnown($type), 404);
        $this->follows->choose((int) $entity->id, $type, $request->validated('follows'), $request->validated('from') ?? FabricEvent::INFO, $request->user());

        return response()->json(['data' => collect($this->all())->firstWhere('type.code', $type)]);
    }

    /** @return list<array<string, mixed>> */
    private function all(): array
    {
        $rules = $this->follows->rules();

        return array_map(static fn (string $type, array $its): array => [
            'type' => ['code' => $type] + EventType::names($type), 'usually' => HubWords::of('severity', EventType::of($type)->severity),
            'follows' => $its['follows'], 'from' => $its['from'], 'usual' => $its['usual'], 'is_chosen' => $its['chosen'] !== null, 'chosen_at' => EventAnswer::at($its['chosen']?->set_at),
        ], array_keys($rules), array_values($rules));
    }
}
