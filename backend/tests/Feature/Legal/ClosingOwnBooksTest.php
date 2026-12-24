<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Closing\ClosingDuties;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Closing\LedgerReview;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\OdooConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AtTheSameMoment;
use Tests\Support\ClosesBooks;
use Tests\Support\KeepsBooksByHand;
use Tests\Support\NothingSoldBefore;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * The books of a company that is not on Odoo, closed like any other: three people sign, and nothing more
 * is dated in what they signed.
 *
 * What only its own books can get wrong is held here. A month nobody spoke of is unknown and holds the
 * close, and nobody else hears that there are books, whatever number their own company has.
 */
final class ClosingOwnBooksTest extends TestCase
{
    use AtTheSameMoment;
    use ClosesBooks;
    use KeepsBooksByHand;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private const URL = '/api/v1/legal/closing/periods';

    private const SALE = [
        'entry_date' => '2026-05-03', 'amount' => '1250.50', 'description' => 'Consulting',
        'debit_name' => 'Bank', 'debit_type' => 'asset', 'credit_name' => 'Fees', 'credit_type' => 'income', 'credit_code' => '4000',
    ];

    private OdooConnection $connection;

    private LegalEntity $entity;

    private LegalEntity $other;

    /** Whoever does the work. They hold every permission there is, and still cannot sign it. */
    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-06-20 10:00:00');
        $this->seedPermissions();
        [$this->connection] = $this->seedCompanies();
        $this->entity = $this->entityOf(null, ['name' => 'Example Consulting', 'formation_date' => '2026-01-10']);
        $this->other = $this->entityOf(null, ['name' => 'Example Components', 'formation_date' => '2026-01-10']);
        $this->clerk = $this->userWithEverything();
        $this->let($this->clerk, $this->entity);
    }

    #[Test]
    public function three_people_close_a_month_and_nothing_more_is_dated_in_it_until_it_is_opened_again(): void
    {
        $sale = $this->counted($this->book(), $this->clerk)->json('data.id');
        // What the books hold is what the bank says, so signing the month signs that it is all there.
        $this->agreesWithItsPapers($this->entity, '2026-05', 'Bank', '1250.50', 'AED');
        $id = $this->readiedPeriod($this->clerk, $this->entity, ClosingScope::MONTH, '2026-05-15');

        $this->callAs($this->clerk, 'POST', self::URL."/{$id}/review")->assertCreated();
        $this->signs($id, $this->clerk)->assertUnprocessable()->assertJsonPath('problems', ['needs_a_second_person', 'you_prepared_it']);
        $this->agreesTo($id, $this->closer($id, Permissions::LEGAL_REVIEW_CLOSING));
        $this->callAs($this->clerk, 'POST', self::URL."/{$id}/approval")->assertCreated();
        $this->agreesTo($id, $this->closer($id, Permissions::LEGAL_APPROVE_CLOSING));

        $period = ClosingPeriod::query()->withoutGlobalScopes()->findOrFail($id);
        $this->assertSame([null, (int) $this->entity->id, 'approved'], [$period->company_id, (int) $period->legal_entity_id, $period->status]);

        // Nobody has to say it a second time. A close signed before that was part of it says nothing of it.
        $complete = fn (): string => $this->callAs($this->bookPerson(Permissions::BOOKS_REVIEW, $this->entity), 'GET', self::bookAt($this->entity, 'completeness/2026-05'))->assertOk()->json('data.state');
        $this->assertSame('approved', $complete());
        DB::table('legal_book_earlier_closes')->insert(['closing_period_id' => $id, 'last_approval_id' => DB::table('approvals')->max('id')]);
        $this->assertSame('reconciled', $complete());
        DB::table('legal_book_earlier_closes')->delete();

        // Not a new entry, and not one that undoes what was signed for.
        $undo = "/api/v1/legal/entities/{$this->entity->id}/books/entries/{$sale}/reverse";
        $this->book(['entry_date' => '2026-05-20', 'amount' => '9'])->assertUnprocessable()->assertJsonPath('problems', ['that_period_is_closed:entry_date']);
        $this->callAs($this->clerk, 'POST', $undo, ['reason' => 'It was never paid', 'entry_date' => '2026-05-31'])
            ->assertUnprocessable()->assertJsonPath('problems', ['that_period_is_closed:entry_date']);
        $this->assertSame(1, LegalAccountingImport::query()->withoutGlobalScopes()->count());
        $this->counted($this->callAs($this->clerk, 'POST', $undo, ['reason' => 'It was never paid', 'entry_date' => '2026-06-01']), $this->clerk);

        $this->reopenPeriod($this->clerk, $id, 'A bill came late');
        $this->book(['entry_date' => '2026-05-20', 'amount' => '9'])->assertCreated();
    }

    /** Both had looked before either said yes. An entry of the twentieth comes in while the month is being signed. */
    #[Test]
    public function what_comes_into_the_books_while_a_month_is_being_signed_is_not_signed_for_unseen(): void
    {
        $this->counted($this->book(), $this->clerk);
        $this->agreesWithItsPapers($this->entity, '2026-05', 'Bank', '1250.50', 'AED');
        $id = $this->readiedPeriod($this->clerk, $this->entity, ClosingScope::MONTH, '2026-05-15');
        $this->callAs($this->clerk, 'POST', self::URL."/{$id}/review")->assertCreated();
        $this->agreesTo($id, $this->closer($id, Permissions::LEGAL_REVIEW_CLOSING));
        $this->callAs($this->clerk, 'POST', self::URL."/{$id}/approval")->assertCreated();
        $approver = $this->closer($id, Permissions::LEGAL_APPROVE_CLOSING);
        $held = [];
        DB::listen(static function ($query) use (&$held): void {
            if (preg_match('/from "(legal_entities|legal_closing_periods)".* for (share|update)/', $query->sql, $lock) === 1) {
                $held[] = [$lock[1], $lock[2]];
            }
        });

        $this->meanwhile(fn () => $this->counted($this->book(['entry_date' => '2026-05-20', 'amount' => '9']), $this->clerk));
        $asked = $this->approvalWaitingOn($id);
        [$given, $problems] = app(LegalEntityContext::class)->runUnscoped(static fn (): array => app(ApprovalGate::class)
            ->approve((int) $asked->id, $approver, (string) $asked->payload_digest, qualification: 'Chartered accountant'));
        $this->assertSame([null, ['state_moved']], [$given, $problems]);
        $this->assertSame('in_review', ClosingPeriod::query()->withoutGlobalScopes()->findOrFail($id)->status);

        // The other order is kept by the lock: the books of the company first, so that whoever books an entry waits.
        $this->assertSame([['legal_entities', 'share'], ['legal_closing_periods', 'update']], array_slice($held, -2));
    }

    /** Whoever typed the entries made the figures. A colleague who ticks the steps does not take that from them, the owner included. */
    #[Test]
    public function whoever_entered_the_figures_neither_reviews_nor_approves_their_close(): void
    {
        $this->counted($this->book(), $this->clerk);
        $types = $this->clerk;
        $works = $this->userWithEverything();
        $this->let($works, $this->entity);
        $this->agreesWithItsPapers($this->entity, '2026-05', 'Bank', '1250.50', 'AED');
        $id = $this->readiedPeriod($works, $this->entity, ClosingScope::MONTH, '2026-05-15');

        $this->callAs($works, 'PUT', self::URL."/{$id}/reviewer", ['reviewer_id' => $types->id])
            ->assertUnprocessable()->assertJsonPath('problems', ['reviewer_entered_its_figures']);
        $this->callAs($works, 'POST', self::URL."/{$id}/review")->assertCreated();
        $this->signs($id, $types)->assertUnprocessable()->assertJsonPath('problems', ['you_entered_its_figures']);
        $this->agreesTo($id, $this->closer($id, Permissions::LEGAL_REVIEW_CLOSING));

        $this->callAs($works, 'POST', self::URL."/{$id}/approval")->assertCreated();
        $steps = collect($this->callAs($types, 'GET', self::URL."/{$id}")->assertOk()->json('data.steps'))->keyBy('step');
        $this->assertSame('you_entered_its_figures', $steps['approve']['why_not']['code']);
        $this->assertStringContainsString('third', $steps['approve']['why_not']['en']);
        $this->assertContains($types->name, array_column($steps['prepare']['done_by'], 'name'));
        $this->signs($id, $types)->assertUnprocessable()->assertJsonPath('problems', ['you_entered_its_figures']);
        $this->agreesTo($id, $this->closer($id, Permissions::LEGAL_APPROVE_CLOSING));

        // Of another month they entered nothing, so that one they may review.
        $april = ClosingPeriod::query()->withoutGlobalScopes()->findOrFail($id)->replicate()->forceFill(['period_start' => '2026-04-01', 'period_end' => '2026-04-30']);
        $this->assertSame([], ClosingDuties::whoEnteredFigures($april));
    }

    #[Test]
    public function a_month_nobody_spoke_of_holds_the_close_and_is_not_taken_for_an_empty_one(): void
    {
        $this->counted($this->book(), $this->clerk);
        $id = $this->readiedPeriod($this->clerk, $this->entity, ClosingScope::MONTH, '2026-04-15');
        $this->assertSame([['books_months_without_entries', true]], $this->holding($id));

        $this->counted($this->callAs($this->clerk, 'POST', "/api/v1/legal/entities/{$this->entity->id}/books/quiet-months", ['from' => '2026-04', 'source_note' => 'The office was closed']), $this->clerk);
        // That is somebody's word. The close waits for a paper as well, or for somebody to take it on by name.
        $this->assertSame([['books_not_known_to_be_complete', true]], $this->holding($id));
        $this->agreesWithItsPapers($this->entity, '2026-04', 'Bank', '0', 'AED');
        $this->assertSame([['books_not_known_to_be_complete', true]], $this->holding($id));
        DB::table('legal_accounting_imports')->where('kind', LegalAccountingImport::NOTHING_BOOKED)->update(['evidence_document_id' => $this->paperOf($this->entity)->id]);
        $this->assertSame([], $this->holding($id));

        // Books nobody ever wrote in are no books, and nobody signs that away.
        $this->let($this->clerk, $this->other);
        $never = $this->readiedPeriod($this->clerk, $this->other, ClosingScope::MONTH, '2026-05-15');
        $this->assertSame([[LedgerReview::NEVER_READ, false]], $this->holding($never));
    }

    #[Test]
    public function nobody_else_hears_that_there_are_books_whatever_number_their_company_has(): void
    {
        $this->counted($this->book(), $this->clerk);
        $id = $this->readiedPeriod($this->clerk, $this->entity, ClosingScope::MONTH, '2026-05-15');
        $this->callAs($this->clerk, 'POST', self::URL."/{$id}/review")->assertCreated();

        // Every permission, another company, and the company on Odoo that has the number of this one.
        $stranger = $this->userWithEverything([$this->companyNumbered((int) $this->entity->id)->id]);
        $this->let($stranger, $this->other);

        $this->callAs($stranger, 'GET', self::URL."/{$id}")->assertNotFound();
        $this->assertSame([], $this->callAs($stranger, 'GET', self::URL.'?companies=all&entities=all')->assertOk()->json('data.periods'));
        $this->callAs($stranger, 'PUT', self::URL."/{$id}/checklist/bank_and_cash_reconciled")->assertNotFound();
        $this->signs($id, $stranger)->assertNotFound();
        $this->opens($stranger, ['legal_entity_id' => $this->entity->id])->assertUnprocessable()->assertJsonPath('problems', ['unknown:company']);

        // And of those who do hold it, only whoever was given the work.
        $reader = $this->granted([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], $this->entity);
        $this->opens($reader, ['legal_entity_id' => $this->entity->id])->assertForbidden()->assertJsonPath('problems', ['not_a_preparer']);
        $this->assertSame(1, ClosingPeriod::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function books_that_are_on_odoo_are_closed_over_their_company_and_over_nothing_else(): void
    {
        $this->counted($this->book(), $this->clerk);
        $before = $this->openedPeriod($this->clerk, $this->entity, ClosingScope::MONTH, '2026-05-15');
        $company = $this->companyNumbered(900_001);
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->clerk->id, 'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $this->entity->id);

        $this->opens($this->clerk, ['legal_entity_id' => $this->entity->id])->assertUnprocessable()->assertJsonPath('problems', ['books_are_on_odoo']);
        $this->opens($this->clerk, ['legal_entity_id' => $this->entity->id, 'company_id' => $company->id])->assertUnprocessable()->assertJsonPath('error', 'validation_failed');

        // What was begun before stays to be read by whoever holds the entity.
        $this->callAs($this->clerk, 'GET', self::URL."/{$before}")->assertOk();
    }

    /** @param  array<string, mixed>  $said */
    private function book(array $said = []): TestResponse
    {
        return $this->callAs($this->clerk, 'POST', "/api/v1/legal/entities/{$this->entity->id}/books/entries", $said + self::SALE + [
            'evidence_document_id' => $this->paperOf($this->entity, 'bank_document', 'Example statement')->id,
        ]);
    }

    /** @param  array<string, int>  $whose */
    private function opens(User $by, array $whose): TestResponse
    {
        return $this->callAs($by, 'POST', self::URL, $whose + ['scope' => ClosingScope::MONTH, 'as_of' => '2026-03-15']);
    }

    private function signs(int $period, User $by): TestResponse
    {
        $waiting = $this->approvalWaitingOn($period);

        return $this->callAs($by, 'POST', "/api/v1/legal/approvals/{$waiting->id}/approval", ['seen_digest' => $waiting->payload_digest, 'qualification' => 'Chartered accountant']);
    }

    /** @return list<array{0: string, 1: bool}> why it cannot be closed yet, and whether two approvers may accept that */
    private function holding(int $period): array
    {
        return array_map(
            static fn (array $one): array => [$one['reason'], $one['may_be_accepted']],
            $this->callAs($this->clerk, 'GET', self::URL."/{$period}")->assertOk()->json('data.readiness.holding_the_close'),
        );
    }

    private function companyNumbered(int $id): Company
    {
        return Company::query()->find($id) ?? tap(new Company, fn (Company $company): bool => $company->forceFill([
            'id' => $id, 'odoo_connection_id' => $this->connection->id, 'odoo_id' => 90 + $id % 7, 'name' => 'Third Company',
            'currency_code' => 'AED', 'country_code' => 'AE', 'is_active' => true, 'sequence' => 3,
        ])->save());
    }
}
