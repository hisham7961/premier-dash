<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise;

use App\Domain\Enterprise\Views\Files\ViewFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A file of a page: which kind and in which language. What the page is asked is read by the page itself, as in its address. */
final class TakeAViewRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['format' => ['required', 'string', Rule::in(ViewFile::FORMATS)], 'locale' => ['sometimes', 'string', Rule::in(['en', 'ar'])]];
    }
}
