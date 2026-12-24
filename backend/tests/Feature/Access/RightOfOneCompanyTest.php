<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\CompanyAuthorityDesk;
use App\Domain\Access\Permissions as P;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\LegalTaxRefundStep;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ClosesBooks;
use Tests\Support\KeepsBooksByHand;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/**
 * A right given for one company, tried in every way somebody could try to use it for another.
 *
 * They work for both companies and hold the rights of tax for the first alone. `TaxGrantsByCompanyTest`
 * holds that the pages of the second stay closed. Here the second is named where it is easier to
 * overlook: in what is sent under the address of the first, in a paper, in a duty, and in the two
 * selectors at once.
 */
final class RightOfOneCompanyTest extends TestCase
{
    use ClosesBooks;
    use KeepsBooksByHand;
    use LinksALegalEntity;
    use RefreshDatabase;

    /** A number that belongs to nothing. What is somebody else's has to be answered the same way. */
    private const NOBODYS = 999999;

    private const NOT_THEIRS = 'SECOND-VAT-200';

    private const REASON = 'Written in the letter of the invented authority.';

    private const RIGHTS = [
        P::TAX_VIEW_REGISTRATIONS, P::TAX_VIEW_EXPOSURE, P::TAX_PREPARE_CALCULATIONS, P::TAX_REVIEW_CALCULATIONS, P::TAX_PREPARE_RETURNS,
    ];

    private Company $first;

    private Company $second;

    private LegalEntity $firstEntity;

    private LegalEntity $secondEntity;

    private Jurisdiction $place;

    private User $owner;

    private User $person;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        $this->place = Jurisdiction::query()->create(['code' => 'XA', 'level' => 'country', 'country_code' => 'XA', 'name' => 'Example country', 'name_ar' => 'بلد تجريبي']);
        $this->firstEntity = $this->legalEntity($this->first, ['jurisdiction_id' => $this->place->id]);
        $this->secondEntity = $this->legalEntity($this->second, ['jurisdiction_id' => $this->place->id]);
        DB::table('legal_entity_registrations')->insert([
            'legal_entity_id' => $this->secondEntity->id, 'kind' => 'vat', 'number' => self::NOT_THEIRS, 'status' => 'active', 'provenance' => 'asserted',
            'effective_to' => '2027-06-30', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->owner = $this->userWith([], isOwner: true);
        $this->person = $this->worksFor($this->first, $this->second);
        $this->give($this->person, $this->first);
    }

    // ------------------------------------------------------------------ in what is sent

    #[Test]
    public function books_named_in_what_is_sent_are_those_of_the_entity_in_the_address(): void
    {
        foreach ($this->entries() as $register => $sent) {
            $answers = array_map(
                fn (int $company): TestResponse => $this->ask('POST', $this->at($this->firstEntity, $register), ['company_id' => $company] + $sent)
                    ->assertUnprocessable()->assertJsonPath('problems', ['not_these_books']),
                [(int) $this->second->id, self::NOBODYS],
            );

            self::assertSame($answers[1]->json(), $answers[0]->json(), "{$register} says that there is such a company");
            self::assertSame(0, DB::table(self::tableOf($register))->count(), $register);
        }

        $working = ['kind' => 'vat_return', 'from' => '2026-11-01', 'to' => '2026-11-30'];

        foreach ([(int) $this->second->id, self::NOBODYS] as $company) {
            $this->ask('POST', $this->at($this->firstEntity, 'tax-workings'), ['company_id' => $company] + $working)->assertNotFound();
            $this->ask('GET', $this->at($this->firstEntity, 'tax-withheld-abroad').'&from=2026-11-01&to=2026-11-30&company_id='.$company)->assertNotFound();
            $this->ask('POST', $this->at($this->firstEntity, 'tax-withheld-abroad'), ['company_id' => $company, 'country' => 'YY', 'documents' => [1]])->assertNotFound();
        }
    }

    #[Test]
    public function a_paper_of_another_entity_is_not_put_beside_this_ones_tax(): void
    {
        $theirs = (int) $this->paperOf($this->secondEntity)->id;
        $entries = $this->entries();

        foreach (['tax-payments', 'tax-liability-events'] as $register) {
            $answers = array_map(
                fn (int $paper): TestResponse => $this->ask('POST', $this->at($this->firstEntity, $register), ['company_id' => $this->first->id, 'document_id' => $paper] + $entries[$register])
                    ->assertUnprocessable()->assertJsonPath('problems', ['unknown_paper']),
                [$theirs, self::NOBODYS],
            );

            self::assertSame($answers[1]->json(), $answers[0]->json(), $register);
        }

        // A credit is refused for each thing that is wrong with it, and names the paper by its field.
        foreach ([$theirs, self::NOBODYS] as $paper) {
            $this->ask('POST', $this->at($this->firstEntity, 'tax-credits'), [
                'jurisdiction_id' => $this->place->id, 'tax_type' => TaxType::CORPORATE_INCOME, 'period_from' => '2026-11-01', 'period_to' => '2026-11-30',
                'amount' => '10.00', 'currency_code' => 'KWD', 'eligibility' => 'eligible', 'eligibility_basis' => self::REASON, 'eligibility_basis_ar' => 'مكتوب في خطاب الهيئة المختلقة.',
                'document_id' => $paper,
            ])->assertUnprocessable()->assertJsonPath('problems', ['unknown:document_id']);
        }

        $paid = $this->ask('POST', $this->at($this->firstEntity, 'tax-payments'), ['company_id' => $this->first->id] + $entries['tax-payments'])->assertCreated()->json('data.id');

        foreach ([$theirs, self::NOBODYS] as $paper) {
            $this->ask('POST', "legal/tax-payments/{$paid}/document", ['document_id' => $paper])->assertUnprocessable()->assertJsonPath('problems', ['unknown_paper']);
        }

        self::assertNull(DB::table('legal_tax_payments')->where('id', $paid)->value('document_id'));
    }

    #[Test]
    public function a_return_is_begun_for_no_duty_but_one_of_the_company_the_right_was_given_for(): void
    {
        $authority = (int) LegalAuthority::query()->create([
            'jurisdiction_id' => $this->place->id, 'code' => 'FTA', 'kind' => 'tax', 'name' => 'Fixture Tax Authority', 'name_ar' => 'هيئة الضرائب التجريبية',
        ])->id;
        $begin = fn (int $duty, string $companies, array $with = []): TestResponse => $this->ask(
            'POST', 'legal/filings?companies='.$companies, ['legal_obligation_id' => $duty, 'authority_id' => $authority] + $with,
        );
        [$hers, $theirs] = [$this->dutyOf($this->firstEntity), $this->dutyOf($this->secondEntity)];

        // The right is asked for of everything in view, so nobody widens the view to reach the other duty.
        $begin($theirs, 'all')->assertForbidden();
        $begin($theirs, (string) $this->second->id)->assertForbidden();

        $narrow = (string) $this->first->id;
        $told = $begin($theirs, $narrow)->assertUnprocessable()->assertJsonPath('problems', ['unknown:obligation']);
        self::assertSame($begin(self::NOBODYS, $narrow)->assertUnprocessable()->json(), $told->json());

        // Their own duty, with the other company's books beside it.
        self::assertContains('unknown:company', $begin($hers, $narrow, ['company_id' => $this->second->id])->assertUnprocessable()->json('problems'));
        self::assertSame(0, DB::table('legal_filings')->count());
        $begin($hers, $narrow)->assertCreated();
    }

    // ------------------------------------------------------------------ in the address and the selectors

    /** Choosing the company one holds the right for does not turn the record of another into one of its own. */
    #[Test]
    public function a_record_of_the_other_company_stays_closed_whichever_companies_are_chosen(): void
    {
        $kept = [];

        foreach ($this->entries('AED') as $register => $sent) {
            if ($register !== 'tax-book-entries') {
                $kept[$register] = (int) $this->callAs($this->owner, 'POST', '/api/v1/'.$this->at($this->secondEntity, $register), ['company_id' => $this->second->id] + $sent)
                    ->assertCreated()->json('data.id');
            }
        }

        $before = $this->everythingIn(array_keys($kept));
        $outside = $this->worksFor($this->first);
        $this->give($outside, $this->first);

        foreach ($kept as $register => $id) {
            [$verb, $after, $sent] = self::toChange($register);

            foreach ([(string) $this->first->id, (string) $this->second->id, 'all', $this->first->id.'&entities='.$this->firstEntity->id] as $chosen) {
                // Out of view it is not there, and in view it is closed.
                self::assertContains($this->ask($verb, "legal/{$register}/{$id}{$after}?companies={$chosen}", $sent)->getStatusCode(), [403, 404], "{$register} with {$chosen}");
            }

            // To somebody who does not work for the second company there is no such record at all.
            $theirs = $this->callAs($outside, $verb, "/api/v1/legal/{$register}/{$id}{$after}", $sent)->assertNotFound();
            $nobodys = $this->callAs($outside, $verb, '/api/v1/legal/'.$register.'/'.self::NOBODYS.$after, $sent)->assertNotFound();
            self::assertSame($nobodys->json('message'), $theirs->json('message'), $register);
        }

        self::assertSame($before, $this->everythingIn(array_keys($kept)));
    }

    /** One selector says whose books are read and the other whose papers. Neither lends its right to the other. */
    #[Test]
    public function the_two_selectors_are_not_played_against_each_other(): void
    {
        $entity = 'legal/entities/'.$this->secondEntity->id;

        foreach ([
            'companies='.$this->first->id.'&entities='.$this->secondEntity->id,
            'companies='.$this->first->id.'&entities='.$this->firstEntity->id,
            'companies='.$this->first->id.'&entities=all',
            'companies=all&entities='.$this->firstEntity->id,
        ] as $chosen) {
            foreach (['reports/legal_licences', $entity, $entity.'/registrations', $entity.'/tax-registrations'] as $address) {
                self::assertStringNotContainsString(self::NOT_THEIRS, (string) $this->ask('GET', $address.'?'.$chosen)->getContent(), "{$address} with {$chosen}");
            }

            self::assertContains($this->ask('GET', $entity.'/tax-provisions?'.$chosen)->getStatusCode(), [403, 404], $chosen);
        }

        $this->give($this->person, $this->second, [P::TAX_VIEW_REGISTRATIONS]);
        self::assertStringContainsString(self::NOT_THEIRS, (string) $this->ask('GET', 'reports/legal_licences?companies=all')->getContent());
    }

    // ------------------------------------------------------------------ in what waits to be decided

    #[Test]
    public function what_is_asked_for_one_company_is_not_agreed_to_with_the_right_for_another(): void
    {
        $asked = $this->callAs($this->owner, 'POST', '/api/v1/'.$this->at($this->secondEntity, 'tax-liability-events'), [
            ...$this->entries('AED')['tax-liability-events'], 'company_id' => $this->second->id, 'kind' => LegalTaxLiabilityEvent::ASSESSED,
            'document_id' => $this->paperOf($this->secondEntity)->id,
        ])->assertCreated();
        $waits = fn (): Approval => Approval::query()->withoutGlobalScopes()->findOrFail($asked->json('data.approval.id'));
        $agree = fn (string $companies): TestResponse => $this->ask('POST', 'legal/approvals/'.$waits()->id.'/approval?companies='.$companies, [
            'seen_digest' => $waits()->payload_digest, 'qualification' => 'Tax agent',
        ]);

        foreach (['all', (string) $this->first->id, (string) $this->second->id] as $companies) {
            self::assertContains($agree($companies)->getStatusCode(), [403, 404], $companies);
        }

        self::assertSame([Approval::PENDING, null], [$waits()->status, $waits()->decided_by]);

        // The same person with the right for that company, once. A second yes changes nothing.
        $this->give($this->person, $this->second, [P::TAX_REVIEW_CALCULATIONS, P::TAX_VIEW_EXPOSURE]);
        $agree('all')->assertOk();
        $agree('all')->assertUnprocessable();
        self::assertSame($this->person->id, $waits()->decided_by);
    }

    // ------------------------------------------------------------------ in books no company stands behind

    /**
     * An entity that is not on Odoo keeps its own books. No company is behind them, so a right that was
     * given for a company is held nowhere in them, whatever else its holder may open there.
     */
    #[Test]
    public function what_was_given_for_a_company_opens_nothing_in_the_own_books_of_an_entity_without_one(): void
    {
        $own = $this->legalEntity(null, ['jurisdiction_id' => $this->place->id, 'functional_currency' => 'KWD', 'formation_date' => '2026-11-01']);
        UserLegalEntityAccess::query()->create(['user_id' => $this->person->id, 'legal_entity_id' => $own->id, 'granted_by' => $this->owner->id]);
        $this->give($this->person, $this->first, [P::LEGAL_PREPARE_CLOSING, P::LEGAL_REVIEW_CLOSING]);
        $this->ask('GET', 'legal/entities/'.$own->id)->assertOk();

        foreach ($this->entries() as $register => $sent) {
            $this->ask('POST', $this->at($own, $register), $sent)->assertForbidden();

            if ($register !== 'tax-book-entries') {
                $kept = (int) $this->callAs($this->owner, 'POST', '/api/v1/'.$this->at($own, $register), $sent)->assertCreated()->json('data.id');
                [$verb, $after, $body] = self::toChange($register);
                $this->ask($verb, "legal/{$register}/{$kept}{$after}", $body)->assertForbidden();
            }
        }

        $this->ask('GET', $this->at($own, 'tax-settlements').'&from=2026-11-01&to=2026-11-30')->assertForbidden();

        // The close of a month, from its beginning to its review.
        $month = ['scope' => ClosingScope::MONTH, 'as_of' => '2026-11-15'];
        $this->ask('POST', 'legal/closing/periods', ['legal_entity_id' => $own->id] + $month)->assertForbidden()->assertJsonPath('problems', ['not_a_preparer']);
        $this->counted($this->callAs($this->owner, 'POST', "/api/v1/legal/entities/{$own->id}/books/entries", [
            'entry_date' => '2026-11-03', 'amount' => '1250.50', 'description' => 'Consulting', 'debit_name' => 'Bank', 'debit_type' => 'asset',
            'credit_name' => 'Fees', 'credit_type' => 'income', 'credit_code' => '4000', 'evidence_document_id' => $this->paperOf($own)->id,
        ]), $this->owner);
        $period = $this->readiedPeriod($this->owner, $own, ClosingScope::MONTH, '2026-11-15');
        $this->ask('POST', "legal/closing/periods/{$period}/review")->assertForbidden();
        $this->callAs($this->owner, 'POST', "/api/v1/legal/closing/periods/{$period}/review")->assertCreated();
        $waiting = $this->approvalWaitingOn($period);

        foreach (["legal/closing/periods/{$period}/review/decision" => ['decision' => 'approve'], "legal/approvals/{$waiting->id}/approval" => []] as $address => $said) {
            $this->ask('POST', $address, $said + ['seen_digest' => $waiting->payload_digest, 'qualification' => 'Accountant'])
                ->assertForbidden()->assertJsonPath('problems', ['not_permitted']);
        }

        self::assertSame(Approval::PENDING, $waiting->fresh()?->status);

        // At the company it was given for, the same right opens the same door.
        $this->ask('POST', 'legal/closing/periods', ['company_id' => $this->first->id] + $month)->assertCreated();
        $this->ask('GET', 'legal/closing/periods?companies=all')->assertOk()
            ->assertJsonPath('meta.may_open_for', [(int) $this->first->id])->assertJsonPath('meta.may_open_own_books_of', []);
    }

    // ------------------------------------------------------------------ helpers

    /**
     * What each register of tax takes, without the books it is for.
     *
     * @return array<string, array<string, mixed>>
     */
    private function entries(string $currency = 'KWD'): array
    {
        $november = ['jurisdiction_id' => $this->place->id, 'tax' => TaxType::VAT, 'period_from' => '2026-11-01', 'period_to' => '2026-11-30'];
        $amount = ['amount' => '10.00', 'currency' => $currency];

        return [
            'tax-payments' => [...$november, ...$amount, 'paid_on' => '2026-12-08', 'reference' => 'FIX-1'],
            'tax-refund-claims' => [...$november, ...$amount, 'basis' => self::REASON],
            'tax-liability-events' => [...$november, ...$amount, 'kind' => LegalTaxLiabilityEvent::PENALTY, 'happened_on' => '2026-12-08', 'reason' => self::REASON],
            'tax-book-entries' => [...$november, 'number' => 'BILL/2026/0001'],
            'tax-adjustments' => [...$november, 'direction' => 'added_back', 'name' => 'A fine', 'basis' => self::REASON],
            'tax-place-figures' => [...$november, 'measure' => 'profit', 'here' => '10.00', 'basis' => self::REASON],
        ];
    }

    /** @return array{0: string, 1: string, 2: array<string, string>} how something that is kept in it is changed */
    private static function toChange(string $register): array
    {
        return $register === 'tax-refund-claims'
            ? ['POST', '/steps', ['state' => LegalTaxRefundStep::CLAIMED, 'happened_on' => '2026-12-09']]
            : ['DELETE', '', ['reason' => 'It was written down for the wrong company.']];
    }

    private function worksFor(Company ...$companies): User
    {
        return $this->userWith([
            P::LEGAL_VIEW, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::FINANCE_VIEW, P::FINANCE_VIEW_TAX, P::REPORTS_VIEW, P::REPORTS_VIEW_COMBINED,
        ], array_map(static fn (Company $one): int => (int) $one->id, $companies));
    }

    /** @param  list<string>  $rights */
    private function give(User $to, Company $at, array $rights = self::RIGHTS): void
    {
        foreach ($rights as $right) {
            [, $problems] = app(CompanyAuthorityDesk::class)->give($this->owner, $to, $right, [(int) $at->id], 'They keep its tax', null, null);
            self::assertSame([], $problems, $right);
        }
    }

    /** @param  array<string, mixed>  $body */
    private function ask(string $verb, string $address, array $body = []): TestResponse
    {
        return $this->callAs($this->person->fresh(), $verb, '/api/v1/'.$address, $body);
    }

    private function at(LegalEntity $entity, string $register): string
    {
        return 'legal/entities/'.$entity->id.'/'.$register.'?companies=all';
    }

    private function paperOf(LegalEntity $entity): LegalDocument
    {
        return LegalDocument::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $entity->id, 'classification' => 'government_correspondence', 'title' => 'Fixture letter', 'title_ar' => 'خطاب اختباري', 'version' => 1, 'state' => 'active',
        ]);
    }

    private function dutyOf(LegalEntity $entity): int
    {
        return (int) LegalObligation::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $entity->id, 'jurisdiction_id' => $this->place->id, 'obligation_key' => 'fixture.return.'.$entity->id, 'topic' => 'value_added_tax',
            'recurrence' => 'periodic', 'period_key' => '2026-11', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'origin' => LegalObligation::MANUAL, 'manual_provenance' => 'Written for this test.', 'applicability' => 'yes',
            'compliance_status' => LegalObligation::UNKNOWN, 'lifecycle_state' => LegalObligation::DRAFT, 'determined_at' => now(),
        ])->id;
    }

    private static function tableOf(string $register): string
    {
        return 'legal_'.str_replace('-', '_', $register);
    }

    /**
     * @param  list<string>  $registers
     * @return array<string, list<array<string, mixed>>>
     */
    private function everythingIn(array $registers): array
    {
        $rows = [];

        foreach ($registers as $register) {
            $rows[$register] = DB::table(self::tableOf($register))->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all();
        }

        return $rows;
    }
}
