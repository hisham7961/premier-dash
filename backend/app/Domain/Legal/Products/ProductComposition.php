<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Access\AuditLogger;
use App\Models\LegalEntity;
use App\Models\Product;
use App\Models\ProductComplianceProfile;
use App\Models\ProductFormulation;
use App\Models\ProductFormulationIngredient;
use App\Models\ProductLabel;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Illuminate\Support\Facades\DB;

/**
 * What a product is made of and what its label says, each kept as numbered versions.
 *
 * A version is never edited. An authority approved one of them, and the row it approved has to go on
 * saying what it said.
 */
final readonly class ProductComposition
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Record a new version of a product's composition.
     *
     * It becomes what the product is made of today, so every open file of this product under this
     * entity is moved to it. That is what takes a market out of `registered` on the day the
     * product is reformulated instead of the day somebody remembers.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: ProductFormulation|null, 1: list<string>}
     */
    public function formulate(LegalEntity $entity, int $companyId, Product $product, array $values, User $by): array
    {
        $ingredients = is_array($values['ingredients'] ?? null) ? array_values($values['ingredients']) : [];
        $problems = $this->ingredientProblems($ingredients);

        $latest = ProductFormulation::query()
            ->where('legal_entity_id', $entity->id)
            ->where('company_id', $companyId)
            ->where('product_id', $product->id)
            ->orderByDesc('version')
            ->first();

        if ($latest !== null && trim((string) ($values['reason'] ?? '')) === '') {
            $problems[] = 'a_reformulation_needs_a_reason';
        }

        $problems = [...$problems, ...ProductFiles::documentProblems((int) $entity->id, $values['legal_document_id'] ?? null)];

        if ($problems !== []) {
            return [null, $problems];
        }

        $formulation = DB::transaction(function () use ($entity, $companyId, $product, $values, $ingredients, $latest, $by): ProductFormulation {
            /** @var ProductFormulation $row */
            $row = ProductFormulation::query()->create([
                'legal_entity_id' => (int) $entity->id,
                'company_id' => $companyId,
                'product_id' => (int) $product->id,
                'version' => (int) ($latest?->version ?? 0) + 1,
                'reason' => $values['reason'] ?? null,
                'legal_document_id' => $values['legal_document_id'] ?? null,
                'recorded_by' => (int) $by->id,
            ]);

            foreach ($ingredients as $position => $ingredient) {
                ProductFormulationIngredient::query()->create([
                    'legal_entity_id' => (int) $entity->id,
                    'product_formulation_id' => (int) $row->id,
                    'position' => $position + 1,
                    'name' => trim((string) $ingredient['name']),
                    'identifier' => $ingredient['identifier'] ?? null,
                    'purpose' => $ingredient['purpose'] ?? null,
                    'percentage' => isset($ingredient['percentage']) ? (string) $ingredient['percentage'] : null,
                ]);
            }

            ProductComplianceProfile::query()
                ->where('legal_entity_id', $entity->id)
                ->where('company_id', $companyId)
                ->where('product_id', $product->id)
                ->update(['product_formulation_id' => $row->id, 'formulation_version' => $row->version]);

            return $row;
        });

        $this->audit->log('legal.product_formulation_recorded', $formulation, context: [
            'product_id' => (int) $product->id,
            'version' => (int) $formulation->version,
            'ingredients' => count($ingredients),
        ], actor: $by, companyId: $companyId);

        return [$formulation, []];
    }

    /**
     * Record one language of a label edition in one market.
     *
     * An edition is numbered from the file. Asking for the next one starts it; naming the current
     * one adds a language to it.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: ProductLabel|null, 1: list<string>}
     */
    public function label(ProductComplianceProfile $file, array $values, User $by): array
    {
        $current = (int) ($file->label_version ?? 0);
        $edition = (int) ($values['version'] ?? $current + 1);
        $language = strtolower((string) ($values['language'] ?? ''));
        $elements = is_array($values['elements'] ?? null) ? array_values(array_unique($values['elements'])) : [];
        $problems = [];

        if ($edition < max($current, 1) || $edition > $current + 1) {
            $problems[] = 'a_label_edition_follows_the_last_one';
        }

        if (preg_match('/^[a-z]{2}$/', $language) !== 1) {
            $problems[] = 'the_language_is_not_a_language_code';
        }

        if (array_diff($elements, ProductComplianceVocabulary::LABEL_ELEMENTS) !== []) {
            $problems[] = 'a_label_element_is_not_one_of_ours';
        }

        if ($elements === [] && trim((string) ($values['text'] ?? '')) === '') {
            // An edition with neither says that a label exists. Every check on it would then report
            // the elements as missing from a label nobody described.
            $problems[] = 'say_what_the_label_shows';
        }

        $formulationId = $values['product_formulation_id'] ?? $file->product_formulation_id;

        if ($formulationId !== null && ! ProductFormulation::query()
            ->whereKey((int) $formulationId)
            ->where('product_id', $file->product_id)
            ->where('legal_entity_id', $file->legal_entity_id)
            ->exists()) {
            $problems[] = 'the_formulation_is_not_this_product_s';
        }

        if (ProductLabel::query()
            ->where('product_compliance_profile_id', $file->id)
            ->where('version', $edition)
            ->where('language', $language)
            ->exists()) {
            $problems[] = 'this_edition_already_has_that_language';
        }

        $problems = [...$problems, ...ProductFiles::documentProblems((int) $file->legal_entity_id, $values['legal_document_id'] ?? null)];

        if ($problems !== []) {
            return [null, $problems];
        }

        $label = DB::transaction(function () use ($file, $values, $edition, $language, $elements, $formulationId, $by): ProductLabel {
            /** @var ProductLabel $row */
            $row = ProductLabel::query()->create([
                'legal_entity_id' => (int) $file->legal_entity_id,
                'product_compliance_profile_id' => (int) $file->id,
                'version' => $edition,
                'language' => $language,
                'product_formulation_id' => $formulationId,
                'text' => $values['text'] ?? null,
                'elements' => $elements,
                'legal_document_id' => $values['legal_document_id'] ?? null,
                'recorded_by' => (int) $by->id,
            ]);

            $file->update(['label_version' => $edition]);

            return $row;
        });

        $this->audit->log('legal.product_label_recorded', $label, context: [
            'version' => $edition, 'language' => $language, 'elements' => $elements,
        ], actor: $by, companyId: (int) $file->company_id);

        return [$label, []];
    }

    /**
     * @param  list<mixed>  $ingredients
     * @return list<string>
     */
    private function ingredientProblems(array $ingredients): array
    {
        if ($ingredients === []) {
            return ['a_formulation_needs_its_ingredients'];
        }

        $problems = [];
        $names = [];
        $total = BigDecimal::zero();

        foreach ($ingredients as $ingredient) {
            $name = is_array($ingredient) ? trim((string) ($ingredient['name'] ?? '')) : '';

            if ($name === '') {
                $problems[] = 'an_ingredient_needs_a_name';

                continue;
            }

            $names[] = mb_strtolower($name);
            $share = $ingredient['percentage'] ?? null;

            if ($share === null || $share === '') {
                continue;
            }

            if (is_float($share)) {
                $problems[] = 'an_ingredient_share_is_not_a_percentage';

                continue;
            }

            try {
                $decimal = BigDecimal::of((string) $share);
            } catch (MathException) {
                $problems[] = 'an_ingredient_share_is_not_a_percentage';

                continue;
            }

            if ($decimal->isNegative() || $decimal->isGreaterThan(100) || $decimal->getScale() > 6) {
                $problems[] = 'an_ingredient_share_is_not_a_percentage';

                continue;
            }

            $total = $total->plus($decimal);
        }

        if (count(array_unique($names)) !== count($names)) {
            $problems[] = 'an_ingredient_is_listed_twice';
        }

        if ($total->isGreaterThan(100)) {
            $problems[] = 'the_ingredients_add_up_to_more_than_the_whole';
        }

        return array_values(array_unique($problems));
    }
}
