<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Tax\TaxDomain;
use App\Models\CompanyTaxSetting;
use App\Models\Currency;
use App\Models\LegalEntityRegistration;
use App\Models\User;
use App\Providers\Legal\TaxMissingData as Missing;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsASale;
use Tests\Support\KeepsBooks;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\Support\WorksOutATax;
use Tests\TestCase;

/**
 * What a tax answer was worked out without, said beside it.
 *
 * Each case takes one thing away from a whole answer. What is tested is that the list names that
 * thing and nothing else, and that no figure it emptied reads as nought.
 */
final class TaxMissingDataTest extends TestCase
{
    use BuildsASale, KeepsBooks, RefreshDatabase, SupersedesAnApprovedRule, WorksOutATax;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-04-20 09:00:00', 'Asia/Kuwait'));
        $this->openTheBooks();
        $this->reader = $this->userWith([P::LEGAL_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_TAX, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::TAX_VIEW_EXPOSURE, P::TAX_VIEW_REGISTRATIONS], [(int) $this->book->id]);
    }

    #[Test]
    public function an_answer_with_everything_on_record_is_missing_nothing(): void
    {
        $this->everythingIsOnRecord();

        $answer = $this->answer();

        self::assertSame([], $answer['missing_data']);
        self::assertSame('50.000', $answer['figures']['tax_estimated']['value']);
    }

    #[Test]
    public function a_period_with_no_exchange_rate_has_no_figure_and_the_list_says_which_rate(): void
    {
        $this->everythingIsOnRecord();
        Currency::query()->firstOrCreate(['code' => 'USD'], ['name' => 'USD', 'symbol' => '$', 'decimal_places' => 2, 'is_active' => true]);
        $this->sold('300.00', currency: 'USD', category: 'Services');

        $answer = $this->answer();

        foreach (['tax_estimated', 'sales_base', 'base_at_a_decided_rate'] as $figure) {
            self::assertSame(['unavailable', null, Unavailable::MISSING_EXCHANGE_RATE], [
                $answer['figures'][$figure]['state'], $answer['figures'][$figure]['value'], $answer['figures'][$figure]['reason'],
            ], $figure);
        }

        self::assertContains(Missing::EXCHANGE_RATE, $this->whatIsMissing($answer));
        self::assertStringContainsString('USD', $this->item($answer, Missing::EXCHANGE_RATE)['detail']);
        self::assertStringContainsString('USD', $this->item($answer, Missing::EXCHANGE_RATE)['detail_ar']);
    }

    #[Test]
    public function books_read_for_part_of_the_period_are_said_to_be(): void
    {
        $this->everythingIsOnRecord();
        $this->booksRead($this->book, '2026-04-19 22:00:00', '2026-02-01');

        $item = $this->only($this->answer(), Missing::BOOKS);

        self::assertSame([Unavailable::BEFORE_COVERAGE, (string) $this->book->displayName()], [$item['reason'], $item['company']]);
        self::assertStringContainsString('1 February 2026', $item['detail']);
    }

    #[Test]
    public function books_that_were_never_read_are_said_to_be(): void
    {
        $this->everythingIsOnRecord();
        DB::table('sync_checkpoints')->delete();

        self::assertSame(Unavailable::NEVER_SYNCED, $this->only($this->answer(), Missing::BOOKS)['reason']);
    }

    #[Test]
    public function taxes_nobody_sorted_are_counted(): void
    {
        $this->everythingIsOnRecord();
        $this->taxDeclaredAs(null);

        $item = $this->only($this->answer(), Missing::TAXES);

        self::assertSame([Unavailable::TAXES_NOT_SORTED, 1], [$item['reason'], $item['count']]);
    }

    #[Test]
    public function documents_whose_tax_lines_did_not_arrive_are_counted_and_nothing_is_added_up(): void
    {
        $this->everythingIsOnRecord();
        $this->sold('700.000', tax: '35.000', category: 'Services');
        DB::table('invoice_taxes')->where('tax_amount', '35.000')->delete();

        $answer = $this->answer();

        self::assertSame([Unavailable::TAX_LINES_NOT_MIRRORED, 1], [$this->item($answer, Missing::TAX_LINES)['reason'], $this->item($answer, Missing::TAX_LINES)['count']]);
        self::assertNull($answer['figures']['tax_collected']['value']);
    }

    #[Test]
    public function a_sale_no_rate_could_be_settled_for_names_what_was_not_recorded_on_it(): void
    {
        $this->everythingIsOnRecord();
        $this->sold('250.000', category: null);

        $answer = $this->answer();
        $item = $this->item($answer, Missing::SALES);

        self::assertSame([Unavailable::RATE_NOT_SETTLED, 1], [$item['reason'], $item['count']]);
        self::assertStringContainsString('category', $item['detail']);
        self::assertStringContainsString('الفئة', $item['detail_ar']);

        // The estimate is of the other sale, and says it is not of all of them.
        self::assertSame('250.000', $answer['figures']['base_without_a_decided_rate']['value']);
        self::assertStringContainsString('1 of the 2', $answer['figures']['tax_estimated']['basis']);
        self::assertFalse($answer['figures']['estimate_difference']['state'] === 'ok');
    }

    /**
     * What Odoo posts as the cost of a sale is two more lines of the same goods that cancel each other
     * out: the tax is right with them, and three lines are not three sales.
     */
    #[Test]
    public function lines_that_may_be_the_cost_of_a_sale_are_counted_as_that_and_the_tax_stands(): void
    {
        $this->everythingIsOnRecord();
        self::assertSame([1, 0], [$this->answer()['classification']['shapes'][0]['lines'], $this->answer()['classification']['shapes'][0]['kind_not_said']]);

        foreach ([1, -1] as $half) {
            DB::table('invoice_items')->insert([
                ...array_diff_key((array) DB::table('invoice_items')->orderBy('id')->first(), ['id' => true]),
                'odoo_id' => $this->anOdooId(), 'price_subtotal' => 600 * $half, 'price_total' => 600 * $half, 'display_type' => null,
            ]);
        }

        $answer = $this->answer();
        $shape = $answer['classification']['shapes'][0];
        $item = $this->only($answer, Missing::LINE_KINDS);

        self::assertSame([3, 2, '1000.000'], [$shape['lines'], $shape['kind_not_said'], $shape['base']['value']]);
        self::assertSame(['kind' => 'sale_lines', 'count' => 3, 'kind_not_said' => 2], $shape['working']['records']);
        self::assertSame([Unavailable::LINES_NOT_CLASSIFIED, 2], [$item['reason'], $item['count']]);
        self::assertStringContainsString('2 of these 3 lines', $item['detail']);
        self::assertStringContainsString('2 من هذه البنود الـ3', $item['detail_ar']);
        self::assertSame('50.000', $answer['figures']['tax_estimated']['value']);
    }

    #[Test]
    public function with_no_approved_rule_the_answer_is_not_nought_and_the_list_says_why(): void
    {
        $this->booksRead($this->book, '2026-04-19 22:00:00');
        $this->registered();
        $this->sold('1000.000', category: 'Services');

        $answer = $this->answer();

        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $this->only($answer, Missing::APPROVED_RULE)['reason']);
        self::assertSame(['unavailable', null], [$answer['figures']['tax_estimated']['state'], $answer['figures']['tax_estimated']['value']]);
    }

    #[Test]
    public function a_registration_nobody_recorded_is_unknown_and_neither_yes_nor_no(): void
    {
        $this->everythingIsOnRecord();
        LegalEntityRegistration::query()->withoutLegalEntityScope()->delete();

        $item = $this->only($this->answer(), Missing::REGISTRATION);

        self::assertSame(Unavailable::NO_REGISTRATION_ON_RECORD, $item['reason']);
        self::assertStringContainsString('Fixture country', $item['detail']);
        self::assertStringContainsString('دولة اختبارية', $item['detail_ar']);
    }

    #[Test]
    public function an_owner_who_said_the_company_is_not_registered_has_answered(): void
    {
        $this->everythingIsOnRecord();
        LegalEntityRegistration::query()->withoutLegalEntityScope()->delete();
        CompanyTaxSetting::query()->withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $this->book->id], ['registration_state' => CompanyTaxSetting::NOT_REGISTERED],
        );

        self::assertSame([], $this->answer()['missing_data']);
    }

    #[Test]
    public function an_entity_with_no_books_says_that_and_does_not_look_like_one_that_owes_nothing(): void
    {
        $this->everythingIsOnRecord();
        DB::table('user_legal_entity_access')->insert([
            'user_id' => $this->reader->id, 'legal_entity_id' => $this->entity->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('legal_entity_companies')->delete();
        DB::table('legal_accounting_imports')->delete();

        $answer = $this->answer();

        self::assertSame(Unavailable::NO_COMPANY_IN_SCOPE, $this->item($answer, Missing::BOOKS)['reason']);
        self::assertNull($answer['figures']['tax_estimated']['value']);
    }

    #[Test]
    public function what_the_books_recorded_is_not_told_to_a_reader_without_the_tax_grant(): void
    {
        $this->everythingIsOnRecord();
        $this->taxDeclaredAs(null);
        $this->sold('700.000', tax: '35.000', category: 'Services');
        DB::table('invoice_taxes')->where('tax_amount', '35.000')->delete();
        $this->reader = $this->userWith([P::LEGAL_VIEW, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::TAX_VIEW_EXPOSURE], [(int) $this->book->id]);

        self::assertSame([], $this->answer()['missing_data']);
    }

    // ------------------------------------------------------------------ helpers

    private function everythingIsOnRecord(): void
    {
        $this->booksRead($this->book, '2026-04-19 22:00:00');
        $this->registered();
        $this->vatRate('5', category: 'Services');
        $this->sold('1000.000', category: 'Services', tax: '50.000');
    }

    private function registered(): void
    {
        LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->place->id, 'kind' => 'vat', 'tax_domain' => TaxDomain::VAT,
            'number' => 'FIX-1', 'status' => 'active', 'effective_from' => '2020-01-01', 'provenance' => 'asserted',
        ]);
    }

    /** @return array<string, mixed> */
    private function answer(): array
    {
        return $this->actingAs($this->reader)
            ->getJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-position?from='.self::FROM.'&to='.self::TO)
            ->assertOk()->json('data');
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return list<string>
     */
    private function whatIsMissing(array $answer): array
    {
        return array_column($answer['missing_data'], 'what');
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private function item(array $answer, string $what): array
    {
        self::assertContains($what, $this->whatIsMissing($answer));

        return collect($answer['missing_data'])->firstWhere('what', $what);
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private function only(array $answer, string $what): array
    {
        self::assertSame([$what], $this->whatIsMissing($answer));

        return $answer['missing_data'][0];
    }
}
