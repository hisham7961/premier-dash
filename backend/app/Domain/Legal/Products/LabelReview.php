<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Models\ProductComplianceProfile;
use App\Models\ProductLabel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The current label of one product in one market, read against the rules that speak about labels.
 *
 * Every finding cites the rule version it comes from. A label with no finding and no rule behind it
 * has not passed a review, it has not had one, and `reviewed_against` is what tells the two apart.
 */
final readonly class LabelReview
{
    private const SUBJECTS = [
        ProductRequirement::LABEL_ELEMENT, ProductRequirement::LABEL_LANGUAGE, ProductRequirement::LABEL_PHRASE,
    ];

    public function __construct(private ProductRequirements $requirements) {}

    /**
     * @param  list<array<string, mixed>>|null  $requirements  what {@see ProductRequirements::of()} already answered
     * @return array{
     *     edition: int|null,
     *     languages: list<string>,
     *     describes_the_current_formulation: bool|null,
     *     reviewed_against: int,
     *     findings: list<array<string, mixed>>
     * }
     */
    public function of(ProductComplianceProfile $file, CarbonImmutable $asOf, ?array $requirements = null): array
    {
        $requirements ??= $this->requirements->of($file, $asOf)['requirements'];
        $edition = self::currentEdition($file);

        $spoken = array_values(array_filter($requirements, static fn (array $row): bool => in_array($row['subject'], self::SUBJECTS, true)
            && $row['state'] !== ProductRequirements::DOES_NOT_APPLY));

        return [
            'edition' => $edition->isEmpty() ? null : (int) $edition->first()->version,
            'languages' => $edition->pluck('language')->sort()->values()->all(),
            'describes_the_current_formulation' => $this->describesTheCurrentFormulation($file, $edition),
            'reviewed_against' => count($spoken),
            'findings' => array_values(array_filter(
                $spoken,
                static fn (array $row): bool => in_array($row['state'], ProductRequirements::OUTSTANDING, true),
            )),
        ];
    }

    /**
     * Every language of the edition the pack carries now.
     *
     * @return Collection<int, ProductLabel>
     */
    public static function currentEdition(ProductComplianceProfile $file): Collection
    {
        return $file->labels->where('version', $file->label_version)->values();
    }

    /**
     * Null where either side does not say, which is neither agreement nor a difference.
     *
     * @param  Collection<int, ProductLabel>  $edition
     */
    private function describesTheCurrentFormulation(ProductComplianceProfile $file, Collection $edition): ?bool
    {
        if ($edition->isEmpty() || $file->product_formulation_id === null
            || $edition->contains(fn (ProductLabel $label): bool => $label->product_formulation_id === null)) {
            return null;
        }

        return $edition->every(
            fn (ProductLabel $label): bool => (int) $label->product_formulation_id === (int) $file->product_formulation_id,
        );
    }
}
