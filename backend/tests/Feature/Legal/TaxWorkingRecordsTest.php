<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Support\PeriodName;
use App\Models\CalculationArtifact;
use App\Models\Company;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\LegalEntity;
use App\Models\User;
use App\Providers\Legal\TaxWorkingRecords;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsASale;
use Tests\Support\KeepsBooks;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\Support\WorksOutATax;
use Tests\TestCase;

/**
 * How a tax was worked out, as somebody opens it: now, and long after the books and the rules moved.
 */
final class TaxWorkingRecordsTest extends TestCase
{
    use BuildsASale, KeepsBooks, RefreshDatabase, SupersedesAnApprovedRule, WorksOutATax;

    private const READS = [
        P::LEGAL_VIEW, P::REPORTS_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_TAX, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::TAX_VIEW_EXPOSURE,
    ];

    private User $reader;

    private User $keeper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-04-20 09:00:00', 'Asia/Kuwait'));
        $this->openTheBooks();
        $this->booksRead($this->book, '2026-04-19 22:00:00');
        $this->reader = $this->staffOf(self::READS);
        $this->keeper = $this->staffOf([...self::READS, P::TAX_PREPARE_CALCULATIONS]);

        $this->vatRate('5', key: 'vat.standard', category: 'Services', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], category: 'Bread');
        $this->sold('1000.000', category: 'Services', tax: '50.000');
        $this->sold('400.000', category: 'Bread');
    }

    #[Test]
    public function a_reader_is_told_every_step_and_no_record_by_its_number(): void
    {
        $shown = $this->ask($this->reader, 'GET', $this->working())->assertOk()->json('data');
        $lines = collect($shown['lines'])->keyBy('key');
        $sale = $lines->first(static fn (array $line): bool => ($line['working']['rate'] ?? null) === '5');

        self::assertSame(['vat_return', 'VAT return', 'KWD'], [$shown['kind'], $shown['label'], $shown['currency']]);
        self::assertSame(['1000.000', '50.000'], [$sale['base']['value'], $sale['amount']['value']]);
        self::assertSame(['kind' => 'sale_lines', 'count' => 1], $sale['working']['records']);
        self::assertStringContainsString('5%', $sale['how']);
        self::assertStringContainsString('الإصدار', $sale['how_ar']);
        self::assertSame('FIX.vat', $shown['rules'][0]['pack']);
        self::assertSame('50.000', $lines['output_tax']['amount']['value']);
    }

    #[Test]
    public function what_was_kept_opens_as_it_was_after_the_books_and_the_rules_have_moved(): void
    {
        $kept = $this->ask($this->keeper, 'POST', $this->workings(), $this->question())->assertCreated()->json('data');
        $asItWas = $this->ask($this->reader, 'GET', 'tax-workings/'.$kept['id'])->assertOk()->json('data');

        self::assertSame(['vat_return', self::FROM, self::TO], [$kept['kind'], $kept['from'], $kept['to']]);
        self::assertSame(['sale_lines' => 2], $kept['records']);
        self::assertSame('2026-04-19T22:00:00+00:00', CarbonImmutable::parse($kept['books_read_at'])->utc()->toIso8601String());

        // Everything it was made from changes afterwards.
        $this->sold('9000.000', category: 'Services', tax: '450.000');
        DB::table('invoice_items')->where('price_subtotal', '1000.000')->update(['price_subtotal' => '1.000', 'price_total' => '1.000']);

        $later = $this->ask($this->reader, 'GET', 'tax-workings/'.$kept['id'])->assertOk()->json('data');

        self::assertSame($asItWas['working'], $later['working']);
        self::assertTrue($later['agrees']);
        self::assertSame(['kept' => '50.000', 'again' => '50.000', 'agrees' => true], $later['again']['output_tax']);
        self::assertSame('450.050', collect($this->ask($this->reader, 'GET', $this->working())->json('data.lines'))->firstWhere('key', 'output_tax')['amount']['value']);
    }

    #[Test]
    public function keeping_it_twice_keeps_one_and_keeping_it_after_a_change_keeps_another(): void
    {
        $first = $this->ask($this->keeper, 'POST', $this->workings(), $this->question())->json('data.id');
        $again = $this->ask($this->keeper, 'POST', $this->workings(), $this->question())->json('data.id');
        $this->sold('100.000', category: 'Services', tax: '5.000');
        $other = $this->ask($this->keeper, 'POST', $this->workings(), $this->question())->json('data.id');

        self::assertSame($first, $again);
        self::assertNotSame($first, $other);
        self::assertSame([$other, $first], array_column($this->ask($this->reader, 'GET', $this->workings())->json('data'), 'id'));

        // Nobody edits one, whoever they are.
        $this->expectExceptionMessageMatches('/calculation_artifacts|artifact/i');
        CalculationArtifact::query()->withoutGlobalScopes()->whereKey($first)->update(['subject' => 'legal_entity:0:x']);
    }

    /** A working kept under one definition of a figure is not to be taken for one made under another. */
    #[Test]
    public function what_was_kept_names_the_registered_figures_it_starts_from_and_their_version(): void
    {
        $kept = CalculationArtifact::query()->withoutGlobalScopes()->findOrFail(
            $this->ask($this->keeper, 'POST', $this->workings(), $this->question())->assertCreated()->json('data.id'),
        );

        self::assertSame(
            ['invoiced_revenue', 'invoiced_revenue_incl_tax', 'tax_collected', 'taxable_base_collected', 'tax_paid', 'taxable_base_paid'],
            $kept->metric_ids,
        );
        self::assertSame([], array_diff($kept->metric_ids, array_keys(MetricRegistry::all())));
        self::assertStringEndsWith('.'.MetricRegistry::version(), $kept->engine_version);
    }

    #[Test]
    public function a_copy_whose_figures_do_not_follow_from_its_steps_says_so(): void
    {
        $kept = $this->ask($this->keeper, 'POST', $this->workings(), $this->question())->json('data.id');
        $payload = json_decode((string) CalculationArtifact::query()->withoutGlobalScopes()->findOrFail($kept)->payload, true);

        foreach ($payload['lines'] as $at => $line) {
            if ($line['key'] === 'output_tax') {
                $payload['lines'][$at]['amount']['value'] = '5.000';
            }
        }

        // The table refuses an edit, so the altered copy is a row of its own.
        $row = (array) DB::table('calculation_artifacts')->where('id', $kept)->first();
        unset($row['id']);
        $bytes = json_encode($payload);
        $altered = DB::table('calculation_artifacts')->insertGetId([
            ...$row, 'payload' => $bytes, 'payload_digest' => hash('sha256', $bytes), 'artifact_key' => hash('sha256', 'another'),
        ]);

        $opened = $this->ask($this->reader, 'GET', 'tax-workings/'.$altered)->assertOk()->json('data');

        self::assertFalse($opened['agrees']);
        self::assertSame(['kept' => '5.000', 'again' => '50.000', 'agrees' => false], $opened['again']['output_tax']);
    }

    #[Test]
    public function the_figures_are_also_shown_in_the_currency_the_reader_works_in(): void
    {
        $this->inDollars($this->reader);
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 5501, 'currency_code' => 'USD', 'base_currency_code' => 'KWD',
            'rate_date' => '2026-03-30', 'rate' => '3.200000', 'inverse_rate' => '0.3125', 'source' => 'odoo', 'synced_at' => now(),
        ]);

        $working = $this->ask($this->reader, 'GET', $this->working())->json('data');
        $position = $this->ask($this->reader, 'GET', "entities/{$this->entity->id}/tax-position?from=".self::FROM.'&to='.self::TO)->assertOk()->json('data');

        foreach ([[$working['in_your_currency'], 'output_tax'], [$position['in_your_currency'], 'tax_estimated']] as [$shown, $figure]) {
            self::assertSame(['USD', self::TO], [$shown['currency'], $shown['on']]);
            self::assertSame(['estimated', '160.00', 'USD'], [$shown['figures'][$figure]['state'], $shown['figures'][$figure]['value'], $shown['figures'][$figure]['currency']]);
            self::assertStringContainsString(PeriodName::day(self::TO, 'en'), $shown['figures'][$figure]['basis']);
            self::assertStringContainsString('للاطلاع فقط', $shown['figures'][$figure]['basis_ar']);
        }

        // The tax itself stays in the currency it was worked out in.
        self::assertSame(['50.000', 'KWD'], [$position['figures']['tax_estimated']['value'], $position['figures']['tax_estimated']['currency']]);

        // And what is kept is the working, not what one reader saw it in.
        $kept = $this->ask($this->keeper, 'POST', $this->workings(), $this->question())->json('data.id');
        self::assertStringNotContainsString('USD', (string) CalculationArtifact::query()->withoutGlobalScopes()->findOrFail($kept)->payload);
    }

    #[Test]
    public function with_no_exchange_rate_the_figures_are_not_repeated_under_another_currencys_name(): void
    {
        $this->inDollars($this->reader);

        $shown = $this->ask($this->reader, 'GET', $this->working())->json('data.in_your_currency');

        self::assertSame(['unavailable', 'missing_exchange_rate'], [$shown['figures']['output_tax']['state'], $shown['figures']['output_tax']['reason']]);
        self::assertStringContainsString('KWD', $shown['figures']['output_tax']['detail']);
    }

    #[Test]
    public function a_reader_who_works_in_the_same_currency_is_not_shown_it_twice(): void
    {
        self::assertNull($this->ask($this->reader, 'GET', $this->working())->json('data.in_your_currency'));
    }

    #[Test]
    public function it_costs_what_the_report_of_the_same_name_costs(): void
    {
        foreach ([P::FINANCE_VIEW_TAX, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::TAX_VIEW_EXPOSURE] as $missing) {
            $without = $this->staffOf(array_values(array_diff(self::READS, [$missing])));

            $this->ask($without, 'GET', $this->working())->assertForbidden();
        }

        $kept = $this->ask($this->keeper, 'POST', $this->workings(), $this->question())->json('data.id');
        $this->ask($this->reader, 'POST', $this->workings(), $this->question())->assertForbidden();

        $noTax = $this->staffOf([P::LEGAL_VIEW, P::REPORTS_VIEW]);
        $this->ask($noTax, 'GET', 'tax-workings/'.$kept)->assertForbidden();
        self::assertSame([], $this->ask($noTax, 'GET', $this->workings())->assertOk()->json('data'));
    }

    #[Test]
    public function another_entitys_staff_reach_neither_the_working_nor_a_kept_one(): void
    {
        $kept = $this->ask($this->keeper, 'POST', $this->workings(), $this->question())->json('data.id');
        $stranger = $this->userWith([...self::READS, P::TAX_PREPARE_CALCULATIONS], [$this->notItsBook()]);

        $this->ask($stranger, 'GET', $this->working())->assertNotFound();
        $this->ask($stranger, 'GET', $this->workings())->assertNotFound();
        $this->ask($stranger, 'POST', $this->workings(), $this->question())->assertNotFound();
        $this->ask($stranger, 'GET', 'tax-workings/'.$kept)->assertNotFound();

        // And an entity cannot be asked about books that are not its own.
        $this->ask($this->reader, 'GET', 'entities/'.$this->entity->id.'/tax-working?'.http_build_query([...$this->question(), 'company_id' => $this->notItsBook()]))->assertNotFound();
        $this->ask($this->reader, 'GET', 'tax-workings/999999')->assertNotFound();
    }

    #[Test]
    public function books_that_were_given_to_another_entity_do_not_bring_the_old_workings_with_them(): void
    {
        $kept = $this->ask($this->keeper, 'POST', $this->workings(), $this->question())->json('data.id');
        $now = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'The Entity The Books Went To', 'country_code' => 'AE', 'jurisdiction_id' => $this->place->id,
        ]);
        DB::table('legal_entity_companies')->where('company_id', $this->book->id)->update(['legal_entity_id' => $now->id]);
        $this->app->forgetInstance(LegalEntityContext::class);

        // The reader still has the books, and through them the entity they belong to now.
        $this->ask($this->reader, 'GET', 'entities/'.$now->id.'/tax-workings')->assertOk()->assertJsonPath('data', []);
        $this->ask($this->reader, 'GET', 'tax-workings/'.$kept)->assertNotFound();
    }

    #[Test]
    public function an_artifact_of_another_kind_is_not_opened_as_a_working(): void
    {
        $kept = $this->ask($this->keeper, 'POST', $this->workings(), $this->question())->json('data.id');
        $row = (array) DB::table('calculation_artifacts')->where('id', $kept)->first();
        unset($row['id']);
        $other = DB::table('calculation_artifacts')->insertGetId([...$row, 'kind' => 'close', 'artifact_key' => hash('sha256', 'close')]);

        $this->ask($this->reader, 'GET', 'tax-workings/'.$other)->assertNotFound();
        self::assertSame(TaxWorkingRecords::KIND, $row['kind']);
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string, mixed> */
    private function question(string $kind = 'vat_return'): array
    {
        return ['kind' => $kind, 'company_id' => (int) $this->book->id, 'from' => self::FROM, 'to' => self::TO];
    }

    private function working(string $kind = 'vat_return'): string
    {
        return 'entities/'.$this->entity->id.'/tax-working?'.http_build_query($this->question($kind));
    }

    private function workings(): string
    {
        return 'entities/'.$this->entity->id.'/tax-workings';
    }

    /** @param  array<string, mixed>  $body */
    private function ask(User $as, string $method, string $path, array $body = []): TestResponse
    {
        return $this->actingAs($as)->json($method, '/api/v1/legal/'.$path, $body);
    }

    /** @param  list<string>  $permissions */
    private function staffOf(array $permissions): User
    {
        return $this->userWith($permissions, [(int) $this->book->id]);
    }

    private function notItsBook(): int
    {
        return (int) Company::query()->withoutGlobalScopes()->whereKeyNot($this->book->id)->value('id');
    }

    private function inDollars(User $user): void
    {
        Currency::query()->firstOrCreate(['code' => 'USD'], ['name' => 'USD', 'symbol' => '$', 'decimal_places' => 2, 'is_active' => true]);
        $user->forceFill(['reporting_currency' => 'USD'])->save();
    }
}
