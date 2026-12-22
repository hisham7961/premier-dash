<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Products\ProductClaims;
use App\Models\LegalRuleVersion;
use App\Models\ProductClaim;
use App\Models\ProductClaimVerdict;
use App\Models\ProductComplianceProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\TestCase;

/**
 * The same words, judged market by market, and only ever by a rule in force and a person.
 */
final class ProductClaimsTest extends TestCase
{
    use KeepsProductFiles;
    use RefreshDatabase;
    use SupersedesAnApprovedRule;

    private int $claim;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithOneProduct();

        $this->claim = (int) $this->ask($this->clerk, 'POST', "products/{$this->product->id}/claims", [
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'text' => 'Clears the skin in a day',
        ])->assertCreated()->json('data.id');
    }

    private function claimRule(bool $here, string $verdict): int
    {
        return $this->productRule($here ? $this->here : $this->there, ['subject' => 'claim', 'requirement' => $verdict, 'names' => 'clears the skin']);
    }

    private function verdictIn(int $file): string
    {
        return (string) $this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.claims.0.verdict');
    }

    /** Propose, ask for the decision, have it decided, and put it in force. */
    private function decide(int $file, int $version, string $verdict): void
    {
        $proposed = $this->ask($this->clerk, 'POST', "product-files/{$file}/claims/{$this->claim}/verdicts", [
            'verdict' => $verdict, 'legal_rule_version_id' => $version,
        ])->assertCreated()->json('data.claims.0.suggested.0.id');

        $approver = $this->approverOf();
        $approval = $this->ask($approver, 'POST', "product-files/{$file}/verdicts/{$proposed}/decision-request")->assertStatus(202)->json('data.approval_id');
        $this->decided((int) $approval, $approver);
        $this->ask($approver, 'POST', "product-files/{$file}/verdicts/{$proposed}/approve", ['approval_id' => $approval])->assertOk();
    }

    #[Test]
    public function one_claim_is_permitted_in_one_market_and_prohibited_in_the_next(): void
    {
        $permitted = $this->claimRule(true, 'permitted');
        $prohibited = $this->claimRule(false, 'prohibited');
        $here = $this->openFile($this->here);
        $there = $this->openFile($this->there);

        self::assertSame('not_researched', $this->verdictIn($here));

        $this->decide($here, $permitted, 'permitted');

        self::assertSame('permitted', $this->verdictIn($here));
        self::assertSame('not_researched', $this->verdictIn($there), 'a verdict travelled to a market it was not given for');

        $this->decide($there, $prohibited, 'prohibited');

        self::assertSame('permitted', $this->verdictIn($here));
        self::assertSame('prohibited', $this->verdictIn($there));

        $onTheProduct = $this->ask($this->reader, 'GET', "products/{$this->product->id}")->json('data.claims.0.markets');
        self::assertSame(['permitted', 'prohibited'], array_column($onTheProduct, 'verdict'));
    }

    #[Test]
    public function no_verdict_is_accepted_without_a_rule_in_force_in_that_market_that_says_so(): void
    {
        $elsewhere = $this->claimRule(false, 'prohibited');
        $file = $this->openFile($this->here);

        $propose = fn (int $version, string $verdict) => $this->ask($this->clerk, 'POST', "product-files/{$file}/claims/{$this->claim}/verdicts", [
            'verdict' => $verdict, 'legal_rule_version_id' => $version,
        ])->assertUnprocessable()->json('problems');

        $needsARule = ['a_verdict_needs_a_rule_about_claims_in_force_in_this_market'];

        self::assertSame($needsARule, $propose($elsewhere, 'prohibited'));
        self::assertSame($needsARule, $propose(999999, 'prohibited'));

        $here = $this->claimRule(true, 'requires_substantiation');
        self::assertSame(['the_verdict_is_not_what_the_rule_says'], $propose($here, 'permitted'));
        self::assertSame(0, ProductClaimVerdict::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_model_s_verdict_is_a_suggestion_until_a_person_with_the_authority_approves_it(): void
    {
        $version = $this->claimRule(true, 'prohibited');
        $file = $this->openFile($this->here);

        // Written the way the assistant's proposals are: through the same service, as a proposal.
        $this->ask($this->clerk, 'GET', 'products');
        [$suggested, $problems] = app(ProductClaims::class)->propose(
            ProductComplianceProfile::query()->withoutGlobalScopes()->findOrFail($file),
            ProductClaim::query()->withoutGlobalScopes()->findOrFail($this->claim),
            ['verdict' => 'prohibited', 'legal_rule_version_id' => $version, 'provenance' => 'ai_proposed', 'confidence' => '0.9900'],
            $this->clerk,
        );

        self::assertSame([], $problems);
        self::assertSame('not_researched', $this->verdictIn($file), 'a suggestion was read as a verdict');

        $row = $this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.claims.0');
        self::assertNull($row['in_force']);
        self::assertSame('ai_proposed', $row['suggested'][0]['provenance']);

        // The person who keeps the file cannot decide it.
        $this->ask($this->clerk, 'POST', "product-files/{$file}/verdicts/{$suggested->id}/approve", ['approval_id' => 1])->assertForbidden();
        $this->ask($this->clerk, 'POST', "product-files/{$file}/verdicts/{$suggested->id}/decision-request")->assertForbidden();
    }

    #[Test]
    public function an_approval_does_not_outlive_the_rule_it_was_given_under(): void
    {
        $this->travelTo('2026-12-22 09:00:00');
        $version = $this->claimRule(true, 'permitted');
        $file = $this->openFile($this->here);

        $proposed = $this->ask($this->clerk, 'POST', "product-files/{$file}/claims/{$this->claim}/verdicts", [
            'verdict' => 'permitted', 'legal_rule_version_id' => $version,
        ])->assertCreated()->json('data.claims.0.suggested.0.id');

        $approver = $this->approverOf();
        $approval = (int) $this->ask($approver, 'POST', "product-files/{$file}/verdicts/{$proposed}/decision-request")->json('data.approval_id');
        $waitsOn = fn (): ?array => $this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.claims.0.suggested.0.approval');
        self::assertSame(['id' => $approval, 'status' => 'pending'], $waitsOn());
        $this->decided($approval, $approver);
        self::assertSame(['id' => $approval, 'status' => 'approved'], $waitsOn());

        $this->supersedeApprovedRule(
            LegalRuleVersion::query()->findOrFail($version),
            ['subject' => 'claim', 'requirement' => 'prohibited', 'names' => 'clears the skin'],
            effectiveFrom: '2026-12-01',
            packEffectiveFrom: '2026-12-01',
        );

        self::assertSame(
            ['the_rule_behind_it_is_no_longer_in_force'],
            $this->ask($approver, 'POST', "product-files/{$file}/verdicts/{$proposed}/approve", ['approval_id' => $approval])->assertUnprocessable()->json('problems'),
        );
        self::assertSame('not_researched', $this->verdictIn($file));
    }

    #[Test]
    public function an_approval_for_one_verdict_cannot_be_spent_on_another(): void
    {
        $version = $this->claimRule(true, 'permitted');
        $file = $this->openFile($this->here);
        $propose = fn () => $this->ask($this->clerk, 'POST', "product-files/{$file}/claims/{$this->claim}/verdicts", [
            'verdict' => 'permitted', 'legal_rule_version_id' => $version,
        ])->assertCreated();

        $propose();
        $propose();

        [$newer, $older] = array_column($this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.claims.0.suggested'), 'id');

        $approver = $this->approverOf();
        $approval = (int) $this->ask($approver, 'POST', "product-files/{$file}/verdicts/{$older}/decision-request")->json('data.approval_id');
        $this->decided($approval, $approver);

        $this->ask($approver, 'POST', "product-files/{$file}/verdicts/{$newer}/approve", ['approval_id' => $approval])->assertUnprocessable();
        self::assertSame('not_researched', $this->verdictIn($file));

        $this->ask($approver, 'POST', "product-files/{$file}/verdicts/{$older}/approve", ['approval_id' => $approval])->assertOk();
        self::assertSame('permitted', $this->verdictIn($file));
    }

    #[Test]
    public function a_claim_made_in_one_language_is_recorded_in_it_and_shown_to_everybody(): void
    {
        $body = ['legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id];
        $arabic = 'ينقّي البشرة في يوم';

        $this->ask($this->clerk, 'POST', "products/{$this->product->id}/claims", [...$body, 'text_ar' => $arabic])
            ->assertCreated()->assertJsonPath('data.text', $arabic)->assertJsonPath('data.text_ar', $arabic);
        $this->ask($this->clerk, 'POST', "products/{$this->product->id}/claims", $body)->assertUnprocessable();
    }

    #[Test]
    public function a_retired_claim_keeps_its_verdicts_and_takes_no_new_ones(): void
    {
        $version = $this->claimRule(true, 'permitted');
        $file = $this->openFile($this->here);
        $this->decide($file, $version, 'permitted');

        $this->ask($this->clerk, 'POST', "product-claims/{$this->claim}/retire")->assertOk();

        self::assertSame([], $this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.claims'));
        self::assertSame(1, ProductClaimVerdict::query()->withoutGlobalScopes()->where('state', 'approved')->count());
        self::assertSame(['the_claim_is_no_longer_made'], $this->ask($this->clerk, 'POST', "product-files/{$file}/claims/{$this->claim}/verdicts", [
            'verdict' => 'permitted', 'legal_rule_version_id' => $version,
        ])->assertUnprocessable()->json('problems'));
    }
}
