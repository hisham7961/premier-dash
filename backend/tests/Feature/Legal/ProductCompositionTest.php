<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\TestCase;

/**
 * What a product is made of, what its label says and what is claimed for it.
 */
final class ProductCompositionTest extends TestCase
{
    use KeepsProductFiles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithOneProduct();
    }

    private function formulate(array $ingredients, ?string $reason = null): TestResponse
    {
        return $this->ask($this->clerk, 'POST', "products/{$this->product->id}/formulations", [
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id,
            'ingredients' => $ingredients, 'reason' => $reason,
        ]);
    }

    private function label(int $file, array $values): TestResponse
    {
        return $this->ask($this->clerk, 'POST', "product-files/{$file}/labels", $values);
    }

    #[Test]
    public function a_change_of_composition_is_a_new_version_and_the_one_before_it_stays_readable(): void
    {
        $first = $this->formulate([['name' => 'Water', 'percentage' => '90'], ['name' => 'Fixture oil', 'percentage' => '10']])->assertCreated();
        $file = $this->openFile();

        self::assertSame(['a_reformulation_needs_a_reason'], $this->formulate([['name' => 'Water']])->assertUnprocessable()->json('problems'));

        $second = $this->formulate([['name' => 'Water', 'percentage' => '100']], 'The oil was discontinued.')->assertCreated();

        $versions = $this->ask($this->reader, 'GET', "products/{$this->product->id}")->json('data.formulations');

        self::assertSame([2, 1], array_column($versions, 'version'));
        self::assertSame([true, false], array_column($versions, 'is_current'));
        self::assertSame(['Water', 'Fixture oil'], array_column($versions[1]['ingredients'], 'name'));
        self::assertSame('90.000000', $versions[1]['ingredients'][0]['percentage']);

        // The market's file points at the row, not at a number somebody typed.
        self::assertSame($second->json('data.id'), $this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.formulation.id'));
        self::assertNotSame($first->json('data.id'), $second->json('data.id'));
    }

    #[Test]
    public function a_composition_that_does_not_add_up_is_refused_with_its_reasons(): void
    {
        self::assertEqualsCanonicalizing(
            ['an_ingredient_is_listed_twice', 'the_ingredients_add_up_to_more_than_the_whole'],
            $this->formulate([['name' => 'Water', 'percentage' => '60'], ['name' => 'WATER', 'percentage' => '40.000001']])
                ->assertUnprocessable()->json('problems'),
        );

        // A number is not accepted where a decimal is: 0.1 has already stopped being a tenth.
        $this->formulate([['name' => 'Water', 'percentage' => 0.1]])->assertUnprocessable();

        // An unknown share is left unknown.
        self::assertNull($this->formulate([['name' => 'Water']])->assertCreated()->json('data.ingredients.0.percentage'));
    }

    #[Test]
    public function a_label_is_reviewed_against_the_rules_of_its_market_and_each_finding_cites_one(): void
    {
        [$element, $language, $phrase] = $this->productRules($this->here, [
            ['subject' => 'label_element', 'requirement' => 'required', 'names' => 'batch_number'],
            ['subject' => 'label_language', 'requirement' => 'required', 'names' => 'ar'],
            ['subject' => 'label_phrase', 'requirement' => 'prohibited', 'names' => 'miracle'],
        ]);

        $file = $this->openFile();
        $review = fn () => $this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.label');

        self::assertNull($review()['edition']);

        $this->label($file, ['language' => 'en', 'elements' => ['product_name'], 'text' => 'A MIRACLE cream'])->assertCreated();

        $findings = collect($review()['findings'])->keyBy('rule_version_id');

        self::assertSame(3, $review()['reviewed_against']);
        self::assertSame('the_label_does_not_show_it', $findings[$element]['finding']);
        self::assertSame('the_label_does_not_carry_that_language', $findings[$language]['finding']);
        self::assertSame('the_label_says_a_prohibited_phrase', $findings[$phrase]['finding']);

        // The next edition puts all three right, in two languages.
        $this->label($file, ['version' => 2, 'language' => 'en', 'elements' => ['product_name', 'batch_number'], 'text' => 'A cream'])->assertCreated();
        $this->label($file, ['version' => 2, 'language' => 'ar', 'elements' => ['product_name'], 'text' => 'كريم'])->assertCreated();

        self::assertSame(['ar', 'en'], $review()['languages']);
        self::assertSame([], $review()['findings']);
        self::assertSame(3, $review()['reviewed_against']);
    }

    #[Test]
    public function a_label_nobody_has_a_rule_for_has_not_passed_a_review(): void
    {
        $file = $this->openFile();
        $this->label($file, ['language' => 'en', 'elements' => ['product_name']])->assertCreated();

        $label = $this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.label');

        self::assertSame(0, $label['reviewed_against']);
        self::assertSame([], $label['findings']);
    }

    #[Test]
    public function a_label_that_describes_the_composition_before_this_one_says_so(): void
    {
        $this->formulate([['name' => 'Water']])->assertCreated();
        $file = $this->openFile();
        $current = fn () => $this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.label.describes_the_current_formulation');

        self::assertNull($current());

        $this->label($file, ['language' => 'en', 'elements' => ['product_name']])->assertCreated();
        self::assertTrue($current());

        $this->formulate([['name' => 'Water'], ['name' => 'Fixture oil']], 'A fixture reason')->assertCreated();
        self::assertFalse($current());
    }

    #[Test]
    public function an_edition_cannot_be_skipped_or_given_the_same_language_twice(): void
    {
        $file = $this->openFile();
        $this->label($file, ['language' => 'en', 'elements' => ['product_name']])->assertCreated();

        self::assertSame(['a_label_edition_follows_the_last_one'], $this->label($file, ['version' => 3, 'language' => 'en', 'elements' => ['product_name']])->json('problems'));
        self::assertSame(['this_edition_already_has_that_language'], $this->label($file, ['version' => 1, 'language' => 'en', 'elements' => ['product_name']])->json('problems'));
        self::assertSame(['say_what_the_label_shows'], $this->label($file, ['language' => 'en'])->json('problems'));
    }
}
