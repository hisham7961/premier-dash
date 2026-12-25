<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use Illuminate\Foundation\Http\FormRequest;

/** A room of the house that is kept to use it again. */
final class KeepRoomSetRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'room' => ['required', 'string', 'max:24'],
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
