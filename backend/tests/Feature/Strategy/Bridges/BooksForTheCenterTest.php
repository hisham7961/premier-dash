<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Bridges;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Ports\OwnBooksFigures;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\User;
use App\Providers\Strategy\BridgesProvider;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\KeepsBooksByHand;
use Tests\Support\RecordsALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/** Which books speak for a company, and what the ones kept here say to the strategic center. */
final class BooksForTheCenterTest extends TestCase
{
    use BuildsAnApprovedRule;
    use KeepsBooksByHand;
    use RecordsALegalEntity;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private Company $company;

    private Company $second;

    private LegalEntity $entity;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->register(BridgesProvider::class);
        CarbonImmutable::setTestNow('2026-12-20 10:00:00');
        $this->seedPermissions();
        [, $this->company, $this->second] = $this->seedCompanies();
        $this->entity = $this->entityOf(null, [
            'name' => 'Example Consulting', 'country_code' => 'KW', 'functional_currency' => 'KWD',
            'formation_date' => '2026-10-10', 'jurisdiction_id' => $this->placeOnTheMap('KW', 'KW')->id,
        ]);
        $this->clerk = $this->userWithEverything([(int) $this->company->id]);
        $this->let($this->clerk, $this->entity);
    }

    #[Test]
    public function books_kept_here_say_their_turnover_expenses_and_profit_as_estimates_until_somebody_approves_them(): void
    {
        $this->bookTheQuarter();
        $this->nothingWasBookedInNovember();
        $this->reads($this->clerk);

        // 500.250 and 700 came in, 200 went out.
        $this->assertSame('1200.250', $this->figure('ledger_revenue')->decimal());
        $this->assertSame('200.000', $this->figure('expenses')->decimal());
        $this->assertSame('1000.250', $this->figure('net_profit')->decimal());
        $this->assertSame(Metric::ESTIMATED, $this->figure('net_profit')->state);
        $this->assertSame('unverified', $this->figure('expenses')->meta['own_books']['completeness']);
        // Month by month: October alone.
        $this->assertSame('500.250', $this->figure('turnover', '2026-10-10', '2026-10-31')->decimal());
    }

    #[Test]
    public function a_month_nobody_spoke_of_leaves_no_profit_and_the_turnover_names_it(): void
    {
        $this->bookTheQuarter();
        $this->reads($this->clerk);

        foreach (['expenses', 'profit'] as $id) {
            $this->assertSame(Unavailable::MONTHS_WITHOUT_ENTRIES, $this->figure($id)->reason);
        }

        $this->assertSame(['2026-11'], $this->figure('turnover')->meta['own_books']['months_without']);
        $this->assertStringContainsString('November', (string) $this->figure('turnover')->basis);
    }

    #[Test]
    public function days_nobody_spoke_of_have_no_turnover_and_a_month_somebody_said_was_quiet_has_one_of_nought(): void
    {
        $this->bookTheQuarter();
        $this->reads($this->clerk);

        // A month without a word, months to come, and days before the company was formed on 10 October.
        foreach ([['2026-11-01', '2026-11-30'], ['2027-01-01', '2027-03-31'], ['2026-01-01', '2026-09-30']] as [$from, $to]) {
            $this->assertSame(Unavailable::MONTHS_WITHOUT_ENTRIES, $this->figure('turnover', $from, $to)->reason, $from);
        }

        $this->assertStringContainsString('before this company was formed', $this->figure('turnover', '2026-01-01', '2026-09-30')->explained()['en']);
        $this->nothingWasBookedInNovember();
        $this->reads($this->clerk);
        $quiet = $this->figure('turnover', '2026-11-01', '2026-11-30');
        $this->assertSame('0.000', $quiet->decimal());
        $this->assertStringContainsString('Somebody recorded that nothing was booked', (string) $quiet->basis);
    }

    #[Test]
    public function what_an_entry_does_not_say_is_told_with_its_own_reason(): void
    {
        $this->bookTheQuarter();
        $this->reads($this->clerk);
        $said = [];

        foreach (['gross_profit', 'collections', 'receivables', 'order_count'] as $id) {
            $this->assertSame(Unavailable::NOT_SAID_BY_OWN_ENTRIES, $this->figure($id)->reason, $id);
            $said[] = $this->figure($id)->explained()['en'];
        }

        $this->assertCount(4, array_unique($said));
    }

    #[Test]
    public function the_right_is_asked_when_the_figure_is_read(): void
    {
        $this->bookTheQuarter();
        $this->nothingWasBookedInNovember();
        $stranger = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
        $this->let($stranger, $this->entity);
        $this->reads($stranger);

        foreach (['turnover', 'expenses', 'profit'] as $id) {
            $this->assertSame(Unavailable::NOT_PERMITTED, $this->figure($id)->reason, $id);
        }
    }

    #[Test]
    public function whoever_keeps_a_figure_is_told_what_its_reader_has_to_hold(): void
    {
        $port = app(OwnBooksFigures::class);

        // Nobody closed an account of this company. Where no company is named, one might have.
        $this->assertSame([Permissions::BOOKS_VIEW_STATEMENTS], $port->needs('profit', $this->entity));
        $this->assertSame([Permissions::BOOKS_VIEW_STATEMENTS, Permissions::BOOKS_VIEW_SENSITIVE], $port->needs('profit'));
    }

    #[Test]
    public function a_company_is_told_with_its_books_and_why_they_are_not_read_or_added(): void
    {
        $this->reads($this->clerk);
        $books = app(BooksOfACompany::class);

        // No books at all, then books of its own.
        $none = $books->of($this->entity);
        $this->assertFalse($none->keptHere);
        $this->assertSame('strategy_bridges.books.none', $none->whyNotRead?->key);
        $this->bookTheQuarter();
        $this->reads($this->clerk);
        $own = $books->of($this->entity);
        $this->assertTrue($own->keptHere);
        $this->assertSame([[], 'KWD', null, null], [$own->inOdoo, $own->currency, $own->whyNotRead, $own->whyNotAdded]);

        $onOdoo = $this->entityOf($this->company, ['name' => 'Example Retail', 'functional_currency' => 'KWD']);
        $this->let($this->clerk, $onOdoo);
        $this->reads($this->clerk);
        $read = $books->of($onOdoo);
        $this->assertSame([(int) $this->company->id], $read->companyIds());
        $this->assertSame([false, null, null], [$read->keptHere, $read->whyNotRead, $read->whyNotAdded]);
        $this->assertSame(
            Unavailable::NOT_SAID_BY_OWN_ENTRIES, app(OwnBooksFigures::class)->metric($onOdoo, 'profit', DateRange::of('2026-10-01', '2026-10-31'))->reason,
        );
    }

    #[Test]
    public function books_in_two_odoo_accounts_are_named_and_never_added(): void
    {
        [, $here, , , $there] = $this->seedTwoConnections();
        $both = $this->entityOf($here, ['name' => 'Example Group', 'functional_currency' => 'KWD']);
        $this->linked($both, $there);
        $reader = $this->userWithEverything([(int) $here->id, (int) $there->id]);
        $this->reads($reader);
        $books = app(BooksOfACompany::class)->of($both);

        $this->assertCount(2, array_unique(array_column($books->inOdoo, 'connection_id')));
        $this->assertNull($books->whyNotRead);
        $this->assertStringContainsString('2', (string) $books->whyNotAdded?->in('en'));
        $this->assertNotSame($books->whyNotAdded?->in('en'), $books->whyNotAdded?->in('ar'));

        // Whoever was given one of them learns neither the names nor a part of the figures.
        $half = $this->userWithEverything([(int) $here->id]);
        $this->reads($half);
        $told = app(BooksOfACompany::class)->of($both);
        $this->assertSame([], $told->inOdoo);
        $this->assertSame('strategy_bridges.books.not_all_yours', $told->whyNotRead?->key);
    }

    private function figure(string $id, string $from = '2026-10-01', string $to = '2026-12-31'): Metric
    {
        return app(OwnBooksFigures::class)->metric($this->entity, $id, DateRange::of($from, $to));
    }

    private function reads(User $reader): void
    {
        $this->actingAs($reader);
        app(CompanyContext::class)->resolve($reader);
        app(LegalEntityContext::class)->resolveAll($reader);
    }

    private function linked(LegalEntity $entity, Company $company): void
    {
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->clerk->id, 'verified_at' => now(),
        ]);
    }

    private function bookTheQuarter(): void
    {
        $paper = ['evidence_document_id' => $this->paperOf($this->entity, 'bank_document', 'Example statement')->id];
        $fees = ['debit_name' => 'Bank', 'debit_type' => 'asset', 'credit_name' => 'Fees', 'credit_type' => 'income', 'description' => 'Consulting'];
        $rent = ['debit_name' => 'Rent', 'debit_type' => 'expense', 'credit_name' => 'Bank', 'credit_type' => 'asset', 'description' => 'Rent'];

        foreach ([
            ['entry_date' => '2026-10-13', 'amount' => '500.250'] + $fees + $paper,
            ['entry_date' => '2026-12-13', 'amount' => '700'] + $fees + $paper,
            ['entry_date' => '2026-12-14', 'amount' => '200', 'source_note' => 'Paid in cash'] + $rent,
        ] as $entry) {
            $this->counted($this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'books/entries'), $entry), $this->clerk);
        }
    }

    private function nothingWasBookedInNovember(): void
    {
        $this->counted($this->actingAs($this->clerk)->postJson(
            $this->entityUrl($this->entity, 'books/quiet-months'), ['from' => '2026-11', 'source_note' => 'The office was closed'],
        ), $this->clerk);
    }
}
