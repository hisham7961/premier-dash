<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\Definitions\LegalTaxDueTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Audit\AuditSubject;
use App\Domain\Legal\Audit\ComparedLine;
use App\Domain\Legal\Audit\FindingType;
use App\Domain\Legal\Books\ChecksOfOwnBooks;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Monitoring\Watch\AuditWatcher;
use App\Domain\Legal\Monitoring\Watch\LedgerWatcher;
use App\Domain\Legal\Monitoring\Watch\Look;
use App\Domain\Legal\Monitoring\Watch\MonitoringSubjects;
use App\Domain\Legal\Monitoring\Watch\Sighting;
use App\Domain\Legal\Monitoring\Watch\Watcher;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Jobs\WatchLegalEntity;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\LegalTaxPayment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\KeepsBooksByHand;
use Tests\Support\RecordsALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * What a company that is not on Odoo paid to an authority, what its entries come to, and what the checks
 * of its books find.
 *
 * Its last quarter is small enough to add up by hand: 500.250 in October, nothing said of November, and
 * 700 less a rent of 200 in December.
 */
final class TaxAndStatementsOfOwnBooksTest extends TestCase
{
    use BuildsAnApprovedRule;
    use KeepsBooksByHand;
    use RecordsALegalEntity;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private const QUARTER = 'from=2026-10-01&to=2026-12-31';

    private Company $company;

    private LegalEntity $entity;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-20 10:00:00');
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->entity = $this->entityOf(null, [
            'name' => 'Example Consulting', 'country_code' => 'KW', 'functional_currency' => 'KWD',
            'formation_date' => '2026-10-10', 'jurisdiction_id' => $this->placeOnTheMap('KW', 'KW')->id,
        ]);
        $this->clerk = $this->userWithEverything([(int) $this->company->id]);
        $this->let($this->clerk, $this->entity);
    }

    #[Test]
    public function what_was_paid_stands_over_its_own_books_and_is_told_to_nobody_else(): void
    {
        $id = $this->pay()->assertCreated()->json('data.id');
        $payment = LegalTaxPayment::query()->withoutGlobalScopes()->findOrFail($id);
        $this->assertSame([null, (int) $this->entity->id], [$payment->company_id, (int) $payment->legal_entity_id]);

        $settled = $this->settled();
        $this->assertSame([null, 'Example Consulting', 'KWD'], [$settled['company']['id'], $settled['company']['name'], $settled['company']['currency']]);
        $this->assertSame([[$id, '40.000']], array_map(static fn (array $one): array => [$one['id'], $one['amount']], $settled['payments']));

        // A company the clerk holds and this entity does not have is not whose tax this was.
        $this->pay(['company_id' => $this->company->id, 'reference' => 'EX-2'])->assertUnprocessable()->assertJsonPath('problems', ['not_these_books']);
        $this->assertSame(1, LegalTaxPayment::query()->withoutGlobalScopes()->count());

        // Every permission, and another company of the same kind.
        $stranger = $this->userWithEverything();
        $this->let($stranger, $this->entityOf(null, ['name' => 'Example Components']));
        $this->pay(['reference' => 'EX-3'], $stranger)->assertNotFound();
        $this->actingAs($stranger)->getJson($this->entityUrl($this->entity, 'tax-settlements', self::QUARTER))->assertNotFound();
        $this->actingAs($stranger)->deleteJson('/api/v1/legal/tax-payments/'.$id.'?companies=all&entities=all', ['reason' => 'It is not theirs to take off'])->assertNotFound();
        foreach (['books/statements/profit_and_loss', 'books/checks'] as $page) {
            $this->actingAs($stranger)->getJson($this->entityUrl($this->entity, $page, self::QUARTER))->assertNotFound();
        }
        $this->assertCount(1, $this->settled()['payments']);
    }

    /** Two months out of three would look like the quarter, so a statement that is short of one is not drawn. */
    #[Test]
    public function a_statement_is_drawn_only_where_every_month_is_accounted_for(): void
    {
        $this->bookTheQuarter();

        foreach (['profit_and_loss', 'balance_sheet', 'trial_balance'] as $statement) {
            $made = $this->statement($statement);
            $this->assertSame([[], Unavailable::MONTHS_WITHOUT_ENTRIES], [$made['rows'], $made['why_not']['reason']], $statement);
            $this->assertStringContainsString('November 2026', $made['why_not']['detail']);
        }

        $this->nothingWasBookedInNovember();

        $this->assertSame(['Total income' => '1200.2500', 'Total expenses' => '200.0000', 'Net profit' => '1000.2500'], $this->totals('profit_and_loss', 'amount'));
        $this->assertSame(['1000.2500', '1000.2500'], array_values(array_intersect_key($this->totals('balance_sheet', 'amount'), ['Total assets' => 1, 'Total liabilities and equity' => 1])));
        $this->assertSame([['Total' => '1400.2500'], ['Total' => '1400.2500']], [$this->totals('trial_balance', 'debit'), $this->totals('trial_balance', 'credit')]);
        // A profit of nought for a year in which there was no company would stand on a return as a fact.
        $before = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'books/statements/profit_and_loss', 'from=2025-10-01&to=2025-12-31'))->assertOk()->json('data');
        $this->assertSame([[], Unavailable::MONTHS_WITHOUT_ENTRIES], [$before['rows'], $before['why_not']['reason']]);

        // An entry does not say which account is a bank, so nobody is shown where the cash went.
        $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'books/statements/cash_flow', self::QUARTER))->assertNotFound();

        // Income beside expenses is a profit, and not everybody who may read money may read that.
        $reader = $this->granted([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], $this->entity);
        $made = $this->statement('profit_and_loss', $reader);
        $this->assertSame([[], 'not_permitted'], [$made['rows'], $made['why_not']['reason']]);
    }

    #[Test]
    public function the_checks_name_what_they_found_and_the_months_they_could_not_look_at(): void
    {
        $rent = $this->bookTheQuarter();
        $made = $this->checks();

        $this->assertSame([false, ['2026-11'], [ChecksOfOwnBooks::PAPER => 1]], [$made['clean'], $made['months_missing']['months'], $this->found($made)]);
        // What an entry has no place for is said, and is not passed over as if it had been looked at.
        $this->assertSame([ChecksOfOwnBooks::NOT_HERE], array_column($made['not_checked'], 'key'));

        $this->nothingWasBookedInNovember();
        $this->counted($this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'books/entries/'.$rent.'/reverse'), ['reason' => 'There was no receipt']), $this->clerk);
        $made = $this->checks();
        // Nothing found is no clean answer while nobody has shown that the months are all there.
        $this->assertSame([false, null, [], 'unverified'], [$made['clean'], $made['months_missing'], $this->found($made), $made['completeness']['state']]);

        // October has a paper behind its entry, and the bank says the same as the books. The rent of December has none.
        $this->agreesWithItsPapers($this->entity, '2026-10', 'Bank', '500.25', 'KWD');
        $made = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'books/checks', 'from=2026-10-01&to=2026-10-31'))->assertOk()->json('data');
        $this->assertSame([true, 'reconciled', []], [$made['clean'], $made['completeness']['state'], $this->found($made)]);
    }

    /** Once a company on Odoo is confirmed its figures are read there. What was recorded before stays where it was recorded. */
    #[Test]
    public function books_that_are_on_odoo_now_are_not_added_to_what_was_typed_before(): void
    {
        $this->bookTheQuarter();
        $this->nothingWasBookedInNovember();
        $id = $this->pay()->assertCreated()->json('data.id');

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'odoo_connection_id' => $this->company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->clerk->id, 'verified_at' => now(),
        ]);

        foreach ([$this->statement('profit_and_loss'), $this->checks()] as $made) {
            $this->assertSame([[], Unavailable::NOT_SAID_BY_OWN_ENTRIES], [$made['rows'] ?? $made['findings'], $made['why_not']['reason']]);
        }

        $this->assertSame([], $this->settled('&company_id='.$this->company->id)['payments']);
        $this->assertSame([$id], array_column($this->settled()['payments'], 'id'));
    }

    /** The look of each week runs by itself, and saying nothing of what it could not look at would read as nothing found. */
    #[Test]
    public function the_weekly_look_checks_own_books_and_says_what_it_could_not_look_at(): void
    {
        $this->bookTheQuarter();
        app()->call([new WatchLegalEntity((int) $this->entity->id, Recurrence::WEEKLY, CarbonImmutable::now()->toIso8601String(), []), 'handle']);

        $look = $this->looksOverTheLedger($this->clerk)[0];
        $codes = static fn (array $rows, string $of): array => array_column(array_column($rows, $of), 'code');
        $this->assertSame([true, 0], [$look['read_own_entries'], $look['companies_read_count']]);
        $this->assertSame([[LedgerWatcher::FOUND], [Watcher::NO_DOCUMENTS]], [$codes($look['findings'], 'what'), $codes($look['not_looked'], 'why')]);

        $stranger = $this->userWithEverything();
        $this->let($stranger, $this->entityOf(null, ['name' => 'Example Components']));
        $this->assertSame([], $this->looksOverTheLedger($stranger));
    }

    /** What reaches a model: each tax once, and only the one the entries can answer for is worked out of them. */
    #[Test]
    public function the_assistant_is_told_each_tax_once_and_which_of_them_entries_do_not_say(): void
    {
        $this->bookTheQuarter();
        $this->nothingWasBookedInNovember();
        $place = $this->placeOnTheMap('KW', 'KW');
        $this->approvedRule($place, RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME], key: 'corporate_income.standard', packCode: 'KW.profit', topic: 'corporate_tax');
        $this->approvedRule($place, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => TaxType::VAT], key: 'vat.standard', packCode: 'KW.vat');

        $companies = $this->contextFor($this->clerk);
        app(LegalEntityContext::class)->resolve($this->clerk);
        $told = app(LegalTaxDueTool::class)->run(['from' => '2026-10-01', 'to' => '2026-12-31'], new ToolContext($this->clerk, $companies));

        // Ten in a hundred of 1000.250. What tax was charged on a sale stands in no entry.
        $this->assertSame([[Unavailable::NOT_SAID_BY_OWN_ENTRIES, null], [null, '100.025']], array_map(
            static fn (array $row): array => [$row['metrics']['worked_out']['reason'] ?? null, $row['metrics']['worked_out']['value']], $told->data['rows'],
        ));
    }

    /** The entries say what the profit was, and what was paid over them is on record. Neither says what was charged on a sale. */
    #[Test]
    public function the_year_that_ended_is_audited_over_its_own_entries(): void
    {
        $this->bookTheQuarter();
        $this->nothingWasBookedInNovember();
        $this->factOn($this->entity, LegalFactKey::FISCAL_PERIOD, ['start_month' => 1, 'start_day' => 1]);
        $place = $this->placeOnTheMap('KW', 'KW');
        $this->approvedRule($place, RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME], key: 'corporate_income.standard', packCode: 'KW.profit', topic: 'corporate_tax', publish: false);
        $this->approvedRule($place, RuleOutcome::FILING_REQUIREMENT, ['form' => 'Synthetic return', 'frequency' => 'year', 'tax' => TaxType::CORPORATE_INCOME], key: 'corporate_income.return', packCode: 'KW.profit', topic: 'corporate_tax');
        CarbonImmutable::setTestNow('2027-01-03 10:00:00');

        $this->assertSame([AuditWatcher::NOT_AUDITED], $this->seenOfTheYear());
        $run = $this->audited(AuditSubject::PROFIT_TAX);

        // Ten in a hundred of 1000.250, and nothing on record to set it beside.
        $this->assertSame([ComparedLine::NOTHING_ON_RECORD => 1], $run['periods'][0]['compared']['counts']);
        $this->assertSame([[FindingType::NOTHING_ON_RECORD_OF_A_TAX, 100.025]], array_map(
            static fn (array $one): array => [$one['finding_type'], (float) $one['figures']['tax_estimated']], $run['findings'],
        ));
        $this->assertSame([], $this->seenOfTheYear());

        $bought = $this->audited(AuditSubject::PURCHASE_TAX, ['frequency' => 'year']);
        $this->assertSame([Unavailable::NOT_SAID_BY_OWN_ENTRIES], array_column($bought['periods'], 'unavailable_reason'));

        // What was paid over these books keeps the return of the year from being called missing altogether.
        $this->assertSame([ComparedLine::NOTHING_ON_RECORD => 1], $this->audited(AuditSubject::DUTIES)['periods'][0]['compared']['counts']);
        $this->pay(['tax' => TaxType::CORPORATE_INCOME])->assertCreated();
        $this->assertSame([ComparedLine::NOT_SETTLED => 1], $this->audited(AuditSubject::DUTIES)['periods'][0]['compared']['counts']);

        $stranger = $this->userWithEverything();
        $this->let($stranger, $this->entityOf(null, ['name' => 'Example Components']));
        $this->actingAs($stranger)->getJson($this->entityUrl($this->entity, 'audit-runs/'.$run['id']))->assertNotFound();
    }

    /**
     * @param  array<string, string>  $more
     * @return array<string, mixed> an audit of the year that ended, which the queue of a test carries to its end at once
     */
    private function audited(string $subject, array $more = []): array
    {
        $id = $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'audit-runs'), $more + ['subject' => $subject, 'to' => '2026-12-31'])->assertCreated()->json('data.id');

        return $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'audit-runs/'.$id))->assertOk()->assertJsonPath('data.state', 'complete')->json('data');
    }

    /** @return list<string> what the look of each year says of the one that ended */
    private function seenOfTheYear(): array
    {
        $look = new Look($this->entity->refresh(), [], '2027-01-03', '2026-01-01', '2026-12-31');

        return app(LegalEntityContext::class)->runOnly((int) $this->entity->id, static fn (): array => array_map(
            static fn (Sighting $one): string => $one->code, (new AuditWatcher)->look($look)->found(),
        ));
    }

    /** No company is asked for, since there is none to name, and a later decision goes where the first one is. */
    #[Test]
    public function a_fine_on_one_of_its_taxes_is_on_the_register_of_its_own_books(): void
    {
        $place = $this->placeOnTheMap('KW', 'KW');
        $risk = $this->risk($this->entity, null, ['jurisdiction_id' => $place->id]);
        $fine = $this->entityUrl($this->entity, 'risks/'.$risk->id.'/fine');
        $decide = fn (string $amount, string $on, array $tax = []): TestResponse => $this->actingAs($this->clerk)->postJson($fine, [
            'amount' => $amount, 'currency' => 'KWD', 'decided_on' => $on, 'reason' => 'Written in the decision of the invented authority.', 'paper' => 'Decision 7',
            ...($tax === [] ? [] : ['tax' => $tax + ['jurisdiction_id' => $place->id, 'tax' => TaxType::VAT, 'period_from' => '2026-10-01', 'period_to' => '2026-12-31']]),
        ]);

        $offered = $this->actingAs($this->clerk)->getJson($fine)->assertOk()->json('data');
        $this->assertSame([[null], null], [array_column($offered['books'], 'id'), $offered['starts_with']['company_id']]);
        $decide('80', '2026-12-08', ['company_id' => $this->company->id])->assertUnprocessable()->assertJsonPath('problems', ['not_these_books']);

        $decide('80', '2026-12-08', ['company_id' => null])->assertCreated()->assertJsonPath('data.standing.on_a_tax', true);
        $decide('95', '2026-12-12')->assertCreated()->assertJsonPath('data.standing.amount.value', '95.000');

        $this->assertSame(
            [[null, (int) $this->entity->id, '80.000000'], [null, (int) $this->entity->id, '15.000000']],
            LegalTaxLiabilityEvent::query()->withoutGlobalScopes()->orderBy('id')->get()
                ->map(static fn (LegalTaxLiabilityEvent $one): array => [$one->company_id, (int) $one->legal_entity_id, (string) $one->amount])->all(),
        );
        $this->assertSame([TaxType::VAT => '95.000'], array_column(
            array_map(static fn (array $one): array => [$one['tax'], $one['charged']['value']], $this->settled()['balances']), 1, 0,
        ));
    }

    /** @param  array<string, mixed>  $said */
    private function pay(array $said = [], ?User $by = null): TestResponse
    {
        $place = $this->placeOnTheMap('KW', 'KW');

        return $this->actingAs($by ?? $this->clerk)->postJson($this->entityUrl($this->entity, 'tax-payments'), $said + [
            'jurisdiction_id' => $place->id, 'authority_id' => $this->authorityIn($place)->id, 'tax' => 'vat',
            'period_from' => '2026-10-01', 'period_to' => '2026-12-31', 'currency' => 'KWD', 'amount' => '40', 'paid_on' => '2026-12-10', 'reference' => 'EX-1',
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function looksOverTheLedger(User $by): array
    {
        return $this->actingAs($by)->getJson('/api/v1/legal/monitoring/runs?subject='.MonitoringSubjects::TRANSACTIONS.'&entities=all')->assertOk()->json('data');
    }

    /** @return array<string, mixed> */
    private function settled(string $of = ''): array
    {
        return $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'tax-settlements', self::QUARTER.$of))->assertOk()->json('data');
    }

    /** @return int the rent, which rests on words and on no paper */
    private function bookTheQuarter(): int
    {
        $paper = ['evidence_document_id' => $this->paperOf($this->entity, 'bank_document', 'Example statement')->id];
        $fees = ['debit_name' => 'Bank', 'debit_type' => 'asset', 'credit_name' => 'Fees', 'credit_type' => 'income', 'description' => 'Consulting'];
        $rent = ['debit_name' => 'Rent', 'debit_type' => 'expense', 'credit_name' => 'Bank', 'credit_type' => 'asset', 'description' => 'Rent'];
        $id = 0;

        foreach ([
            ['entry_date' => '2026-10-13', 'amount' => '500.250'] + $fees + $paper,
            ['entry_date' => '2026-12-13', 'amount' => '700'] + $fees + $paper,
            ['entry_date' => '2026-12-14', 'amount' => '200', 'source_note' => 'Paid in cash'] + $rent,
        ] as $entry) {
            $id = (int) $this->counted($this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'books/entries'), $entry), $this->clerk)->json('data.id');
        }

        return $id;
    }

    private function nothingWasBookedInNovember(): void
    {
        $this->counted($this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'books/quiet-months'), ['from' => '2026-11', 'source_note' => 'The office was closed']), $this->clerk);
    }

    /** @return array<string, mixed> */
    private function statement(string $which, ?User $by = null): array
    {
        return $this->actingAs($by ?? $this->clerk)->getJson($this->entityUrl($this->entity, 'books/statements/'.$which, self::QUARTER))->assertOk()->json('data');
    }

    /** @return array<string, string> what each total of a statement comes to, by its name */
    private function totals(string $which, string $column): array
    {
        return array_column(array_filter($this->statement($which)['rows'], static fn (array $row): bool => $row['level'] === 'total'), $column, 'line');
    }

    /** @return array<string, mixed> */
    private function checks(): array
    {
        return $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'books/checks', self::QUARTER))->assertOk()->json('data');
    }

    /**
     * @param  array<string, mixed>  $made
     * @return array<string, int> how many records each check that found something names
     */
    private function found(array $made): array
    {
        return array_column(array_filter($made['findings'], static fn (array $one): bool => $one['status'] !== 'clean'), 'affected', 'key');
    }
}
