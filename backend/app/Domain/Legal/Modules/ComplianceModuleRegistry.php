<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Models\ComplianceControl;
use App\Models\LegalCase;
use App\Models\LegalCost;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligationEvidence;
use App\Models\LegalSourceCheck;
use App\Models\LegalSourceVersion;
use App\Models\SanctionsScreeningRun;

/**
 * The nineteen compliance modules §24 names, declared once — R24.1.
 *
 * ## One answer to "which compliance modules exist"
 *
 * In code, not in the database, following the registry idiom this repository already uses for
 * report definitions, notification types, widget kinds and metrics. The reason is the same in each
 * case: a catalogue in a table is a catalogue that can differ between two installations of the
 * same release, and a module's permission is not a thing an administrator should be able to edit
 * into something wider by hand.
 *
 * ## `recordModel` names where a module's records live **today**
 *
 * That is the rule, and it is narrow on purpose. It names the table this module's own records are
 * stored in now; `null` means a record of this module's own kind cannot be stored at all yet, and
 * then `absentBecause` says what is missing in both languages.
 *
 * Nine of the nineteen are null, and listing them as null is the point. §24 forbids a module that
 * ships as "a placeholder menu entry", and the way that failure actually arrives is not a blank
 * screen — it is a registry that names a plausible neighbouring table, a navigation entry built on
 * the strength of it, and a reader who concludes from an empty list that there is nothing to
 * report. A module that cannot hold a record says so here, once, where the navigation and the
 * coverage count both read it.
 *
 * The three modules whose store is new in this workstream — sanctions screening, internal controls
 * and legal cost — are not special cases of that rule; they are the ones that stopped being null.
 *
 * ## `externalSource` is a prerequisite that outlives any screen
 *
 * Seven modules cannot reach a conclusion from anything in this database: an official sanctions
 * list, a commercial or beneficial-ownership register, a tax authority's clearance network, an
 * insurer's records, a payroll system, an IP office. §35 forbids simulating any of those calls, so
 * the dependency is declared beside the module rather than discovered when a screen returns
 * nothing. {@see Adapters\ExternalSourceRegistry} answers for whether any is configured.
 */
final class ComplianceModuleRegistry
{
    /*
     * ── The nineteen keys ─────────────────────────────────────────────────────────────────────
     *
     * Stable identifiers. They travel on the wire and name routes, so they are never renamed —
     * the same rule the report ids follow, and for the same reason: a key that changes breaks
     * every saved link and every exported file that cited it.
     */
    public const BANKING_KYC = 'banking_kyc';

    public const AML = 'aml';

    public const SANCTIONS_SCREENING = 'sanctions_screening';

    public const CUSTOMS = 'customs';

    public const EMPLOYMENT_LABOUR = 'employment_labour';

    public const INTELLECTUAL_PROPERTY = 'intellectual_property';

    public const INSURANCE = 'insurance';

    public const PRIVACY = 'privacy';

    public const E_INVOICING = 'e_invoicing';

    public const LICENCES_PERMITS = 'licences_permits';

    public const CONTRACTS = 'contracts';

    public const LEGAL_CASES = 'legal_cases';

    public const REGULATORY_CHANGE_IMPACT = 'regulatory_change_impact';

    public const COMPLIANCE_WORKFLOWS = 'compliance_workflows';

    public const LEGAL_KNOWLEDGE_SEARCH = 'legal_knowledge_search';

    public const COMPLIANCE_REPORTS = 'compliance_reports';

    public const LEGAL_COST_FORECAST = 'legal_cost_forecast';

    public const INTERNAL_CONTROLS = 'internal_controls';

    public const COMPLIANCE_EVIDENCE = 'compliance_evidence';

    /*
     * ── The external sources, named so the adapter registry and the modules agree ─────────────
     */
    public const SOURCE_SANCTIONS_LISTS = 'sanctions_lists';

    public const SOURCE_CORPORATE_REGISTER = 'corporate_register';

    public const SOURCE_EINVOICING_NETWORK = 'einvoicing_network';

    public const SOURCE_INSURER_RECORDS = 'insurer_records';

    public const SOURCE_PAYROLL_SYSTEM = 'payroll_system';

    public const SOURCE_IP_OFFICE = 'ip_office';

    /** @var array<string, ComplianceModule>|null Built once per process; the declaration is constant. */
    private static ?array $modules = null;

    /**
     * Every module, in the order §24 lists them.
     *
     * @return array<string, ComplianceModule>
     */
    public static function all(): array
    {
        return self::$modules ??= self::declare();
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function exists(string $key): bool
    {
        return isset(self::all()[$key]);
    }

    /** The module, or null where the key is not one of the nineteen. */
    public static function get(string $key): ?ComplianceModule
    {
        return self::all()[$key] ?? null;
    }

    /**
     * The modules that can hold a record today.
     *
     * Read by the coverage count, which must not divide by nineteen: a module with no store is not
     * a module whose records are all missing, and counting it as such would make the figure move
     * when a store is built rather than when somebody records something.
     *
     * @return array<string, ComplianceModule>
     */
    public static function withARecordStore(): array
    {
        return array_filter(self::all(), static fn (ComplianceModule $m): bool => $m->hasRecordStore());
    }

    /**
     * The modules that cannot conclude without a credentialed source outside this platform.
     *
     * @return array<string, ComplianceModule>
     */
    public static function needingAnExternalSource(): array
    {
        return array_filter(self::all(), static fn (ComplianceModule $m): bool => $m->needsAnExternalSource());
    }

    /** @return array<string, ComplianceModule> */
    private static function declare(): array
    {
        $modules = [
            new ComplianceModule(
                self::BANKING_KYC,
                'Banking, KYC and KYB',
                'البنوك واعرف عميلك واعرف منشأتك',
                // The parties themselves are the sensitive half, and this key already narrows
                // `legal.view`: holding it requires holding that. A reader with `legal.view` alone
                // sees the entity and the masked shape of its parties, never their values.
                Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
                LegalEntityFact::class,
                null,
                null,
                [
                    LegalFactKey::SHAREHOLDER,
                    LegalFactKey::ULTIMATE_BENEFICIAL_OWNER,
                    LegalFactKey::DIRECTOR,
                    LegalFactKey::BANK_ACCOUNT,
                ],
                self::SOURCE_CORPORATE_REGISTER,
            ),
            new ComplianceModule(
                self::AML,
                'Anti-money-laundering',
                'مكافحة غسل الأموال',
                Permissions::LEGAL_VIEW,
                null,
                'No anti-money-laundering record exists. The owner wrote "AML compliance when it '
                    .'applies", so this module activates only from an approved, reviewed rule that '
                    .'makes it applicable in the entity\'s jurisdiction — and no pack carries one.',
                'لا يوجد سجل لمكافحة غسل الأموال. كتب المالك "الامتثال لمكافحة غسل الأموال عند '
                    .'انطباقه"، فلا تُفعَّل هذه الوحدة إلا بقاعدة مُراجَعة معتمدة تجعلها منطبقة في '
                    .'الولاية القضائية للكيان، ولا تحمل أي حزمة قاعدة كهذه.',
                [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::ACTUAL_ACTIVITY, LegalFactKey::MARKET],
            ),
            new ComplianceModule(
                self::SANCTIONS_SCREENING,
                'Sanctions screening',
                'فحص قوائم العقوبات',
                // A screening run names people. The run and its matches are party data, and the
                // same key that masks a shareholding masks a match.
                Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
                SanctionsScreeningRun::class,
                null,
                null,
                [LegalFactKey::SHAREHOLDER, LegalFactKey::ULTIMATE_BENEFICIAL_OWNER, LegalFactKey::DIRECTOR],
                self::SOURCE_SANCTIONS_LISTS,
            ),
            new ComplianceModule(
                self::CUSTOMS,
                'Customs and excise',
                'الجمارك والضريبة الانتقائية',
                Permissions::LEGAL_VIEW,
                null,
                'The entity\'s customs and excise registrations are held as registrations, and what a '
                    .'shipment needs at a border is answered under cross-border from approved rules. '
                    .'No import or export declaration can be stored and no tariff is mirrored, so no '
                    .'duty is worked out.',
                'تُحفظ تسجيلات الجمارك والضريبة الانتقائية للكيان كتسجيلات، ويُجاب عمّا تحتاجه الشحنة '
                    .'عند الحدود في صفحة المعاملات عبر الحدود من القواعد المعتمدة. ولا يمكن حفظ أي '
                    .'بيان استيراد أو تصدير، ولا توجد تعريفة منعكسة، فلا يُحتسب أي رسم.',
                [LegalFactKey::SUPPLIER_COUNTRY, LegalFactKey::CUSTOMER_COUNTRY, LegalFactKey::LICENSED_ACTIVITY],
            ),
            new ComplianceModule(
                self::EMPLOYMENT_LABOUR,
                'Employment and labour',
                'العمل والعمالة',
                Permissions::LEGAL_VIEW,
                null,
                'No employment contract, work permit or visa can be stored, and no payroll model is '
                    .'mirrored from Odoo — so a workforce obligation has nothing to be measured '
                    .'against. The entity\'s payroll and social-insurance registrations are held as '
                    .'registrations and are a different fact.',
                'لا يمكن حفظ عقد عمل أو تصريح عمل أو تأشيرة، ولا يُنعكس أي نموذج رواتب من أودو، '
                    .'فلا يوجد ما يُقاس عليه التزام متعلق بالقوى العاملة. وتُحفظ تسجيلات الرواتب '
                    .'والتأمينات الاجتماعية للكيان كتسجيلات وهي واقعة أخرى.',
                [LegalFactKey::EMPLOYEE_COUNT, LegalFactKey::LICENSED_ACTIVITY],
                self::SOURCE_PAYROLL_SYSTEM,
            ),
            new ComplianceModule(
                self::INTELLECTUAL_PROPERTY,
                'Intellectual property and trademarks',
                'الملكية الفكرية والعلامات التجارية',
                Permissions::LEGAL_VIEW,
                null,
                'No trademark, patent, copyright or domain record exists. Filing or renewing with an '
                    .'IP office is an act outside this platform, which §35 forbids performing '
                    .'automatically — the module would record and remind, never file.',
                'لا يوجد سجل لعلامة تجارية أو براءة أو حق مؤلف أو نطاق. والتسجيل أو التجديد لدى '
                    .'مكتب الملكية الفكرية إجراء خارج هذه المنصة يمنع البند ٣٥ تنفيذه تلقائياً، '
                    .'فالوحدة تسجّل وتُذكّر ولا تُقدّم.',
                [LegalFactKey::MARKET, LegalFactKey::LICENSED_ACTIVITY],
                self::SOURCE_IP_OFFICE,
            ),
            new ComplianceModule(
                self::INSURANCE,
                'Insurance cover',
                'التغطية التأمينية',
                Permissions::LEGAL_VIEW,
                null,
                'No policy record exists, so neither the cover held nor the cover a jurisdiction and '
                    .'activity require can be stated — and an unresearched requirement must read as '
                    .'unknown rather than as satisfied.',
                'لا يوجد سجل وثائق تأمين، فلا يمكن بيان التغطية القائمة ولا التغطية التي تفرضها '
                    .'الولاية القضائية والنشاط، والمتطلب غير المبحوث يجب أن يُقرأ مجهولاً لا مستوفى.',
                [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::EMPLOYEE_COUNT],
                self::SOURCE_INSURER_RECORDS,
            ),
            new ComplianceModule(
                self::PRIVACY,
                'Privacy and data protection',
                'الخصوصية وحماية البيانات',
                Permissions::LEGAL_VIEW,
                null,
                'No record of processing activities, data-subject request or breach notification can '
                    .'be stored, and the statutory clocks those records run on would have to come '
                    .'from an approved rule version rather than a constant written in code.',
                'لا يمكن حفظ سجل أنشطة المعالجة ولا طلب صاحب بيانات ولا إخطار اختراق، والمُهل '
                    .'النظامية التي تسري عليها يجب أن تأتي من نسخة قاعدة معتمدة لا من ثابت مكتوب '
                    .'في الشيفرة.',
                [LegalFactKey::MARKET, LegalFactKey::CUSTOMER_COUNTRY],
            ),
            new ComplianceModule(
                self::E_INVOICING,
                'E-invoicing readiness',
                'جاهزية الفوترة الإلكترونية',
                Permissions::LEGAL_VIEW,
                null,
                'Readiness is derived at read time from the Odoo invoice mirror, which is read-only, '
                    .'so this module keeps no record of its own and nothing may be written back to '
                    .'an invoice. Clearance and network submission need a credentialed authority '
                    .'platform and stay blocked.',
                'تُشتقّ الجاهزية وقت القراءة من مرآة فواتير أودو، وهي للقراءة فقط، فلا تحتفظ هذه '
                    .'الوحدة بسجل خاص بها ولا يجوز الكتابة إلى أي فاتورة. ويحتاج التخليص والإرسال '
                    .'الشبكي إلى منصة جهة معتمدة ويظلّان محجوبين.',
                [LegalFactKey::TAX_CLASSIFICATION, LegalFactKey::LICENSED_ACTIVITY],
                self::SOURCE_EINVOICING_NETWORK,
            ),
            new ComplianceModule(
                self::LICENCES_PERMITS,
                'Licences and permits',
                'الرخص والتصاريح',
                Permissions::LEGAL_VIEW,
                LegalEntityRegistration::class,
                null,
                null,
                [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::ACTUAL_ACTIVITY, LegalFactKey::LICENCE],
            ),
            new ComplianceModule(
                self::CONTRACTS,
                'Contract management',
                'إدارة العقود',
                Permissions::LEGAL_VIEW,
                null,
                'No contract record exists. §22 governs the document half — a draft needs authorised '
                    .'review before official use, and clause extraction may not invent a clause the '
                    .'document does not contain.',
                'لا يوجد سجل عقود. ويحكم البند ٢٢ الشقّ المستندي: المسودة تحتاج مراجعة مخوَّلة قبل '
                    .'الاستعمال الرسمي، ولا يجوز لاستخراج البنود أن يخترع بنداً لا يحتويه المستند.',
                [LegalFactKey::RELATED_PARTY, LegalFactKey::MARKET],
            ),
            new ComplianceModule(
                self::LEGAL_CASES,
                'Legal cases and disputes',
                'القضايا والمنازعات القانونية',
                // The exposure figure inside a case needs `legal.view_financial_exposure`, applied
                // in the presenter. What is never gated is that a matter exists.
                Permissions::LEGAL_VIEW,
                LegalCase::class,
                null,
                null,
                [LegalFactKey::MARKET],
            ),
            new ComplianceModule(
                self::REGULATORY_CHANGE_IMPACT,
                'Regulatory change impact',
                'أثر التغيّر التنظيمي',
                Permissions::LEGAL_VIEW,
                LegalSourceCheck::class,
                null,
                null,
                [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::MARKET],
            ),
            new ComplianceModule(
                self::COMPLIANCE_WORKFLOWS,
                'Compliance workflow builder',
                'بنّاء مسارات الامتثال',
                Permissions::LEGAL_VIEW,
                null,
                'A workflow definition cannot be stored yet. The shared task primitive holds an '
                    .'instance\'s steps, owners, due dates and closure, but there is no definition '
                    .'record to instantiate one from — and §2 forbids a second workflow engine '
                    .'beside it.',
                'لا يمكن حفظ تعريف مسار عمل بعد. فبدائية المهام المشتركة تحمل خطوات النسخة '
                    .'ومُلّاكها ومواعيدها وإغلاقها، لكن لا يوجد سجل تعريف يُنشأ منه، ويمنع البند ٢ '
                    .'وجود محرّك مسارات ثانٍ إلى جانبها.',
                [],
            ),
            new ComplianceModule(
                self::LEGAL_KNOWLEDGE_SEARCH,
                'Legal knowledge search',
                'البحث في المعرفة القانونية',
                Permissions::LEGAL_VIEW,
                LegalSourceVersion::class,
                null,
                null,
                [],
            ),
            new ComplianceModule(
                self::COMPLIANCE_REPORTS,
                'Compliance report builder',
                'بنّاء تقارير الامتثال',
                Permissions::LEGAL_VIEW,
                null,
                'The shared report engine stores a saved definition, but no §24 module dataset is '
                    .'registered with the report catalogue, so a compliance report cannot yet be '
                    .'composed, run or exported with identical columns.',
                'يحفظ محرّك التقارير المشترك تعريفاً محفوظاً، لكن لا توجد أي مجموعة بيانات لوحدات '
                    .'البند ٢٤ مسجَّلة في فهرس التقارير، فلا يمكن بعد تأليف تقرير امتثال أو تشغيله '
                    .'أو تصديره بالأعمدة نفسها.',
                [],
            ),
            new ComplianceModule(
                self::LEGAL_COST_FORECAST,
                'Legal cost forecast',
                'توقُّع التكلفة القانونية',
                Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
                LegalCost::class,
                null,
                null,
                [],
            ),
            new ComplianceModule(
                self::INTERNAL_CONTROLS,
                'Internal controls',
                'الضوابط الداخلية',
                Permissions::LEGAL_VIEW,
                ComplianceControl::class,
                null,
                null,
                [],
            ),
            new ComplianceModule(
                self::COMPLIANCE_EVIDENCE,
                'Compliance evidence',
                'أدلة الامتثال',
                Permissions::LEGAL_VIEW,
                LegalObligationEvidence::class,
                null,
                null,
                [],
            ),
        ];

        $keyed = [];

        foreach ($modules as $module) {
            $keyed[$module->key] = $module;
        }

        return $keyed;
    }
}
