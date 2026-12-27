<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Strategy\Said;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** What was asked cannot be done as it was asked: each reason with the field it is about. */
final class Refused extends RuntimeException
{
    /** @param  non-empty-list<array{field: string, said: Said, case?: ?Said}>  $because  `case` where it is about one of the outer cases */
    public function __construct(public readonly array $because, public readonly int $status = 422)
    {
        parent::__construct(self::says($because[0], 'en'));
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
            $errors[$one['field']][] = self::says($one, app()->getLocale());
        }

        return response()->json([
            'message' => self::says($this->because[0], 'en'), 'message_ar' => self::says($this->because[0], 'ar'), 'errors' => $errors,
            'details' => array_map(static fn (array $one): array => ['field' => $one['field'], 'code' => substr((string) strrchr($one['said']->key, '.'), 1), 'en' => self::says($one, 'en'), 'ar' => self::says($one, 'ar')], $this->because),
        ], $this->status);
    }

    /** @param  array{field: string, said: Said, case?: ?Said}  $one */
    private static function says(array $one, string $locale): string
    {
        return ($one['case'] ?? null) === null ? $one['said']->in($locale) : (string) __('enterprise_whatif.refused.in_a_case', ['case' => $one['case']->in($locale), 'what' => $one['said']->in($locale)], $locale);
    }
}
