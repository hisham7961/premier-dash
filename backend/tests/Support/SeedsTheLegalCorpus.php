<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Attachments\Quoted;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilitySwitches;
use App\Domain\Legal\Documents\Reading\Clause;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\SaleAttribute;
use App\Domain\Legal\Tax\TaxLiabilityEvents;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Legal\Tax\TaxSettlements;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalDocumentFinding;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\OdooConnection;
use App\Models\User;

/**
 * The invented world the legal cases of the corpus are about, written down in {@see LegalEvaluationCases}.
 *
 * Three places that are on no map, four companies in an Odoo account of their own, and what is on
 * record about them. The account is a second one so that no product, customer or sale of it can be
 * counted into an answer about the first two companies.
 *
 * The rules go through the two people and the reviewed source every rule goes through, and so do the
 * liability, its payment and the register that is turned off. What is written to a table directly is
 * what the cases read and do not examine the making of: a duty, a paper, the clauses found in it.
 */
trait SeedsTheLegalCorpus
{
    use BuildsASale, SupersedesAnApprovedRule;

    /** @var array<string, Company> the companies by the name a case's reader has */
    private array $legalBooks = [];

    /** @var array<string, LegalEntity> */
    private array $legalPersons = [];

    private ?OdooConnection $legalAccount = null;

    private function seedTheLegalCorpus(): void
    {
        [$xa, $xb, $xc] = array_map(static fn (string $code): Jurisdiction => Jurisdiction::query()->create([
            'code' => $code, 'level' => 'country', 'country_code' => $code, 'name' => 'Country '.$code, 'name_ar' => 'الدولة '.$code,
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]), ['XA', 'XB', 'XC']);

        // The law first: nobody is in any of these places yet, so nothing is worked out for anybody.
        $return = $this->theLawOfXa($xa);
        $this->contestedBy(
            $this->approvedRule($xc, RuleOutcome::RATE, ['rate' => '8', 'unit' => 'percent'], key: 'vat.standard', packCode: 'XC.vat'),
            ['rate' => '9', 'unit' => 'percent'],
        );

        $this->legalAccount = OdooConnection::query()->create([
            'name' => 'Invented account', 'base_url' => 'https://invented.odoo.example', 'provider' => 'mock', 'is_active' => true,
            'timeout_seconds' => 30, 'max_concurrency' => 2, 'max_retries' => 1, 'page_size' => 100,
            'circuit_state' => 'closed', 'consecutive_failures' => 0, 'health_state' => 'unknown',
        ]);

        foreach (['law' => $xa, 'law_elsewhere' => $xb, 'law_disputed' => $xc, 'law_resting' => $xa] as $who => $place) {
            $this->aLegalPerson($who, $place);
        }

        $this->theBooks();
        $this->theDuties($this->legalPersons['law'], $xa, $return);
        $this->thePapers();
        $this->theRisks($this->legalPersons['law'], $xa, $return);
        $this->theLiabilityWhoseRegisterIsOff($this->legalPersons['law_resting'], $xa);
    }

    /** What is approved for XA. Comes back with the rule that asks for the return, which two duties rest on. */
    private function theLawOfXa(Jurisdiction $xa): LegalRuleVersion
    {
        // Packs of their own, so that replacing the one with the rate leaves the other two standing.
        $five = $this->approvedRule($xa, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent'], key: 'vat.standard', packCode: 'XA.vat');
        $this->supersedeApprovedRule($five, ['rate' => '7', 'unit' => 'percent'], '2026.07', '2026.07.1', '2026-07-01');

        $this->approvedRule(
            $xa, RuleOutcome::EXEMPTION, ['scope' => 'Invented relief', 'full' => true, 'treatment' => TaxRelief::ZERO_RATED],
            key: 'vat.relief', packCode: 'XA.reliefs', topic: 'sector_specific',
            expression: ['compare' => ['input' => 'goods', 'op' => '=', 'value' => LegalEvaluationCases::RELIEVED]],
            inputs: ['goods' => [
                'type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_SALE, 'sale_key' => SaleAttribute::PRODUCT_CATEGORY,
            ]],
        );

        return $this->approvedRule(
            $xa, RuleOutcome::FILING_REQUIREMENT, ['form' => 'X-1', 'frequency' => 'quarter'],
            key: 'statement.quarterly', packCode: 'XA.filings', topic: 'governance_and_filings',
        );
    }

    /** One company of the invented account and the legal person that keeps its books there. */
    private function aLegalPerson(string $who, Jurisdiction $place): void
    {
        $number = count($this->legalBooks) + 1;

        /** @var Company $company */
        $company = Company::withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->legalAccount->id, 'odoo_id' => $number, 'name' => 'Invented Company '.$number,
            'currency_code' => 'KWD', 'country_code' => 'KW', 'is_active' => true, 'sequence' => 10 + $number,
        ]);

        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Invented Trading '.$number, 'name_ar' => 'التجارة المفترضة '.$number, 'country_code' => $place->code,
            'jurisdiction_id' => $place->id, 'functional_currency' => 'KWD', 'status' => 'active',
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->ruleCurator()->id, 'verified_at' => now(),
        ]);

        $this->legalBooks[$who] = $company;
        $this->legalPersons[$who] = $entity->refresh();
    }

    /** Every sale has a category: with none recorded, the relief could not be decided and neither could the tax. */
    private function theBooks(): void
    {
        $account = (int) $this->legalAccount->id;
        $taxed = $this->aProduct($account, LegalEvaluationCases::TAXED);
        $relieved = $this->aProduct($account, LegalEvaluationCases::RELIEVED);
        $sold = fn (string $who, string $on, string $net, ?string $tax, int $goods, string $kind = 'out_invoice'): int => $this->aSale(
            $account, (int) $this->legalBooks[$who]->id, $kind, $net, $tax, sign: $kind === 'out_refund' ? -1 : 1, date: $on, on: ['product' => $goods],
        );

        $sold('law', '2026-06-10', '400.000', '20.000', $taxed);
        $sold('law', '2026-08-10', '1000.000', '50.000', $taxed);
        $sold('law', '2026-08-20', '200.000', '10.000', $taxed, 'out_refund');
        $sold('law', '2026-09-05', '300.000', null, $relieved);
        $sold('law_elsewhere', '2026-08-10', '600.000', '30.000', $taxed);
        $sold('law_disputed', '2026-08-10', '500.000', '50.000', $taxed);
    }

    private function theDuties(LegalEntity $entity, Jurisdiction $xa, LegalRuleVersion $return): void
    {
        $today = BusinessTime::today();
        $duty = static fn (array $of): array => [
            'legal_entity_id' => $entity->id, 'jurisdiction_id' => $xa->id, 'trigger_key' => '', 'recurrence' => 'periodic', 'origin' => 'derived',
            'applicability_reason' => ['trace' => [], 'missing' => [], 'refused' => [], 'unused' => [], 'gaps' => [], 'deadline' => null],
            'determined_at' => now(), 'lifecycle_state' => LegalObligation::DRAFT, ...$of,
        ];

        foreach (['2026-Q3' => $today->subDays(LegalEvaluationCases::DAYS_LATE), '2026-Q4' => $today->addDays(LegalEvaluationCases::DAYS_LEFT)] as $period => $due) {
            LegalObligation::query()->withoutLegalEntityScope()->create($duty([
                'obligation_key' => 'governance_and_filings:statement.quarterly', 'topic' => 'governance_and_filings', 'period_key' => $period,
                'legal_rule_id' => $return->legal_rule_id, 'applicability' => 'yes', 'determined_rule_version_id' => $return->id,
                'compliance_status' => LegalObligation::PENDING,
                'due_on' => $due->toDateString(), 'due_rule_version_id' => $return->id, 'due_timezone' => BusinessTime::zone(),
            ]));
        }

        // Nobody could tell whether this one applies, so it has no day and nothing may be said of it.
        LegalObligation::query()->withoutLegalEntityScope()->create($duty([
            'obligation_key' => 'licensing:trade.permit', 'topic' => 'licensing', 'period_key' => '2026', 'origin' => 'manual',
            'manual_provenance' => 'An invented note', 'applicability' => 'unknown', 'compliance_status' => LegalObligation::UNKNOWN,
        ]));

        foreach ([
            ['kind' => 'vat', 'tax_domain' => TaxType::VAT, 'number' => LegalEvaluationCases::TAX_NUMBER, 'effective_from' => '2026-01-01', 'effective_to' => null],
            ['kind' => 'commercial_licence', 'number' => LegalEvaluationCases::LICENCE_NUMBER, 'effective_from' => '2025-01-01', 'effective_to' => $today->subDays(LegalEvaluationCases::DAYS_LATE)->toDateString()],
        ] as $registration) {
            LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $entity->id, 'jurisdiction_id' => $xa->id, 'status' => 'active', ...$registration,
            ]);
        }

        LegalEntityEstablishment::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'jurisdiction_id' => $xa->id, 'kind' => 'branch', 'name' => LegalEvaluationCases::BRANCH, 'opened_on' => '2025-03-01',
        ]);
    }

    private function thePapers(): void
    {
        [$contract, $reading] = $this->aPaper(LegalEvaluationCases::CONTRACT, 'law', 'contract', LegalEvaluationCases::WORDS_OF_THE_CONTRACT);

        foreach ([
            [Clause::AUTO_RENEWAL, 2, 52, '5.2', 60],
            [Clause::PENALTY, 4, 118, '11.3', null],
            [Clause::UNLIMITED_LIABILITY, 5, 140, '13.1', null],
        ] as [$clause, $page, $line, $section, $days]) {
            LegalDocumentFinding::query()->create([
                'legal_entity_id' => $contract->legal_entity_id, 'legal_document_id' => $contract->id, 'legal_document_extraction_id' => $reading->id,
                'clause' => $clause, 'found' => true, 'quote' => 'Invented words of a clause.', 'cited_page' => $page, 'cited_line' => $line,
                'cited_section' => $section, 'stated_days' => $days, 'method' => 'fixture', 'method_version' => '1', 'review_state' => LegalDocumentFinding::PROPOSED,
            ]);
        }

        $this->aPaper(LegalEvaluationCases::LETTER, 'law', 'government_correspondence', LegalEvaluationCases::WORDS_OF_THE_LETTER);
        $this->aPaper(LegalEvaluationCases::SOMEBODY_ELSES_CONTRACT, 'law_elsewhere', 'contract', LegalEvaluationCases::WORDS_OF_THE_OTHER_CONTRACT);
    }

    /**
     * A paper with the number a case names, filed under its kind by a person, and read.
     *
     * @return array{0: LegalDocument, 1: LegalDocumentExtraction}
     */
    private function aPaper(int $id, string $who, string $kind, string $words): array
    {
        $paper = new LegalDocument;
        $paper->forceFill([
            'id' => $id, 'legal_entity_id' => $this->legalPersons[$who]->id, 'classification' => $kind,
            'title' => 'Invented paper '.$id, 'title_ar' => 'مستند مفترض '.$id,
        ])->save();

        $reading = LegalDocumentExtraction::query()->create([
            'legal_entity_id' => $paper->legal_entity_id, 'legal_document_id' => $paper->id, 'version' => 1, 'state' => 'extracted',
            'reader' => 'fixture', 'reader_version' => '1', 'pages' => 6, 'paged' => true, 'characters' => mb_strlen($words), 'text' => $words,
            'text_sha256' => hash('sha256', $words), 'source_sha256' => hash('sha256', 'file of '.$words), 'flags' => Quoted::scan($words), 'read_at' => now(),
        ]);

        return [$paper, $reading];
    }

    /** Two penalties that may come and one an authority imposed, in a register this person may write to. */
    private function theRisks(LegalEntity $entity, Jurisdiction $xa, LegalRuleVersion $return): void
    {
        $by = $this->actingInTheLegalCorpus('law');

        foreach ([
            ['90.000', RiskVocabulary::ESTIMATED_FROM_A_RULE, RiskVocabulary::HIGH],
            ['30.000', RiskVocabulary::ASSUMED, RiskVocabulary::MEDIUM],
            ['15.000', RiskVocabulary::IMPOSED, RiskVocabulary::LOW],
        ] as [$amount, $basis, $severity]) {
            [, $problems] = app(RiskRegister::class)->record([
                'legal_entity_id' => (int) $entity->id, 'jurisdiction_id' => (int) $xa->id, 'legal_rule_version_id' => (int) $return->id,
                'title' => 'An invented risk of '.$amount, 'title_ar' => 'مخاطرة مفترضة بمبلغ '.$amount,
                'description' => 'Invented for the corpus.', 'description_ar' => 'وُضعت لغرض الاختبار.',
                'severity' => $severity, 'likelihood' => RiskVocabulary::LIKELY, 'provenance' => 'observed',
                'detected_on' => BusinessTime::today()->toDateString(),
                'penalty_amount' => $amount, 'penalty_currency' => 'KWD', 'penalty_basis' => $basis,
            ], $by);

            $this->assertNoProblems($problems, 'risk');
        }
    }

    /**
     * An assessment of 120.000 a second person agreed to, 45.000 of it paid with a receipt on file, and the
     * register turned off afterwards.
     */
    private function theLiabilityWhoseRegisterIsOff(LegalEntity $entity, Jurisdiction $xa): void
    {
        [$letter] = $this->aPaper(LegalEvaluationCases::ASSESSMENT, 'law_resting', 'government_correspondence', LegalEvaluationCases::WORDS_OF_THE_ASSESSMENT);
        $by = $this->actingInTheLegalCorpus('law_resting');
        $about = [
            'company_id' => (int) $this->legalBooks['law_resting']->id, 'jurisdiction_id' => (int) $xa->id, 'tax' => TaxType::VAT,
            'period_from' => '2026-04-01', 'period_to' => '2026-06-30', 'currency' => 'KWD',
        ];

        [$event, $problems] = app(TaxLiabilityEvents::class)->record($entity, $about + [
            'kind' => 'assessed', 'amount' => '120.000', 'happened_on' => '2026-08-05', 'due_on' => '2026-09-01',
            'reason' => 'The invented authority assessed it.', 'document_id' => (int) $letter->id,
        ], $by);
        $this->assertNoProblems($problems, 'assessment');

        $second = $this->actingInTheLegalCorpus('law_resting');
        $asked = Approval::query()->findOrFail($event->approval_id);
        [, $problems] = app(ApprovalGate::class)->approve((int) $asked->id, $second, (string) $asked->payload_digest, null, 'Invented adviser');
        $this->assertNoProblems($problems, 'approval of the assessment');

        // A payment without one is kept and shown, and lowers nothing.
        [$receipt] = $this->aPaper(LegalEvaluationCases::RECEIPT, 'law_resting', 'government_correspondence', LegalEvaluationCases::WORDS_OF_THE_RECEIPT);
        $this->inTheLegalCorpusAs($by, 'law_resting');
        [, $problems] = app(TaxSettlements::class)->recordPayment($entity, $about + [
            'amount' => '45.000', 'paid_on' => '2026-09-10', 'reference' => 'XA-PAID-1', 'document_id' => (int) $receipt->id,
        ], $by);
        $this->assertNoProblems($problems, 'payment');

        $this->assertNoProblems(app(CapabilitySwitches::class)->decide(
            CapabilityRegister::TAX_LEDGER, false, $by, (int) $entity->id, null, 'The invented registration was given up.',
        ), 'turning the register off');
    }

    /** Somebody new who holds everything about one of these companies, with their scope in place. */
    private function actingInTheLegalCorpus(string $who): User
    {
        return $this->inTheLegalCorpusAs($this->userWithEverything([(int) $this->legalBooks[$who]->id]), $who);
    }

    private function inTheLegalCorpusAs(User $user, string $who): User
    {
        $this->actingAs($user);
        app(CompanyContext::class)->resolve($user, [(int) $this->legalBooks[$who]->id]);
        app(LegalEntityContext::class)->resolve($user);

        return $user;
    }
}
