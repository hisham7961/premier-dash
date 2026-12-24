<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Officer;

use Illuminate\Foundation\Http\FormRequest;

/** Whether a piece of work the officer asks about is to be done. */
final class AnswerStepRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['yes' => ['required', 'boolean']];
    }
}
