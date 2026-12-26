<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Hub;

use App\Models\ConnectDelivery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WhichMessagesRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'state' => ['nullable', Rule::in(ConnectDelivery::STATES)],
            'source' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1', 'max:2000'],
        ];
    }
}
