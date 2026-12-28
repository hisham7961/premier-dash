<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Hub;

use App\Domain\Fabric\Events\EventType;
use App\Models\FabricEvent;
use App\Models\FabricEventTurn;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WhichEventsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'type' => ['nullable', Rule::in(EventType::all())],
            'severity' => ['nullable', Rule::in(FabricEvent::SEVERITIES)],
            'source' => ['nullable', 'integer', 'min:1'],
            'turn' => ['nullable', Rule::in([FabricEventTurn::SET_ASIDE, FabricEventTurn::HELD_BACK, FabricEventTurn::WAITING, FabricEventTurn::DROPPED])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1', 'max:2000'],
        ];
    }
}
