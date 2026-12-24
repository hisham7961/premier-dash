<?php

declare(strict_types=1);

namespace App\Domain\Legal\Capabilities;

/**
 * Every part of the compliance centre, once.
 *
 * The middleware in front of `legal/` looks an address up here, both clients draw their menus from
 * what it says, and the commands on the schedule ask it whose turn it is. An address nobody declared
 * fails `CapabilityRegisterTest`, so a new page cannot arrive outside it.
 *
 * Every part is shipped on. Thirteen cannot be turned off, because the others stand on them: without the
 * companies, the places and their rules, the papers, the approvals and the policies that refuse an
 * operation, a part that is on would answer wrongly instead of not at all.
 */
final class CapabilityRegister
{
    public const ADVISORS = 'advisors';

    public const AUDIT = 'audit';

    public const CLOSING = 'closing';

    public const CONTROLS = 'controls';

    public const CORRESPONDENCE = 'correspondence';

    public const DATA_ROOM = 'dataRoom';

    public const FILINGS = 'filings';

    public const MONITORING = 'monitoring';

    public const OFFICER = 'officer';

    public const PRODUCTS = 'products';

    public const RISKS = 'risks';

    public const TAX_LEDGER = 'taxLedger';

    public const TAX_REGISTRATIONS = 'taxRegistrations';

    public const TECHNOLOGY = 'technology';

    public const WORKSPACE = 'workspace';

    /** The registers of two pages over one set of addresses, open while either of the two is on. */
    private const COMPLIANCE_ADDRESSES = [
        'compliance-modules', 'compliance-places', 'compliance-records', 'compliance-reports', 'compliance-requirements', 'internal-controls', 'sanctions-lists',
    ];

    private const COMPLIANCE_OF_AN_ENTITY = [
        'compliance-due-items', 'compliance-modules', 'compliance-notices', 'compliance-records', 'compliance-reports',
        'compliance-requirements', 'compliance-workflows', 'internal-controls', 'invoice-readiness', 'legal-knowledge',
        'sanctions-matches', 'sanctions-runs', 'sanctions-screening',
    ];

    /** What can be written on a tax register that is off: what was paid, given back, assessed or ended, and which entry of the books it is. */
    private const ENDS_A_LIABILITY = [
        'POST entities/{entity}/tax-payments', 'DELETE tax-payments/{payment}', 'POST tax-payments/{payment}/document',
        'POST entities/{entity}/tax-book-entries', 'DELETE tax-book-entries/{entry}', 'POST tax-book-entries/{entry}/document',
        'POST entities/{entity}/tax-refund-claims', 'POST tax-refund-claims/{claim}/steps',
        'POST entities/{entity}/tax-liability-events', 'DELETE tax-liability-events/{event}',
    ];

    /** And about a return that was approved before: that it was handed in, and what the authority said, or says when it is asked. */
    private const ENDS_A_RETURN = [
        'POST filings/{filing}/submissions', 'PUT filings/submissions/{submission}/receipt', 'PUT filings/submissions/{submission}/outcome',
        'POST filings/submissions/{submission}/check',
    ];

    /** @var array<string, Capability>|null */
    private static ?array $all = null;

    /** @return array<string, Capability> in the order the centre draws them */
    public static function all(): array
    {
        return self::$all ??= array_column(array_map(
            static fn (Capability $one): array => [$one->key, $one],
            self::declared(),
        ), 1, 0);
    }

    public static function find(string $key): ?Capability
    {
        return self::all()[$key] ?? null;
    }

    /** @return list<string> */
    public static function thatMayRest(): array
    {
        return array_values(array_map(
            static fn (Capability $one): string => $one->key,
            array_filter(self::all(), static fn (Capability $one): bool => $one->mayRest),
        ));
    }

    /**
     * Whose an address under `legal/` is, with its parameters as they are declared:
     * `entities/{entity}/compliance-records/{record}`.
     *
     * Two pages can share a register, and an address of it is open while either is on. None means
     * that nobody declared the address, which a test fails on.
     *
     * @return list<Capability>
     */
    public static function owners(string $address): array
    {
        $parts = explode('/', trim($address, '/'));
        $below = $parts[0] === 'entities' ? ($parts[2] ?? null) : null;

        return array_values(array_filter(self::all(), static fn (Capability $one): bool => $below === null
            ? in_array($parts[0], $one->addresses, true)
            : in_array($below, $one->ofAnEntity, true)));
    }

    /** The part that owns a notice, or null for one that belongs to a part that is always on. */
    public static function ownerOfNotice(string $type): ?Capability
    {
        foreach (self::all() as $one) {
            if ($one->mayRest && in_array($type, $one->notices, true)) {
                return $one;
            }
        }

        return null;
    }

    /**
     * The notices that are about the centre, without those of the parts named.
     *
     * @param  list<string>  $without  parts, as `CapabilityStates::offForReader()` gives them
     * @return list<string>
     */
    public static function notices(array $without = []): array
    {
        return array_merge(...array_column(array_diff_key(self::all(), array_flip($without)), 'notices'));
    }

    /** @return list<Capability> */
    private static function declared(): array
    {
        return [
            new Capability('overview', false, addresses: ['choices', 'control-tower', 'search'], ofAnEntity: ['amounts']),
            new Capability('status', false,
                addresses: ['obligations', 'status'],
                ofAnEntity: ['evidence', 'obligations'],
                work: ['legal-obligation-evaluation', 'notifications-legal-deadlines', 'notifications-escalate'],
                notices: ['legal_deadline_approaching', 'legal_obligation_overdue', 'legal_renewal_due'],
                waitsFor: [Prerequisite::APPROVED_RULES],
                betterWith: [Prerequisite::QUALIFIED_REVIEW],
            ),
            new Capability('discovery', false,
                addresses: ['discovery'],
                waitsFor: [Prerequisite::APPROVED_RULES],
                betterWith: [Prerequisite::QUALIFIED_REVIEW],
            ),

            new Capability('entities', false,
                addresses: ['entities', 'fact-keys'],
                ofAnEntity: [
                    'access', 'activities', 'authorities', 'bank-openings', 'capital', 'changes', 'companies', 'completeness',
                    'establishments', 'facts', 'footprint', 'form-of-company', 'lifecycle', 'memory', 'ownership', 'promotion',
                    'registrations', 'timeline', 'twin',
                ],
                work: ['legal-licence-renewals'],
                betterWith: [Prerequisite::ODOO_ACCOUNT, Prerequisite::CORPORATE_REGISTER],
            ),
            new Capability('governance', true,
                addresses: ['governance-act-kinds'],
                ofAnEntity: ['governance-acts', 'governance-standing', 'successions'],
                betterWith: [Prerequisite::APPROVED_RULES, Prerequisite::QUALIFIED_REVIEW, Prerequisite::AUTHORITY_PAPERS],
            ),
            new Capability('onboarding', true, addresses: ['onboarding'], ofAnEntity: ['books', 'onboarding'], betterWith: [Prerequisite::ODOO_ACCOUNT]),

            new Capability('jurisdictions', false,
                addresses: ['authorities', 'jurisdictions'],
                waitsFor: [Prerequisite::OFFICIAL_TEXTS, Prerequisite::APPROVED_RULES],
                betterWith: [Prerequisite::QUALIFIED_REVIEW, Prerequisite::LANGUAGE_MODEL, Prerequisite::WEB_SEARCH],
            ),
            new Capability('rules', false,
                addresses: ['packs', 'rule-grammar', 'rule-versions', 'rules'],
                waitsFor: [Prerequisite::OFFICIAL_TEXTS, Prerequisite::QUALIFIED_REVIEW],
                betterWith: [Prerequisite::LANGUAGE_MODEL],
            ),
            new Capability('sources', false,
                addresses: ['changes', 'law-research', 'observed-sources', 'restatements', 'sources'],
                ofAnEntity: ['law-research'],
                work: ['legal-law-discovery', 'legal-source-monitoring', 'legal-uncompared-texts'],
                notices: ['legal_regulation_changed', 'legal_source_unreachable'],
                waitsFor: [Prerequisite::OFFICIAL_TEXTS, Prerequisite::QUALIFIED_REVIEW],
                betterWith: [Prerequisite::PERMISSION_TO_READ, Prerequisite::LANGUAGE_MODEL, Prerequisite::WEB_SEARCH],
            ),

            new Capability('taxPosition', true,
                addresses: ['tax-workings'],
                ofAnEntity: ['tax-alternatives', 'tax-position', 'tax-reconciliation', 'tax-working', 'tax-workings', 'taxes-abroad'],
                waitsFor: [Prerequisite::BOOKS, Prerequisite::APPROVED_RULES],
                betterWith: [Prerequisite::ODOO_ACCOUNT, Prerequisite::QUALIFIED_REVIEW],
            ),
            new Capability('otherTaxes', true,
                ofAnEntity: ['other-taxes', 'tax-withholding'],
                waitsFor: [Prerequisite::BOOKS, Prerequisite::APPROVED_RULES],
                betterWith: [Prerequisite::ODOO_ACCOUNT, Prerequisite::QUALIFIED_REVIEW],
            ),
            // Turned off, it takes on nothing new. What is owed is owed all the same, so the register can be
            // read and what ends a liability can still be written down.
            new Capability(self::TAX_LEDGER, true,
                addresses: [
                    'tax-book-entries', 'tax-credits', 'tax-liability-events', 'tax-payments', 'tax-period-results', 'tax-provisions', 'tax-refund-claims',
                    'tax-settlements',
                ],
                ofAnEntity: [
                    'tax-book-entries', 'tax-credits', 'tax-lateness', 'tax-liability-events', 'tax-loss-schedule', 'tax-payments', 'tax-period-results',
                    'tax-provisions', 'tax-refund-claims', 'tax-registers', 'tax-settlements', 'tax-withheld-abroad',
                ],
                betterWith: [Prerequisite::BOOKS, Prerequisite::APPROVED_RULES, Prerequisite::AUTHORITY_PAPERS],
                keepsRecords: true,
                whileOff: self::ENDS_A_LIABILITY,
            ),
            new Capability(self::TAX_REGISTRATIONS, true,
                addresses: ['tax-registrations'],
                ofAnEntity: ['tax-registrations', 'tax-standing'],
                waitsFor: [Prerequisite::APPROVED_RULES],
                betterWith: [Prerequisite::QUALIFIED_REVIEW],
                keepsRecords: true,
            ),
            new Capability('thresholds', true, ofAnEntity: ['thresholds'], waitsFor: [Prerequisite::BOOKS, Prerequisite::APPROVED_RULES], betterWith: [Prerequisite::ODOO_ACCOUNT]),
            new Capability(self::FILINGS, true,
                addresses: ['custom-reports', 'filing-connections', 'filing-forms', 'filing-layouts', 'filings', 'tax-adjustments', 'tax-place-figures', 'taxonomies'],
                ofAnEntity: ['filing-draft', 'filing-options', 'tax-adjustments', 'tax-place-figures'],
                work: ['legal-filing-recheck', 'legal-filing-answers'],
                notices: ['legal_filing_answered'],
                waitsFor: [Prerequisite::OFFICIAL_FORMS, Prerequisite::QUALIFIED_REVIEW],
                betterWith: [Prerequisite::BOOKS, Prerequisite::AUTHORITY_CONNECTION, Prerequisite::TAXONOMY_VALIDATOR],
                keepsRecords: true,
                whileOff: self::ENDS_A_RETURN,
            ),
            // What is set here is about the companies and the taxes of an Odoo account.
            new Capability('tax', false, waitsFor: [Prerequisite::ODOO_ACCOUNT]),

            new Capability(self::AUDIT, true,
                ofAnEntity: ['audit-findings', 'audit-runs', 'books', 'books-audit'],
                work: ['books-audit', 'notifications-audit-findings'],
                notices: ['audit_findings'],
                waitsFor: [Prerequisite::BOOKS],
                betterWith: [Prerequisite::ODOO_ACCOUNT, Prerequisite::QUALIFIED_REVIEW],
            ),
            new Capability(self::CLOSING, true,
                addresses: ['closing'],
                work: ['legal-closing-recheck', 'notifications-closing-unfinished'],
                notices: ['legal_closing_unfinished'],
                waitsFor: [Prerequisite::BOOKS, Prerequisite::QUALIFIED_REVIEW],
                betterWith: [Prerequisite::ODOO_ACCOUNT],
            ),

            new Capability('industries', true, addresses: ['activity-coverage'], waitsFor: [Prerequisite::APPROVED_RULES]),
            new Capability(self::PRODUCTS, true,
                addresses: [
                    'product-adverse-events', 'product-claims', 'product-files', 'product-parties', 'product-priorities',
                    'product-recalls', 'product-site-certificates', 'product-sites', 'product-summary', 'product-vocabulary',
                    'products',
                ],
                ofAnEntity: ['product-parties'],
                notices: ['product_paper_expiring', 'legal_product_case'],
                waitsFor: [Prerequisite::AUTHORITY_PAPERS, Prerequisite::QUALIFIED_REVIEW],
                betterWith: [Prerequisite::ODOO_ACCOUNT, Prerequisite::APPROVED_RULES],
            ),
            new Capability(self::TECHNOLOGY, true,
                addresses: self::COMPLIANCE_ADDRESSES,
                ofAnEntity: self::COMPLIANCE_OF_AN_ENTITY,
                work: ['compliance-register-upkeep'],
                waitsFor: [Prerequisite::APPROVED_RULES],
                betterWith: [Prerequisite::QUALIFIED_REVIEW, Prerequisite::EINVOICING_NETWORK],
            ),

            new Capability('crossBorder', true,
                addresses: ['arrangements', 'group-comparison', 'intercompany-links', 'treaties'],
                ofAnEntity: ['arrangements', 'crossings', 'dealings', 'presences', 'related-parties', 'transfer-pricing'],
                waitsFor: [Prerequisite::ODOO_ACCOUNT, Prerequisite::APPROVED_RULES, Prerequisite::QUALIFIED_REVIEW],
            ),
            new Capability('expansion', true,
                addresses: ['expansion-choices', 'expansion-dimensions', 'expansion-studies'],
                waitsFor: [Prerequisite::OFFICIAL_TEXTS, Prerequisite::APPROVED_RULES],
                betterWith: [Prerequisite::QUALIFIED_REVIEW],
            ),
            new Capability('simulator', true, addresses: ['simulation-types', 'simulation-vocabulary', 'simulations'], waitsFor: [Prerequisite::APPROVED_RULES], betterWith: [Prerequisite::ODOO_ACCOUNT]),

            new Capability(self::RISKS, true,
                addresses: ['risk-vocabulary', 'risks'],
                ofAnEntity: ['penalty-exposure', 'penalty-forecast', 'risk-heatmap', 'risks'],
                betterWith: [Prerequisite::APPROVED_RULES, Prerequisite::QUALIFIED_REVIEW],
            ),
            new Capability('cases', true, addresses: ['case-vocabulary', 'cases'], ofAnEntity: ['cases', 'cost-budget', 'legal-cost-entries', 'legal-costs'], waitsFor: [Prerequisite::QUALIFIED_REVIEW]),
            new Capability(self::CONTROLS, true,
                addresses: self::COMPLIANCE_ADDRESSES,
                ofAnEntity: self::COMPLIANCE_OF_AN_ENTITY,
                work: ['compliance-register-upkeep'],
                notices: ['legal_sanctions_match'],
                waitsFor: [Prerequisite::APPROVED_RULES],
                betterWith: [
                    Prerequisite::SANCTIONS_LISTS, Prerequisite::CORPORATE_REGISTER, Prerequisite::INSURER_RECORDS,
                    Prerequisite::PAYROLL_SYSTEM, Prerequisite::IP_OFFICE,
                ],
            ),

            new Capability('documents', false,
                addresses: ['document-vocabulary', 'documents', 'contract-words'],
                ofAnEntity: ['advisor-packs', 'documents', 'contract-texts'],
                work: ['prune-legal-documents'],
                betterWith: [Prerequisite::LANGUAGE_MODEL],
            ),
            new Capability(self::CORRESPONDENCE, true,
                addresses: ['correspondence', 'correspondence-vocabulary', 'mailboxes'],
                ofAnEntity: ['correspondence'],
                work: ['grade-correspondence'],
                betterWith: [Prerequisite::MAIL_SERVICE, Prerequisite::AUTHORITY_CONNECTION, Prerequisite::LANGUAGE_MODEL],
            ),

            new Capability('calendar', true, addresses: ['calendar'], ofAnEntity: ['calendar'], waitsFor: [Prerequisite::APPROVED_RULES]),
            // What was given to somebody is told as part of what waits for them, while the page it is read
            // on is turned on.
            new Capability('inbox', false, addresses: ['inbox', 'standing-tasks', 'tasks'], work: ['legal-standing-tasks'], notices: ['legal_work_given']),
            // Whatever would leave the platform is asked for, stopped and written down beside the approvals.
            new Capability('approvals', false,
                addresses: ['approvals'],
                ofAnEntity: ['outward'],
                work: ['notifications-legal-approvals'],
                notices: ['legal_approval_pending'],
            ),
            new Capability(self::MONITORING, true,
                addresses: ['monitoring'],
                work: ['legal-monitoring-daily', 'legal-monitoring-weekly', 'legal-monitoring-monthly', 'legal-monitoring-quarterly', 'legal-monitoring-annual'],
                notices: ['legal_monitoring'],
                betterWith: [Prerequisite::BOOKS, Prerequisite::APPROVED_RULES, Prerequisite::PERMISSION_TO_READ, Prerequisite::LANGUAGE_MODEL],
            ),

            new Capability(self::OFFICER, true,
                addresses: ['officer'],
                ofAnEntity: ['officer'],
                work: ['legal-officer'],
                notices: ['legal_officer'],
                betterWith: [Prerequisite::APPROVED_RULES, Prerequisite::BOOKS],
            ),

            // Turned off, an adviser gets into no page of the centre, whatever their engagement opens. The
            // engagements are not ended by it: they stand as they were when it is turned on again, and
            // one whose last day passed in the meantime has ended like any other.
            new Capability(self::ADVISORS, true,
                addresses: ['advisors', 'engagements', 'portal'],
                ofAnEntity: ['engagements'],
                work: ['legal-adviser-questions'],
                notices: ['legal_adviser_request'],
                waitsFor: [Prerequisite::QUALIFIED_REVIEW],
                betterWith: [Prerequisite::PROFESSIONAL_REGISTER, Prerequisite::OUTGOING_MAIL],
            ),
            // Its guests come in by an address outside this register. Turned off, no link opens a room.
            new Capability(self::DATA_ROOM, true, addresses: ['data-rooms'], ofAnEntity: ['data-rooms'], betterWith: [Prerequisite::OUTGOING_MAIL]),

            new Capability(self::WORKSPACE, true,
                ofAnEntity: ['executive-reviews', 'memory'],
                // The history and the figures of a review are there without a model. An answer is not.
                betterWith: [Prerequisite::LANGUAGE_MODEL, Prerequisite::APPROVED_RULES, Prerequisite::BOOKS],
            ),

            new Capability('settings', false,
                addresses: ['modules', 'settings'],
                // For whoever keeps the platform running, whatever is on.
                work: ['legal-work-watch'],
                notices: ['legal_work_health'],
            ),
            new Capability('guardrails', false,
                addresses: ['guardrail-vocabulary', 'guardrails'],
                ofAnEntity: ['guardrails'],
                work: ['guardrail-escalation', 'notifications-guardrails'],
                notices: ['legal_guardrail'],
                waitsFor: [Prerequisite::APPROVED_RULES],
            ),
        ];
    }
}
