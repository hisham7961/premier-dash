<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Files;

use Illuminate\Foundation\Http\FormRequest;

/** Takes a file in as it was shown, or takes one back. Which of the points have to be confirmed is not said here. */
final class TakeFileRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['digest' => ['nullable', 'string', 'size:64'], 'acknowledged' => ['nullable', 'array', 'max:40'], 'acknowledged.*' => ['string', 'max:64'], 'because' => ['nullable', 'string', 'max:500']];
    }
}
