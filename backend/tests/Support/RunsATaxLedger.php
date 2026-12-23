<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Tax\TaxCredits;
use App\Domain\Legal\Tax\TaxPeriodResults;
use App\Domain\Legal\Tax\TaxProvisions;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalTaxCredit;
use App\Models\LegalTaxPeriodResult;
use App\Models\LegalTaxProvision;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Testing\TestResponse;

/**
 * One business, the people who run its three tax registers, and the routes they use.
 *
 * Everything here goes through HTTP, the approval included: asked for by the person who proposed,
 * decided on the approvals screen by somebody else, and only then spent. A fixture that wrote an
 * approved row would be testing a state this platform cannot reach, and would go on passing if the
 * approval were taken out of it.
 *
 * The registers are named by the path they are served on, because that is the one thing about them
 * that is the same in the route, the test and the failure message.
 */
trait RunsATaxLedger
{
    private const PROVISIONS = 'tax-provisions';

    private const CREDITS = 'tax-credits';

    private const RESULTS = 'tax-period-results';

    /** A year that is over, so that all three registers accept it whatever day the test runs. */
    private const YEAR = ['period_from' => '2025-01-01', 'period_to' => '2025-12-31'];

    private Company $company;

    private Jurisdiction $jurisdiction;

    private LegalEntity $entity;

    /** @var array<string, User> */
    private array $staff = [];

    /** @return iterable<string, array{0: string}> */
    public static function registers(): iterable
    {
        yield 'provisions' => [self::PROVISIONS];
        yield 'credits' => [self::CREDITS];
        yield 'period results' => [self::RESULTS];
    }

    /**
     * The registers in which a period is answered once.
     *
     * @return iterable<string, array{0: string}>
     */
    public static function registersWithOneAnswerPerPeriod(): iterable
    {
        yield 'provisions' => [self::PROVISIONS];
        yield 'period results' => [self::RESULTS];
    }

    private function seedATaxLedger(): void
    {
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        $this->entity = $this->anEntityOwning($this->company);
    }

    private function anEntityOwning(Company $company, string $name = 'Ledger Fixture FZ-LLC'): LegalEntity
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction->id,
            'functional_currency' => $company->currency_code,
        ]);

        $this->link($entity, $company);

        return $entity;
    }

    private function link(LegalEntity $entity, Company $company): void
    {
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([], [], true)->id,
            'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);
    }

    // ------------------------------------------------------------------ the people

    /** Somebody at this business, one user per role for the length of a test. */
    private function staff(string $role): User
    {
        return $this->staff[$role] ??= $this->userWith(match ($role) {
            'proposer' => [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE, Permissions::TAX_PREPARE_CALCULATIONS],
            'decider' => [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE, Permissions::TAX_REVIEW_CALCULATIONS],
            'reader' => [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE],
            'reader without the exposure grant' => [Permissions::LEGAL_VIEW],
            'holder of both grants' => [
                Permissions::LEGAL_VIEW,
                Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
                Permissions::TAX_VIEW_EXPOSURE,
                Permissions::TAX_PREPARE_CALCULATIONS,
                Permissions::TAX_REVIEW_CALCULATIONS,
            ],
        }, [(int) $this->company->id]);
    }

    // ------------------------------------------------------------------ the registers

    /** @return class-string<LegalTaxProvision|LegalTaxCredit|LegalTaxPeriodResult> */
    private function modelOf(string $register): string
    {
        return match ($register) {
            self::PROVISIONS => LegalTaxProvision::class,
            self::CREDITS => LegalTaxCredit::class,
            self::RESULTS => LegalTaxPeriodResult::class,
        };
    }

    private function engineOf(string $register): TaxProvisions|TaxCredits|TaxPeriodResults
    {
        return app(match ($register) {
            self::PROVISIONS => TaxProvisions::class,
            self::CREDITS => TaxCredits::class,
            self::RESULTS => TaxPeriodResults::class,
        });
    }

    private function operationOf(string $register): string
    {
        return match ($register) {
            self::PROVISIONS => ApprovalOperation::TAX_PROVISION_APPROVE,
            self::CREDITS => ApprovalOperation::TAX_CREDIT_APPROVE,
            self::RESULTS => ApprovalOperation::TAX_PERIOD_RESULT_APPROVE,
        };
    }

    private function tableOf(string $register): string
    {
        return (new ($this->modelOf($register)))->getTable();
    }

    /** The column holding the money. */
    private function figureOf(string $register): string
    {
        return $this->modelOf($register)::figureColumn();
    }

    /** What the figure rests on, in English. */
    private function basisOf(string $register): string
    {
        return $register === self::CREDITS ? 'eligibility_basis' : 'basis';
    }

    /**
     * What a revision has to say: the figure and what supports it.
     *
     * Every sentence is plainly a fixture's. A basis that read like an adviser's opinion on a real
     * law would be one copied into somebody's data one day.
     *
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private function claim(string $register, string $figure = '40000', array $with = []): array
    {
        $basis = $this->basisOf($register);

        return [
            $this->figureOf($register) => $figure,
            'currency_code' => 'KWD',
            $basis => 'The fixture adviser\'s assessment of the year, written for this test.',
            $basis.'_ar' => 'تقدير المستشار التجريبي للسنة، كُتب لهذا الاختبار.',
            ...($register === self::CREDITS ? ['eligibility' => LegalTaxCredit::ELIGIBLE] : []),
            ...$with,
        ];
    }

    /**
     * A whole proposal: the question and the claim.
     *
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private function draft(string $register, string $figure = '40000', array $with = []): array
    {
        return [
            'jurisdiction_id' => (int) $this->jurisdiction->id,
            'tax_type' => $register === self::RESULTS ? TaxType::CORPORATE_INCOME : TaxType::VAT,
            ...self::YEAR,
            ...$this->claim($register, $figure, $with),
        ];
    }

    // ------------------------------------------------------------------ the steps

    private function registerUrl(string $register, ?LegalEntity $entity = null): string
    {
        return '/api/v1/legal/entities/'.($entity ?? $this->entity)->id.'/'.$register;
    }

    private function stepUrl(string $register, int $id, string $step): string
    {
        return '/api/v1/legal/'.$register.'/'.$id.'/'.$step;
    }

    /** @param  array<string, mixed>  $with */
    private function propose(string $register, string $figure = '40000', array $with = []): int
    {
        return (int) $this->actingAs($this->staff('proposer'))
            ->postJson($this->registerUrl($register), $this->draft($register, $figure, $with))
            ->assertCreated()
            ->json('data.id');
    }

    /** @param  array<string, mixed>  $with */
    private function revise(string $register, int $id, string $figure = '55000', array $with = []): int
    {
        return (int) $this->actingAs($this->staff('proposer'))
            ->postJson($this->stepUrl($register, $id, 'supersede'), $this->claim($register, $figure, $with))
            ->assertCreated()
            ->json('data.id');
    }

    private function askForApproval(string $register, int $id): int
    {
        return (int) $this->actingAs($this->staff('proposer'))
            ->postJson($this->stepUrl($register, $id, 'approval'))
            ->assertCreated()
            ->json('data.approval_id');
    }

    /**
     * Decide the approval on the approvals screen, which is a separate act from spending it.
     *
     * With a stated qualification, because these operations ask for one: each is a judgement about
     * an unsettled tax and not a matter of having the right job title.
     */
    private function grant(int $approvalId): int
    {
        $digest = (string) Approval::query()->withoutGlobalScopes()->findOrFail($approvalId)->payload_digest;

        $this->actingAs($this->staff('decider'))
            ->postJson('/api/v1/legal/approvals/'.$approvalId.'/approval', [
                'seen_digest' => $digest,
                'qualification' => 'chartered accountant',
            ])
            ->assertOk();

        return $approvalId;
    }

    private function spend(string $register, int $id, int $approvalId): TestResponse
    {
        return $this->actingAs($this->staff('decider'))
            ->postJson($this->stepUrl($register, $id, 'approve'), ['approval_id' => $approvalId]);
    }

    private function close(string $register, int $id, string $how): TestResponse
    {
        return $this->actingAs($this->staff($how === 'reject' ? 'decider' : 'proposer'))
            ->postJson($this->stepUrl($register, $id, $how), ['note' => 'Closed by the fixture for this test.']);
    }

    /** From a proposal to a carried entry, by the only road there is. */
    private function carry(string $register, int $id): int
    {
        $this->spend($register, $id, $this->grant($this->askForApproval($register, $id)))->assertOk();

        return $id;
    }

    /** @param  array<string, mixed>  $with */
    private function carried(string $register, string $figure = '40000', array $with = []): int
    {
        return $this->carry($register, $this->propose($register, $figure, $with));
    }

    // ------------------------------------------------------------------ what came of it

    /** The register as a reader is served it. */
    private function served(string $register): array
    {
        $data = $this->actingAs($this->staff('reader'))
            ->getJson($this->registerUrl($register))
            ->assertOk()
            ->json('data');

        return [...$data, 'entries' => collect($data[$this->listOf($register)])->keyBy('id')->all()];
    }

    /** What a register calls the list of its entries. */
    private function listOf(string $register): string
    {
        return match ($register) {
            self::PROVISIONS => 'provisions',
            self::CREDITS => 'credits',
            self::RESULTS => 'results',
        };
    }

    /** The row as the database has it, whoever is asking. */
    private function stored(string $register, int $id): Model
    {
        return $this->modelOf($register)::query()->withoutGlobalScopes()->findOrFail($id);
    }

    /** Whether anybody acted on an approval. For a standing one, the event is the only record. */
    private function wasSpent(int $approvalId): bool
    {
        return ApprovalEvent::query()
            ->where('approval_id', $approvalId)
            ->where('action', ApprovalEvent::CONSUMED)
            ->exists();
    }
}
