<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Legal\Modules\Due\DueItem;
use App\Models\Approval;
use App\Models\BooksAuditFinding;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalAuditRemediationRequest;
use App\Models\LegalAuditRun;
use App\Models\LegalCase;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalLifecycleStage;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\ProductRecall;
use App\Models\TransferPricingWorkpaper;
use Illuminate\Database\Eloquent\Model;

/**
 * The address of a legal page, with whose records it opens on.
 *
 * Those pages read one legal entity at a time and remember the last one. A link that did not name
 * the entity would open on whichever was read before it, where the record is not to be found.
 */
final class RecordPage
{
    /** What a record is, and the address its number follows. The web has a page for each. */
    public const PAGES = [
        BooksAuditFinding::class => '/legal/audit/findings/',
        ClosingPeriod::class => '/legal/closing/',
        CountryPack::class => '/legal/rules/packs/',
        Jurisdiction::class => '/legal/jurisdictions/',
        LegalAuditRun::class => '/legal/audit/periods/',
        LegalCase::class => '/legal/cases/',
        LegalCorrespondence::class => '/legal/correspondence/',
        LegalDocument::class => '/legal/documents/',
        LegalEntity::class => '/legal/entities/',
        LegalFiling::class => '/legal/filings/',
        LegalGovernanceAct::class => '/legal/governance/',
        LegalGuardrailDecision::class => '/legal/guardrails/decisions/',
        LegalObligation::class => '/legal/status/',
        LegalRisk::class => '/legal/risks/',
        LegalRuleVersion::class => '/legal/rules/versions/',
        LegalSource::class => '/legal/sources/',
        LegalSourceChange::class => '/legal/sources/changes/',
        ProductRecall::class => '/legal/products/recalls/',
        TransferPricingWorkpaper::class => '/legal/cross-border/transfer-pricing/',
    ];

    /** What an approval calls the record it is about, where it says it in a word and not by its class. */
    private const CALLED = [
        'country_pack_version' => CountryPackVersion::class,
        'jurisdiction' => Jurisdiction::class,
        'legal_governance_act' => LegalGovernanceAct::class,
        LegalGuardrailDecision::SUBJECT_TYPE => LegalGuardrailDecision::class,
        'legal_rule_version' => LegalRuleVersion::class,
        'legal_source_change' => LegalSourceChange::class,
    ];

    public static function of(?string $path, ?int $legalEntityId): ?string
    {
        if ($path === null || $legalEntityId === null || ! str_starts_with($path, '/legal/') || str_contains($path, 'entity=')) {
            return $path;
        }

        return $path.(str_contains($path, '?') ? '&' : '?').'entity='.$legalEntityId;
    }

    /** The page of what an approval was asked for, or null where that is read on no page of its own. */
    public static function ofApproval(Approval $approval): ?string
    {
        $record = self::CALLED[$approval->subject_type] ?? $approval->subject_type;

        if ($approval->subject_id === null || ! is_string($record)) {
            return null;
        }

        if ($record === CountryPackVersion::class) {
            return self::about(CountryPackVersion::query()->whereKey($approval->subject_id)->first(['id', 'country_pack_id']));
        }

        return isset(self::PAGES[$record])
            ? self::of(self::PAGES[$record].$approval->subject_id, $approval->legal_entity_id === null ? null : (int) $approval->legal_entity_id)
            : null;
    }

    /** The page a record is read on: its own, or the page of what it is a part of. */
    public static function about(?Model $record): ?string
    {
        return match (true) {
            $record === null => null,
            isset(self::PAGES[$record::class]) => self::PAGES[$record::class].$record->getKey(),
            // What was asked for is read beside the finding it was asked about.
            $record instanceof LegalAuditRemediationRequest => $record->books_audit_finding_id === null
                ? self::PAGES[LegalAuditRun::class].$record->finding->legal_audit_run_id
                : self::PAGES[BooksAuditFinding::class].$record->books_audit_finding_id,
            // A rule says nothing until a version of it does, so it is read with its pack.
            $record instanceof LegalRule => self::PAGES[CountryPack::class].$record->country_pack_id.'?rule='.$record->id,
            $record instanceof CountryPackVersion => self::PAGES[CountryPack::class].$record->country_pack_id.'?version='.$record->id,
            $record instanceof LegalLifecycleStage => self::PAGES[LegalEntity::class].$record->legal_entity_id.'/lifecycle',
            $record instanceof ComplianceRecord => DueItem::page((string) $record->module_key, DueItem::RECORD, (int) $record->id),
            $record instanceof ComplianceRequirement => DueItem::page((string) $record->module_key, DueItem::REQUIREMENT, (int) $record->id),
            // A company stands in the centre by the audit of its books.
            $record instanceof Company => '/legal/audit?company='.$record->id,
            default => null,
        };
    }
}
