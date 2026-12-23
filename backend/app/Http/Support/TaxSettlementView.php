<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Tax\TaxDomain;
use App\Models\Approval;
use App\Models\LegalDocument;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\LegalTaxPayment;
use App\Models\LegalTaxRefundClaim;
use App\Models\User;

/**
 * A record of the tax registers as a reader is given it: which tax it is of, who wrote it down, and the
 * paper behind it.
 */
final class TaxSettlementView
{
    /** @return array<string, mixed> what every record of a tax says of itself */
    public static function about(LegalTaxPayment|LegalTaxRefundClaim|LegalTaxLiabilityEvent $row): array
    {
        return [
            'id' => (int) $row->id,
            'place' => ['id' => $row->jurisdiction_id, 'name' => $row->jurisdiction?->name, 'name_ar' => $row->jurisdiction?->name_ar],
            'authority' => $row->authority === null ? null : ['id' => (int) $row->authority->id, 'name' => $row->authority->name, 'name_ar' => $row->authority->name_ar],
            'tax' => $row->tax_domain,
            'label' => TaxDomain::label((string) $row->tax_domain),
            'label_ar' => TaxDomain::labelAr((string) $row->tax_domain),
            'period' => ['from' => $row->period_from->toDateString(), 'to' => $row->period_to->toDateString()],
            'amount' => $row->money()->toResponseString(),
            'currency' => $row->currency_code,
            'recorded_by' => $row->recorder?->signInLabel(),
            'recorded_at' => $row->recorded_at->toIso8601String(),
        ];
    }

    /**
     * The paper behind it. One this reader may not open is said to be there and to be closed to them.
     *
     * @return array{id: ?int, title: ?string, title_ar: ?string, withheld: bool}|null
     */
    public static function paper(?int $id, ?LegalDocument $document): ?array
    {
        return $id === null ? null : [
            'id' => $document === null ? null : (int) $document->id,
            'title' => $document?->title,
            'title_ar' => $document?->title_ar,
            'withheld' => $document === null,
        ];
    }

    /**
     * What changed a liability without being a payment, with everything that became of it since. One that
     * was refused or taken back stays on the list and says so. A letter is named to whoever may read
     * letters, and is said to be there to everybody else.
     *
     * @return array<string, mixed>
     */
    public static function event(LegalTaxLiabilityEvent $row, User $reader): array
    {
        [$kind, $kindAr] = LegalTaxLiabilityEvent::describe((string) $row->kind);
        [$state, $stateAr] = LegalTaxLiabilityEvent::describeState((string) $row->state);
        $letters = $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES) ? $row->correspondence : null;

        return [
            ...self::about($row),
            'kind' => ['key' => (string) $row->kind, 'label' => $kind, 'label_ar' => $kindAr],
            'state' => ['key' => (string) $row->state, 'label' => $state, 'label_ar' => $stateAr],
            'counts' => $row->state === LegalTaxLiabilityEvent::STANDS,
            'takes_off' => ! $row->addsToWhatIsOwed(),
            'happened_on' => $row->happened_on->toDateString(),
            'due_on' => $row->due_on?->toDateString(),
            'reference' => $row->reference,
            'reason' => $row->reason,
            'paper' => self::paper($row->document_id === null ? null : (int) $row->document_id, $row->document),
            'correspondence' => $row->correspondence_id === null ? null : [
                'id' => $letters === null ? null : (int) $letters->id,
                'subject' => $letters?->subject,
                'subject_ar' => $letters?->subject_ar,
                'reference' => $letters?->authority_reference,
                'withheld' => $letters === null,
            ],
            'approval' => self::decision($row->approval),
            'withdrawn' => $row->withdrawn_at === null ? null : [
                'by' => $row->withdrawer?->name, 'at' => $row->withdrawn_at->toIso8601String(), 'reason' => $row->withdrawal_reason,
            ],
            // A request to take it back that was turned down is told beside the one that waits.
            'take_back' => self::decision($row->takeBackRequest),
            'may_be_taken_back' => ! $row->takeBackIsWaiting() && in_array($row->state, [LegalTaxLiabilityEvent::WAITING, LegalTaxLiabilityEvent::STANDS], true),
            // Taking off what was added to a liability lowers it, so somebody else is asked first.
            'take_back_needs_approval' => $row->state === LegalTaxLiabilityEvent::STANDS && $row->addsToWhatIsOwed(),
        ];
    }

    /** @return array<string, mixed>|null who was asked, and what they said */
    private static function decision(?Approval $request): ?array
    {
        return $request === null ? null : [
            'id' => (int) $request->id,
            'status' => (string) $request->status,
            'asked_by' => $request->requester?->name,
            'asked_at' => $request->requested_at?->toIso8601String(),
            'decided_by' => $request->decider?->name,
            'decided_at' => $request->decided_at?->toIso8601String(),
        ];
    }
}
