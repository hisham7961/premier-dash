<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Quality;

use Illuminate\Foundation\Http\FormRequest;

/** What an office asks of its results. Whether it asks for enough is for `QualityRules` to say. */
final class ChangeRulesRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $look = static fn (string $of): array => [$of => ['sometimes', 'array:routine,moderate,sensitive'], $of.'.*' => ['string', 'max:16']];
        $sample = static fn (string $of): array => [$of => ['sometimes', 'array:routine,moderate,sensitive'], $of.'.*' => ['integer', 'min:0', 'max:100']];

        return [
            'rules' => ['required', 'array:look,sample,least_sample,books_days,public_days,kinds,departments'],
            ...$look('rules.look'), ...$sample('rules.sample'),
            'rules.least_sample' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'rules.books_days' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'rules.public_days' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'rules.kinds' => ['sometimes', 'array', 'max:10'],
            'rules.kinds.*' => ['array:look,sample'],
            ...$look('rules.kinds.*.look'), ...$sample('rules.kinds.*.sample'),
            'rules.departments' => ['sometimes', 'array', 'max:20'],
            'rules.departments.*' => ['array:look,sample'],
            ...$look('rules.departments.*.look'), ...$sample('rules.departments.*.sample'),
            'why' => ['required', 'string', 'max:2000'],
            'seen' => ['required', 'integer', 'min:0'],
        ];
    }
}
