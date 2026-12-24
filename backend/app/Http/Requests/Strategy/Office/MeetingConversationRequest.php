<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Office;

use Illuminate\Foundation\Http\FormRequest;

final class MeetingConversationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'conversation_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
