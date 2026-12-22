<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Governance\GovernanceRegistry;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\LawOnADay;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\VatReturn;
use App\Models\LegalGovernanceActRegistration;
use App\Models\LegalRuleVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventsALegalWorld;
use Tests\TestCase;

/**
 * A rule made up to try the software goes into force the way the law does, and is never taken for it.
 *
 * It is counted on its own and it is the ground of nothing: no search finds it, no refusal, penalty,
 * proof or limit may name it, and no return is worked out from it. Each time the approved rule of
 * the next place is asked the same, so that what is refused is the invention and not the question.
 */
final class InventedLawStandsApartTest extends TestCase
{
    use InventsALegalWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->inventAWorld();
    }

    #[Test]
    public function a_place_with_only_invented_rules_is_not_certified_and_is_given_no_share(): void
    {
        $answer = $this->actingAs($this->readerOf($this->books))->getJson('/api/v1/legal/jurisdictions/coverage')->assertOk();
        $places = collect($answer->json('data'))->keyBy('code');
        $counted = static fn (array $place): array => [
            ...Arr::only($place['held'], ['in_force', 'invented']), $place['held']['summary']['code'], $place['support']['code'], $place['certified'],
        ];

        self::assertSame(['in_force' => 0, 'invented' => 1, 'added_not_certified', 'software_tested', null], $counted($places['XB']));
        self::assertSame(['in_force' => 1, 'invented' => 0, 'some_in_force', 'rules_approved', null], $counted($places['XA']));
        self::assertSame(1, $answer->json('meta.with_law_in_force'), 'a place that was only tried was counted among those with law');

        // How much of the law is covered is not said at all, so nobody can read a share into it.
        self::assertStringNotContainsString('%', (string) json_encode($places['XB']));
        self::assertSame([], preg_grep('/percent|share|score/', array_keys(Arr::dot($places['XB']))));

        // The page of the place itself counts the same, and says of the subject that it was made up.
        $page = $this->getJson('/api/v1/legal/jurisdictions/'.$this->tried->id.'/coverage')->assertOk();
        self::assertSame($places['XB']['held'], $page->json('data.summary'));
        self::assertFalse($page->json('data.jurisdiction.has_coverage'));

        $subject = collect($page->json('data.topics'))->firstWhere('topic', 'value_added_tax');
        self::assertSame([true, false, LawOnADay::NOTHING], [$subject['test_only'], $subject['has_content'], $subject['standing']['code']]);
    }

    #[Test]
    public function a_search_of_the_law_finds_the_approved_rule_and_not_the_invented_one(): void
    {
        $this->actingAs($this->readerOf($this->books, $this->otherBooks));

        foreach ([$this->trading, $this->elsewhere] as $entity) {
            self::assertSame(
                [(int) $this->newRate->id],
                $this->getJson($this->entityUrl($entity, 'legal-knowledge', 'q=Fixture'))->assertOk()->json('data.rules.*.rule_version_id'),
            );
        }
    }

    #[Test]
    public function nothing_is_refused_over_an_invented_rule(): void
    {
        $offered = $this->actingAs($this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_SETTINGS], $this->books))
            ->getJson('/api/v1/legal/guardrails/policy-form')->assertOk()->json('data.rule_versions');

        // Both are listed, so that whoever looks for the invented one is told why it cannot be used.
        self::assertSame([(int) $this->newRate->id => true, (int) $this->inventedRate->id => false], array_column($offered, 'may_refuse', 'id'));

        $why = array_column($offered, 'why_not', 'id');
        self::assertSame([], $why[$this->newRate->id]);
        self::assertCount(1, $why[$this->inventedRate->id]);
        self::assertSame(__('guardrails.problem.rule_version_is_invented', locale: 'en'), $why[$this->inventedRate->id][0]['en']);
        self::assertSame(__('guardrails.problem.rule_version_is_invented', locale: 'ar'), $why[$this->inventedRate->id][0]['ar']);
    }

    #[Test]
    public function no_penalty_is_estimated_from_an_invented_rule(): void
    {
        $writer = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE], $this->books);
        $estimate = fn (LegalRuleVersion $from): TestResponse => $this->actingAs($writer)->postJson($this->entityUrl($this->trading, 'risks'), [
            'title' => 'Late', 'title_ar' => 'تأخير', 'description' => 'Late.', 'description_ar' => 'تأخير.',
            'severity' => 'high', 'likelihood' => 'likely', 'provenance' => 'observed', 'detected_on' => '2026-08-12',
            'penalty_amount' => '100', 'penalty_currency' => 'KWD', 'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
            'legal_rule_version_id' => $from->id,
        ]);

        self::assertSame(['an_invented_rule_prices_nothing'], $estimate($this->inventedRate)->assertUnprocessable()->json('problems'));
        $estimate($this->newRate)->assertCreated();
    }

    /** "No registration is needed" is said by an approved rule, and by no draft and no number either. */
    #[Test]
    public function an_invented_rule_does_not_prove_that_nothing_is_required(): void
    {
        $draft = $this->approvedRule($this->place, RuleOutcome::RATE, ['rate' => '3', 'unit' => 'percent'], 'fixture.draft', 'XA.draft', 'penalties', activate: false, publish: false);
        $act = $this->recordedAct($this->trading, GovernanceActKind::BANK_ACCOUNT_OPENING, ['bank_name' => 'Example Bank']);
        $because = static fn (int $rule): array => app(GovernanceRegistry::class)->attestationProblemsWith($act, [
            'outcome' => LegalGovernanceActRegistration::NOT_FILED,
            'requirement' => GovernanceActKind::REGISTRATION_NOT_REQUIRED,
            'requirement_rule_version_id' => $rule,
        ]);

        foreach ([(int) $this->inventedRate->id, (int) $draft->id, 999_999] as $noGround) {
            self::assertSame(['the_ground_is_not_an_approved_rule'], $because($noGround));
        }

        self::assertSame([], $because((int) $this->newRate->id));
        self::assertSame([], $because((int) $this->oldRate->id), 'the law of an earlier day is still law');
    }

    #[Test]
    public function an_invented_rule_does_not_say_who_counts_as_an_owner(): void
    {
        $clerk = $this->clerkOf($this->books);
        $owner = fn (LegalRuleVersion $limit): TestResponse => $this->actingAs($clerk)->postJson($this->entityUrl($this->trading, 'facts'), [
            'fact_key' => LegalFactKey::ULTIMATE_BENEFICIAL_OWNER, 'effective_from' => '2026-07-01',
            'value' => ['name' => 'Example Person', 'percentage' => '40', 'basis' => 'ownership', 'threshold_rule_version_id' => $limit->id],
        ]);

        self::assertSame(['unknown:threshold_rule_version_id'], $owner($this->inventedRate)->assertUnprocessable()->json('problems'));
        $owner($this->newRate)->assertCreated();
    }

    #[Test]
    public function an_invented_draft_is_not_work_under_way_on_the_law_of_a_place(): void
    {
        $this->actingAs($this->readerOf($this->otherBooks));
        $drafts = fn (): int => $this->getJson($this->entityUrl($this->elsewhere, 'compliance-modules/privacy'))->assertOk()->json('data.coverage.0.drafts');

        $this->inventedPack($this->tried, 'XB.tried.privacy', 'data_and_privacy');
        $this->approvedRule($this->tried, RuleOutcome::APPLICABILITY, [], 'privacy.notice', 'XB.tried.privacy', activate: false, publish: false);
        self::assertSame(0, $drafts());

        $this->approvedRule($this->tried, RuleOutcome::APPLICABILITY, [], 'privacy.notice', 'XB.privacy', 'data_and_privacy', activate: false, publish: false);
        self::assertSame(1, $drafts());
    }

    /** The one place a return comes from, whether it is read, exported, kept or put in a filing. */
    #[Test]
    public function no_return_is_worked_out_from_an_invented_rate(): void
    {
        $return = app(VatReturn::class)->of($this->otherBooks, $this->elsewhere, '2026-07-01', '2026-09-30');

        self::assertSame('no_approved_rate', $return->refused['key'] ?? null);
        self::assertSame([], $return->ruleVersionIds());
    }
}
