<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Products\ProductRequests;
use App\Domain\Legal\RecordPage;
use App\Models\Approval;
use App\Models\ComplianceNotice;
use App\Models\ComplianceWorkflowRunStep;
use App\Models\CountryPackVersion;
use App\Models\FabricCase;
use App\Models\FabricCaseRule;
use App\Models\FabricTie;
use App\Models\Jurisdiction;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceActRegistration;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalGuardrailPolicyVersion;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationOverride;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceVersion;
use App\Models\LegalTaxCredit;
use App\Models\LegalTaxPeriodResult;
use App\Models\LegalTaxProvision;
use Illuminate\Database\Eloquent\Model;

/**
 * Where what a request for approval is about can be read.
 *
 * A request names its subject by a word and a number, and the word is a class in one place and a
 * table's name in another. The records are read through their own scopes, so a request about
 * something this reader cannot open leads nowhere.
 */
final class RequestedRecords
{
    /** The words that are not a class already. */
    public const CALLED = [
        'country_pack_version' => CountryPackVersion::class,
        'fabric_case_rules' => FabricCaseRule::class,
        'fabric_cases' => FabricCase::class,
        'fabric_ties' => FabricTie::class,
        'jurisdiction' => Jurisdiction::class,
        'legal_governance_act' => LegalGovernanceAct::class,
        'legal_governance_act_registration' => LegalGovernanceActRegistration::class,
        'legal_guardrail_decision' => LegalGuardrailDecision::class,
        'legal_guardrail_policy_version' => LegalGuardrailPolicyVersion::class,
        'legal_obligation_evidence' => LegalObligationEvidence::class,
        'legal_obligation_override' => LegalObligationOverride::class,
        'legal_rule_version' => LegalRuleVersion::class,
        'legal_source_change' => LegalSourceChange::class,
        'legal_source_version' => LegalSourceVersion::class,
        'legal_tax_credit' => LegalTaxCredit::class,
        'legal_tax_period_result' => LegalTaxPeriodResult::class,
        'legal_tax_provision' => LegalTaxProvision::class,
    ];

    /** Asked about a company or one tax of it, and read where the settings of both stand. */
    public const READ_ON = [ApprovalOperation::TAX_SETTINGS_CHANGE => '/legal/tax'];

    /** What has to be at hand to know which page something is read on. */
    private const NEEDS = [
        ComplianceNotice::class => ['record'],
        ComplianceWorkflowRunStep::class => ['run.record', 'run.requirement', 'run.obligation', 'run.workflow'],
    ];

    /**
     * @param  iterable<Approval>  $requests
     * @param  array<int, ?Model>|null  $records  what they are about, where it has been read already
     * @return array<int, ?string> by request: the address, or null where there is none to follow
     */
    public static function pagesOf(iterable $requests, ?array $records = null): array
    {
        $records ??= self::recordsOf($requests);
        // What one company of an entity keeps opens on that company alone, so the address says which.
        $companies = app(ProductRequests::class)->companiesOf($requests);
        $pages = [];

        foreach ($requests as $request) {
            $record = $records[(int) $request->id];
            $company = $companies[(int) $request->id] ?? null;
            $page = $record === null ? null : self::READ_ON[(string) $request->operation] ?? RecordPage::about($record);
            $pages[(int) $request->id] = RecordPage::of(
                $page === null || $company === null ? $page : $page.'?company='.$company,
                $request->legal_entity_id === null ? null : (int) $request->legal_entity_id,
            );
        }

        return $pages;
    }

    /**
     * What each request is about, for a reader whose own scope reaches it.
     *
     * @param  iterable<Approval>  $requests
     * @return array<int, ?Model> by request
     */
    public static function recordsOf(iterable $requests): array
    {
        $about = [];
        $found = [];

        foreach ($requests as $request) {
            $found[(int) $request->id] = null;

            if ($request->subject_id !== null && ($kind = self::kindOf($request)) !== null) {
                $about[$kind][] = $request;
            }
        }

        foreach ($about as $kind => $asked) {
            $records = $kind::query()
                ->with(self::NEEDS[$kind] ?? [])
                ->findMany(array_values(array_unique(array_map(static fn (Approval $one): int => (int) $one->subject_id, $asked))))
                ->keyBy(static fn (Model $record): int => (int) $record->getKey());

            foreach ($asked as $request) {
                $found[(int) $request->id] = $records->get((int) $request->subject_id);
            }
        }

        return $found;
    }

    /** @return class-string<Model>|null */
    public static function kindOf(Approval $request): ?string
    {
        $kind = self::CALLED[(string) $request->subject_type] ?? (string) $request->subject_type;

        return is_subclass_of($kind, Model::class) ? $kind : null;
    }
}
