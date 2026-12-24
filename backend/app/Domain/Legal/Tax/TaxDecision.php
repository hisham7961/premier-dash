<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Legal\Filings\FilingPreparers;
use App\Models\Approval;
use App\Models\CrossBorderDetermination;
use App\Models\LegalFiling;
use App\Models\LegalTaxCredit;
use App\Models\LegalTaxPeriodResult;
use App\Models\LegalTaxProvision;
use App\Models\TransferPricingWorkpaper;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Whoever prepared a figure of tax is never the one who answers for it, even where somebody else
 * asked for the answer.
 */
final class TaxDecision implements DecisionRule, NamesWhoPrepared
{
    /**
     * Taking a figure off its register is not here: whoever asks for that prepared it, and the gate
     * holds them to a second person already.
     *
     * @var list<string>
     */
    public const OPERATIONS = [
        ApprovalOperation::TAX_PROVISION_APPROVE,
        ApprovalOperation::TAX_CREDIT_APPROVE,
        ApprovalOperation::TAX_PERIOD_RESULT_APPROVE,
        ApprovalOperation::TRANSFER_PRICING_APPROVE,
        ApprovalOperation::TAX_STANDING_CONCLUDE,
        ApprovalOperation::FILING_SUBMIT_EXTERNAL,
    ];

    /** @var array<string, class-string<Model>> what the request says it is about => what that is */
    private const ABOUT = [
        'legal_tax_provision' => LegalTaxProvision::class,
        'legal_tax_credit' => LegalTaxCredit::class,
        'legal_tax_period_result' => LegalTaxPeriodResult::class,
        TransferPricingWorkpaper::class => TransferPricingWorkpaper::class,
        CrossBorderDetermination::class => CrossBorderDetermination::class,
        LegalFiling::class => LegalFiling::class,
    ];

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        // Nobody can say who prepared a record that is out of sight, so nobody says yes to it.
        return $decision === Approval::APPROVED && self::recordOf($request) === null ? ['unknown:subject'] : [];
    }

    public function decided(Approval $decided, User $by): void {}

    public function preparers(Approval $request): array
    {
        $record = self::recordOf($request);

        return $record instanceof LegalFiling ? FilingPreparers::of($record) : array_values(array_map(intval(...), array_filter([
            $record?->getAttribute(match (true) {
                $record instanceof TransferPricingWorkpaper => 'drafted_by',
                $record instanceof CrossBorderDetermination => 'determined_by',
                default => 'proposed_by',
            }),
        ])));
    }

    private static function recordOf(Approval $request): ?Model
    {
        $class = self::ABOUT[(string) $request->subject_type] ?? null;

        return $class === null || $request->subject_id === null ? null
            : app(LegalEntityContext::class)->once($class.' '.$request->subject_id, static fn (): ?Model => $class::query()->find($request->subject_id));
    }
}
