<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\OpenApprovals;
use App\Domain\Support\HeldRow;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\Product;
use App\Models\ProductClaim;
use App\Models\ProductClaimVerdict;
use App\Models\ProductComplianceProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What this business says about a product, and what each market's rules make of it.
 *
 * The same words can be permitted in one market and prohibited in another, so a verdict belongs to a
 * claim and a file together and names the rule version it rests on. Whoever puts one forward, person
 * or model, it is a suggestion until somebody with the authority approves it.
 */
final readonly class ProductClaims
{
    public function __construct(
        private AuditLogger $audit,
        private ApprovalGate $approvals,
        private ProductRequirements $requirements,
        private EntityClock $clock = new EntityClock,
    ) {}

    /**
     * @param  array<string, mixed>  $values
     * @return array{0: ProductClaim|null, 1: list<string>}
     */
    public function record(LegalEntity $entity, int $companyId, Product $product, array $values, User $by): array
    {
        // In whichever language it is made. A reader of the other one is shown the words themselves.
        $text = trim((string) ($values['text'] ?? '')) ?: trim((string) ($values['text_ar'] ?? ''));

        if ($text === '') {
            return [null, ['a_claim_needs_its_words']];
        }

        /** @var ProductClaim $claim */
        $claim = ProductClaim::query()->create([
            'legal_entity_id' => (int) $entity->id,
            'company_id' => $companyId,
            'product_id' => (int) $product->id,
            'text' => $text,
            'text_ar' => $values['text_ar'] ?? null,
            'recorded_by' => (int) $by->id,
        ]);

        $this->audit->log('legal.product_claim_recorded', $claim, context: [
            'product_id' => (int) $product->id,
        ], actor: $by, companyId: $companyId);

        return [$claim, []];
    }

    /** Stop making a claim. The verdicts on it stay, because they were true of it when it was made. */
    public function retire(ProductClaim $claim, User $by): ProductClaim
    {
        if ($claim->retired_at === null) {
            $claim->update(['retired_at' => CarbonImmutable::now()]);
            $this->audit->log('legal.product_claim_retired', $claim, actor: $by, companyId: (int) $claim->company_id);
        }

        return $claim;
    }

    /**
     * Put a verdict forward.
     *
     * It has to rest on a rule in force in that market which says the same thing. A verdict that
     * contradicts the rule it cites is refused, because the next reader would check the citation and
     * find the opposite.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: ProductClaimVerdict|null, 1: list<string>}
     */
    public function propose(ProductComplianceProfile $file, ProductClaim $claim, array $values, User $by): array
    {
        $problems = [];
        $verdict = (string) ($values['verdict'] ?? '');
        $byAModel = ($values['provenance'] ?? 'human') === 'ai_proposed';

        if ((int) $claim->product_id !== (int) $file->product_id || (int) $claim->legal_entity_id !== (int) $file->legal_entity_id) {
            $problems[] = 'the_claim_is_about_another_product';
        }

        if ($claim->retired_at !== null) {
            $problems[] = 'the_claim_is_no_longer_made';
        }

        if (! in_array($verdict, ProductComplianceVocabulary::CLAIM_VERDICTS, true)
            || $verdict === ProductComplianceVocabulary::CLAIM_NOT_RESEARCHED) {
            // "Not researched" is what a market reads until somebody looks. Nobody has to propose it.
            $problems[] = 'the_verdict_is_not_one_of_ours';
        }

        $version = $this->requirements->governingVersion(
            (int) $file->jurisdiction_id, (int) ($values['legal_rule_version_id'] ?? 0), $this->clock->date($file->legalEntity),
        );

        $outcome = is_array($version?->outcome) ? $version->outcome : [];

        if ($version === null || ($outcome['subject'] ?? null) !== ProductRequirement::CLAIM) {
            $problems[] = 'a_verdict_needs_a_rule_about_claims_in_force_in_this_market';
        } elseif (($outcome['requirement'] ?? null) !== $verdict) {
            $problems[] = 'the_verdict_is_not_what_the_rule_says';
        }

        $problems = [...$problems, ...ProductFiles::documentProblems((int) $file->legal_entity_id, $values['legal_document_id'] ?? null)];

        if ($problems !== [] || $version === null) {
            return [null, $problems];
        }

        /** @var ProductClaimVerdict $row */
        $row = ProductClaimVerdict::query()->create([
            'legal_entity_id' => (int) $file->legal_entity_id,
            'product_claim_id' => (int) $claim->id,
            'product_compliance_profile_id' => (int) $file->id,
            'verdict' => $verdict,
            'legal_rule_version_id' => (int) $version->id,
            'reasoning' => $values['reasoning'] ?? null,
            'legal_document_id' => $values['legal_document_id'] ?? null,
            'provenance' => $byAModel ? 'ai_proposed' : 'human',
            'confidence' => $byAModel ? ($values['confidence'] ?? null) : null,
            'state' => 'proposed',
            'recorded_by' => (int) $by->id,
        ]);

        $this->audit->log('legal.product_claim_verdict_proposed', $row, context: [
            'verdict' => $verdict,
            'legal_rule_version_id' => (int) $version->id,
            'provenance' => $row->provenance,
        ], actor: $by, companyId: (int) $file->company_id);

        return [$row, []];
    }

    /** @return array<string, mixed> */
    public function payload(ProductClaimVerdict $verdict): array
    {
        return [
            'operation' => ApprovalOperation::PRODUCT_CLAIM_DECIDE,
            'verdict_id' => (int) $verdict->id,
            // The words as well as the row: a claim reworded after the request is another claim.
            'claim' => (string) $verdict->claim?->text,
            'product_compliance_profile_id' => (int) $verdict->product_compliance_profile_id,
            'verdict' => $verdict->verdict,
            'legal_rule_version_id' => (int) $verdict->legal_rule_version_id,
            'legal_document_id' => $verdict->legal_document_id === null ? null : (int) $verdict->legal_document_id,
        ];
    }

    /** @return array{0: Approval|null, 1: list<string>} */
    public function requestDecision(ProductClaimVerdict $verdict, User $by): array
    {
        if ($verdict->state !== 'proposed') {
            return [null, ['this_verdict_is_already_settled']];
        }

        return $this->approvals->request(
            ApprovalOperation::PRODUCT_CLAIM_DECIDE,
            $by,
            $this->payload($verdict),
            legalEntityId: (int) $verdict->legal_entity_id,
            subjectType: ProductClaimVerdict::class,
            subjectId: (int) $verdict->id,
            idempotencyKey: 'product_claim_verdict:'.$verdict->id,
        );
    }

    /**
     * Put an approved verdict in force and set aside the one it replaces.
     *
     * The rule is asked again first. It was in force when the verdict was put forward and may have
     * been superseded since, and an approval does not outlive the text it was given on.
     *
     * @return array{0: ProductClaimVerdict|null, 1: list<string>}
     */
    public function approve(ProductClaimVerdict $verdict, User $by, int $approvalId): array
    {
        if ($verdict->state !== 'proposed') {
            return [null, ['this_verdict_is_already_settled']];
        }

        $file = $verdict->profile?->loadMissing('legalEntity');

        if ($file === null || $this->requirements->governingVersion(
            (int) $file->jurisdiction_id, (int) $verdict->legal_rule_version_id, $this->clock->date($file->legalEntity),
        ) === null) {
            return [null, ['the_rule_behind_it_is_no_longer_in_force']];
        }

        return DB::transaction(function () use ($verdict, $file, $by, $approvalId): array {
            HeldRow::now($verdict);

            if ($verdict->state !== 'proposed') {
                return [null, ['this_verdict_is_already_settled']];
            }

            [$consumed, $problems] = $this->approvals->consume(
                ApprovalOperation::PRODUCT_CLAIM_DECIDE, $approvalId, $by, $this->payload($verdict), reference: 'product_claim_verdict:'.$verdict->id,
            );

            if ($consumed === null) {
                return [null, $problems];
            }

            ProductClaimVerdict::query()
                ->where('product_claim_id', $verdict->product_claim_id)
                ->where('product_compliance_profile_id', $verdict->product_compliance_profile_id)
                ->where('state', 'approved')
                ->update(['state' => 'superseded', 'superseded_by_id' => $verdict->id]);

            $verdict->update([
                'state' => 'approved',
                'approval_id' => (int) $consumed->id,
                'decided_by' => (int) $by->id,
                'decided_at' => CarbonImmutable::now(),
            ]);

            $this->audit->log('legal.product_claim_verdict_approved', $verdict, context: [
                'verdict' => $verdict->verdict,
                'approval_id' => (int) $consumed->id,
            ], actor: $by, companyId: (int) $file->company_id);

            return [$verdict, []];
        });
    }

    /** @return array{0: ProductClaimVerdict|null, 1: list<string>} */
    public function reject(ProductClaimVerdict $verdict, User $by, string $why): array
    {
        if ($verdict->state !== 'proposed') {
            return [null, ['this_verdict_is_already_settled']];
        }

        if (trim($why) === '') {
            return [null, ['say_why']];
        }

        return DB::transaction(function () use ($verdict, $by, $why): array {
            HeldRow::now($verdict);

            if ($verdict->state !== 'proposed') {
                return [null, ['this_verdict_is_already_settled']];
            }

            $verdict->update([
                'state' => 'rejected',
                'reasoning' => trim(((string) $verdict->reasoning)."\n".trim($why)),
                'decided_by' => (int) $by->id,
                'decided_at' => CarbonImmutable::now(),
            ]);

            $this->audit->log('legal.product_claim_verdict_rejected', $verdict, actor: $by);

            return [$verdict, []];
        });
    }

    /**
     * Each claim still made about a product, with what this market makes of it.
     *
     * @return list<array<string, mixed>>
     */
    public function inMarket(ProductComplianceProfile $file): array
    {
        $verdicts = $file->claimVerdicts()->with(['ruleVersion.rule', 'document:id'])->orderByDesc('id')->get();
        $open = OpenApprovals::of(ProductClaimVerdict::class, $verdicts->where('state', 'proposed')->pluck('id'));
        $verdicts = $verdicts->groupBy('product_claim_id');

        return ProductClaim::query()
            ->where('product_id', $file->product_id)
            ->where('legal_entity_id', $file->legal_entity_id)
            ->whereNull('retired_at')
            ->orderBy('id')
            ->get()
            ->map(static function (ProductClaim $claim) use ($verdicts, $open): array {
                $all = $verdicts->get($claim->id) ?? collect();
                $inForce = $all->firstWhere('state', 'approved');

                return [
                    'claim_id' => (int) $claim->id,
                    'text' => $claim->text,
                    'text_ar' => $claim->text_ar,
                    // Nothing approved is nothing known, whatever has been suggested.
                    'verdict' => $inForce?->verdict ?? ProductComplianceVocabulary::CLAIM_NOT_RESEARCHED,
                    'in_force' => $inForce === null ? null : self::present($inForce),
                    'suggested' => $all->where('state', 'proposed')
                        ->map(static fn (ProductClaimVerdict $row): array => [...self::present($row), 'approval' => $open[(int) $row->id] ?? null])
                        ->values()->all(),
                ];
            })
            ->all();
    }

    /** @return array<string, mixed> */
    public static function present(ProductClaimVerdict $verdict): array
    {
        return [
            'id' => (int) $verdict->id,
            'verdict' => $verdict->verdict,
            'state' => $verdict->state,
            'provenance' => $verdict->provenance,
            'confidence' => $verdict->confidence,
            'reasoning' => $verdict->reasoning,
            'legal_document_id' => $verdict->document === null ? null : (int) $verdict->document->id,
            'rule_version_id' => $verdict->legal_rule_version_id === null ? null : (int) $verdict->legal_rule_version_id,
            'rule_title' => $verdict->ruleVersion?->rule?->title,
            'rule_title_ar' => $verdict->ruleVersion?->rule?->title_ar,
            'decided_at' => $verdict->decided_at?->toIso8601String(),
        ];
    }
}
