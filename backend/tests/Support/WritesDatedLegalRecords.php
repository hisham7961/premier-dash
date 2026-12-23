<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalCase;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\LegalGovernanceAct;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * One row of each legal record that carries a date, written straight to its table.
 *
 * Each record's own suite covers how it is written. These are for tests that ask what is done with
 * the date afterwards.
 */
trait WritesDatedLegalRecords
{
    /** @param  array<string, mixed>  $overrides */
    private function duty(LegalEntity $entity, Jurisdiction $place, ?LegalRuleVersion $rule, ?string $dueOn, array $overrides = []): LegalObligation
    {
        static $sequence = 0;
        $sequence++;

        return LegalObligation::query()->withoutLegalEntityScope()->create($overrides + [
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $place->id,
            'legal_rule_id' => $rule?->legal_rule_id,
            'obligation_key' => 'value_added_tax:fixture.duty.'.$sequence,
            'period_key' => '2026-Q4',
            'trigger_key' => '',
            'topic' => 'value_added_tax',
            'recurrence' => 'periodic',
            'origin' => LegalObligation::MANUAL,
            'manual_provenance' => 'Written by a fixture.',
            'applicability' => 'yes',
            'compliance_status' => LegalObligation::PENDING,
            'lifecycle_state' => LegalObligation::DRAFT,
            'due_on' => $dueOn,
            'due_timezone' => $dueOn === null ? null : 'Asia/Kuwait',
            'due_rule_version_id' => $dueOn === null ? null : $rule?->id,
            // A day no rule gives is the day a paper on file states.
            'due_document_id' => $dueOn === null || $rule !== null || isset($overrides['due_fact_id']) ? null : ($overrides['due_document_id'] ?? $this->paper($entity, null)->id),
            'determined_at' => now(),
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function registration(LegalEntity $entity, ?string $runsOut, array $overrides = []): LegalEntityRegistration
    {
        return LegalEntityRegistration::query()->withoutLegalEntityScope()->create($overrides + [
            'legal_entity_id' => $entity->id,
            'kind' => 'commercial_licence',
            'number' => 'CL-'.bin2hex(random_bytes(3)),
            'status' => 'active',
            'effective_to' => $runsOut,
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function paper(LegalEntity $entity, ?string $runsOut, array $overrides = []): LegalDocument
    {
        return LegalDocument::query()->withoutLegalEntityScope()->create($overrides + [
            'legal_entity_id' => $entity->id,
            'classification' => DocumentCategory::COMMERCIAL_LICENCE,
            'title' => 'Fixture licence',
            'title_ar' => 'رخصة اختبارية',
            'reference' => 'DOC-'.bin2hex(random_bytes(3)),
            'issued_on' => '2026-01-04',
            'expires_on' => $runsOut,
            'expiry_provenance' => $runsOut === null ? null : LegalDocument::ASSERTED,
            'state' => LegalDocument::ACTIVE,
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function letter(LegalEntity $entity, array $overrides = []): LegalCorrespondence
    {
        return LegalCorrespondence::query()->withoutLegalEntityScope()->create($overrides + [
            'legal_entity_id' => $entity->id,
            'direction' => CorrespondenceVocabulary::INCOMING,
            'classification' => CorrespondenceVocabulary::INFORMATION_REQUEST,
            'subject' => 'Fixture request about Saffron Trading',
            'subject_ar' => 'طلب اختباري عن شركة الزعفران',
            'received_on' => '2026-12-01',
            'state' => CorrespondenceVocabulary::RECEIVED,
            'response_due_state' => CorrespondenceVocabulary::DEADLINE_NOT_READ,
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function matter(LegalEntity $entity, array $overrides = []): LegalCase
    {
        return LegalCase::query()->withoutLegalEntityScope()->create($overrides + [
            'legal_entity_id' => $entity->id,
            'type' => CaseVocabulary::DISPUTE,
            'forum' => CaseVocabulary::BETWEEN_THE_PARTIES,
            'posture' => CaseVocabulary::BROUGHT_AGAINST_US,
            'title' => 'Fixture dispute with Saffron Trading',
            'title_ar' => 'نزاع اختباري مع شركة الزعفران',
            'description' => 'Written by a fixture.',
            'description_ar' => 'كتبه اختبار.',
            'recorded_at' => now(),
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function risk(LegalEntity $entity, ?string $actBy, array $overrides = []): LegalRisk
    {
        return LegalRisk::query()->withoutLegalEntityScope()->create($overrides + [
            'legal_entity_id' => $entity->id,
            'title' => 'Fixture risk about Saffron Trading',
            'title_ar' => 'خطر اختباري يخص شركة الزعفران',
            'description' => 'Written by a fixture.',
            'description_ar' => 'كتبه اختبار.',
            'severity' => RiskVocabulary::HIGH,
            'likelihood' => RiskVocabulary::LIKELY,
            'provenance' => 'observed',
            'determination' => 'possible',
            'remediation_state' => 'open',
            'detected_on' => '2026-01-01',
            'statutory_deadline' => $actBy,
            'recorded_at' => now(),
        ]);
    }

    /**
     * A decision that was taken and recorded: the only kind that has a first and a last day.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function companyDecision(LegalEntity $entity, ?string $begins, ?string $ends, User $by, array $overrides = []): LegalGovernanceAct
    {
        $particulars = ['business' => 'A decision of the board'];
        $digest = GovernanceActKind::digestOf([
            'legal_entity_id' => $entity->id, 'kind' => GovernanceActKind::RESOLUTION_OTHER,
            'title' => 'Fixture resolution', 'particulars' => $particulars,
        ]);
        $payload = (string) json_encode(['content_digest' => $digest, 'act_kind' => GovernanceActKind::RESOLUTION_OTHER]);

        $approval = (int) DB::table('approvals')->insertGetId([
            'operation' => ApprovalOperation::GOVERNANCE_ACT_RECORD, 'scope_kind' => 'legal_entity', 'legal_entity_id' => $entity->id,
            'status' => 'approved', 'payload' => $payload, 'payload_digest' => hash('sha256', $payload),
            'requested_by' => $by->id, 'requested_at' => now(), 'decided_by' => $by->id, 'decided_at' => now(),
            'consumed_at' => now(), 'consumed_by' => $by->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return LegalGovernanceAct::query()->withoutLegalEntityScope()->create($overrides + [
            'legal_entity_id' => $entity->id,
            'kind' => GovernanceActKind::RESOLUTION_OTHER,
            'record_state' => LegalGovernanceAct::RECORDED,
            'title' => 'Fixture resolution',
            'title_ar' => 'قرار اختباري',
            'particulars' => $particulars,
            'content_digest' => $digest,
            'decision_mode' => 'meeting',
            'decided_on' => '2026-12-01',
            'decided_by_body' => 'board',
            'minute_reference' => 'BM-'.bin2hex(random_bytes(3)),
            'operative_from' => $begins,
            'operative_to' => $ends,
            'recorded_by' => $by->id,
            'approval_id' => $approval,
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function accountingPeriod(Company $company, string $from, string $to, array $overrides = []): ClosingPeriod
    {
        return ClosingPeriod::query()->withoutGlobalScopes()->create($overrides + [
            'company_id' => $company->id,
            'scope' => 'month',
            'period_start' => $from,
            'period_end' => $to,
            'label' => substr($from, 0, 7),
            'status' => 'open',
            'opened_at' => now(),
        ]);
    }
}
