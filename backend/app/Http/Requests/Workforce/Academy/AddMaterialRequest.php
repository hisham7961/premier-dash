<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Academy;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Academy\Materials;
use App\Models\WorkforceMaterial;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A paper to teach from, or its words, and whom it is meant for. */
final class AddMaterialRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(WorkforceMaterial::KINDS)],
            'title' => ['required', 'string', 'max:200'],
            'language' => ['required', 'string', 'in:ar,en'],
            'text' => ['nullable', 'required_without:file', 'prohibits:file', 'string', 'max:'.Materials::LONGEST],
            'file' => ['nullable', 'file', 'max:'.intdiv((int) config('premier.ai.attachments.max_bytes', 10 * 1024 * 1024), 1024)],
            'needs' => ['nullable', 'array', 'max:10'],
            'needs.*' => ['string', Rule::in(Permissions::all())],
            'department_id' => ['nullable', 'integer', 'min:1'],
            'role' => ['nullable', 'string', 'max:64'],
            'deployment_id' => ['nullable', 'integer', 'min:1'],
            'replaces' => ['nullable', 'integer', 'min:1'],
            'lock_version' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
