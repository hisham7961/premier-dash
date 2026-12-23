<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\CorporateTaxComputation;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\TaxType;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * A return is reviewed and approved by people who had no hand in it.
 *
 * Holding both permissions does not make one person two, and it does not matter who asked for the
 * review: whoever opened the return, wrote in it or made its document has prepared it.
 */
final class FilingPreparersTest extends TestCase
{
    use PreparesFilings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAFilingDesk();
        // Without a cost of what was sold the profit of the month is not known, and no tax on it is stated.
        $this->journalEntry($this->company, '2026-11-28', [['5000', '100', '0'], ['1200', '0', '100']]);
        $this->signedPeriod($this->owner, $this->company, 'month', '2026-11-30');
    }

    #[Test]
    public function nobody_who_had_a_hand_in_a_return_says_yes_to_it(): void
    {
        [$opens, $writes, $makes, $asks] = [$this->somebody(), $this->somebody(), $this->somebody(), $this->somebody()];
        $id = $this->prepared($opens, $writes, $makes);

        foreach (['review', 'approval'] as $stage) {
            $this->callAs($asks, 'POST', self::FILINGS.'/'.$id.'/'.$stage)->assertCreated();

            foreach ([$opens, $writes, $makes] as $preparer) {
                $this->decided($id, $stage, by: $preparer)->assertUnprocessable()->assertJsonPath('problems', ['you_prepared_it']);
            }

            $this->decided($id, $stage, by: $asks)->assertUnprocessable()->assertJsonPath('problems', ['needs_a_second_person']);
            self::assertSame(LegalFiling::IN_REVIEW, $this->statusOf($id));
            $this->decided($id, $stage)->assertOk();
        }

        self::assertSame(LegalFiling::APPROVED, $this->statusOf($id));
    }

    /** They hold every permission there is, and prepared it all the same. */
    #[Test]
    public function an_owner_who_prepared_it_is_no_exception(): void
    {
        $owner = $this->userWith([], [(int) $this->company->id], isOwner: true);
        $id = $this->prepared($owner, $owner, $owner);
        $this->callAs($this->somebody(), 'POST', self::FILINGS.'/'.$id.'/review')->assertCreated();

        $this->decided($id, 'review', by: $owner)->assertUnprocessable()->assertJsonPath('problems', ['you_prepared_it']);
        self::assertFalse($this->filingSeenBy($owner, $id)['waiting']['may_decide']);
        self::assertTrue($this->filingSeenBy($owner, $id)['waiting']['you_prepared_it']);

        // Sending it back claims nothing, so whoever prepared it may do that.
        $this->decided($id, 'review', ['decision' => 'refuse', 'note' => 'A figure is missing.'], $owner)->assertOk();
        self::assertSame(LegalFiling::DRAFT, $this->statusOf($id));
    }

    #[Test]
    public function preparing_one_and_approving_one_are_two_permissions(): void
    {
        $reads = [
            Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::TAX_VIEW_EXPOSURE, Permissions::TAX_VIEW_REGISTRATIONS,
        ];
        $prepares = $this->userWith([...$reads, Permissions::TAX_PREPARE_RETURNS], [(int) $this->company->id]);
        $approves = $this->userWith([...$reads, Permissions::TAX_APPROVE_RETURNS], [(int) $this->company->id]);
        $id = $this->prepared($this->owner, $this->owner, $this->owner);
        $answers = self::FILINGS.'/'.$id.'/answers';

        $this->callAs($approves, 'PUT', $answers, ['answers' => ['C1' => 'Somebody else']])->assertForbidden();
        $this->callAs($approves, 'POST', self::FILINGS.'/'.$id.'/review')->assertForbidden();
        $this->callAs($prepares, 'POST', self::FILINGS.'/'.$id.'/review')->assertCreated();
        $this->decided($id, 'review')->assertOk();
        $this->callAs($prepares, 'POST', self::FILINGS.'/'.$id.'/approval')->assertCreated();

        $this->decided($id, 'approval', by: $this->userWith([...$reads, Permissions::TAX_PREPARE_RETURNS], [(int) $this->company->id]))->assertForbidden();
        self::assertSame(LegalFiling::IN_REVIEW, $this->statusOf($id));
        $this->decided($id, 'approval', by: $approves)->assertOk();
        self::assertSame(LegalFiling::APPROVED, $this->statusOf($id));
    }

    /** Approving is a permission of its own, and does not show what it is asked about. */
    #[Test]
    public function nobody_approves_a_return_whose_figures_they_are_not_shown(): void
    {
        $blind = $this->userWith([Permissions::LEGAL_VIEW, Permissions::TAX_APPROVE_RETURNS], [(int) $this->company->id]);
        $id = $this->prepared($this->owner, $this->owner, $this->owner);
        $this->callAs($this->somebody(), 'POST', self::FILINGS.'/'.$id.'/review')->assertCreated();
        $this->decided($id, 'review')->assertOk();
        $this->callAs($this->somebody(), 'POST', self::FILINGS.'/'.$id.'/approval')->assertCreated();

        $seen = $this->filingSeenBy($blind, $id);
        self::assertNotNull($seen['withheld']);
        self::assertFalse($seen['waiting']['may_decide']);
        $this->decided($id, 'approval', by: $blind)->assertUnprocessable()->assertJsonPath('problems', ['figures_not_shown_to_you']);
        self::assertSame(LegalFiling::IN_REVIEW, $this->statusOf($id));

        // Sending it back answers for no figure.
        $this->decided($id, 'approval', ['decision' => 'refuse', 'note' => 'The period is another one.'], $blind)->assertOk();
        self::assertSame(LegalFiling::DRAFT, $this->statusOf($id));
    }

    /** An adjustment sets the amount and asks nobody else, so whoever wrote it prepared the return that states it. */
    #[Test]
    public function whoever_set_the_amount_of_a_profit_tax_says_no_yes_to_its_return(): void
    {
        $this->approvedRule($this->jurisdiction, RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME], key: 'profit.standard', packCode: 'FIX.profit', topic: 'corporate_tax', publish: false);
        $this->approvedRule($this->jurisdiction, RuleOutcome::RATE, ['rate' => '100', 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME, 'basis' => RateBasis::ADDED_BACK], key: 'profit.fines', packCode: 'FIX.profit', topic: 'corporate_tax');
        // Formed in the month, so that no loss of an earlier year is asked about.
        LegalEntity::query()->withoutGlobalScopes()->whereKey($this->entity->id)->update(['formation_date' => '2026-11-01']);
        [$adjusts, $removes, $elsewhere, $opens] = [$this->somebody(), $this->somebody(), $this->somebody(), $this->somebody()];
        $adjusted = fn (User $by, string $from): TestResponse => $this->callAs($by, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/tax-adjustments', [
            'company_id' => $this->company->id, 'period_from' => $from, 'period_to' => '2026-11-30', 'direction' => 'added_back',
            'name' => 'Traffic fines', 'rule_key' => 'profit.fines', 'amount' => '100', 'basis' => 'Example letter of an example department.',
        ])->assertCreated();
        $taken = (int) $adjusted($this->owner, '2026-11-01')->json('data.id');
        $this->callAs($removes, 'DELETE', '/api/v1/legal/tax-adjustments/'.$taken, ['reason' => 'Counted twice by the fixture.'])->assertNoContent();
        $adjusted($adjusts, '2026-11-01');
        // For another period, which this return says nothing about.
        $adjusted($elsewhere, '2026-01-01');

        $form = $this->adoptedForm([[
            'key' => 'T1', 'label' => 'Tax on profit', 'label_ar' => 'الضريبة على الأرباح', 'type' => 'money',
            'source' => 'figure', 'from' => 'corporate_tax.'.CorporateTaxComputation::DUE, 'required' => true,
        ]]);
        $id = (int) $this->opening(['form_definition_id' => $form], $opens)->assertCreated()->json('data.id');
        $this->callAs($opens, 'POST', self::FILINGS.'/'.$id.'/documents', ['format' => 'csv'])->assertCreated();

        foreach (['review', 'approval'] as $stage) {
            $this->callAs($opens, 'POST', self::FILINGS.'/'.$id.'/'.$stage)->assertCreated();

            foreach ([$this->owner, $adjusts, $removes] as $person) {
                $waiting = $this->filingSeenBy($person, $id)['waiting'];
                self::assertSame([false, true], [$waiting['may_decide'], $waiting['you_prepared_it']]);
                $this->decided($id, $stage, by: $person)->assertUnprocessable()->assertJsonPath('problems', ['you_prepared_it']);
            }

            $this->decided($id, $stage, by: $elsewhere)->assertOk();
        }
    }

    /** What an amendment takes over was approved by somebody else. Who prepared the first may answer for the second. */
    #[Test]
    public function an_amendment_has_preparers_of_its_own(): void
    {
        $first = $this->reviewedFiling();
        $this->asked($first, 'approval')->assertCreated();
        $this->decided($first, 'approval')->assertOk();
        $this->handedIn($first)->assertSuccessful();
        $amends = $this->somebody();
        $second = (int) $this->callAs($amends, 'POST', self::FILINGS.'/'.$first.'/amendments', ['reason' => 'An invoice was posted late.'])->assertCreated()->json('data.id');
        $this->callAs($amends, 'POST', self::FILINGS.'/'.$second.'/documents', ['format' => 'csv'])->assertCreated();
        $this->callAs($this->signatory(), 'POST', self::FILINGS.'/'.$second.'/review')->assertCreated();

        $this->decided($second, 'review', by: $amends)->assertUnprocessable()->assertJsonPath('problems', ['you_prepared_it']);
        $this->decided($second, 'review', by: $this->owner)->assertOk();
    }

    // ------------------------------------------------------------------ helpers

    /** Opened by one, written in by another, and a document made of it by a third. */
    private function prepared(User $opens, User $writes, User $makes): int
    {
        $id = (int) $this->opening(['form_definition_id' => $this->adoptedForm()], $opens)->assertCreated()->json('data.id');
        $this->callAs($writes, 'PUT', self::FILINGS.'/'.$id.'/answers', ['answers' => ['C1' => 'Fixture Accountant']])->assertOk();
        $this->callAs($makes, 'POST', self::FILINGS.'/'.$id.'/documents', ['format' => 'csv'])->assertCreated();

        return $id;
    }

    /** Somebody at this company who may do all of it. */
    private function somebody(): User
    {
        return $this->userWithEverything([(int) $this->company->id]);
    }
}
