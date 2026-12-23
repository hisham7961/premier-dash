<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\DomainCoverage;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\HoldsReceipts;
use Tests\Support\KeepsBooks;
use Tests\Support\RunsATaxLedger;
use Tests\TestCase;

/**
 * Payroll tax and customs duty: what they are charged on is not read here, whatever the ledger holds.
 *
 * The danger is a nought. A business that pays salaries and imports goods owes something on them in
 * most countries, and a screen that says nothing is owed is worse than one that says it cannot tell.
 */
final class TaxWithNoSourceTest extends TestCase
{
    use BuildsAnApprovedRule;
    use HoldsReceipts;
    use KeepsBooks;
    use RefreshDatabase;
    use RunsATaxLedger;

    private const FROM = '2026-01-01';

    private const TO = '2026-11-30';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->owner = $this->userWith([], [], true);
        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'ZZ', 'level' => 'country', 'country_code' => 'ZZ', 'name' => 'Fixtureland', 'name_ar' => 'بلاد التجربة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $this->entity = $this->anEntityOwning($this->company);
        LegalEntity::query()->withoutGlobalScopes()->whereKey($this->entity->id)->update(['country_code' => 'ZZ']);

        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');
    }

    /** @return iterable<string, array{string, string, string, string, string}> */
    public static function taxesWithNothingToMeasure(): iterable
    {
        yield 'payroll' => [TaxType::PAYROLL, 'payroll_and_social', 'No payroll source is connected', 'لا يوجد مصدر رواتب متصل', 'Payroll records'];
        yield 'customs' => [TaxType::CUSTOMS, 'customs_and_trade', 'No import declarations are read here', 'لا تُقرأ هنا بيانات الاستيراد الجمركية', 'Import declarations'];
    }

    #[Test]
    #[DataProvider('taxesWithNothingToMeasure')]
    public function it_names_the_record_that_is_missing_and_is_never_nought(string $tax, string $topic, string $en, string $ar, string $source): void
    {
        $this->salariesArePosted();
        $this->goodsAreImported();

        foreach (['before a rule', 'under a rule'] as $when) {
            $row = $this->onThePage($tax);

            foreach (['base', 'estimated'] as $figure) {
                self::assertSame([null, Unavailable::BASE_NOT_MIRRORED], [$row[$figure]['value'] ?? null, $row[$figure]['reason']], $when);
                self::assertStringContainsString($en, $row[$figure]['detail']);
                self::assertStringContainsString($ar, $row[$figure]['detail_ar']);
                self::assertStringContainsString('not nought', $row[$figure]['detail']);
            }

            self::assertSame($source, $row['missing_source']['label']);
            self::assertNotSame('', $row['missing_source']['label_ar']);
            self::assertCount($when === 'under a rule' ? 1 : 0, $row['rules_in_force']);

            if ($when === 'before a rule') {
                $this->approvedRule($this->jurisdiction, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => $tax],
                    key: 'fixture.'.$tax, packCode: 'FIX.'.$tax, topic: $topic);
            }
        }
    }

    /** @return iterable<string, array{string}> */
    public static function taxes(): iterable
    {
        yield 'payroll' => [TaxType::PAYROLL];
        yield 'customs' => [TaxType::CUSTOMS];
    }

    #[Test]
    #[DataProvider('taxes')]
    public function the_overview_and_the_balance_do_not_read_it_as_nothing_owed(string $tax): void
    {
        $this->salariesArePosted();
        $this->goodsAreImported();

        $covered = collect(app(LegalEntityContext::class)->runUnscoped(
            fn (): array => (new DomainCoverage)->of($this->entity->fresh(), CarbonImmutable::today()),
        ))->firstWhere('domain', $tax);
        self::assertSame(DomainCoverage::NO_SOURCE, $covered['state']);

        // Somebody paid some of it. What was due stays unknown, and so does what is left.
        $this->actingAs($this->owner)->postJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-payments', [
            'company_id' => $this->company->id, 'jurisdiction_id' => $this->jurisdiction->id, 'tax' => $tax,
            'period_from' => '2026-10-01', 'period_to' => '2026-10-31', 'amount' => '75.000', 'currency' => 'KWD', 'paid_on' => '2026-11-09', 'reference' => 'FIX-1', 'document_id' => $this->receiptOf($this->entity),
        ])->assertCreated();
        $row = collect($this->actingAs($this->owner)->getJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-settlements?company_id='.$this->company->id.'&from=2026-10-01&to=2026-10-31')
            ->assertOk()->json('data.balances'))->firstWhere('tax', $tax);

        self::assertSame(['not_known', null, '75.000', null], [
            $row['basis'], $row['due']['value'] ?? null, $row['paid']['value'], $row['outstanding']['value'] ?? null,
        ]);
        self::assertSame(Unavailable::BASE_NOT_MIRRORED, $row['due']['reason']);
    }

    private function salariesArePosted(): void
    {
        DB::table('accounting_accounts')->where('company_id', $this->company->id)->where('code', '6000')->update(['name' => 'Salaries and wages']);
        DB::table('expense_account_categories')->insert([
            'company_id' => $this->company->id, 'accounting_account_id' => DB::table('accounting_accounts')->where('company_id', $this->company->id)->where('code', '6000')->value('id'),
            'category' => ExpenseCategory::PAYROLL, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->journalEntry($this->company, '2026-10-31', [['6000', '4000', '0'], ['1010', '0', '4000']]);
    }

    /** A supplier's document and the stock it brought in. Neither says what customs valued it at. */
    private function goodsAreImported(): void
    {
        $this->document($this->company, '2026-10-12', '5000.000', type: 'in_invoice');
        $this->journalEntry($this->company, '2026-10-13', [['1200', '5000', '0'], ['6900', '0', '5000']]);
    }

    /** @return array<string, mixed> */
    private function onThePage(string $tax): array
    {
        return $this->actingAs($this->owner)
            ->getJson('/api/v1/legal/entities/'.$this->entity->id.'/other-taxes?from='.self::FROM.'&to='.self::TO)
            ->assertOk()->json('data.taxes.'.$tax);
    }
}
