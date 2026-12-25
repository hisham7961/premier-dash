<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Academy;

use App\Domain\Workforce\Academy\OwnExercises;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** An exercise as somebody sets it, with the reckoning its answer was found by. */
final class WriteExerciseRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(OwnExercises::KINDS)],
            'skill' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:200'],
            'input' => ['present', 'array', 'max:20'],
            'expects' => ['required', 'array', 'min:1', 'max:'.OwnExercises::MOST_POINTS],
            'expects.*' => ['required', 'array:at,is'],
            'expects.*.at' => ['required', 'string', 'max:200'],
            'expects.*.is' => ['required', 'string', 'max:300'],
            'reckoning' => ['required', 'string', 'max:2000'],
            'department_id' => ['nullable', 'integer', 'min:1'],
            'role' => ['nullable', 'string', 'max:64'],
            'deployment_id' => ['nullable', 'integer', 'min:1'],
            'replaces' => ['nullable', 'integer', 'min:1'],
            'lock_version' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
