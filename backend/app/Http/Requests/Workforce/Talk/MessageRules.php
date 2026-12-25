<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Talk;

use App\Domain\Workforce\Talk\WhatItPointsTo;
use Illuminate\Validation\Rule;

/** How somebody of the office, and what a message or a meeting points to, are named in a request. */
final class MessageRules
{
    public const WHO = 'regex:/^[du][1-9][0-9]{0,14}$/D';

    /** @return array<string, list<mixed>> */
    public static function references(string $field): array
    {
        return [
            $field => ['sometimes', 'array', 'list', 'max:'.config('premier.workforce.talk.references')],
            $field.'.*' => ['array:kind,id'],
            $field.'.*.kind' => ['required', Rule::in(WhatItPointsTo::KINDS)],
            $field.'.*.id' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @param  array<int, array{kind: string, id: int|string}>  $refs
     * @return list<array{kind: string, id: int}>
     */
    public static function read(array $refs): array
    {
        return array_values(array_map(static fn (array $one): array => ['kind' => (string) $one['kind'], 'id' => (int) $one['id']], $refs));
    }
}
