<?php

declare(strict_types=1);

namespace App\Http\Resources\Enterprise;

use App\Domain\Enterprise\Trust\FieldNames;
use App\Domain\Strategy\Said;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a source said that its connector has no word for, as the page of what changed at a source says it, and each
 * meaning it could have by its name.
 */
final class WordNobodyDescribedResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var array{kind: string, dataset: string, field: string, word: string, choices: list<string>} $one */
        $one = $this->resource;
        $both = static fn (string $key, array $with = []): array => ['en' => Said::of($key, $with)->in('en'), 'ar' => Said::of($key, $with)->in('ar')];

        return [
            ...$one,
            'says' => $both('enterprise_trust.drift_says.'.$one['kind'], ['field' => FieldNames::inBoth($one['field']), 'word' => $one['word']]),
            'dataset_title' => $both('enterprise_facts.datasets.'.$one['dataset']),
            'meanings' => array_map(static fn (string $means): array => ['value' => $means, 'title' => $both('enterprise_facts.words.'.$means)], $one['choices']),
        ];
    }
}
