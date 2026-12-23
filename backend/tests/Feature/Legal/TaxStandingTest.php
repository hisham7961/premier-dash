<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\Determinations;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxStanding;
use App\Models\Approval;
use App\Models\CrossBorderDetermination;
use App\Models\Jurisdiction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventsATreaty;
use Tests\Support\TradesAcrossBorders;
use Tests\TestCase;

/**
 * Residence, nexus and a treaty claim: rules may indicate one, and only a person may conclude it.
 *
 * Every rule and every treaty here is invented.
 */
final class TaxStandingTest extends TestCase
{
    use InventsATreaty;
    use RefreshDatabase;
    use TradesAcrossBorders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startTrading();
    }

    /** @return iterable<string, array{string}> */
    public static function questionsOfACountry(): iterable
    {
        yield 'residence' => [CrossBorderVocabulary::RESIDENCE];
        yield 'nexus' => [CrossBorderVocabulary::ECONOMIC_NEXUS];
    }

    #[Test]
    #[DataProvider('questionsOfACountry')]
    public function a_rule_indicates_and_never_settles(string $question): void
    {
        $yes = CrossBorderVocabulary::ANSWERS[$question][0];
        $rule = $this->treatmentRule($this->there, $question, $yes);
        $answer = $this->askAbout($question, $this->there);

        self::assertSame([CrossBorderVocabulary::REVIEW_REQUIRED, $yes], [$answer['status'], $answer['outcome']]);
        self::assertSame('a_rule_indicates_it', $answer['reasons'][0]['key']);
        self::assertStringContainsString('مستشار', $answer['reasons'][0]['text_ar']);
        self::assertSame([$rule], array_column($answer['rules'], 'rule_version_id'));
        self::assertNull($answer['conclusion']);
    }

    #[Test]
    #[DataProvider('questionsOfACountry')]
    public function a_rule_that_indicates_nothing_is_not_an_answer_either(string $question): void
    {
        $this->treatmentRule($this->there, $question, CrossBorderVocabulary::ANSWERS[$question][1]);
        $answer = $this->askAbout($question, $this->there);

        self::assertSame(CrossBorderVocabulary::REVIEW_REQUIRED, $answer['status']);
        self::assertNotSame(CrossBorderVocabulary::DETERMINED, $answer['status']);
        self::assertSame('the_rules_asked_indicate_nothing', $answer['reasons'][0]['key']);
    }

    #[Test]
    #[DataProvider('questionsOfACountry')]
    public function with_no_approved_rule_somebody_has_to_look_and_it_is_not_a_no(string $question): void
    {
        $answer = $this->askAbout($question, $this->there);

        self::assertSame([CrossBorderVocabulary::REVIEW_REQUIRED, null], [$answer['status'], $answer['outcome']]);
        self::assertSame('nobody_has_approved_a_rule_on_this', $answer['reasons'][0]['key']);
    }

    #[Test]
    public function a_rule_whose_fact_nobody_recorded_stays_open_and_names_the_fact(): void
    {
        $this->treatmentRule($this->there, CrossBorderVocabulary::ECONOMIC_NEXUS, 'nexus_indicated', [
            'expression' => ['compare' => ['input' => 'staff', 'op' => '>', 'value' => 3]],
            'inputs' => ['staff' => ['type' => 'integer', 'source' => 'fact', 'fact_key' => 'employee_count']],
        ]);

        $answer = $this->askAbout(CrossBorderVocabulary::ECONOMIC_NEXUS, $this->there);

        self::assertSame(CrossBorderVocabulary::UNDETERMINED, $answer['status']);
        self::assertSame('something_is_not_recorded', $answer['reasons'][0]['key']);
        self::assertNotSame([], $answer['reasons'][0]['names']);
    }

    #[Test]
    public function a_qualified_person_concludes_it_through_an_approval(): void
    {
        $this->treatmentRule($this->there, CrossBorderVocabulary::RESIDENCE, 'residence_indicated');
        $answer = $this->askAbout(CrossBorderVocabulary::RESIDENCE, $this->there);
        $adviser = $this->approverOf();
        $said = ['conclusion' => CrossBorderVocabulary::NOT_ESTABLISHED, 'why' => 'Managed from elsewhere, on synthetic advice.'];
        $path = "entities/{$this->entity->id}/tax-standing/{$answer['id']}";

        $this->ask($this->clerk, 'POST', $path.'/conclusion-request', $said)->assertForbidden();

        $waitsFor = fn (User $as): ?array => collect($this->ask($as, 'GET', "entities/{$this->entity->id}/tax-registrations")->assertOk()->json('data.determinations'))
            ->firstWhere('id', $answer['id'])['approval'];
        self::assertNull($waitsFor($adviser));

        $approval = $this->ask($adviser, 'POST', $path.'/conclusion-request', $said)->assertStatus(202)->json('data.approval_id');
        $this->ask($adviser, 'POST', $path.'/conclusion', [...$said, 'approval_id' => $approval])->assertUnprocessable();

        // The words go to whoever will record them, and nobody types them again.
        self::assertEquals(['id' => $approval, 'status' => 'pending', 'asked' => $said], $waitsFor($adviser));
        self::assertSame(['id' => $approval, 'status' => 'pending'], $waitsFor($this->clerk));

        // Whoever asked for it is not the one who agrees, though they hold the permission.
        $row = Approval::query()->withoutGlobalScopes()->findOrFail($approval);
        self::assertSame([null, ['needs_a_second_person']], app(ApprovalGate::class)->approve((int) $approval, $adviser, (string) $row->payload_digest, null, 'a qualified reviewer'));
        $this->decided((int) $approval, $this->approverOf());
        $this->ask($adviser, 'POST', $path.'/conclusion', [...$said, 'why' => 'Other words.', 'approval_id' => $approval])->assertUnprocessable();

        $concluded = $this->ask($adviser, 'POST', $path.'/conclusion', [...$said, 'approval_id' => $approval])->assertOk()->json('data');

        self::assertSame(CrossBorderVocabulary::NOT_ESTABLISHED, $concluded['conclusion']['says']);
        // The rule still says what it said. The conclusion stands beside it and is somebody's.
        self::assertSame('residence_indicated', $concluded['outcome']);
        self::assertSame('legal.tax_standing.concluded', DB::table('audit_logs')->latest('id')->value('action'));
    }

    /** Whoever put the question prepared what is concluded, and somebody else asking for the answer does not change that. */
    #[Test]
    public function whoever_put_the_question_does_not_agree_to_the_conclusion(): void
    {
        $this->treatmentRule($this->there, CrossBorderVocabulary::RESIDENCE, 'residence_indicated');
        $this->clerk = $this->approverOf([Permissions::TAX_PREPARE_CALCULATIONS]);
        $answer = $this->askAbout(CrossBorderVocabulary::RESIDENCE, $this->there);
        $approval = (int) $this->ask($this->approverOf(), 'POST', "entities/{$this->entity->id}/tax-standing/{$answer['id']}/conclusion-request", [
            'conclusion' => CrossBorderVocabulary::NOT_ESTABLISHED, 'why' => 'On synthetic advice.',
        ])->assertStatus(202)->json('data.approval_id');
        $digest = (string) Approval::query()->withoutGlobalScopes()->findOrFail($approval)->payload_digest;

        self::assertSame([null, ['you_prepared_it']], app(ApprovalGate::class)->approve($approval, $this->clerk, $digest, null, 'a qualified reviewer'));
        $this->decided($approval, $this->approverOf());
    }

    #[Test]
    public function a_new_rule_brings_a_new_answer_with_no_conclusion_on_it(): void
    {
        $this->treatmentRule($this->there, CrossBorderVocabulary::RESIDENCE, 'residence_indicated');
        $answer = $this->askAbout(CrossBorderVocabulary::RESIDENCE, $this->there);
        $this->concluded((int) $answer['id']);

        self::assertSame(0, $this->askedAgain(), 'Nothing moved, so nothing is written and the conclusion stands.');

        $this->treatmentRule($this->there, CrossBorderVocabulary::RESIDENCE, 'no_residence_indicated', ['topic' => 'governance_and_filings']);

        self::assertSame(1, $this->askedAgain());

        $now = $this->standing(CrossBorderVocabulary::RESIDENCE, $this->there);
        self::assertNull($now->conclusion);
        self::assertNotSame((int) $answer['id'], (int) $now->id);
    }

    #[Test]
    public function an_answer_comes_out_the_same_from_what_was_stored_with_it(): void
    {
        $this->treatmentRule($this->there, CrossBorderVocabulary::RESIDENCE, 'residence_indicated');
        $this->askAbout(CrossBorderVocabulary::RESIDENCE, $this->there);

        self::assertTrue(app(Determinations::class)->replay($this->standing(CrossBorderVocabulary::RESIDENCE, $this->there))['agrees']);
    }

    #[Test]
    public function asking_with_no_question_asks_everywhere_the_entity_is(): void
    {
        $answers = $this->ask($this->clerk, 'POST', "entities/{$this->entity->id}/tax-standing")->assertOk()->json('data');

        self::assertEqualsCanonicalizing(
            [['tax_residence', 'KW'], ['economic_nexus', 'KW']],
            array_map(static fn (array $row): array => [$row['question'], $row['jurisdiction']['code']], $answers),
        );
    }

    #[Test]
    public function a_treaty_claim_needs_a_treaty_that_is_on_record(): void
    {
        $supplier = $this->party('AE');
        $answer = $this->claimFor((int) $supplier->id);

        self::assertSame(CrossBorderVocabulary::UNDETERMINED, $answer['status']);
        self::assertSame('no_treaty_between_the_two_is_on_record', $answer['reasons'][0]['key']);
    }

    #[Test]
    public function a_treaty_on_record_still_leaves_the_claim_to_a_person(): void
    {
        $this->inventedTreaty();
        $answer = $this->claimFor((int) $this->party('AE')->id);

        self::assertSame(CrossBorderVocabulary::REVIEW_REQUIRED, $answer['status']);
        self::assertSame('nobody_has_approved_a_rule_on_this', $answer['reasons'][0]['key']);
        self::assertNotNull($answer['treaty_version_id']);
    }

    #[Test]
    public function a_claim_keeps_what_was_said_of_it_when_it_is_asked_again(): void
    {
        $this->inventedTreaty();
        $supplier = (int) $this->party('AE')->id;
        $ask = fn (array $said) => $this->ask($this->clerk, 'POST', "entities/{$this->entity->id}/tax-standing", [
            'question' => CrossBorderVocabulary::TREATY_ENTITLEMENT, 'partner_id' => $supplier, ...$said,
        ]);
        $kept = static fn (): array => [
            TaxStanding::kindIn(($case = CrossBorderDetermination::query()->withoutLegalEntityScope()->standing()->where('subject_id', $supplier)->sole()->case_put)),
            $case['covers_from'],
        ];

        $ask([])->assertOk();
        self::assertSame([null, '2026-12-22'], $kept());

        $ask(['payment_kind' => 'royalty', 'covers_from' => '2026-02-01'])->assertOk()->assertJsonFragment(['covers_from' => '2026-02-01']);
        self::assertSame(['royalty', '2026-02-01'], $kept());

        $ask([])->assertOk();
        self::assertSame(['royalty', '2026-02-01'], $kept());

        $ask(['covers_from' => '2026-12-23'])->assertStatus(422);
        $ask(['payment_kind' => 'made_up'])->assertStatus(422);
        self::assertSame(['royalty', '2026-02-01'], $kept());
    }

    #[Test]
    public function a_supplier_with_no_country_leaves_the_claim_open(): void
    {
        $this->inventedTreaty();
        $answer = $this->claimFor((int) $this->party(null)->id);

        self::assertSame([CrossBorderVocabulary::UNDETERMINED, ['recipient_country']], [$answer['status'], $answer['reasons'][0]['names']]);
    }

    #[Test]
    public function a_supplier_of_another_companys_books_cannot_be_asked_about(): void
    {
        $theirs = $this->party('AE', of: $this->otherCompany);

        $refused = $this->ask($this->clerk, 'POST', "entities/{$this->entity->id}/tax-standing", [
            'question' => CrossBorderVocabulary::TREATY_ENTITLEMENT, 'partner_id' => $theirs->id,
        ])->assertUnprocessable()->json();

        self::assertSame(['the_supplier_is_not_in_these_books'], $refused['problems']);
        self::assertStringContainsString('المورّد', $refused['details'][0]['ar']);
        self::assertSame(0, CrossBorderDetermination::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function a_suppliers_name_costs_the_grant_that_opens_names(): void
    {
        $this->inventedTreaty();
        $this->claimFor((int) $this->party('AE', 'Synthetic Name To Hide')->id);

        $seen = $this->registrations($this->clerk)['determinations'][0]['supplier'];
        $hidden = $this->registrations($this->readerOfRegistrations())['determinations'][0]['supplier'];

        self::assertSame(['Synthetic Name To Hide', false], [$seen['name'], $seen['name_withheld']]);
        self::assertSame([null, true], [$hidden['name'], $hidden['name_withheld']]);
    }

    #[Test]
    public function somebody_who_only_reads_cannot_ask_and_another_entitys_staff_reach_nothing(): void
    {
        $this->ask($this->reader, 'POST', "entities/{$this->entity->id}/tax-standing")->assertForbidden();

        $outsider = $this->userWith([Permissions::LEGAL_VIEW, Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_PREPARE_CALCULATIONS], [(int) $this->otherCompany->id]);
        $this->ask($outsider, 'POST', "entities/{$this->entity->id}/tax-standing")->assertNotFound();
        $this->ask($outsider, 'GET', "entities/{$this->entity->id}/tax-registrations")->assertNotFound();
    }

    #[Test]
    public function a_conclusion_puts_the_matter_on_record_and_a_rule_alone_does_not(): void
    {
        $this->treatmentRule($this->there, CrossBorderVocabulary::RESIDENCE, 'residence_indicated');
        $answer = $this->askAbout(CrossBorderVocabulary::RESIDENCE, $this->there);
        $reader = $this->readerOfRegistrations();
        $state = fn (): string => array_column($this->registrations($reader)['domains'], 'state', 'domain')[TaxDomain::RESIDENCY];

        self::assertSame('nothing_recorded', $state());

        $this->concluded((int) $answer['id']);

        self::assertSame('on_record', $state());
    }

    /** @return array<string, mixed> */
    private function askAbout(string $question, Jurisdiction $where): array
    {
        $answers = $this->ask($this->clerk, 'POST', "entities/{$this->entity->id}/tax-standing", [
            'question' => $question, 'jurisdiction_id' => $where->id,
        ])->assertOk()->json('data');

        return collect($answers)->first(static fn (array $row): bool => $row['question'] === $question && $row['about']['id'] === $where->id);
    }

    /** @return array<string, mixed> */
    private function claimFor(int $supplier): array
    {
        $answers = $this->ask($this->clerk, 'POST', "entities/{$this->entity->id}/tax-standing", [
            'question' => CrossBorderVocabulary::TREATY_ENTITLEMENT, 'partner_id' => $supplier,
        ])->assertOk()->json('data');

        return collect($answers)->first(static fn (array $row): bool => $row['about'] === ['type' => 'supplier', 'id' => $supplier]);
    }

    private function concluded(int $answer, string $conclusion = CrossBorderVocabulary::ESTABLISHED): void
    {
        $adviser = $this->approverOf();
        $said = ['conclusion' => $conclusion, 'why' => 'On synthetic advice.'];
        $path = "entities/{$this->entity->id}/tax-standing/{$answer}";
        $approval = (int) $this->ask($adviser, 'POST', $path.'/conclusion-request', $said)->assertStatus(202)->json('data.approval_id');

        $this->decided($approval, $this->approverOf());
        $this->ask($adviser, 'POST', $path.'/conclusion', [...$said, 'approval_id' => $approval])->assertOk();
    }

    /** Somebody who reads where it is registered and may do nothing about it. */
    private function readerOfRegistrations(): User
    {
        return $this->userWith([Permissions::LEGAL_VIEW, Permissions::TAX_VIEW_REGISTRATIONS], [(int) $this->company->id]);
    }

    /** @return array<string, mixed> */
    private function registrations(User $as): array
    {
        return $this->ask($as, 'GET', "entities/{$this->entity->id}/tax-registrations")->assertOk()->json('data');
    }

    private function standing(string $question, Jurisdiction $where): CrossBorderDetermination
    {
        return CrossBorderDetermination::query()->withoutLegalEntityScope()->standing()->where('question', $question)->where('subject_id', $where->id)->sole();
    }

    /** The nightly run, which asks as nobody. */
    private function askedAgain(): int
    {
        $this->app['auth']->forgetGuards();

        return app(LegalEntityContext::class)->runUnscoped(
            fn (): int => app(TaxStanding::class)->again($this->entity, CarbonImmutable::today()),
        );
    }
}
