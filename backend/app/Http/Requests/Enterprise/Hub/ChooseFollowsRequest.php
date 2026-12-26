<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Hub;

use App\Domain\Fabric\Events\WhatFollows;
use App\Models\FabricEvent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What a kind of event sets off, and from which severity on. Without `follows` it is as usual again. */
final class ChooseFollowsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'follows' => ['present', 'nullable', 'array', 'max:'.count(WhatFollows::ALL)],
            'follows.*' => ['string', 'distinct', Rule::in(WhatFollows::ALL)],
            'from' => ['required_unless:follows,null', 'nullable', Rule::in(FabricEvent::SEVERITIES)],
        ];
    }
}
