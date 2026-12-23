<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Modules\Notices\NoticeVocabulary;
use App\Domain\Legal\Modules\Records\RecordKindRegistry;
use App\Models\Approval;
use App\Models\ComplianceWorkflowRunStep;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceActRegistration;
use App\Models\LegalRiskFine;
use App\Models\ProductComplianceProfile;
use App\Models\ProductRecallText;

/** What is asked about something kept on an entity's file: a duty, a risk, a record, a decision, a product. */
final class AboutARecord implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        match ((string) $request->operation) {
            ApprovalOperation::OBLIGATION_CLOSE => $said->record('duty', 'duty', $asked['obligation_id'] ?? $request->subject_id),
            ApprovalOperation::EVIDENCE_ACCEPT => $this->evidence($asked, $said),
            ApprovalOperation::STATUS_OVERRIDE => $this->judgement($asked, $said),
            ApprovalOperation::RISK_CLOSE => $this->risk($asked, $said),
            ApprovalOperation::RISK_FINE_LOWER => $this->fine($asked, $said),
            ApprovalOperation::COMPLIANCE_RECORD_DECIDE => $this->entry($asked, $said),
            ApprovalOperation::COMPLIANCE_NOTICE_RELEASE => $this->notice($asked, $said),
            ApprovalOperation::WORKFLOW_STEP_APPROVE => $this->step($asked, $said),
            ApprovalOperation::PRODUCT_CLAIM_DECIDE => $this->claim($asked, $said),
            ApprovalOperation::RECALL_TEXT_APPROVE => $this->recall($asked, $said),
            ApprovalOperation::CONTRACT_TEXT_APPROVE => $this->contractText($asked, $said),
            ApprovalOperation::GOVERNANCE_ACT_RECORD => $this->decision($asked, $said),
            ApprovalOperation::GOVERNANCE_ACT_WITHDRAW => $this->decisionTakenBack($asked, $said),
            ApprovalOperation::GOVERNANCE_REGISTRATION_ATTEST => $this->registration($asked, $said),
            ApprovalOperation::GOVERNANCE_REGISTRATION_WITHDRAW => $this->registrationTakenBack($asked, $said),
            ApprovalOperation::INTERCOMPANY_RELATE => $this->twoEntities($asked, $said),
        };
    }

    /** @param array<string, mixed> $asked */
    private function evidence(array $asked, Said $said): void
    {
        $said->record('duty', 'duty', $asked['obligation_id'] ?? null)
            ->code('evidence', 'evidence_kind', $asked['kind'] ?? null)
            ->code('shows', 'evidence_shows', $asked['shows'] ?? null)
            ->code('how_known', 'how_known', $asked['provenance'] ?? null)
            ->day('happened_on', $asked['occurred_on'] ?? null)
            ->day('valid_until', $asked['valid_until'] ?? null)
            ->typed('version', $asked['version'] ?? null);
    }

    /** @param array<string, mixed> $asked */
    private function judgement(array $asked, Said $said): void
    {
        $said->record('duty', 'duty', $asked['obligation_id'] ?? null)
            ->code('worked_out_as', 'status', $asked['from'] ?? null)
            ->code('replaced_with', 'status', $asked['to'] ?? null)
            ->day('until', $asked['until'] ?? null)
            ->typed('why', $asked['reason'] ?? null);
    }

    /** @param array<string, mixed> $asked */
    private function risk(array $asked, Said $said): void
    {
        $said->record('risk', 'risk', $asked['legal_risk_id'] ?? null)
            ->code('close_as', 'closed_as', $asked['close_as'] ?? null)
            ->from('severity', 'legal_answers.severity', $asked['severity'] ?? null)
            ->from('determination', 'legal_answers.determination', $asked['determination'] ?? null)
            ->count('papers', $asked['evidence']['count'] ?? null)
            ->typed('why', $asked['note'] ?? null);
    }

    /**
     * Less of a fine, or nothing any more. The request holds the number of the decision and neither its
     * amounts nor its reason, which are read here for whoever may see them.
     *
     * @param  array<string, mixed>  $asked
     */
    private function fine(array $asked, Said $said): void
    {
        $fine = LegalRiskFine::query()->find($asked['fine_id'] ?? null);

        $said->record('risk', 'risk', $asked['legal_risk_id'] ?? null)
            ->code('what_is_done', 'fine_does', $asked['does'] ?? null)
            ->exposure('asked_for_now', $fine?->amount, $fine?->currency)
            ->exposure('asked_for_before', $fine?->was['amount'] ?? null, $fine?->was['currency'] ?? null)
            ->day('decided_on', $asked['decided_on'] ?? null)
            ->day('due_on', $asked['due_on'] ?? null)
            ->record('paper', 'document', $asked['document_id'] ?? null)
            ->record('letter', 'letter', $asked['correspondence_id'] ?? null)
            ->aboutParties('paper', $asked['document_id'] ?? $asked['correspondence_id'] ?? null ? null : $fine?->paper)
            ->aboutParties('why', $fine?->reason);
    }

    /** @param array<string, mixed> $asked */
    private function entry(array $asked, Said $said): void
    {
        $kind = RecordKindRegistry::get((string) ($asked['kind'] ?? ''));

        $said->record('record', 'record', $asked['record_id'] ?? null)
            ->words('kind', $kind === null ? null : ['en' => $kind->label, 'ar' => $kind->labelAr])
            ->typed('version', $asked['version'] ?? null);
    }

    /** @param array<string, mixed> $asked */
    private function notice(array $asked, Said $said): void
    {
        $said->among('notice', NoticeVocabulary::purposeLabels(), $asked['purpose'] ?? null)
            ->record('record', 'record', $asked['record_id'] ?? null)
            ->words('authority', AboutTheLaw::named(LegalAuthority::query()->find($asked['authority_id'] ?? null)))
            ->words('place', AboutTheLaw::named(Jurisdiction::query()->find($asked['jurisdiction_id'] ?? null)))
            ->code('language', 'language', $asked['language'] ?? null)
            // Its words and whoever it is for are on the record, for those who may read them there.
            ->words('words', Said::both('exact_words'));
    }

    /** @param array<string, mixed> $asked */
    private function step(array $asked, Said $said): void
    {
        $step = ComplianceWorkflowRunStep::query()->with('run.workflow')->find($asked['step_id'] ?? null);

        $said->words('step', Said::both('step_named', ['number' => (string) ($asked['position'] ?? ''), 'title' => (string) ($asked['title'] ?? '')]))
            ->words('part_of', AboutTheLaw::titled($step?->run?->workflow))
            ->person('carried_out_by', $asked['carried_out_by'] ?? null)
            ->items('papers', $said->papers(array_map(
                static fn (mixed $one): array => ['id' => ((array) $one)[0] ?? null, 'version' => ((array) $one)[1] ?? null],
                (array) ($asked['documents'] ?? []),
            )));
    }

    /** @param array<string, mixed> $asked */
    private function claim(array $asked, Said $said): void
    {
        $file = ProductComplianceProfile::query()->with(['product', 'jurisdiction'])->find($asked['product_compliance_profile_id'] ?? null);
        $paper = $asked['legal_document_id'] ?? null;

        $said->typed('claim', $asked['claim'] ?? null)
            ->typed('product', $file?->product?->name)
            ->words('place', AboutTheLaw::named($file?->jurisdiction))
            ->code('verdict', 'verdict', $asked['verdict'] ?? null)
            ->items('rule', AboutTheLaw::rules([$asked['legal_rule_version_id'] ?? null]))
            ->items('papers', $paper === null ? [] : $said->papers([['id' => $paper, 'version' => null]]));
    }

    /** @param array<string, mixed> $asked */
    private function recall(array $asked, Said $said): void
    {
        $text = ProductRecallText::query()->with('recall.product')->find($asked['recall_text_id'] ?? null);

        $said->record('recall', 'recall', $asked['product_recall_id'] ?? null)
            ->typed('product', $text?->recall?->product?->name)
            ->code('audience', 'audience', $asked['audience'] ?? null)
            ->code('language', 'language', $asked['language'] ?? null)
            ->typed('words', $asked['body'] ?? null);
    }

    /**
     * The words themselves are on their own page. Repeated here they would name the other side to everybody
     * who may answer requests.
     *
     * @param  array<string, mixed>  $asked
     */
    private function contractText(array $asked, Said $said): void
    {
        $said->record('text', 'contract_text', $asked['contract_text_id'] ?? null)
            ->from('kind', 'legal_contracts.kinds', $asked['kind'] ?? null)
            ->from('contract', 'legal_contracts.types', $asked['contract_type'] ?? null)
            ->from('language', 'legal_contracts.languages', $asked['language'] ?? null)
            ->typed('version', $asked['version'] ?? null)
            ->record('record', 'record', $asked['compliance_record_id'] ?? null)
            ->count('clauses', $asked['clauses'] ?? null)
            ->items('rests_on', $said->named('rule_version', (array) ($asked['rule_version_ids'] ?? [])))
            ->words('words', Said::both('exact_words'));

        if ((int) ($asked['first_worded_by_a_model'] ?? 0) > 0) {
            $said->count('first_worded_by_a_model', $asked['first_worded_by_a_model']);
        }
    }

    /** @param array<string, mixed> $asked */
    private function decision(array $asked, Said $said): void
    {
        $said->record('decision', 'governance_act', $asked['legal_governance_act_id'] ?? null)
            ->code('kind', 'decision', $asked['act_kind'] ?? null)
            ->code('decided_by', 'body', $asked['decided_by_body'] ?? null)
            ->code('how_decided', 'mode', $asked['decision_mode'] ?? null)
            ->day('decided_on', $asked['decided_on'] ?? null);

        if (($asked['decided_on_is_unknown'] ?? false) === true) {
            $said->words('decided_on', Said::both('not_known'));
        }

        $said->days('holds', $asked['operative_from'] ?? null, $asked['operative_to'] ?? null)
            ->code('registering_it', 'requirement', $asked['registration_requirement_default'] ?? null)
            ->items('replaces', ($asked['supersedes_act_id'] ?? null) === null ? [] : $said->named('governance_act', [$asked['supersedes_act_id']]));
    }

    /** @param array<string, mixed> $asked */
    private function decisionTakenBack(array $asked, Said $said): void
    {
        $act = LegalGovernanceAct::query()->find($asked['legal_governance_act_id'] ?? null);

        $said->record('decision', 'governance_act', $asked['legal_governance_act_id'] ?? null)
            ->code('kind', 'decision', $asked['act_kind'] ?? null)
            ->because('why', $act?->withdrawal_asked_because, $asked['reason_digest'] ?? null, $act?->isSensitive() ?? true);
    }

    /** @param array<string, mixed> $asked */
    private function registration(array $asked, Said $said): void
    {
        $paper = $asked['evidence_document_id'] ?? null;
        $before = LegalGovernanceActRegistration::query()->find($asked['supersedes_registration_id'] ?? null);

        $said->record('decision', 'governance_act', $asked['legal_governance_act_id'] ?? null)
            ->code('outcome', 'registration', $asked['outcome'] ?? null)
            ->words('with', AboutTheLaw::named(LegalAuthority::query()->find($asked['authority_id'] ?? null)))
            ->typed('with', ($asked['authority_id'] ?? null) === null ? ($asked['external_party'] ?? null) : null)
            ->words('place', AboutTheLaw::named(Jurisdiction::query()->find($asked['jurisdiction_id'] ?? null)))
            ->day('filed_on', $asked['filed_on'] ?? null)
            ->day('registered_on', $asked['registered_on'] ?? null)
            ->typed('reference', $asked['authority_reference'] ?? null)
            ->code('instrument', 'instrument', $asked['instrument_kind'] ?? null)
            // One that was only filed or refused has no number, and is told by what became of it.
            ->typed('replaces', $before?->authority_reference)
            ->code('replaces', 'registration', $before?->authority_reference === null ? $before?->outcome : null)
            ->code('registering_it', 'requirement', $asked['requirement'] ?? null)
            ->record('rests_on', 'rule_version', $asked['requirement_rule_version_id'] ?? null)
            ->typed('why', $asked['requirement_basis'] ?? null)
            ->items('papers', $paper === null ? [] : $said->papers([['id' => $paper, 'version' => null]]));
    }

    /** @param array<string, mixed> $asked */
    private function registrationTakenBack(array $asked, Said $said): void
    {
        $taken = LegalGovernanceActRegistration::query()->with('act')->find($asked['legal_governance_act_registration_id'] ?? null);

        $said->record('decision', 'governance_act', $asked['legal_governance_act_id'] ?? null)
            ->code('outcome', 'registration', $asked['outcome'] ?? null)
            ->typed('reference', $asked['authority_reference'] ?? null)
            ->because('why', $taken?->withdrawal_asked_because, $asked['reason_digest'] ?? null, $taken?->act?->isSensitive() ?? true);
    }

    /** @param array<string, mixed> $asked */
    private function twoEntities(array $asked, Said $said): void
    {
        $said->items('entities', $said->named('entity', (array) ($asked['legal_entity_ids'] ?? [])))
            ->typed('purpose', $asked['purpose'] ?? null);
    }
}
