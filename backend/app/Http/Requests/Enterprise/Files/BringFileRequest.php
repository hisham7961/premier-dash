<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Files;

use Illuminate\Foundation\Http\FormRequest;

/** A file and what is said about it, or only more about one that was brought. */
final class BringFileRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            ...($this->isMethod('post') ? ['file' => ['required', 'file'], 'source' => ['required', 'integer', 'min:1']] : []),
            'kind' => ['nullable', 'string', 'max:40'], 'letters' => ['nullable', 'string', 'max:16'], 'account' => ['nullable', 'string', 'max:64'],
            'headings_at' => ['nullable', 'integer', 'min:1', 'max:1000'], 'sheet' => ['nullable', 'integer', 'min:0', 'max:200'], 'given' => ['nullable', 'array', 'max:40'], 'given.*' => ['nullable', 'string', 'max:200'],
        ];
    }

    /** @return array<string, mixed> only what was said */
    public function told(): array
    {
        $told = array_filter(array_diff_key($this->validated(), ['file' => true, 'source' => true]), static fn (mixed $one): bool => $one !== null && $one !== '');

        foreach (['headings_at', 'sheet'] as $number) {
            isset($told[$number]) && $told[$number] = (int) $told[$number];
        }

        return $told;
    }
}
