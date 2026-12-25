<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Talk;

use Illuminate\Foundation\Http\FormRequest;

/** Everything a person lets their own assistant read, as the whole list. */
final class AllowAssistantRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'permissions' => ['present', 'array', 'list', 'max:200'],
            'permissions.*' => ['string', 'max:64', 'distinct'],
        ];
    }
}
