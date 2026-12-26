<?php

declare(strict_types=1);

namespace App\Http\Resources\Enterprise;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Models\ConnectHost;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ConnectHost */
final class ConnectHostResource extends JsonResource
{
    public const WITH = ['asker', 'decider'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $person = $request->user();
        $mayDecide = CompanyAuthority::holdsForEntity($person, Permissions::ENTERPRISE_ADMINISTER, (int) $this->legal_entity_id);

        return [
            'id' => $this->id,
            'host' => $this->host,
            'why' => $this->why,
            'state' => $this->state,
            'state_label' => __("enterprise_wire.host.state.{$this->state}", [], 'en'),
            'state_label_ar' => __("enterprise_wire.host.state.{$this->state}", [], 'ar'),
            'asked_by' => $this->asker?->name,
            'asked_at' => $this->asked_at,
            'decided_by' => $this->decider?->name,
            'decided_at' => $this->decided_at,
            'may' => array_keys(array_filter([
                'approve' => $mayDecide && $this->state === ConnectHost::ASKED && $this->asked_by !== $person->id,
                'refuse' => $mayDecide && $this->state === ConnectHost::ASKED,
                'take_back' => $mayDecide && in_array($this->state, [ConnectHost::ASKED, ConnectHost::APPROVED], true),
            ])),
        ];
    }
}
