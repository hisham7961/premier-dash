<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Business\Subscriptions\SubscriptionSources;
use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\LegalFactKey;
use App\Models\Company;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;

/** Related parties, one company beside another, subscriptions, and the paper behind a document. */
final class PartyChecksTest extends AuditTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SubscriptionSources::forget();
    }

    // ─── Related parties ───

    #[Test]
    public function with_nobody_on_record_no_transaction_is_said_to_be_with_a_related_party(): void
    {
        $this->books->invoice('INV/1', '2026-02-05', ['partner' => $this->books->partner('Fixture Holding', ['vat' => 'KW-100200'])]);

        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::NOT_CLASSIFIED], [$this->examine('related_party_transactions')->status, $this->examine('related_party_transactions')->code]);
    }

    #[Test]
    public function a_transaction_is_listed_because_the_relationship_is_on_record_for_that_day(): void
    {
        $related = $this->books->partner('Fixture Holding', ['vat' => 'KW 100-200']);
        $branch = $this->books->partner('Fixture Holding, warehouse', ['commercial_partner_odoo_id' => $related]);
        $namesake = $this->books->partner('Fixture Holding', ['vat' => 'KW999']);
        $this->relate(['identifier' => 'kw100200', 'relationship' => 'Fixture sister company'], '2026-02-01', '2026-04-30');

        $this->books->invoice('INV/1', '2026-01-20', ['partner' => $related]);
        $this->books->invoice('INV/2', '2026-02-20', ['partner' => $related]);
        $this->books->bill('BILL/1', '2026-03-05', ['partner' => $branch]);
        $this->books->payment('PAY/1', '2026-03-10', '100.000', ['partner' => $related]);
        $this->books->invoice('INV/3', '2026-05-05', ['partner' => $related]);
        $this->books->invoice('INV/4', '2026-02-20', ['partner' => $namesake]);

        $result = $this->examine('related_party_transactions');

        self::assertSame(['sold_to_a_related_party' => 1, 'bought_from_a_related_party' => 1, 'paid_or_received' => 1], $this->conditions($result));
        self::assertSame(['INV/2', 'BILL/1', 'PAY/1'], $this->references($result), 'Before, after and somebody of the same name are not listed.');
        self::assertSame(['Fixture sister company'], self::values($result->evidence[0]));
        self::assertSame(['Fixture sister company', 'Received'], self::values($result->evidence[2]));
        self::assertStringNotContainsString('Fixture Holding', self::written($result->jsonSerialize()));
    }

    /** Two records for one business. Each sale is listed under the one that stood on its own day. */
    #[Test]
    public function the_relationship_shown_is_the_one_that_stood_on_the_day(): void
    {
        $related = $this->books->partner('Fixture Holding', ['vat' => 'KW100200']);
        $this->relate(['identifier' => 'KW100200', 'relationship' => 'Fixture associate'], '2026-01-01', '2026-03-31');
        $this->relate(['identifier' => 'KW100200', 'relationship' => 'Fixture subsidiary'], '2026-04-01');
        $this->books->invoice('INV/1', '2026-03-31', ['partner' => $related]);
        $this->books->invoice('INV/2', '2026-04-01', ['partner' => $related]);
        // An address of the same business that Odoo has since removed.
        $former = $this->books->partner('Fixture Holding, old office', ['commercial_partner_odoo_id' => $related, 'removed_at' => '2026-06-01 00:00:00']);
        $this->books->invoice('INV/3', '2026-05-05', ['partner' => $former, 'commercial_partner_odoo_id' => $related]);

        $shown = array_map(self::values(...), array_column($this->examine('related_party_transactions')->evidence, null, 'reference'));

        self::assertEquals(['INV/1' => ['Fixture associate'], 'INV/2' => ['Fixture subsidiary'], 'INV/3' => ['Fixture subsidiary']], $shown);
    }

    /** A model proposed one, and another was recorded without a number. Neither names a contact. */
    #[Test]
    public function a_proposal_is_not_a_relationship_and_a_party_without_a_number_is_counted(): void
    {
        $this->books->invoice('INV/1', '2026-02-20', ['partner' => $this->books->partner('Fixture Holding', ['vat' => 'KW100200'])]);
        $this->relate(['identifier' => 'KW100200', 'relationship' => 'Fixture guess'], '2026-01-01', provenance: LegalFactKey::AI_PROPOSED);
        self::assertSame(CheckResult::NOT_CLASSIFIED, $this->examine('related_party_transactions')->code);

        $this->relate(['name' => 'Fixture person'], '2026-01-01');
        $result = $this->examine('related_party_transactions');
        self::assertSame([CheckResult::NOT_CLASSIFIED, ['related_parties_not_matched' => 1]], [$result->code, $result->figures]);
    }

    /** The same number belongs to a contact of another Odoo account, which is somebody else's book. */
    #[Test]
    public function a_party_is_looked_for_in_the_companys_own_account(): void
    {
        (new MirroredBooks($this->other))->partner('Beta Holding', ['vat' => 'KW100200']);
        $this->relate(['identifier' => 'KW100200', 'relationship' => 'Fixture sister company'], '2026-01-01');
        $this->books->invoice('INV/1', '2026-02-20', ['partner' => 1001]);

        self::assertSame(CheckResult::NOT_CLASSIFIED, $this->examine('related_party_transactions')->code);
    }

    /** The register names the contact itself, so neither a number nor a likeness of names is needed. */
    #[Test]
    public function a_party_on_the_register_is_found_through_the_contact_somebody_chose(): void
    {
        $related = $this->books->partner('Fixture Holding', ['vat' => null]);
        $branch = $this->books->partner('Fixture Holding, warehouse', ['commercial_partner_odoo_id' => $related, 'removed_at' => '2026-06-01 00:00:00']);
        $this->register($related, CrossBorderVocabulary::CONTROL, '2026-02-01', '2026-03-31');
        $this->register($related, CrossBorderVocabulary::COMMON_KEY_MANAGEMENT, '2026-04-01');
        // Corrected since, proposed by a model, over before the period began, or in somebody else's account.
        $this->register($this->books->partner('Fixture corrected'), CrossBorderVocabulary::CONTROL, '2026-01-01', with: ['superseded_by_id' => $this->register($related, CrossBorderVocabulary::CONTROL, '2027-01-01')]);
        $this->register($this->books->partner('Fixture proposed'), CrossBorderVocabulary::CONTROL, '2026-01-01', with: ['provenance' => LegalFactKey::AI_PROPOSED]);
        $this->register($this->books->partner('Fixture former'), CrossBorderVocabulary::CONTROL, '2025-01-01', '2025-12-31');
        $this->register((new MirroredBooks($this->other, (int) $related))->partner('Beta Holding'), CrossBorderVocabulary::CONTROL, '2026-01-01', connection: (int) $this->other->odoo_connection_id);

        foreach (['INV/1' => '2026-01-31', 'INV/2' => '2026-02-01', 'INV/3' => '2026-04-01'] as $number => $day) {
            $this->books->invoice($number, $day, ['partner' => $related]);
        }

        $this->books->payment('PAY/1', '2026-05-05', '100.000', ['partner' => $branch]);

        foreach (DB::table('partners')->whereIn('name', ['Fixture corrected', 'Fixture proposed', 'Fixture former'])->pluck('odoo_id') as $place => $contact) {
            $this->books->invoice('INV/9'.$place, '2026-02-20', ['partner' => (int) $contact]);
        }

        $result = $this->examine('related_party_transactions', limit: 10);
        $shown = array_map(static fn (array $row): array => [$row['values'][0]['value'], $row['values'][0]['value_ar']], array_column($result->evidence, null, 'reference'));

        self::assertEquals([
            'INV/2' => ['Control', 'سيطرة'],
            'INV/3' => ['The same people run both', 'الإدارة العليا نفسها'],
            'PAY/1' => ['The same people run both', 'الإدارة العليا نفسها'],
        ], $shown);
        self::assertSame([1], array_column($result->unjudged, 'count'), 'The one in another account is on record and cannot be found in this one.');
    }

    /** An entity nobody has confirmed belongs to this company says nothing about its related parties. */
    #[Test]
    public function a_proposed_link_brings_no_related_parties(): void
    {
        $this->books->invoice('INV/1', '2026-02-20', ['partner' => $this->books->partner('Fixture Holding', ['vat' => 'KW100200'])]);
        $this->relate(['identifier' => 'KW100200', 'relationship' => 'Fixture sister company'], '2026-01-01', link: 'proposed');

        self::assertSame(CheckResult::NOT_CLASSIFIED, $this->examine('related_party_transactions')->code);
    }

    // ─── One company beside another ───

    #[Test]
    public function a_document_the_other_company_never_booked_is_found(): void
    {
        [$ours, $theirs, $sister] = $this->twoCompanies();

        $this->books->invoice('INV/1', '2026-02-05', ['partner' => $theirs, 'untaxed' => '100.000']);
        $sister->bill('BILL/1', '2026-02-07', ['partner' => $ours, 'untaxed' => '100.000', 'currency_code' => 'KWD', 'ref' => 'INV/1']);
        // Booked in the next month without quoting anything: the same currency and total within the window.
        $this->books->invoice('INV/2', '2026-06-28', ['partner' => $theirs, 'untaxed' => '250.000']);
        $sister->bill('BILL/2', '2026-07-03', ['partner' => $ours, 'untaxed' => '250.000', 'currency_code' => 'KWD', 'ref' => null]);
        self::assertSame(CheckResult::CLEAN, $this->examine('intercompany_mirrors', [$this->home, $this->sister])->status);

        $this->books->invoice('INV/3', '2026-03-05', ['partner' => $theirs, 'untaxed' => '70.000']);
        $this->books->invoice('INV/4', '2026-03-06', ['partner' => $theirs, 'untaxed' => '80.000']);
        $sister->bill('BILL/4', '2026-03-06', ['partner' => $ours, 'untaxed' => '78.000', 'currency_code' => 'KWD', 'ref' => 'INV/4']);

        $result = $this->examine('intercompany_mirrors', [$this->home, $this->sister], limit: 10);
        $rows = array_column($result->evidence, null, 'reference');

        self::assertSame($this->sister->id, $rows['INV/3']['other_company_id']);
        self::assertSame('70.000000', $rows['INV/3']['amount']);
        self::assertSame(['BILL/4', '80', '78'], array_map(self::bare(...), self::values($rows['INV/4'])));
        self::assertSame('2.000000', $rows['INV/4']['amount']);
        self::assertSame($this->home->id, $rows['BILL/4']['other_company_id'], 'The other company is told as well, about its own document.');
    }

    /** Two invoices of the same total and one bill: one of them is still missing. */
    #[Test]
    public function one_document_answers_for_one_and_not_for_two(): void
    {
        [$ours, $theirs, $sister] = $this->twoCompanies();
        $this->books->invoice('INV/1', '2026-02-05', ['partner' => $theirs, 'untaxed' => '100.000']);
        $this->books->invoice('INV/2', '2026-02-05', ['partner' => $theirs, 'untaxed' => '100.000']);
        $sister->bill('BILL/1', '2026-02-05', ['partner' => $ours, 'untaxed' => '100.000', 'currency_code' => 'KWD', 'ref' => 'INV/2']);

        $result = $this->examine('intercompany_mirrors', [$this->home, $this->sister]);

        self::assertSame(['INV/1'], $this->references($result));
    }

    /** A credit note is answered by a credit note, never by the bill of the same total. */
    #[Test]
    public function a_credit_note_is_not_answered_by_a_bill(): void
    {
        [$ours, $theirs, $sister] = $this->twoCompanies();
        $this->books->creditNote('RINV/1', '2026-02-05', ['partner' => $theirs, 'untaxed' => '100.000']);
        $sister->bill('BILL/1', '2026-02-05', ['partner' => $ours, 'untaxed' => '100.000', 'currency_code' => 'KWD']);

        self::assertEqualsCanonicalizing(['RINV/1', 'BILL/1'], $this->references($this->examine('intercompany_mirrors', [$this->home, $this->sister])));
    }

    /** The harder half: with one company in view the check is not run, and says nothing of the other. */
    #[Test]
    public function a_reader_of_one_company_learns_nothing_about_the_other(): void
    {
        [, $theirs] = $this->twoCompanies();
        $this->books->invoice('INV/1', '2026-02-05', ['partner' => $theirs, 'untaxed' => '100.000']);

        $reader = $this->userWith($this->everyPermission(), [$this->home->id]);
        // They ask for both, and hold one.
        $report = app(BooksAudit::class)->run($this->scope([$this->home, $this->sister]), $reader);
        $row = array_column($report['not_checked'], null, 'check')['intercompany_mirrors'];

        self::assertSame([$this->home->id], $report['companies']);
        self::assertSame(CheckResult::NEEDS_ANOTHER_COMPANY, $row['code']);
        self::assertStringNotContainsString((string) $this->sister->name, self::written($report));

        // And a run for one company that may look beside it finds the fact, marked with both.
        $check = app(BooksAudit::class)->check('intercompany_mirrors');
        $scope = new AuditScope([(int) $this->home->id], DateRange::of('2026-01-01', '2026-06-30'), besideIds: [(int) $this->sister->id]);
        $result = app(BooksAudit::class)->examine($check, $scope);
        self::assertSame([$this->home->id, $this->sister->id], [$result->evidence[0]['company_id'], $result->evidence[0]['other_company_id']]);
    }

    #[Test]
    public function companies_in_two_accounts_or_with_one_number_between_them_are_not_compared(): void
    {
        [, $theirs] = $this->twoCompanies();
        $this->ofOneEntity($this->entity('verified'), $this->other);
        $this->books->invoice('INV/1', '2026-02-05', ['partner' => $theirs]);
        self::assertSame(CheckResult::NEEDS_ANOTHER_COMPANY, $this->examine('intercompany_mirrors', [$this->home, $this->other])->code);
        self::assertSame(CheckResult::FOUND, $this->examine('intercompany_mirrors', [$this->home, $this->sister])->status);

        // A third company in the account has the sister's number, whether or not anybody asks about it.
        $third = (new Company)->forceFill([
            'odoo_connection_id' => $this->home->odoo_connection_id, 'odoo_id' => 77, 'name' => 'Fixture Branch', 'vat' => 'ae/700',
            'currency_code' => 'AED', 'country_code' => 'AE', 'is_active' => true, 'sequence' => 9,
        ]);
        $third->save();
        self::assertSame(CheckResult::NOT_CLASSIFIED, $this->examine('intercompany_mirrors', [$this->home, $this->sister])->code);
    }

    #[Test]
    public function what_was_sent_this_week_is_given_time(): void
    {
        [, $theirs] = $this->twoCompanies();
        $this->books->invoice('INV/1', '2026-07-12', ['partner' => $theirs]);

        $result = $this->examine('intercompany_mirrors', [$this->home, $this->sister], from: '2026-07-01', to: '2026-07-15');

        self::assertSame([CheckResult::CLEAN, 1], [$result->status, $result->unjudged[0]['count']]);
    }

    // ─── Subscriptions ───

    #[Test]
    public function a_running_subscription_nobody_invoiced_is_found_once_a_cycle_has_passed(): void
    {
        $this->books->watched('2026-01-01', '2026-06-30');
        $this->books->subscription('SUB/1', ['2026-01-01' => [SubscriptionState::RUNNING, '50.000']]);
        $this->books->subscription('SUB/2', ['2026-01-01' => [SubscriptionState::RUNNING, '50.000']]);
        $this->books->subscription('SUB/3', ['2026-01-01' => [SubscriptionState::RUNNING, '50.000', 'year']]);
        $this->books->subscription('SUB/4', ['2026-01-01' => [SubscriptionState::RUNNING, '50.000'], '2026-02-10' => [SubscriptionState::CHURNED, '50.000']]);

        foreach (['01', '02', '03', '04', '05', '06'] as $month) {
            $this->books->invoice("INV/{$month}", "2026-{$month}-05", ['invoice_origin' => 'SUB/1', 'untaxed' => '50.000']);
        }

        $this->books->invoice('INV/07', '2026-03-05', ['invoice_origin' => 'SUB/2', 'untaxed' => '50.000']);

        $result = $this->examine('subscription_revenue');

        self::assertSame(['running_without_an_invoice' => 1], $this->conditions($result));
        self::assertSame(['SUB/2', '2026-04-05'], [$result->evidence[0]['reference'], $result->evidence[0]['date']]);
        self::assertSame(['2026-03-05', '2026-04-05', '50'], array_map(self::bare(...), self::values($result->evidence[0])));
        self::assertSame(CheckResult::CLEAN, $this->examine('subscription_revenue', from: '2026-04-01', to: '2026-04-10')->status, 'Five days late is an invoice run, and not a missing invoice.');
    }

    #[Test]
    public function an_invoice_for_a_subscription_that_had_ended_or_for_another_amount_is_found(): void
    {
        $this->books->watched('2026-01-01', '2026-06-30');
        $this->books->subscription('SUB/1', ['2026-01-01' => [SubscriptionState::RUNNING, '50.000'], '2026-03-15' => [SubscriptionState::CHURNED, '50.000']]);
        $this->books->subscription('SUB/2', ['2026-01-01' => [SubscriptionState::RUNNING, '20.000', '3_month']]);
        $this->books->invoice('INV/1', '2026-03-05', ['invoice_origin' => 'SUB/1', 'untaxed' => '999.000']);
        $this->books->invoice('INV/2', '2026-04-05', ['invoice_origin' => 'SUB/1', 'untaxed' => '50.000']);
        $this->books->invoice('INV/3', '2026-01-10', ['invoice_origin' => 'SUB/2', 'untaxed' => '75.000']);
        $this->books->invoice('INV/4', '2026-04-10', ['invoice_origin' => 'SUB/2', 'untaxed' => '60.000']);
        self::assertSame(['invoiced_while_not_running' => 1], $this->conditions($this->examine('subscription_revenue', to: '2026-05-10')), 'Three months at 20 is 60, and a first invoice is not judged.');

        $this->books->invoice('INV/5', '2026-05-05', ['invoice_origin' => 'SUB/2', 'untaxed' => '20.000']);
        // Two orders on one invoice: no telling which part is whose.
        $this->books->invoice('INV/6', '2026-05-06', ['invoice_origin' => 'SUB/2, SO/9', 'untaxed' => '1.000']);

        $result = $this->examine('subscription_revenue', to: '2026-05-10');
        $rows = array_column($result->evidence, null, 'condition');

        self::assertSame(['invoiced_while_not_running' => 1, 'invoiced_another_amount' => 1], $this->conditions($result));
        self::assertSame(['INV/2', ['SUB/1', 'Ended']], [$rows['invoiced_while_not_running']['reference'], self::values($rows['invoiced_while_not_running'])]);
        self::assertSame(['INV/5', ['SUB/2', '20', '60']], [$rows['invoiced_another_amount']['reference'], array_map(self::bare(...), self::values($rows['invoiced_another_amount']))]);
        self::assertSame(3, $result->unjudged[0]['count'], 'Two first invoices and one that quotes two orders.');
    }

    /** Opened by a sales permission, so what an invoice came to asks for a finance one. */
    #[Test]
    public function an_invoiced_amount_is_withheld_from_a_reader_without_finance(): void
    {
        $this->books->watched('2026-01-01', '2026-06-30');
        $this->books->subscription('SUB/1', ['2026-01-01' => [SubscriptionState::RUNNING, '50.000']]);
        $this->books->invoice('INV/1', '2026-05-05', ['invoice_origin' => 'SUB/1', 'untaxed' => '50.000']);
        $this->books->invoice('INV/2', '2026-06-05', ['invoice_origin' => 'SUB/1', 'untaxed' => '43.210']);

        $reader = $this->userWith([Permissions::SALES_VIEW, Permissions::SALES_VIEW_SUBSCRIPTIONS], [$this->home->id]);
        $report = app(BooksAudit::class)->run($this->scope(), $reader);
        $row = array_column($report['findings'], null, 'check')['subscription_revenue']['evidence'][0];

        self::assertSame([true, null], [$row['values'][1]['withheld'], $row['values'][1]['value']]);
        self::assertSame([false, '50'], [$row['values'][2]['withheld'], self::bare($row['values'][2]['value'])]);
        self::assertStringNotContainsString('43.21', self::written($report));
    }

    #[Test]
    public function a_period_nobody_watched_is_not_checked_and_neither_is_an_account_without_subscriptions(): void
    {
        self::assertSame(CheckResult::SOURCE_NOT_HELD, $this->examine('subscription_revenue')->code);

        SubscriptionSources::forget();
        $this->books->watched('2026-05-01', '2026-06-30');
        $this->books->subscription('SUB/1', ['2026-05-01' => [SubscriptionState::RUNNING, '50.000']]);
        self::assertSame(CheckResult::OUTSIDE_COVERAGE, $this->examine('subscription_revenue', from: '2026-01-01', to: '2026-03-31')->code);

        // Half watched: what was watched is examined, and the rest is named and not called clean.
        $result = $this->examine('subscription_revenue', from: '2026-04-01', to: '2026-06-05');
        self::assertSame(CheckResult::CLEAN, $result->status);
        self::assertNull($result->unjudged[0]['count']);
        self::assertStringContainsString('2026-05-01', $result->unjudged[0]['en']);
    }

    // ─── The paper behind a document ───

    #[Test]
    public function no_coverage_of_evidence_is_stated_while_attachments_are_not_read(): void
    {
        self::assertSame(CheckResult::NOTHING_TO_EXAMINE, $this->examine('evidence_coverage')->code);

        $this->books->invoice('INV/1', '2026-02-05');
        $this->books->bill('BILL/1', '2026-02-05');
        $result = $this->examine('evidence_coverage');

        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::SOURCE_NOT_HELD], [$result->status, $result->code]);
        self::assertSame(
            ['documents_examined' => 2, 'documents_with_evidence' => null, 'documents_without_evidence' => null, 'documents_not_assessable' => 2],
            $result->figures, 'Unknown is null. It is never nought, and never all of them.',
        );
        self::assertStringStartsWith('Documents posted in this period: 2. ', (string) $result->said['en']);
        self::assertStringContainsString(': 2. ', (string) $result->said['ar']);
    }

    /**
     * Two companies of one legal entity, with each one's number on the other's contacts.
     *
     * @return array{0: int, 1: int, 2: MirroredBooks} our contact in their books, theirs in ours, their books
     */
    private function twoCompanies(): array
    {
        $this->home->forceFill(['vat' => 'KW-500'])->save();
        $this->sister->forceFill(['vat' => 'AE-700'])->save();
        $this->ofOneEntity($this->entity('verified'), $this->sister);
        $sister = (new MirroredBooks($this->sister, 5000))->readEverything();

        return [$sister->partner('Fixture Home', ['vat' => 'kw500']), $this->books->partner('Fixture Sister', ['vat' => 'ae 700']), $sister];
    }

    /** @param  array<string, mixed>  $with */
    private function register(int $contact, string $basis, string $from, ?string $until = null, array $with = [], ?int $connection = null): int
    {
        return (int) DB::table('related_parties')->insertGetId([
            'legal_entity_id' => $this->entity('verified')->id,
            'name' => 'Fixture Holding',
            'partner_id' => DB::table('partners')->where('odoo_connection_id', $connection ?? $this->home->odoo_connection_id)->where('odoo_id', $contact)->value('id'),
            'basis' => $basis,
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => $from,
            'effective_to' => $until,
            'recorded_at' => now(),
            ...$with,
        ]);
    }

    /** @param  array<string, string>  $value */
    private function relate(array $value, string $from, ?string $until = null, string $provenance = LegalFactKey::ASSERTED, string $link = 'verified'): void
    {
        DB::table('legal_entity_facts')->insert([
            'legal_entity_id' => $this->entity($link)->id,
            'fact_key' => LegalFactKey::RELATED_PARTY,
            'value' => json_encode(['name' => 'Fixture Holding', ...$value]),
            'provenance' => $provenance,
            'effective_from' => $from,
            'effective_to' => $until,
        ]);
    }

    /** The entity the books belong to, by a link in this state. */
    private function entity(string $link): LegalEntity
    {
        $entity = LegalEntity::query()->withoutGlobalScopes()->firstOrCreate(['name' => 'Fixture Entity'], ['name_ar' => 'كيان اختباري', 'country_code' => 'KW']);

        DB::table('legal_entity_companies')->updateOrInsert(
            ['legal_entity_id' => $entity->id, 'company_id' => $this->home->id],
            ['odoo_connection_id' => $this->home->odoo_connection_id, 'link_state' => $link, ...($link !== 'verified' ? [] : [
                'verified_by' => $this->userWith([])->id, 'verified_at' => now(),
            ])],
        );

        return $entity;
    }
}
