<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\People;

use Illuminate\Foundation\Http\FormRequest;

final class PromoteRequest extends FormRequest
{
    /** What a promotion can be about. The question what it would change is asked with the same. */
    public const TO = [
        'title_en' => ['sometimes', 'nullable', 'string', 'max:160'], 'title_ar' => ['sometimes', 'nullable', 'string', 'max:160'],
        'leads' => ['sometimes', 'boolean'], 'level' => ['sometimes', 'nullable', 'integer', 'between:1,4'],
    ];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['lock_version' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:1000'], ...self::TO];
    }

    /** @return array{title_en: string|null, title_ar: string|null, leads: bool, level: int|null} */
    public function to(): array
    {
        return self::read($this->validated());
    }

    /**
     * @param  array<string, mixed>  $given
     * @return array{title_en: string|null, title_ar: string|null, leads: bool, level: int|null}
     */
    public static function read(array $given): array
    {
        return ['title_en' => $given['title_en'] ?? null, 'title_ar' => $given['title_ar'] ?? null, 'leads' => filter_var($given['leads'] ?? false, FILTER_VALIDATE_BOOL), 'level' => isset($given['level']) ? (int) $given['level'] : null];
    }
}
