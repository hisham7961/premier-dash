<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Center;

use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * What the pages of a company can be narrowed to: what its approved profile names, and nothing that was
 * guessed. A choice is known by the lasting key of its statement, `brand:12`.
 */
final readonly class WhatToNarrowBy
{
    public function __construct(private CompanyKnowledge $knowledge) {}

    /** @return array<string, list<array<string, mixed>>> by the name of the filter */
    public function of(LegalEntity $company, User $reader): array
    {
        $known = $this->knowledge->of($company)->without($reader);

        return [
            'activity' => self::named($known->activities()),
            'brand' => self::named($known->brands()),
            'product' => self::named($known->offers()),
            'category' => self::categories($known->offers()),
            'market' => array_values(array_map(static fn (Statement $one): array => [
                'value' => $one->key,
                'name' => $one->name('en'),
                'name_ar' => $one->name('ar'),
                'country' => is_array($one->value) ? ($one->value['country'] ?? null) : null,
                'is_planned' => is_array($one->value) && ($one->value['state'] ?? null) === 'planned',
            ], $known->markets())),
        ];
    }

    /**
     * @param  list<Statement>  $statements
     * @return list<array{value: string, name: string, name_ar: string|null}>
     */
    private static function named(array $statements): array
    {
        $choices = [];

        foreach ($statements as $one) {
            $name = $one->name('en') ?? $one->name('ar');

            if ($name !== null) {
                $choices[] = ['value' => $one->key, 'name' => $name, 'name_ar' => $one->name('ar')];
            }
        }

        return $choices;
    }

    /**
     * @param  list<Statement>  $offers
     * @return list<array{value: string, name: string, name_ar: null}>
     */
    private static function categories(array $offers): array
    {
        $names = array_map(static fn (Statement $one): mixed => is_array($one->value) ? ($one->value['category'] ?? null) : null, $offers);
        $names = array_values(array_unique(array_filter($names, static fn (mixed $name): bool => is_string($name) && trim($name) !== '')));
        sort($names);

        return array_map(static fn (string $name): array => ['value' => $name, 'name' => $name, 'name_ar' => null], $names);
    }
}
