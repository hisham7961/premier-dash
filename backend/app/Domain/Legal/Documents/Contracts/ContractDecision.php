<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Contracts;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\DecisionRule;
use App\Models\Approval;
use App\Models\LegalContractText;
use App\Models\User;

/**
 * What it means to approve, or refuse, the words of a contract.
 *
 * Registered with the shared gate, so that the approvals page and the text's own page keep one rule: a
 * text that changed since it was put up cannot be approved, and nobody approves words they may not read.
 */
final readonly class ContractDecision implements DecisionRule
{
    public function __construct(
        private ContractClauses $clauses,
        private AuditLogger $audit,
    ) {}

    /** Nobody is named on a text to approve it. The operation's own permission is the only way in. */
    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $text = self::text($request);
        $latest = $text?->latestVersion;

        if ($text === null || $latest === null) {
            return ['unknown_text'];
        }

        if (ContractStanding::lackedBy($by, $text, $latest) !== null) {
            return ['not_permitted'];
        }

        // Refusing says nothing about what the text has become, so there is nothing to compare.
        if ($decision !== Approval::APPROVED) {
            return [];
        }

        $now = ApprovalDigest::of(ContractStanding::payloadFor($text, $latest, (array) $request->payload));
        $stands = $text->ended_at === null && $latest->erased_at === null && hash_equals((string) $request->payload_digest, $now)
            // The law a clause names may have moved while the request waited.
            && $this->clauses->onRulesNoLongerInForce($text->legalEntity, (array) $latest->clauses) === [];

        return $stands ? [] : ['state_moved'];
    }

    public function decided(Approval $decided, User $by): void
    {
        $text = self::text($decided);
        $latest = $text?->latestVersion;

        if ($text === null || $latest === null) {
            return;
        }

        if ($decided->isApproved()) {
            $latest->forceFill(['approval_id' => $decided->id])->save();
        }

        $this->audit->log($decided->isApproved() ? 'legal.contract_text.approved' : 'legal.contract_text.approval_refused', $text, [], [
            'legal_entity_id' => (int) $text->legal_entity_id,
            'kind' => (string) $text->kind,
            'version' => (int) (((array) $decided->payload)['version'] ?? 0),
            'approval_id' => (int) $decided->id,
        ], $by);
    }

    private static function text(Approval $request): ?LegalContractText
    {
        return $request->subject_type === LegalContractText::class && $request->subject_id !== null
            ? LegalContractText::query()->with(['latestVersion', 'legalEntity'])->find((int) $request->subject_id)
            : null;
    }
}
