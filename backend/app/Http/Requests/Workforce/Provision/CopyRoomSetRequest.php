<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use Illuminate\Foundation\Http\FormRequest;

/** A kept room for another office, under a name of its own there. */
final class CopyRoomSetRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'office_id' => ['required', 'integer', 'min:1'],
            'name' => ['required_without:name_ar', 'nullable', 'string', 'max:80'],
            'name_ar' => ['required_without:name', 'nullable', 'string', 'max:80'],
        ];
    }

    /** @return array{en: string|null, ar: string|null} */
    public function names(): array
    {
        return ['en' => $this->validated('name'), 'ar' => $this->validated('name_ar')];
    }
}
