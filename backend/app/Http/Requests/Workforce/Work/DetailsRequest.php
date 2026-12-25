<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Work;

use Illuminate\Foundation\Http\FormRequest;

/** The answers to what a run asked. Which fields there are is known by the run, and it holds each to what was asked. */
final class DetailsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'seen' => ['required', 'integer', 'min:0'],
            'answers' => ['required', 'array', 'min:1', 'max:20'],
            'answers.*' => [static function (string $name, mixed $value, \Closure $fail): void {
                $isShort = static fn (mixed $one): bool => is_bool($one) || is_int($one) || (is_string($one) && mb_strlen($one) <= 4000);

                if (! $isShort($value) && ! (is_array($value) && array_is_list($value) && count($value) <= 50 && array_all($value, $isShort))) {
                    $fail('validation.string')->translate(['attribute' => $name]);
                }
            }],
        ];
    }
}
