<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Models\ComplianceControl;
use App\Models\ComplianceRecord;
use App\Models\ComplianceWorkflow;
use App\Models\LegalCase;
use App\Models\LegalCost;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligationEvidence;
use App\Models\LegalRule;
use App\Models\LegalSourceCheck;
use App\Models\LegalSourceVersion;
use App\Models\SanctionsScreeningRun;

/**
 * Every compliance module, declared once.
 *
 * {@see all()} is the nineteen general modules, {@see technology()} the digital and technology
 * ones, and {@see every()} both. They are one kind of thing: the same applicability, the same
 * requirement and record stores, the same screen. Privacy belongs to both workspaces and is
 * declared once.
 *
 * In code and not in a table, because two installations of one release must agree on which modules
 * exist and what each one's permission is.
 */
final class ComplianceModuleRegistry
{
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

    /* ── Digital and technology, beside the shared privacy module ────────────────────────── */

    public const HOSTING = 'hosting';

    public const CYBERSECURITY = 'cybersecurity';

    public const AI_GOVERNANCE = 'ai_governance';

    public const SOFTWARE_LICENCES = 'software_licences';

    public const E_COMMERCE = 'e_commerce';

    public const PLATFORM_RULES = 'platform_rules';

    public const DIGITAL_SERVICES = 'digital_services';

    public const DIGITAL_CONTRACTS = 'digital_contracts';

    /* ── The external sources, named so the adapter registry and the modules agree ───────── */

    public const SOURCE_SANCTIONS_LISTS = 'sanctions_lists';

    public const SOURCE_CORPORATE_REGISTER = 'corporate_register';

    public const SOURCE_EINVOICING_NETWORK = 'einvoicing_network';

    public const SOURCE_INSURER_RECORDS = 'insurer_records';

    public const SOURCE_PAYROLL_SYSTEM = 'payroll_system';

    public const SOURCE_IP_OFFICE = 'ip_office';

    /* ── What a module's page shows beside its requirements and records ───────────────────── */

    public const PANEL_SCREENING = 'screening';

    public const PANEL_CONTROLS = 'controls';

    public const PANEL_REGISTRATIONS = 'registrations';

    public const PANEL_PARTIES = 'parties';

    /** Whether the European data protection regulation reaches the entity, and who said so. */
    public const PANEL_REGIME = 'regime';

    public const PANEL_REQUIRED_AND_HELD = 'required_and_held';

    public const PANEL_MARKETS = 'markets';

    public const PANEL_INVOICE_READINESS = 'invoice_readiness';

    public const PANEL_CASES = 'cases';

    public const PANEL_CHANGES = 'changes';

    public const PANEL_WORKFLOWS = 'workflows';

    public const PANEL_KNOWLEDGE = 'knowledge';

    public const PANEL_REPORTS = 'reports';

    public const PANEL_COST = 'cost';

    public const PANEL_EVIDENCE = 'evidence';

    /** @var array<string, ComplianceModule>|null Built once per process; the declaration is constant. */
    private static ?array $modules = null;

    /** @return array<string, ComplianceModule> The nineteen general modules. */
    public static function all(): array
    {
        return self::in(ComplianceModule::CONTROLS);
    }

    /** @return array<string, ComplianceModule> The digital and technology modules, privacy among them. */
    public static function technology(): array
    {
        return self::in(ComplianceModule::TECHNOLOGY);
    }

    /** @return array<string, ComplianceModule> */
    public static function in(string $workspace): array
    {
        return array_filter(self::every(), static fn (ComplianceModule $m): bool => $m->isIn($workspace));
    }

    /** @return array<string, ComplianceModule> Every module of both workspaces, once each. */
    public static function every(): array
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
        return isset(self::every()[$key]);
    }

    /** The module, or null where nothing declares the key. */
    public static function get(string $key): ?ComplianceModule
    {
        return self::every()[$key] ?? null;
    }

    /**
     * The modules that can hold a record of their own.
     *
     * A module that keeps none is not a module whose records are all missing, so a coverage figure
     * divides by this and not by the whole list.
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
        return array_filter(self::every(), static fn (ComplianceModule $m): bool => $m->needsAnExternalSource());
    }

    /**
     * The one module a rule belongs to, or null where it is no module's.
     *
     * The first segment of its key decides, and the topic of its pack where that names nobody. One
     * rule is one module's, so a duty is never listed, counted or assessed twice.
     */
    public static function forRule(LegalRule $rule, string $topic): ?ComplianceModule
    {
        $prefix = explode('.', (string) $rule->key, 2)[0];

        foreach (self::every() as $module) {
            if (in_array($prefix, $module->rulePrefixes, true)) {
                return $module;
            }
        }

        foreach (self::every() as $module) {
            if (in_array($topic, $module->topics, true)) {
                return $module;
            }
        }

        return null;
    }

    /** @return array<string, ComplianceModule> */
    private static function declare(): array
    {
        $keyed = [];

        foreach ([...self::general(), ...self::digital()] as $module) {
            // A text its rules quote can change. Its own page says so, before what is kept about it.
            $keyed[$module->key] = $module->servesEveryEntity() ? $module : $module->opening(self::PANEL_CHANGES);
        }

        return $keyed;
    }

    /** @return list<ComplianceModule> */
    private static function general(): array
    {
        return [
            new ComplianceModule(
                key: self::BANKING_KYC,
                label: 'Banking, KYC and KYB',
                labelAr: 'البنوك واعرف عميلك واعرف منشأتك',
                permission: Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
                recordModel: ComplianceRecord::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [
                    LegalFactKey::SHAREHOLDER, LegalFactKey::ULTIMATE_BENEFICIAL_OWNER,
                    LegalFactKey::DIRECTOR, LegalFactKey::BANK_ACCOUNT,
                ],
                externalSource: self::SOURCE_CORPORATE_REGISTER,
                about: 'The people and companies a bank asks about, the documents held for each, and who confirmed them.',
                aboutAr: 'الأشخاص والشركات الذين يسأل عنهم البنك، والمستندات المحفوظة لكل منهم، ومَن أكدها.',
                rulePrefixes: ['kyc'],
                panels: [self::PANEL_PARTIES, self::PANEL_REQUIRED_AND_HELD],
            ),
            new ComplianceModule(
                key: self::AML,
                label: 'Anti-money-laundering',
                labelAr: 'مكافحة غسل الأموال',
                permission: Permissions::LEGAL_VIEW,
                recordModel: ComplianceRecord::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::ACTUAL_ACTIVITY, LegalFactKey::MARKET],
                about: 'Duties that exist only where an approved rule says the business is covered. Nothing here judges a customer or a transaction.',
                aboutAr: 'واجبات لا تقوم إلا حيث تقول قاعدة معتمدة إن المنشأة مشمولة. لا شيء هنا يحكم على عميل أو معاملة.',
                rulePrefixes: ['aml'],
            ),
            new ComplianceModule(
                key: self::SANCTIONS_SCREENING,
                label: 'Sanctions screening',
                labelAr: 'فحص قوائم العقوبات',
                permission: Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
                recordModel: SanctionsScreeningRun::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [LegalFactKey::SHAREHOLDER, LegalFactKey::ULTIMATE_BENEFICIAL_OWNER, LegalFactKey::DIRECTOR],
                externalSource: self::SOURCE_SANCTIONS_LISTS,
                about: 'Names compared with the official lists somebody has uploaded. A similar name is a question for a person, never an answer.',
                aboutAr: 'مقارنة الأسماء بالقوائم الرسمية التي رفعها أحدهم. تشابه الأسماء سؤال يجيب عنه شخص، وليس جواباً.',
                rulePrefixes: ['sanctions'],
                panels: [self::PANEL_SCREENING],
            ),
            new ComplianceModule(
                key: self::CUSTOMS,
                label: 'Customs and excise',
                labelAr: 'الجمارك والضريبة الانتقائية',
                permission: Permissions::LEGAL_VIEW,
                recordModel: ComplianceRecord::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [LegalFactKey::SUPPLIER_COUNTRY, LegalFactKey::CUSTOMER_COUNTRY, LegalFactKey::LICENSED_ACTIVITY],
                about: 'Import and export declarations as they were made to customs, with the registrations behind them. No tariff is connected, so no duty is worked out here.',
                aboutAr: 'بيانات الاستيراد والتصدير كما قُدّمت إلى الجمارك، والتسجيلات التي تستند إليها. لا توجد تعريفة جمركية مرتبطة، فلا يُحتسب هنا أي رسم.',
                topics: ['customs_and_trade'],
                rulePrefixes: ['customs', 'excise'],
                panels: [self::PANEL_REGISTRATIONS],
            ),
            new ComplianceModule(
                key: self::EMPLOYMENT_LABOUR,
                label: 'Employment and labour',
                labelAr: 'العمل والعمالة',
                permission: Permissions::LEGAL_VIEW,
                recordModel: ComplianceRecord::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [LegalFactKey::EMPLOYEE_COUNT, LegalFactKey::LICENSED_ACTIVITY],
                externalSource: self::SOURCE_PAYROLL_SYSTEM,
                about: 'Employment contracts, permits and residence documents and when they run out. No payroll or attendance system is connected, so nothing here speaks about pay or hours.',
                aboutAr: 'عقود العمل والتصاريح والإقامات ومتى تنتهي. لا يوجد نظام رواتب أو حضور مرتبط، فلا يُذكر هنا شيء عن الأجور أو ساعات العمل.',
                topics: ['employment', 'payroll_and_social'],
                rulePrefixes: ['labour'],
                panels: [self::PANEL_REGISTRATIONS],
            ),
            new ComplianceModule(
                key: self::INTELLECTUAL_PROPERTY,
                label: 'Intellectual property and trademarks',
                labelAr: 'الملكية الفكرية والعلامات التجارية',
                permission: Permissions::LEGAL_VIEW,
                recordModel: ComplianceRecord::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [LegalFactKey::MARKET, LegalFactKey::LICENSED_ACTIVITY],
                externalSource: self::SOURCE_IP_OFFICE,
                about: 'Trademarks, patents, designs and domains the business owns or uses, and when each must be renewed.',
                aboutAr: 'العلامات التجارية والبراءات والتصاميم والنطاقات التي تملكها المنشأة أو تستخدمها، وموعد تجديد كل منها.',
                rulePrefixes: ['ip'],
            ),
            new ComplianceModule(
                key: self::INSURANCE,
                label: 'Insurance cover',
                labelAr: 'التغطية التأمينية',
                permission: Permissions::LEGAL_VIEW,
                recordModel: ComplianceRecord::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::EMPLOYEE_COUNT],
                externalSource: self::SOURCE_INSURER_RECORDS,
                about: 'The cover the business holds beside the cover approved rules ask for.',
                aboutAr: 'التغطية التي تحملها المنشأة إلى جانب التغطية التي تشترطها القواعد المعتمدة.',
                rulePrefixes: ['insurance'],
                panels: [self::PANEL_REQUIRED_AND_HELD],
            ),
            new ComplianceModule(
                key: self::PRIVACY,
                label: 'Privacy and data protection',
                labelAr: 'الخصوصية وحماية البيانات',
                permission: Permissions::LEGAL_VIEW,
                recordModel: ComplianceRecord::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [LegalFactKey::MARKET, LegalFactKey::CUSTOMER_COUNTRY],
                about: 'What personal data is used for, who asked about theirs, what went wrong, and where data travels.',
                aboutAr: 'فيمَ تُستخدم البيانات الشخصية، ومَن سأل عن بياناته، وما الذي حدث لها، وإلى أين تنتقل.',
                workspaces: [ComplianceModule::CONTROLS, ComplianceModule::TECHNOLOGY],
                panels: [self::PANEL_REGIME],
                topics: ['data_and_privacy'],
                rulePrefixes: ['privacy'],
            ),
            new ComplianceModule(
                key: self::E_INVOICING,
                label: 'E-invoicing readiness',
                labelAr: 'جاهزية الفوترة الإلكترونية',
                permission: Permissions::LEGAL_VIEW,
                recordModel: null,
                absentBecause: 'Nothing is stored here: each invoice is checked against the synchronised copy when you open the page.',
                absentBecauseAr: 'لا يُحفظ شيء هنا: تُفحص كل فاتورة على النسخة المتزامنة عند فتح الصفحة.',
                applicabilityInputs: [LegalFactKey::TAX_CLASSIFICATION, LegalFactKey::LICENSED_ACTIVITY],
                externalSource: self::SOURCE_EINVOICING_NETWORK,
                about: 'Which issued invoices carry the fields an electronic invoice needs, and which are missing something.',
                aboutAr: 'أي الفواتير الصادرة تحمل الحقول التي تحتاجها الفاتورة الإلكترونية، وأيها ينقصه شيء.',
                rulePrefixes: ['e_invoicing'],
                panels: [self::PANEL_INVOICE_READINESS],
            ),
            new ComplianceModule(
                key: self::LICENCES_PERMITS,
                label: 'Licences and permits',
                labelAr: 'الرخص والتصاريح',
                permission: Permissions::LEGAL_VIEW,
                recordModel: LegalEntityRegistration::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::ACTUAL_ACTIVITY, LegalFactKey::LICENCE],
                about: 'What the business is allowed to do, by whom and until when, beside what approved rules require it to hold.',
                aboutAr: 'ما يُسمح للمنشأة به، ومن أي جهة وحتى متى، إلى جانب ما تشترط القواعد المعتمدة أن تحمله.',
                topics: ['licensing'],
                rulePrefixes: ['permit'],
                panels: [self::PANEL_REGISTRATIONS, self::PANEL_REQUIRED_AND_HELD],
            ),
            new ComplianceModule(
                key: self::CONTRACTS,
                label: 'Contract management',
                labelAr: 'إدارة العقود',
                permission: Permissions::LEGAL_VIEW,
                recordModel: ComplianceRecord::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [LegalFactKey::RELATED_PARTY, LegalFactKey::MARKET],
                about: 'Contracts and leases, what each side owes, and the last day to give notice.',
                aboutAr: 'العقود وعقود الإيجار، وما على كل طرف، وآخر يوم للإشعار.',
                rulePrefixes: ['contract'],
            ),
            new ComplianceModule(
                key: self::LEGAL_CASES,
                label: 'Legal cases and disputes',
                labelAr: 'القضايا والمنازعات القانونية',
                permission: Permissions::LEGAL_VIEW,
                recordModel: LegalCase::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [LegalFactKey::MARKET],
                about: 'Open and closed matters, their hearings and what is at stake.',
                aboutAr: 'القضايا المفتوحة والمغلقة وجلساتها وما قد يترتب عليها.',
                panels: [self::PANEL_CASES],
            ),
            new ComplianceModule(
                key: self::REGULATORY_CHANGE_IMPACT,
                label: 'Regulatory change impact',
                labelAr: 'أثر التغيّر التنظيمي',
                permission: Permissions::LEGAL_VIEW,
                recordModel: LegalSourceCheck::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::MARKET],
                about: 'A change found in an official source, and the rules, entities and requirements that rest on it.',
                aboutAr: 'تغيّر رُصد في مصدر رسمي، والقواعد والكيانات والمتطلبات التي تستند إليه.',
                panels: [self::PANEL_CHANGES],
            ),
            new ComplianceModule(
                key: self::COMPLIANCE_WORKFLOWS,
                label: 'Compliance workflow builder',
                labelAr: 'بنّاء مسارات الامتثال',
                permission: Permissions::LEGAL_VIEW,
                recordModel: ComplianceWorkflow::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [],
                about: 'A sequence of steps with an owner, a due date and the evidence each one needs before the next can start.',
                aboutAr: 'خطوات متتالية لكل منها مسؤول وموعد ودليل مطلوب قبل أن تبدأ التالية.',
                panels: [self::PANEL_WORKFLOWS],
            ),
            new ComplianceModule(
                key: self::LEGAL_KNOWLEDGE_SEARCH,
                label: 'Legal knowledge search',
                labelAr: 'البحث في المعرفة القانونية',
                permission: Permissions::LEGAL_VIEW,
                recordModel: LegalSourceVersion::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [],
                about: 'A search over the stored text of official sources, with the document, version and passage each result comes from.',
                aboutAr: 'بحث في النصوص المحفوظة من المصادر الرسمية، مع المستند والنسخة والفقرة لكل نتيجة.',
                panels: [self::PANEL_KNOWLEDGE],
            ),
            new ComplianceModule(
                key: self::COMPLIANCE_REPORTS,
                label: 'Compliance report builder',
                labelAr: 'بنّاء تقارير الامتثال',
                permission: Permissions::LEGAL_VIEW,
                recordModel: null,
                absentBecause: 'Compliance reports are built, saved and exported with the platform\'s own reports.',
                absentBecauseAr: 'تُبنى تقارير الامتثال وتُحفظ وتُصدَّر مع تقارير المنصة نفسها.',
                applicabilityInputs: [],
                about: 'Registers, requirements and due dates as reports you can filter, save and export.',
                aboutAr: 'السجلات والمتطلبات والمواعيد كتقارير يمكن تصفيتها وحفظها وتصديرها.',
                panels: [self::PANEL_REPORTS],
            ),
            new ComplianceModule(
                key: self::LEGAL_COST_FORECAST,
                label: 'Legal cost forecast',
                labelAr: 'توقُّع التكلفة القانونية',
                permission: Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
                recordModel: LegalCost::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [],
                about: 'What legal work has cost, and what the next months may cost where there is enough history to say.',
                aboutAr: 'ما كلّفه العمل القانوني، وما قد تكلّفه الأشهر المقبلة حيث يكفي السجل لقول ذلك.',
                panels: [self::PANEL_COST],
            ),
            new ComplianceModule(
                key: self::INTERNAL_CONTROLS,
                label: 'Internal controls',
                labelAr: 'الضوابط الداخلية',
                permission: Permissions::LEGAL_VIEW,
                recordModel: ComplianceControl::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [],
                about: 'The checks the business runs on itself, when each was last tested, and the failures still open. Declarations of interest and gifts are kept here too.',
                aboutAr: 'الفحوص التي تجريها المنشأة على نفسها، ومتى اختُبر كل منها آخر مرة، والإخفاقات التي لم تُغلق. وتُحفظ هنا أيضاً الإفصاحات عن المصالح والهدايا.',
                rulePrefixes: ['controls', 'anti_bribery'],
                panels: [self::PANEL_CONTROLS],
            ),
            new ComplianceModule(
                key: self::COMPLIANCE_EVIDENCE,
                label: 'Compliance evidence',
                labelAr: 'أدلة الامتثال',
                permission: Permissions::LEGAL_VIEW,
                recordModel: LegalObligationEvidence::class,
                absentBecause: null,
                absentBecauseAr: null,
                applicabilityInputs: [],
                about: 'The documents relied on in every area, at the version they were relied on.',
                aboutAr: 'المستندات التي يُستند إليها في كل المجالات، بالنسخة التي استُند إليها.',
                panels: [self::PANEL_EVIDENCE],
            ),
        ];
    }

    /** @return list<ComplianceModule> */
    private static function digital(): array
    {
        $module = static fn (
            string $key, string $label, string $labelAr, string $about, string $aboutAr, array $prefixes, array $inputs, bool $byMarket = false,
        ): ComplianceModule => new ComplianceModule(
            key: $key,
            label: $label,
            labelAr: $labelAr,
            permission: Permissions::LEGAL_VIEW,
            recordModel: ComplianceRecord::class,
            absentBecause: null,
            absentBecauseAr: null,
            applicabilityInputs: $inputs,
            about: $about,
            aboutAr: $aboutAr,
            workspaces: [ComplianceModule::TECHNOLOGY],
            rulePrefixes: $prefixes,
            panels: $byMarket ? [self::PANEL_MARKETS] : [],
            followsTheMarket: $byMarket,
        );

        $activity = [LegalFactKey::ACTUAL_ACTIVITY, LegalFactKey::LICENSED_ACTIVITY];

        return [
            $module(
                self::HOSTING, 'Hosting and data location', 'الاستضافة وموقع البيانات',
                'The services digital operations rest on, where each keeps data, and where that data has to be.',
                'الخدمات التي يقوم عليها العمل الرقمي، وأين تحفظ كل منها البيانات، وأين يجب أن تكون.',
                ['hosting'], $activity,
            ),
            $module(
                self::CYBERSECURITY, 'Cybersecurity', 'الأمن السيبراني',
                'Security duties, the controls that answer them, and the assessments and certificates behind those controls.',
                'واجبات الأمن، والضوابط التي تستجيب لها، والتقييمات والشهادات التي تسندها.',
                ['cybersecurity'], $activity,
            ),
            $module(
                self::AI_GOVERNANCE, 'Artificial intelligence', 'الذكاء الاصطناعي',
                'The AI systems in use, what data each receives, how far it decides and who oversees it.',
                'أنظمة الذكاء الاصطناعي المستخدمة، وما البيانات التي يتلقاها كل منها، وإلى أي حد يقرر، ومَن يشرف عليه.',
                ['ai'], $activity,
            ),
            $module(
                self::SOFTWARE_LICENCES, 'Software licences', 'تراخيص البرامج',
                'What the business may use and how much of it is in use, and the open-source parts inside its own software.',
                'ما يحق للمنشأة استخدامه وكم تستخدم منه، والمكوّنات مفتوحة المصدر داخل برامجها.',
                ['software'], $activity,
            ),
            $module(
                self::E_COMMERCE, 'Selling online', 'البيع عبر الإنترنت',
                'The policies customers read, version by version, and the consumer duties of each market.',
                'السياسات التي يقرؤها العملاء نسخة بعد نسخة، وواجبات حماية المستهلك في كل سوق.',
                ['consumer', 'e_commerce'], [LegalFactKey::MARKET, LegalFactKey::CUSTOMER_COUNTRY], byMarket: true,
            ),
            $module(
                self::PLATFORM_RULES, 'App stores and platforms', 'متاجر التطبيقات والمنصات',
                'Developer accounts, the apps under them and the platform rules each must follow. A platform\'s rule is not a country\'s law.',
                'حسابات المطوّرين والتطبيقات التابعة لها وقواعد المنصات التي يتبعها كل منها. قاعدة المنصة ليست قانون دولة.',
                [], $activity,
            ),
            $module(
                self::DIGITAL_SERVICES, 'Digital services by market', 'الخدمات الرقمية بحسب السوق',
                'What each market calls the services offered there, and the duties that follow from that.',
                'كيف يصنّف كل سوق الخدمات المقدَّمة فيه، والواجبات المترتبة على ذلك.',
                ['digital_service'], [LegalFactKey::MARKET, LegalFactKey::ACTUAL_ACTIVITY], byMarket: true,
            ),
            $module(
                self::DIGITAL_CONTRACTS, 'Electronic contracts', 'العقود الإلكترونية',
                'Contracts people accept on screen: how they accept, and what proof is kept.',
                'عقود يقبلها الأشخاص على الشاشة: كيف يقبلونها وما الدليل المحفوظ.',
                ['e_signature'], $activity,
            ),
        ];
    }
}
