<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Expansion\ComparisonMatrix;
use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Domain\Legal\Expansion\ExpansionProfile;
use App\Domain\Legal\Expansion\StudyLibrary;
use App\Domain\Money\CurrencyConverter;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\ExpansionFact;
use App\Models\ExpansionStudy;
use App\Models\Jurisdiction;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Sixteen dimensions against two or more jurisdictions, and not one blank cell — V4 §19.
 *
 * R19.3's own clause is what most of these cases are about: *"an unresearched cell is never rendered
 * as blank, zero or compliant."* A comparison is read by somebody deciding where to put a company,
 * and the three ways a blank misleads are all fatal — it reads as nothing to pay, as no restriction,
 * or as compliant, which is the exact mistake §4 forbids about coverage.
 */
final class ComparisonMatrixTest extends TestCase
{
    use RefreshDatabase;

    private ?User $author = null;

    /** @var array<string, Jurisdiction> */
    private array $jurisdictions = [];

    #[Test]
    public function every_dimension_of_every_jurisdiction_comes_back_researched_or_not(): void
    {
        /*
         * Sixteen rows and a cell per column, always. A client cannot be left to infer a missing
         * dimension, and a reader cannot be left to read an absent cell as an answer.
         */
        $study = $this->study();
        $matrix = $this->matrix($study);

        self::assertCount(16, $matrix['dimensions']);
        self::assertSame(ExpansionDimension::ALL, array_column($matrix['dimensions'], 'dimension'));

        foreach ($matrix['dimensions'] as $row) {
            self::assertCount(2, $row['cells'], $row['dimension'].' is missing a column');

            foreach ($row['cells'] as $cell) {
                self::assertArrayHasKey('unavailable', $cell);
                self::assertArrayHasKey('needs_expert_verification', $cell);
            }
        }
    }

    #[Test]
    public function an_unresearched_cell_says_nobody_has_looked_rather_than_nothing(): void
    {
        // The sentence matters as much as the state: "not yet researched" and "there is no
        // requirement" are different facts, and a blank cell is read as the second.
        $study = $this->study();
        $matrix = $this->matrix($study);

        $cell = $this->cellOf($matrix, ExpansionDimension::BANKING, $this->jurisdiction('KW'));

        self::assertNull($cell['statement']);
        self::assertSame(Unavailable::NOT_YET_MEASURED, $cell['unavailable']->reason);
        self::assertStringContainsString('not a statement that there is no requirement', (string) $cell['unavailable']->detail);
        self::assertNotSame('', trim((string) $cell['unavailable']->detailAr));

        // And nothing on it reads as zero or as compliant.
        self::assertNull($cell['figure']);
        self::assertNull($cell['outcome']);
        self::assertTrue($cell['needs_expert_verification']);
    }

    #[Test]
    public function a_jurisdiction_without_reviewed_coverage_contributes_nothing_and_says_so(): void
    {
        /*
         * R19.6. Not because its content is wrong but because nobody has said it is right — and a
         * column of researched-but-unreviewed figures beside a column of reviewed ones is a
         * comparison whose two halves mean different things.
         */
        $kuwait = $this->jurisdiction('KW', 'active');
        $bahrain = $this->jurisdiction('BH', 'researched');

        $this->fact($bahrain, ExpansionDimension::FORMATION_COST, ['amount' => '500.000', 'currency' => 'KWD']);

        $study = $this->study([(int) $kuwait->id, (int) $bahrain->id]);
        $matrix = $this->matrix($study);

        $columns = collect($matrix['jurisdictions'])->keyBy('id');

        self::assertTrue($columns[(int) $kuwait->id]['contributes']);
        self::assertFalse($columns[(int) $bahrain->id]['contributes']);

        $cell = $this->cellOf($matrix, ExpansionDimension::FORMATION_COST, $bahrain);

        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $cell['unavailable']->reason);
        self::assertNull($cell['figure']);

        // The researched figure is not published at all — not as a number, not in the trace.
        self::assertStringNotContainsString('500', json_encode($cell, JSON_UNESCAPED_UNICODE) ?: '');
    }

    #[Test]
    public function a_money_cell_is_normalised_and_carries_the_figure_in_its_own_currency_too(): void
    {
        // R19.9. An owner reading a Bahraini fee wants it in dinars as well as in their own money:
        // a converted figure alone hides which way the rate went.
        $this->seedCurrencies();
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->fact($kuwait, ExpansionDimension::FORMATION_COST, [
            'amount' => '750.000',
            'currency' => 'KWD',
            'as_of' => '2026-06-01',
            'items' => [
                ['label' => 'Commercial licence', 'amount' => '500.000', 'currency' => 'KWD', 'as_of' => '2026-06-01'],
                ['label' => 'Registration', 'amount' => '250.000', 'currency' => 'KWD', 'as_of' => '2026-06-01'],
            ],
        ]);

        $cell = $this->cellOf($this->matrix($this->study()), ExpansionDimension::FORMATION_COST, $kuwait);

        self::assertNotNull($cell['figure']);
        self::assertTrue($cell['figure']->isEstimated(), 'a published schedule is not a paid amount');
        self::assertSame('750.000', $cell['figure']->decimal());

        // The as-of date is the thing a reader weighs the figure with, and it travels.
        self::assertSame('2026-06-01', $cell['as_of']);
        self::assertSame('2026-06-01', $cell['figure']->meta['as_of'] ?? null);
        self::assertStringContainsString('1 June 2026', (string) $cell['figure']->basis);

        // Its own currency, and the items behind the total — R19.8.
        self::assertSame('KWD', $cell['figure']->meta['native_currency'] ?? null);
        self::assertCount(2, $cell['figure']->meta['items'] ?? []);
    }

    #[Test]
    public function a_cost_range_stays_a_range_from_the_table_to_the_envelope(): void
    {
        // R19.7, through `Metric::range` rather than a second money object. A band collapsed to a
        // point would publish a figure the schedule does not state.
        $this->seedCurrencies();
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->fact($kuwait, ExpansionDimension::OPERATING_AND_RENEWAL_COSTS, [
            'amount_low' => '900.000',
            'amount_high' => '1400.000',
            'currency' => 'KWD',
        ]);

        $cell = $this->cellOf($this->matrix($this->study()), ExpansionDimension::OPERATING_AND_RENEWAL_COSTS, $kuwait);

        self::assertTrue($cell['figure']->isRange());
        self::assertSame('900.000', $cell['figure']->lowDecimal());
        self::assertSame('1400.000', $cell['figure']->highDecimal());
        self::assertNull($cell['figure']->value, 'a band publishes no midpoint');
    }

    #[Test]
    public function a_cell_whose_rate_is_missing_is_refused_and_never_dropped(): void
    {
        /*
         * R19.9's sharpest clause. A comparison missing one jurisdiction's formation cost reads as
         * a jurisdiction that charges nothing — the cheapest-looking column on the screen.
         */
        $this->seedCurrencies();
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->fact($kuwait, ExpansionDimension::FORMATION_COST, [
            'amount' => '900.00',
            'currency' => 'XOF',
        ]);

        $cell = $this->cellOf($this->matrix($this->study()), ExpansionDimension::FORMATION_COST, $kuwait);

        /*
         * The refusal is IN the figure's own slot, which is the shape this platform uses
         * everywhere: an unavailable figure is a `Metric` with a reason, not an absent key. A
         * client looking for the money finds why there is none, rather than finding nothing and
         * drawing a blank cell — which is the failure this whole engine is built against.
         */
        self::assertFalse($cell['figure']->isAvailable());
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $cell['figure']->reason);
        self::assertStringContainsString('XOF', (string) $cell['figure']->detail);
        self::assertSame('XOF', $cell['native_figure']->value->currency, 'what the schedule says is still read');
        self::assertNotSame('', trim((string) $cell['figure']->detailAr));

        // And again on the envelope's own key, for a client that reads the cell rather than the
        // figure — a permission cell has no figure at all and still has to say why it is empty.
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $cell['unavailable']->reason);

        // The statement is still there: the reader learns what the cell says even without a figure.
        self::assertNotNull($cell['statement']);
    }

    #[Test]
    public function a_cell_is_authoritative_only_where_somebody_has_looked(): void
    {
        // R19.5. A model's proposal is present, labelled, and in no figure anybody acts on.
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->fact($kuwait, ExpansionDimension::LEGAL_RESTRICTIONS, ['provenance' => 'observed']);
        $this->fact($kuwait, ExpansionDimension::BANKING, [
            'provenance' => 'ai_proposed',
            'needs_expert_verification' => true,
        ]);

        $matrix = $this->matrix($this->study());

        $looked = $this->cellOf($matrix, ExpansionDimension::LEGAL_RESTRICTIONS, $kuwait);
        $proposed = $this->cellOf($matrix, ExpansionDimension::BANKING, $kuwait);

        self::assertTrue($looked['authoritative']);
        self::assertFalse($proposed['authoritative']);

        // Present rather than hidden: whoever is doing the research needs to see it.
        self::assertNotNull($proposed['statement']);
        self::assertSame('ai_proposed', $proposed['provenance']);
        self::assertTrue($proposed['needs_expert_verification']);
    }

    #[Test]
    public function a_models_cell_must_carry_the_expert_mark(): void
    {
        // §33, in the one direction that is useful: the flag says a figure NEEDS an expert, so a
        // cell a model proposed must carry it. Refused by the database, not only by the engine.
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->expectException(QueryException::class);

        ExpansionFact::query()->create([
            'jurisdiction_id' => $kuwait->id,
            'dimension' => ExpansionDimension::RISKS,
            'statement' => 'A model read this out of a circular.',
            'statement_ar' => 'قرأ نموذجٌ هذا من تعميم.',
            'provenance' => 'ai_proposed',
            'needs_expert_verification' => false,
            'as_of' => '2026-06-01',
            'recorded_at' => now(),
        ]);
    }

    #[Test]
    public function two_cells_under_different_conditions_are_not_compared_head_to_head(): void
    {
        /*
         * R19.10. A free-zone formation cost against a mainland one is a different question, not a
         * cheaper answer — and a client drawing a "cheapest" badge over the row would be saying so.
         */
        $this->seedCurrencies();
        $kuwait = $this->jurisdiction('KW', 'active');
        $bahrain = $this->jurisdiction('BH', 'active');

        $this->fact($kuwait, ExpansionDimension::FORMATION_COST, [
            'amount' => '500.000',
            'currency' => 'KWD',
            'applicability' => ['zone' => 'mainland', 'entity_form' => 'wll'],
        ]);

        $this->fact($bahrain, ExpansionDimension::FORMATION_COST, [
            'amount' => '300.000',
            'currency' => 'KWD',
            'applicability' => ['zone' => 'free_zone', 'entity_form' => 'wll'],
        ]);

        $study = $this->study([(int) $kuwait->id, (int) $bahrain->id]);
        $row = collect($this->matrix($study)['dimensions'])->firstWhere('dimension', ExpansionDimension::FORMATION_COST);

        self::assertFalse($row['comparable']);

        // The conditions travel, so a reader can see WHY they are not comparable.
        self::assertSame(['zone' => 'mainland', 'entity_form' => 'wll'], $row['cells'][(string) $kuwait->id]['applicability']);
        self::assertSame(['zone' => 'free_zone', 'entity_form' => 'wll'], $row['cells'][(string) $bahrain->id]['applicability']);

        // Same conditions, and the row becomes comparable.
        ExpansionFact::query()
            ->where('jurisdiction_id', $bahrain->id)
            ->update(['applicability' => json_encode(['zone' => 'mainland', 'entity_form' => 'wll'])]);

        $again = collect($this->matrix($study)['dimensions'])->firstWhere('dimension', ExpansionDimension::FORMATION_COST);

        self::assertTrue($again['comparable']);
    }

    #[Test]
    public function nothing_in_the_matrix_ranks_scores_or_recommends(): void
    {
        /*
         * Sixteen incommensurable dimensions have no single number behind them, and a platform
         * publishing one would be publishing its own opinion of what matters to this business
         * dressed as arithmetic. This reads the whole payload for the shape of one.
         */
        $this->seedCurrencies();
        $kuwait = $this->jurisdiction('KW', 'active');
        $this->fact($kuwait, ExpansionDimension::FORMATION_COST, ['amount' => '500.000', 'currency' => 'KWD']);

        $body = json_encode($this->matrix($this->study()), JSON_UNESCAPED_UNICODE) ?: '';

        foreach (['"score"', '"rank"', '"ranking"', '"best"', '"cheapest"', '"recommended"', '"weight"'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $body, 'the matrix published '.$forbidden);
        }
    }

    #[Test]
    public function every_response_carries_the_no_guarantee_notice_in_both_languages(): void
    {
        // R19.18. Not a screen's job: an expansion comparison is the most actionable thing this
        // platform publishes and the least verified, and a reader who takes it as advice has been
        // misled by the format rather than by any one figure.
        $matrix = $this->matrix($this->study());

        self::assertStringContainsString('not legal or tax advice', $matrix['notice']);
        self::assertStringContainsString('qualified adviser', $matrix['notice']);
        self::assertNotSame('', trim($matrix['notice_ar']));
        self::assertNotSame($matrix['notice'], $matrix['notice_ar']);
    }

    #[Test]
    public function an_evaluated_cell_says_which_of_the_profiles_fields_it_was_answered_against(): void
    {
        /*
         * R19.11's inputs, published. A foreign-ownership answer that depends on the owner's
         * nationality is a different claim from one that does not, and the difference is invisible
         * unless the inputs travel.
         */
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->fact($kuwait, ExpansionDimension::FOREIGN_OWNERSHIP, [
            'outcome' => ExpansionDimension::CAPPED,
            'cap_percent' => '49.0000',
        ]);

        $cell = $this->cellOf($this->matrix($this->study()), ExpansionDimension::FOREIGN_OWNERSHIP, $kuwait);

        self::assertSame(ExpansionDimension::CAPPED, $cell['outcome']);
        self::assertSame('49.0000', $cell['cap_percent']);
        self::assertSame(['KW'], $cell['answered_against']['owner_nationalities']);
        self::assertSame('100', $cell['answered_against']['intended_ownership_percent']);

        // A dimension that is not evaluated says nothing about the profile, because it is not
        // answered against it.
        $banking = $this->cellOf($this->matrix($this->study()), ExpansionDimension::BANKING, $kuwait);

        self::assertSame([], $banking['answered_against']);
    }

    #[Test]
    public function a_capped_outcome_must_say_what_it_is_capped_at(): void
    {
        // "Capped at 49%" can be acted on; "capped" cannot. An outcome that says a restriction
        // exists and refuses to say what it is, is worse than `unknown`.
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->expectException(QueryException::class);

        ExpansionFact::query()->create([
            'jurisdiction_id' => $kuwait->id,
            'dimension' => ExpansionDimension::FOREIGN_OWNERSHIP,
            'statement' => 'Capped.',
            'statement_ar' => 'مقيَّدة.',
            'outcome' => ExpansionDimension::CAPPED,
            'provenance' => 'observed',
            'as_of' => '2026-06-01',
            'recorded_at' => now(),
        ]);
    }

    #[Test]
    public function an_ownership_cap_is_measured_against_the_share_this_study_wants(): void
    {
        /*
         * R19.11's own example, and the reason the narrowing exists: "capped at 49%" beside an
         * intention to hold 100% is two facts a reader has to put together, and whoever does the
         * subtraction in their head gets it wrong when the two are close.
         */
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->fact($kuwait, ExpansionDimension::FOREIGN_OWNERSHIP, [
            'outcome' => ExpansionDimension::CAPPED,
            'cap_percent' => '49.0000',
        ]);

        $cell = $this->cellOf($this->matrix($this->study()), ExpansionDimension::FOREIGN_OWNERSHIP, $kuwait);

        // The general answer is unchanged: a reader still sees what the jurisdiction allows.
        self::assertSame(ExpansionDimension::CAPPED, $cell['outcome']);
        self::assertSame('49.0000', $cell['cap_percent']);

        // And the answer to the question asked sits beside it.
        self::assertSame(ExpansionDimension::CAPPED, $cell['for_this_study']['outcome']);
        self::assertStringContainsString('above the 49% limit', $cell['for_this_study']['reason']);
        self::assertStringContainsString('local shareholder', $cell['for_this_study']['reason']);
        self::assertNotSame('', trim($cell['for_this_study']['reason_ar']));
        self::assertSame('100', $cell['for_this_study']['basis']['intended_percent']);
    }

    #[Test]
    public function a_share_within_the_cap_is_permitted_for_this_study(): void
    {
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->fact($kuwait, ExpansionDimension::FOREIGN_OWNERSHIP, [
            'outcome' => ExpansionDimension::CAPPED,
            'cap_percent' => '49.0000',
        ]);

        // The same cell, a study that wants less than the cap.
        $study = $this->studyWanting('40');
        $cell = $this->cellOf($this->matrix($study), ExpansionDimension::FOREIGN_OWNERSHIP, $kuwait);

        self::assertSame(ExpansionDimension::CAPPED, $cell['outcome'], 'the jurisdiction still caps');
        self::assertSame(ExpansionDimension::PERMITTED, $cell['for_this_study']['outcome']);
        self::assertStringContainsString('within the 49% limit', $cell['for_this_study']['reason']);
    }

    #[Test]
    public function an_unresearched_activity_is_unknown_and_never_prohibited(): void
    {
        /*
         * The difference between "this is not allowed" and "nobody checked whether this is
         * allowed" is the difference between abandoning a plan and commissioning a question.
         */
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->fact($kuwait, ExpansionDimension::PERMITTED_ACTIVITIES, [
            'outcome' => ExpansionDimension::PERMITTED,
            'applicability' => ['activities' => ['trading']],
        ]);

        $study = $this->studyDoing(['trading', 'cosmetics']);
        $cell = $this->cellOf($this->matrix($study), ExpansionDimension::PERMITTED_ACTIVITIES, $kuwait);

        self::assertSame(ExpansionDimension::PERMITTED, $cell['outcome']);
        self::assertSame(ExpansionDimension::UNKNOWN, $cell['for_this_study']['outcome']);
        self::assertMatchesRegularExpression('/Nobody has looked up \W*Cosmetics and personal care\W* here/u', $cell['for_this_study']['reason']);
        self::assertStringContainsString('does not mean it is prohibited', $cell['for_this_study']['reason']);
        self::assertSame(['cosmetics'], $cell['for_this_study']['basis']['unresearched_activities']);
        self::assertSame(['trading'], $cell['for_this_study']['basis']['covered_activities']);
    }

    #[Test]
    public function an_audit_threshold_inside_the_turnover_band_answers_neither_yes_nor_no(): void
    {
        /*
         * R19.12, and the reason it cannot be a yes or a no: nobody knows the turnover of a company
         * that does not exist, which is why §19 asks for a band. When the threshold falls inside it,
         * the honest answer is that the question turns on where in the band the business lands —
         * and answering either end would be picking one and calling it the figure.
         */
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->fact($kuwait, ExpansionDimension::AUDIT_REQUIREMENTS, [
            'outcome' => ExpansionDimension::PERMITTED,
            'currency' => 'KWD',
            'applicability' => ['turnover_threshold' => '300000'],
        ]);

        // The fixture study's band is 250,000 to 400,000, so the threshold falls inside it.
        $cell = $this->cellOf($this->matrix($this->studyBanded('250000', '400000')), ExpansionDimension::AUDIT_REQUIREMENTS, $kuwait);

        self::assertSame(ExpansionDimension::CAPPED, $cell['for_this_study']['outcome']);
        self::assertStringContainsString('The limit of 300,000.000 KWD falls inside the expected turnover', $cell['for_this_study']['reason']);
        self::assertSame('300000', $cell['for_this_study']['basis']['turnover_threshold']);
        self::assertSame('KWD', $cell['for_this_study']['basis']['threshold_currency']);
        self::assertSame('2026-06-01', $cell['for_this_study']['basis']['as_of']);

        // A band entirely below it: no audit from turnover. Entirely above: an audit.
        $below = $this->cellOf($this->matrix($this->studyBanded('10000', '90000')), ExpansionDimension::AUDIT_REQUIREMENTS, $kuwait);
        $above = $this->cellOf($this->matrix($this->studyBanded('500000', '900000')), ExpansionDimension::AUDIT_REQUIREMENTS, $kuwait);

        self::assertSame(ExpansionDimension::PERMITTED, $below['for_this_study']['outcome']);
        self::assertSame(ExpansionDimension::NOT_PERMITTED, $above['for_this_study']['outcome']);
        self::assertStringContainsString('Even the lowest expected turnover', $above['for_this_study']['reason']);
    }

    #[Test]
    public function a_threshold_in_another_currency_is_converted_before_it_is_compared(): void
    {
        // 300,000 in the place's money is 3,000,000 in the study's. A band of 1 to 2 million is
        // under it, and reads as over it to anything that compares the two bare numbers.
        $this->seedCurrencies();
        $bahrain = $this->jurisdiction('BH', 'active');
        $this->fact($bahrain, ExpansionDimension::AUDIT_REQUIREMENTS, [
            'outcome' => ExpansionDimension::PERMITTED,
            'currency' => 'BHD',
            'applicability' => ['turnover_threshold' => '300000'],
        ]);

        $unpriced = $this->cellOf($this->matrix($this->studyBanded('1000000', '2000000')), ExpansionDimension::AUDIT_REQUIREMENTS, $bahrain);

        self::assertSame(ExpansionDimension::UNKNOWN, $unpriced['for_this_study']['outcome']);
        self::assertStringContainsString('no exchange rate on file', $unpriced['for_this_study']['reason']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $unpriced['for_this_study']['reason_ar']);

        // One Kuwaiti dinar buys a tenth of a Bahraini one here. Invented, like every figure above.
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->seedCompanies()[0]->id,
            'currency_code' => 'BHD', 'base_currency_code' => 'KWD', 'rate_date' => '2026-06-01',
            'rate' => '0.1', 'inverse_rate' => '10', 'source' => 'test',
        ]);
        // A converter remembers a rate it did not find for as long as the request lasts.
        app()->forgetInstance(CurrencyConverter::class);
        $priced = $this->cellOf($this->matrix($this->studyBanded('1000000', '2000000')), ExpansionDimension::AUDIT_REQUIREMENTS, $bahrain);

        self::assertSame(ExpansionDimension::PERMITTED, $priced['for_this_study']['outcome']);
        self::assertSame('300000', $priced['for_this_study']['basis']['turnover_threshold']);
        self::assertSame(0, bccomp('3000000', $priced['for_this_study']['basis']['threshold_in_study_currency'], 3));
    }

    #[Test]
    public function a_threshold_nobody_researched_cannot_be_measured_against(): void
    {
        // The cell may be perfectly well researched in general and still say nothing about a
        // threshold. `unknown` with the reason, rather than an assurance either way.
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->fact($kuwait, ExpansionDimension::AUDIT_REQUIREMENTS, [
            'outcome' => ExpansionDimension::PERMITTED,
        ]);

        $cell = $this->cellOf($this->matrix($this->study()), ExpansionDimension::AUDIT_REQUIREMENTS, $kuwait);

        self::assertSame(ExpansionDimension::UNKNOWN, $cell['for_this_study']['outcome']);
        self::assertStringContainsString('Nobody has recorded the size at which an audit becomes compulsory', $cell['for_this_study']['reason']);
    }

    #[Test]
    public function a_prohibition_is_not_made_permissive_by_a_profile(): void
    {
        // Nothing in a profile makes a prohibition permissive, and the narrowing says so rather
        // than quietly returning the general answer as though it had been applied.
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->fact($kuwait, ExpansionDimension::FOREIGN_OWNERSHIP, [
            'outcome' => ExpansionDimension::NOT_PERMITTED,
        ]);

        $cell = $this->cellOf($this->matrix($this->studyWanting('5')), ExpansionDimension::FOREIGN_OWNERSHIP, $kuwait);

        self::assertSame(ExpansionDimension::NOT_PERMITTED, $cell['for_this_study']['outcome']);
        self::assertStringContainsString('not permitted here at any share', $cell['for_this_study']['reason']);
    }

    /** What is said about one activity is not said about another, whichever way it was answered. */
    #[Test]
    public function a_prohibition_is_about_the_activities_it_was_looked_up_for(): void
    {
        $kuwait = $this->jurisdiction('KW', 'active');
        $this->fact($kuwait, ExpansionDimension::PERMITTED_ACTIVITIES, [
            'outcome' => ExpansionDimension::NOT_PERMITTED,
            'applicability' => ['activities' => ['currency_exchange']],
        ]);

        $answer = fn (string ...$activities): array => $this->cellOf(
            $this->matrix($this->studyDoing($activities)),
            ExpansionDimension::PERMITTED_ACTIVITIES,
            $kuwait,
        )['for_this_study'];

        self::assertSame(ExpansionDimension::UNKNOWN, $answer('trading')['outcome']);

        $both = $answer('trading', 'currency_exchange');
        self::assertSame(ExpansionDimension::NOT_PERMITTED, $both['outcome']);
        self::assertMatchesRegularExpression('/^\W*currency exchange\W* is not permitted here/u', $both['reason']);
    }

    #[Test]
    public function an_audit_owed_whatever_the_size_is_not_worded_as_a_prohibition(): void
    {
        $kuwait = $this->jurisdiction('KW', 'active');
        $this->fact($kuwait, ExpansionDimension::AUDIT_REQUIREMENTS, ['outcome' => ExpansionDimension::NOT_PERMITTED]);

        $answer = $this->cellOf($this->matrix($this->study()), ExpansionDimension::AUDIT_REQUIREMENTS, $kuwait)['for_this_study'];

        self::assertSame('An audit is required here whatever the size of the company.', $answer['reason']);
    }

    #[Test]
    public function a_dimension_that_is_not_evaluated_carries_no_narrowed_answer(): void
    {
        // Saying `unknown` for a described dimension would be saying something false about a cell
        // that may be perfectly well researched.
        $kuwait = $this->jurisdiction('KW', 'active');
        $this->fact($kuwait, ExpansionDimension::BANKING);

        $cell = $this->cellOf($this->matrix($this->study()), ExpansionDimension::BANKING, $kuwait);

        self::assertNull($cell['for_this_study']);
        self::assertNotNull($cell['statement']);
    }

    #[Test]
    public function a_total_is_only_as_current_as_its_oldest_item(): void
    {
        /*
         * R19.8. A formation cost is a licence fee plus a registration plus a notarisation, each
         * read on a different day. The total is one figure and a reader takes its date to be one
         * date — so the date published is the OLDEST of the items', not the newest and not the
         * cell's. Taking the newest would make the total look fresher than its weakest part, which
         * is the specific way a cost comparison misleads: the figure right, the belief about how
         * current it is, wrong.
         */
        $this->seedCurrencies();
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->fact($kuwait, ExpansionDimension::FORMATION_COST, [
            'amount' => '750.000',
            'currency' => 'KWD',
            'as_of' => '2026-11-01',
            'items' => [
                ['label' => 'Commercial licence', 'amount' => '500.000', 'currency' => 'KWD', 'as_of' => '2026-11-01'],
                ['label' => 'Notarisation', 'amount' => '250.000', 'currency' => 'KWD', 'as_of' => '2024-03-15'],
            ],
        ]);

        $cell = $this->cellOf($this->matrix($this->study()), ExpansionDimension::FORMATION_COST, $kuwait);
        $breakdown = $cell['breakdown'];

        self::assertSame('750.000', $breakdown['total']->decimal());
        self::assertSame('2024-03-15', $breakdown['oldest_as_of'], 'the total is as old as its oldest item');
        self::assertStringContainsString('15 March 2024', (string) $breakdown['total']->basis);

        // The cell's own date is the day the cell was read, and the two are deliberately different.
        self::assertSame('2026-11-01', $cell['as_of']);

        // Every item, with what the schedule says and what it comes to.
        self::assertCount(2, $breakdown['items']);
        self::assertSame('Notarisation', $breakdown['items'][1]['label']);
        self::assertSame('250.000', $breakdown['items'][1]['native_amount']);
        self::assertSame('KWD', $breakdown['items'][1]['native_currency']);
        self::assertSame('2024-03-15', $breakdown['items'][1]['as_of']);
    }

    #[Test]
    public function an_item_that_cannot_be_priced_refuses_the_total(): void
    {
        /*
         * A total missing a component reads as a cheaper jurisdiction — and the component most
         * likely to be in an unusual currency is the one most likely to be large.
         */
        $this->seedCurrencies();
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->fact($kuwait, ExpansionDimension::FORMATION_COST, [
            'amount' => '750.000',
            'currency' => 'KWD',
            'items' => [
                ['label' => 'Commercial licence', 'amount' => '500.000', 'currency' => 'KWD'],
                ['label' => 'Agent retainer', 'amount' => '900.00', 'currency' => 'XOF'],
            ],
        ]);

        $breakdown = $this->cellOf($this->matrix($this->study()), ExpansionDimension::FORMATION_COST, $kuwait)['breakdown'];

        self::assertFalse($breakdown['total']->isAvailable());
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $breakdown['total']->reason);
        self::assertStringContainsString('1 of 2 cost items', (string) $breakdown['total']->detail);

        // Named, so somebody can go and find the rate.
        self::assertSame('Agent retainer', $breakdown['unpriceable'][0]['label']);
        self::assertSame('XOF', $breakdown['unpriceable'][0]['currency']);
    }

    #[Test]
    public function a_stated_figure_with_no_items_says_it_was_stated_rather_than_built(): void
    {
        // A reader should not be told a figure was itemised when it was not: the trace is how an
        // explainable total is distinguished from an asserted one.
        $this->seedCurrencies();
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->fact($kuwait, ExpansionDimension::DISSOLUTION, [
            'amount' => '420.000',
            'currency' => 'KWD',
            'as_of' => '2026-05-20',
        ]);

        $breakdown = $this->cellOf($this->matrix($this->study()), ExpansionDimension::DISSOLUTION, $kuwait)['breakdown'];

        self::assertSame('420.000', $breakdown['total']->decimal());
        self::assertSame([], $breakdown['items']);
        self::assertTrue($breakdown['total']->meta['stated_rather_than_itemised'] ?? false);
        self::assertStringContainsString('Given as one figure', (string) $breakdown['total']->basis);
    }

    #[Test]
    public function only_the_money_dimensions_carry_a_breakdown(): void
    {
        // A permission has nothing to total, and publishing an empty breakdown beside one would
        // invite a client to draw a cost panel for a residence rule.
        $kuwait = $this->jurisdiction('KW', 'active');
        $this->fact($kuwait, ExpansionDimension::RESIDENCE, ['outcome' => ExpansionDimension::PERMITTED]);

        $matrix = $this->matrix($this->study());

        self::assertNull($this->cellOf($matrix, ExpansionDimension::RESIDENCE, $kuwait)['breakdown']);
        self::assertNotNull($this->cellOf($matrix, ExpansionDimension::FORMATION_COST, $kuwait)['breakdown']);
    }

    #[Test]
    public function a_trade_requirement_names_the_market_that_triggered_it(): void
    {
        /*
         * R19.14's second clause, which is what makes the first useful. "A certificate of origin is
         * required" is actionable only once you know which destination requires it — and a cell
         * listing every trade requirement a jurisdiction has would be the same list for every study.
         */
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->fact($kuwait, ExpansionDimension::IMPORT_EXPORT, [
            'applicability' => ['requirements' => [
                ['statement' => 'An import licence is required.', 'statement_ar' => 'يلزم ترخيص استيراد.', 'markets' => []],
                ['statement' => 'A certificate of origin is required.', 'statement_ar' => 'تلزم شهادة منشأ.', 'markets' => ['AE']],
                ['statement' => 'Halal certification is required.', 'statement_ar' => 'تلزم شهادة حلال.', 'markets' => ['SA', 'MY']],
            ]],
        ]);

        // The study targets AE only.
        $cell = $this->cellOf($this->matrix($this->study()), ExpansionDimension::IMPORT_EXPORT, $kuwait);
        $trade = $cell['for_these_markets'];

        self::assertSame(['AE'], $trade['markets']);
        self::assertCount(2, $trade['requirements']);

        // The one about the jurisdiction itself is kept whatever the markets are.
        self::assertTrue($trade['requirements'][0]['applies_to_all_markets']);
        self::assertNull($trade['requirements'][0]['triggered_by']);

        // And the one that survived the filter names what triggered it.
        self::assertSame(['AE'], $trade['requirements'][1]['triggered_by']);
        self::assertFalse($trade['requirements'][1]['applies_to_all_markets']);

        /*
         * The unmatched one is set aside and COUNTED with the markets it names, so a reader
         * widening their markets does so informed rather than discovering there was more to read
         * by changing the study and watching the cell grow.
         */
        self::assertSame(1, $trade['set_aside']);
        self::assertSame(['MY', 'SA'], $trade['set_aside_markets']);
    }

    #[Test]
    public function a_trade_cell_changes_when_the_markets_change(): void
    {
        // R19.14's own test: the same jurisdiction, the same cell, a different study.
        $kuwait = $this->jurisdiction('KW', 'active');

        $this->fact($kuwait, ExpansionDimension::DOMESTIC_AND_INTERNATIONAL_SALES, [
            'applicability' => ['requirements' => [
                ['statement' => 'Distance-selling registration.', 'statement_ar' => 'قيد البيع عن بُعد.', 'markets' => ['AE']],
                ['statement' => 'A local agent is required.', 'statement_ar' => 'يلزم وكيل محلي.', 'markets' => ['SA']],
            ]],
        ]);

        $toTheEmirates = $this->cellOf(
            $this->matrix($this->studyWithProfile(['target_markets' => ['AE']])),
            ExpansionDimension::DOMESTIC_AND_INTERNATIONAL_SALES,
            $kuwait,
        );

        $toSaudi = $this->cellOf(
            $this->matrix($this->studyWithProfile(['target_markets' => ['SA']])),
            ExpansionDimension::DOMESTIC_AND_INTERNATIONAL_SALES,
            $kuwait,
        );

        self::assertSame(
            'Distance-selling registration.',
            $toTheEmirates['for_these_markets']['requirements'][0]['statement'],
        );
        self::assertSame(
            'A local agent is required.',
            $toSaudi['for_these_markets']['requirements'][0]['statement'],
        );
    }

    #[Test]
    public function a_dimension_that_does_not_depend_on_markets_carries_no_market_narrowing(): void
    {
        // Publishing an empty market block beside a formation cost would invite a client to draw a
        // market filter for a fee schedule.
        $kuwait = $this->jurisdiction('KW', 'active');
        $this->fact($kuwait, ExpansionDimension::BANKING);

        $matrix = $this->matrix($this->study());

        self::assertNull($this->cellOf($matrix, ExpansionDimension::BANKING, $kuwait)['for_these_markets']);
        self::assertNotNull($this->cellOf($matrix, ExpansionDimension::IMPORT_EXPORT, $kuwait)['for_these_markets']);
    }

    // ── fixtures ──────────────────────────────────────────────────────────────────────────────

    /** @param list<int>|null $jurisdictionIds */
    private function study(?array $jurisdictionIds = null): ExpansionStudy
    {
        $ids = $jurisdictionIds ?? [
            (int) $this->jurisdiction('KW', 'active')->id,
            (int) $this->jurisdiction('BH', 'active')->id,
        ];

        [$study, $problems] = app(StudyLibrary::class)->save([
            'title' => 'Going east',
            'title_ar' => 'التوسع شرقاً',
            'reporting_currency' => 'KWD',
            'jurisdiction_ids' => $ids,
            'profile' => [
                'activities' => ['trading'],
                'target_markets' => ['AE'],
                'owner_nationalities' => ['KW'],
                'intended_ownership_percent' => '100',
                'headcount' => 6,
            ],
        ], $this->author());

        self::assertSame([], $problems, var_export($problems, true));
        self::assertInstanceOf(ExpansionStudy::class, $study);

        return $study;
    }

    /** A study whose profile wants a particular share. */
    private function studyWanting(string $percent): ExpansionStudy
    {
        return $this->studyWithProfile(['intended_ownership_percent' => $percent]);
    }

    /**
     * A study whose profile intends particular activities.
     *
     * @param  list<string>  $activities
     */
    private function studyDoing(array $activities): ExpansionStudy
    {
        return $this->studyWithProfile(['activities' => $activities]);
    }

    /** A study whose expected turnover falls in a particular band. */
    private function studyBanded(string $low, string $high): ExpansionStudy
    {
        return $this->studyWithProfile(['turnover_band' => ['low' => $low, 'high' => $high]]);
    }

    /** @param array<string, mixed> $profile */
    private function studyWithProfile(array $profile): ExpansionStudy
    {
        [$study, $problems] = app(StudyLibrary::class)->save([
            'title' => 'Going east',
            'title_ar' => 'التوسع شرقاً',
            'reporting_currency' => 'KWD',
            'jurisdiction_ids' => [
                (int) $this->jurisdiction('KW', 'active')->id,
                (int) $this->jurisdiction('BH', 'active')->id,
            ],
            'profile' => $profile + [
                'activities' => ['trading'],
                'target_markets' => ['AE'],
                'owner_nationalities' => ['KW'],
                'intended_ownership_percent' => '100',
                'headcount' => 6,
            ],
        ], $this->author());

        self::assertSame([], $problems, var_export($problems, true));
        self::assertInstanceOf(ExpansionStudy::class, $study);

        return $study;
    }

    /** @return array<string, mixed> */
    private function matrix(ExpansionStudy $study): array
    {
        return app(ComparisonMatrix::class)->for(
            $study,
            $study->jurisdictionIds(),
            ExpansionProfile::fromArray(is_array($study->profile) ? $study->profile : []),
        );
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return array<string, mixed>
     */
    private function cellOf(array $matrix, string $dimension, Jurisdiction $jurisdiction): array
    {
        $row = collect($matrix['dimensions'])->firstWhere('dimension', $dimension);

        self::assertIsArray($row, 'no row for '.$dimension);

        return $row['cells'][(string) $jurisdiction->id];
    }

    /** @param array<string, mixed> $overrides */
    private function fact(Jurisdiction $jurisdiction, string $dimension, array $overrides = []): ExpansionFact
    {
        /** @var ExpansionFact $fact */
        $fact = ExpansionFact::query()->create($overrides + [
            'jurisdiction_id' => $jurisdiction->id,
            'dimension' => $dimension,
            'statement' => 'What this jurisdiction requires.',
            'statement_ar' => 'ما يتطلبه هذا الاختصاص.',
            'provenance' => 'observed',
            'as_of' => '2026-06-01',
            'recorded_at' => now(),
        ]);

        return $fact;
    }

    private function seedCurrencies(): void
    {
        foreach (['KWD' => 3, 'BHD' => 3, 'AED' => 2] as $code => $decimals) {
            Currency::query()->firstOrCreate(['code' => $code], [
                'name' => $code,
                'symbol' => $code,
                'decimal_places' => $decimals,
                'is_active' => true,
            ]);
        }

        cache()->forget('currency_codes');
    }

    private function jurisdiction(string $code, string $coverage = Jurisdiction::COVERAGE_UNKNOWN): Jurisdiction
    {
        if (isset($this->jurisdictions[$code])) {
            return $this->jurisdictions[$code];
        }

        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->create([
            'code' => $code,
            'level' => 'country',
            'country_code' => $code,
            'name' => $code,
            'name_ar' => $code,
            'coverage_status' => $coverage,
        ]);

        return $this->jurisdictions[$code] = $jurisdiction;
    }

    private function author(): User
    {
        if ($this->author !== null) {
            return $this->author;
        }

        $this->seedPermissions();

        return $this->author = $this->userWith([Permissions::LEGAL_VIEW]);
    }
}
