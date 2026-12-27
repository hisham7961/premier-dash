<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Strategy\Said;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** What was asked cannot be done as it was asked: each reason with the field it is about. */
final class Refused extends RuntimeException
{
    /** @param  non-empty-list<array{field: string, said: Said}>  $because */
    public function __construct(public readonly array $because, public readonly int $status = 422)
    {
        parent::__construct($because[0]['said']->in('en'));
    }

    /** @param  array<string, string|int|Said>  $with */
    public static function of(string $why, string $field = 'scenario', int $status = 422, array $with = []): self
    {
        return new self([['field' => $field, 'said' => Page::word('refused.'.$why, $with)]], $status);
    }

    /** Both languages in `details`, and by the field in the language of the reader, as a form that is not right is told. */
    public function render(): JsonResponse
    {
        $errors = [];

        foreach ($this->because as $one) {
            $errors[$one['field']][] = $one['said']->in(app()->getLocale());
        }

        return response()->json([
            'message' => $this->because[0]['said']->in('en'), 'message_ar' => $this->because[0]['said']->in('ar'), 'errors' => $errors,
            'details' => array_map(static fn (array $one): array => ['field' => $one['field'], 'code' => substr((string) strrchr($one['said']->key, '.'), 1), 'en' => $one['said']->in('en'), 'ar' => $one['said']->in('ar')], $this->because),
        ], $this->status);
    }
}
