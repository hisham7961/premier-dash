<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Models\LegalRuleVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\TestCase;

/**
 * What a market's approved rules ask of a product, held against its file.
 *
 * Every rule here is invented. What is under test is that a requirement always names the rule
 * version behind it, that a gap is reported as a gap, and that no rule means nobody has looked.
 */
final class ProductRequirementsTest extends TestCase
{
    use KeepsProductFiles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // A day on which the invented papers are in force.
        $this->travelTo('2026-12-22 09:00:00');
        $this->startWithOneProduct();
    }

    private function requirements(int $file): TestResponse
    {
        return $this->ask($this->reader, 'GET', "product-files/{$file}")->assertOk();
    }

    #[Test]
    public function a_market_with_no_approved_rule_reads_unresearched_and_not_as_asking_for_nothing(): void
    {
        $file = $this->openFile();

        // One that nobody approved. It is in the database and must not be heard.
        $this->productRule($this->here, ['subject' => 'registration', 'requirement' => 'required'], ['activate' => false, 'publish' => false]);

        $answer = $this->requirements($file);

        self::assertFalse($answer->json('data.requirements.researched'));
        self::assertSame([], $answer->json('data.requirements.rows'));
    }

    #[Test]
    public function a_requirement_names_its_rule_version_and_reaches_no_other_market(): void
    {
        $version = $this->productRule($this->here, ['subject' => 'registration', 'requirement' => 'required']);
        $here = $this->requirements($this->openFile($this->here));
        $there = $this->requirements($this->openFile($this->there));

        self::assertSame($version, $here->json('data.requirements.rows.0.rule_version_id'));
        self::assertSame('not_recorded', $here->json('data.requirements.rows.0.state'));
        self::assertSame(1, $here->json('data.requirements.outstanding'));
        self::assertNotSame('', $here->json('data.requirements.rows.0.finding_text_ar'));
        self::assertFalse($there->json('data.requirements.researched'));
    }

    #[Test]
    public function a_registration_meets_the_rule_until_it_runs_out_or_the_product_changes(): void
    {
        $this->travelTo('2026-12-22 09:00:00');
        $this->productRule($this->here, ['subject' => 'registration', 'requirement' => 'required']);

        $formulate = fn (?string $reason) => $this->ask($this->clerk, 'POST', "products/{$this->product->id}/formulations", [
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'reason' => $reason,
            'ingredients' => [['name' => 'Water']],
        ])->assertCreated()->json('data.id');

        $first = $formulate(null);
        $file = $this->registeredFile(paper: ['granted_for_formulation_id' => $first]);

        self::assertSame('met', $this->requirements($file)->json('data.requirements.rows.0.state'));
        self::assertSame('registered', $this->requirements($file)->json('data.status.status'));

        // The day after it expires, with nobody having touched anything.
        $this->travelTo('2028-01-11 09:00:00');
        self::assertSame('lapsed', $this->requirements($file)->json('data.requirements.rows.0.state'));
        self::assertSame('registration_incomplete', $this->requirements($file)->json('data.status.status'));

        // And reformulated while it was still in force.
        $this->travelTo('2026-12-23 09:00:00');
        $formulate('A supplier changed.');

        $after = $this->requirements($file);
        self::assertSame('not_met', $after->json('data.requirements.rows.0.state'));
        self::assertSame('the_paper_was_granted_for_another_version_of_the_product', $after->json('data.requirements.rows.0.finding'));
        self::assertSame('registration_incomplete', $after->json('data.status.status'));
        self::assertFalse($after->json('data.status.permits_marketing'));
    }

    #[Test]
    public function a_paper_that_does_not_say_which_version_it_covers_is_a_question_and_not_a_failure(): void
    {
        $this->productRule($this->here, ['subject' => 'registration', 'requirement' => 'required']);
        $this->ask($this->clerk, 'POST', "products/{$this->product->id}/formulations", [
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'ingredients' => [['name' => 'Water']],
        ])->assertCreated();

        $answer = $this->requirements($this->registeredFile());

        self::assertSame(
            ['unknown', 'the_file_does_not_show_that_the_paper_covers_what_is_sold'],
            [$answer->json('data.requirements.rows.0.state'), $answer->json('data.requirements.rows.0.finding')],
        );
        self::assertSame(1, $answer->json('data.requirements.outstanding'));
        self::assertSame('registration_incomplete', $answer->json('data.status.status'));
    }

    #[Test]
    public function a_rule_that_depends_on_the_class_is_unknown_until_the_class_is_recorded(): void
    {
        $this->productRule($this->here, ['subject' => 'licence', 'requirement' => 'required'], [
            'inputs' => ['class' => ['type' => 'string', 'source' => 'record', 'record_key' => 'classification_code']],
            'expression' => ['in' => ['input' => 'class', 'values' => ['F-2']]],
        ]);

        $file = $this->openFile();
        $row = $this->requirements($file)->json('data.requirements.rows.0');

        self::assertSame('unknown', $row['state']);
        self::assertSame('class', $row['gaps'][0]['input']);
        self::assertNotSame('', $row['gaps'][0]['text_ar']);

        foreach (['F-1' => 'does_not_apply', 'F-2' => 'not_recorded'] as $code => $state) {
            $this->ask($this->clerk, 'PATCH', "product-files/{$file}", [
                'classification_scheme' => 'fixture', 'classification_code' => $code,
                'classification_source_version_id' => $this->acceptedSourceText()->id,
            ])->assertOk();

            self::assertSame($state, $this->requirements($file)->json('data.requirements.rows.0.state'), $code);
        }
    }

    #[Test]
    public function a_new_version_of_the_rule_replaces_the_old_one_from_its_date(): void
    {
        $version = $this->productRule($this->here, ['subject' => 'registration', 'requirement' => 'required'], ['effectiveFrom' => '2027-06-01']);
        $file = $this->openFile();

        $asOf = fn (string $day) => $this->ask($this->reader, 'GET', "product-files/{$file}?as_of={$day}")->json('data.requirements.rows');

        self::assertSame([], $asOf('2027-05-31'));
        self::assertSame([$version], array_column($asOf('2027-06-01'), 'rule_version_id'));
        self::assertSame(LegalRuleVersion::ACTIVE, LegalRuleVersion::query()->findOrFail($version)->status);
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: list<array<string, mixed>>, 2: string}> */
    public static function ingredients(): iterable
    {
        $limit = ['subject' => 'ingredient', 'requirement' => 'restricted', 'names' => 'Fixture acid', 'limit' => '2', 'unit' => 'percent'];
        $banned = ['subject' => 'ingredient', 'requirement' => 'prohibited', 'names' => 'Fixture acid'];

        yield 'at the limit' => [$limit, [['name' => 'fixture ACID', 'percentage' => '2.000000']], 'met'];
        yield 'over it by a millionth' => [$limit, [['name' => 'Fixture acid', 'percentage' => '2.000001']], 'not_met'];
        yield 'listed with no share' => [$limit, [['name' => 'Fixture acid']], 'unknown'];
        yield 'not listed' => [$limit, [['name' => 'Water']], 'met'];
        yield 'prohibited and listed' => [$banned, [['name' => 'Fixture acid']], 'not_met'];
        yield 'prohibited under its registry number' => [
            [...$banned, 'names' => '00-00-0'], [['name' => 'Another name', 'identifier' => '00-00-0']], 'not_met',
        ];
        yield 'prohibited and not listed' => [$banned, [['name' => 'Water']], 'met'];
        yield 'no formulation at all' => [$banned, [], 'not_recorded'];
    }

    /**
     * @param  array<string, mixed>  $rule
     * @param  list<array<string, mixed>>  $ingredients
     */
    #[Test]
    #[DataProvider('ingredients')]
    public function an_ingredient_is_held_to_its_limit_exactly(array $rule, array $ingredients, string $state): void
    {
        $this->productRule($this->here, $rule);
        $file = $this->openFile();

        if ($ingredients !== []) {
            $this->ask($this->clerk, 'POST', "products/{$this->product->id}/formulations", [
                'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'ingredients' => $ingredients,
            ])->assertCreated();
        }

        self::assertSame($state, $this->requirements($file)->json('data.requirements.rows.0.state'));
    }

    #[Test]
    public function an_import_restriction_is_shown_before_the_status_and_cannot_be_saved_without_its_rule(): void
    {
        $file = $this->registeredFile();
        $quota = ['subject' => 'import', 'requirement' => 'quota'];
        $version = $this->productRule($this->here, $quota);
        $elsewhere = $this->productRule($this->there, $quota);

        $restrict = fn (array $more) => $this->ask($this->clerk, 'POST', "product-files/{$file}/import-restrictions", [
            'kind' => 'quota', 'summary' => 'A fixture quota', 'effective_from' => '2026-01-01', ...$more,
        ]);

        $restrict([])->assertUnprocessable()->assertJsonValidationErrors('legal_rule_version_id');

        $needsARule = ['a_restriction_needs_a_rule_about_imports_in_force_in_this_market'];
        self::assertSame($needsARule, $restrict(['legal_rule_version_id' => $elsewhere])->json('problems'));
        self::assertSame(['the_restriction_is_not_what_the_rule_says'], $restrict([
            'legal_rule_version_id' => $version, 'kind' => 'prohibited',
        ])->json('problems'));

        $saved = $restrict(['legal_rule_version_id' => $version, 'quota_quantity' => '1000', 'quota_unit' => 'units'])->assertCreated();

        self::assertSame($version, $saved->json('data.restrictions.0.rule_version_id'));
        self::assertSame('1000.000000', $saved->json('data.restrictions.0.quota_quantity'));

        // Registered and restricted at once. The restriction does not change the status, so it has
        // to be read first, and it comes first.
        self::assertSame('registered', $saved->json('data.status.status'));
        $keys = array_keys($saved->json('data'));
        self::assertLessThan(array_search('status', $keys, true), array_search('restrictions', $keys, true));
    }

    #[Test]
    public function a_registration_alone_does_not_say_that_the_file_supports_selling(): void
    {
        $answer = fn (int $file): string => $this->requirements($file)->json('data.supports_selling');
        $file = $this->registeredFile();

        // Registered, and nobody has approved a rule that says what else the market asks for.
        self::assertSame('registered', $this->requirements($file)->json('data.status.status'));
        self::assertSame('unknown', $answer($file));

        [, , $ban] = $this->productRules($this->here, [
            ['subject' => 'registration', 'requirement' => 'required'],
            ['subject' => 'safety_document', 'requirement' => 'required', 'names' => 'safety_data_sheet'],
            ['subject' => 'import', 'requirement' => 'prohibited'],
        ]);
        self::assertSame('not_yet', $answer($file));

        $this->ask($this->clerk, 'POST', "product-files/{$file}/safety-documents", [
            'kind' => 'safety_data_sheet', 'title' => 'Fixture data sheet', 'reviewed_by' => 'Fixture assessor',
            'reviewed_on' => '2026-01-05', 'review_due_on' => '2030-01-05',
        ])->assertCreated();
        self::assertSame('yes', $answer($file));

        // What may not be brought in is not sold on the strength of its registration.
        $this->ask($this->clerk, 'POST', "product-files/{$file}/import-restrictions", [
            'kind' => 'prohibited', 'summary' => 'A fixture ban', 'effective_from' => '2026-01-01', 'legal_rule_version_id' => $ban,
        ])->assertCreated();
        self::assertSame('no', $answer($file));

        // And without a registration nothing else on the file makes up for it.
        self::assertSame('no', $answer($this->openFile($this->there)));
    }
}
