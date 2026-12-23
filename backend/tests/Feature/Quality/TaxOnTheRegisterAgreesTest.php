<?php

declare(strict_types=1);

namespace Tests\Feature\Quality;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Quality\Checks\TaxInAgreement;
use App\Domain\Quality\Finding;
use App\Domain\Quality\QualityScope;
use App\Models\Approval;
use App\Models\LegalDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * What an authority was told, what it set and what was entered as owed to it, beside what the rules come to.
 *
 * November's tax is 39: 45 on the sales, less two fifths of the 15 on the purchases. Every rate and the
 * authority are invented.
 */
final class TaxOnTheRegisterAgreesTest extends TestCase
{
    use PreparesFilings, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
    }

    #[Test]
    public function a_return_the_books_have_moved_away_from_weighs_more_than_a_line_of_a_sale(): void
    {
        self::assertSame([Finding::HEALTHY, ['taxes' => 1, 'periods_compared' => 1]], [$this->only()->state, $this->only()->evidence]);

        $this->handedIn($this->approvedFiling())->assertCreated();
        self::assertSame(Finding::HEALTHY, $this->only()->state);

        // 200 more were sold in November than the return knew of, with the right tax on them.
        $this->document($this->company, '2026-11-25', '200.000', '10.000');
        $found = $this->only();

        self::assertSame([Finding::WARNING, Finding::HIGH], [$found->state, $found->severity]);
        self::assertSame([
            'from' => '2026-11-01', 'to' => '2026-11-30', 'on_the_register' => '39.000 KWD', 'by_the_rules' => '49.000 KWD', 'apart' => '10.000 KWD',
            'periods_compared' => 1, 'periods_apart' => 1, 'periods_not_compared' => 0,
        ], $found->evidence);
        self::assertStringContainsString('November 2026: the return that was handed in says', $found->detail['en']);
        self::assertStringContainsString('نوفمبر 2026: يذكر الإقرار المقدَّم', $found->detail['ar']);
        self::assertSame('/legal/tax-ledger?company='.$this->company->id.'&period=2026-Q4&entity='.$this->entity->id, $found->link);
    }

    /** Each of them is what the one liability is said to be, so they are compared and never added. */
    #[Test]
    public function what_an_authority_set_stands_in_place_of_the_return_and_an_entry_beside_it(): void
    {
        $this->assessedAt('60.000');
        $set = $this->only();

        self::assertSame([Finding::HIGH, '60.000 KWD', '39.000 KWD', '21.000 KWD'], [
            $set->severity, $set->evidence['on_the_register'], $set->evidence['by_the_rules'], $set->evidence['apart'],
        ]);
        self::assertStringContainsString('the authority set the tax at', $set->detail['en']);
        self::assertStringNotContainsString('more difference', $set->detail['en']);

        $this->enteredFor('55.000');
        $both = $this->only();

        self::assertSame('21.000 KWD', $both->evidence['apart']);
        self::assertStringContainsString('One more difference was found.', $both->detail['en']);
        self::assertStringContainsString('ووُجد فرق آخر.', $both->detail['ar']);
    }

    /** The one line there is, as the owner of the books is told it. */
    private function only(): Finding
    {
        $ids = [(int) $this->company->id];
        $this->actingAs($this->owner);
        app(CompanyContext::class)->resolve($this->owner, $ids);
        app(LegalEntityContext::class)->resolveAll($this->owner);
        $found = (new TaxInAgreement)->run(QualityScope::of($this->owner, $ids));

        self::assertCount(1, $found);

        return $found[0];
    }

    /** By a letter on file, and a second person has agreed that it says so. */
    private function assessedAt(string $amount): void
    {
        $letter = LegalDocument::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $this->entity->id, 'classification' => 'government_correspondence', 'title' => 'Fixture letter', 'title_ar' => 'رسالة اختبارية', 'version' => 1, 'state' => 'active',
        ]);
        $asked = $this->callAs($this->owner, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/tax-liability-events', [
            ...$this->november(), 'kind' => 'assessed', 'amount' => $amount, 'currency' => 'KWD',
            'happened_on' => '2026-12-08', 'reason' => 'Written in the letter of the invented authority.', 'document_id' => $letter->id,
        ])->assertCreated();
        $request = Approval::query()->withoutGlobalScopes()->findOrFail($asked->json('data.approval.id'));

        $this->callAs($this->signatory(), 'POST', '/api/v1/legal/approvals/'.$request->id.'/approval', [
            'seen_digest' => $request->payload_digest, 'qualification' => 'Tax agent',
        ])->assertOk();
    }

    /** What an accountant posts when a tax period is closed, tied to the tax it is for. */
    private function enteredFor(string $amount): void
    {
        $move = $this->journalEntry($this->company, '2026-12-08', [['2200', $amount, '0'], ['2100', '0', $amount]], name: 'TAX/2026/11');
        DB::table('accounting_entry_lines')->where('move_odoo_id', $move)->where('account_code', '2100')->update(['amount_residual' => '-'.$amount, 'date_maturity' => '2026-12-28']);

        $this->callAs($this->owner, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/tax-book-entries', [...$this->november(), 'number' => 'TAX/2026/11'])->assertCreated();
    }

    /** @return array<string, int|string> */
    private function november(): array
    {
        return [
            'company_id' => $this->company->id, 'jurisdiction_id' => $this->jurisdiction->id, 'tax' => TaxType::VAT,
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30',
        ];
    }
}
