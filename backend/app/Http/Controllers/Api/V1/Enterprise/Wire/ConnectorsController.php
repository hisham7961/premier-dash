<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Wire;

use App\Domain\Connect\Registry\Connector;
use App\Domain\Connect\Registry\Connectors;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Http\Controllers\Controller;
use App\Http\Resources\Enterprise\ConnectorResource;
use App\Http\Support\Refusal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Which providers this platform knows, what each can tell, and how far it is proven that it does. */
final class ConnectorsController extends Controller
{
    public function __construct(private readonly Connectors $connectors, private readonly EnterpriseScope $scope) {}

    public function index(): AnonymousResourceCollection
    {
        return ConnectorResource::collection(array_values($this->connectors->all((int) $this->scope->company()->id)))
            ->additional(['meta' => ['states' => array_map(static fn (string $state): array => ['key' => $state, 'label' => __("enterprise_wire.connector.state.{$state}", [], 'en'), 'label_ar' => __("enterprise_wire.connector.state.{$state}", [], 'ar')], Connector::STATES)]]);
    }

    public function show(int $entity, string $provider): ConnectorResource|JsonResponse
    {
        $one = $this->connectors->all((int) $this->scope->company()->id)[$provider] ?? null;

        return $one === null ? Refusal::notFound('enterprise_wire') : (new ConnectorResource($one))->whole();
    }
}
