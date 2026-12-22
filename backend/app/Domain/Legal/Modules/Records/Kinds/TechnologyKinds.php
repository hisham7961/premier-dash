<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records\Kinds;

use App\Domain\Legal\Modules\ComplianceModuleRegistry as Modules;
use App\Domain\Legal\Modules\Records\RecordField as Field;
use App\Domain\Legal\Modules\Records\RecordKind;

/**
 * Security, software, artificial intelligence, app platforms, online selling and digital services.
 */
final class TechnologyKinds
{
    public const DISTRIBUTIONS = [
        'proprietary_distributed' => ['Shipped inside a proprietary product', 'ضمن منتج مغلق المصدر يُوزَّع'],
        'open_distributed' => ['Shipped inside an open-source product', 'ضمن منتج مفتوح المصدر يُوزَّع'],
        'hosted' => ['Runs on our servers only', 'يعمل على خوادمنا فقط'],
        'internal' => ['Used internally only', 'للاستخدام الداخلي فقط'],
        'not_known' => ['Not known', 'غير معروف'],
    ];

    /** What a market's rules may call an online service. Which duties follow is for its own rules to say. */
    public const SERVICE_CLASSES = [
        'mere_conduit' => ['Carries data only', 'نقل بيانات فقط'],
        'caching' => ['Caching', 'تخزين مؤقت'],
        'hosting' => ['Hosting', 'استضافة'],
        'online_platform' => ['Online platform', 'منصة إلكترونية'],
        'online_marketplace' => ['Online marketplace', 'سوق إلكترونية'],
        'very_large_platform' => ['Very large platform', 'منصة كبيرة جداً'],
        'other' => ['Another class', 'تصنيف آخر'],
    ];

    /** @return list<RecordKind> */
    public static function all(): array
    {
        return [
            new RecordKind(
                key: 'security_certification',
                module: Modules::CYBERSECURITY,
                label: 'Security certification', labelAr: 'شهادة أمن معلومات',
                plural: 'Security certifications', pluralAr: 'شهادات أمن المعلومات',
                about: 'A certificate an outside assessor issued, with its number, its scope and the day it lapses.',
                aboutAr: 'شهادة أصدرها مقيّم خارجي، برقمها ونطاقها ويوم انتهائها.',
                fields: [
                    Field::text('standard', 'Standard', 'المعيار')->required(),
                    Field::text('certificate_number', 'Certificate number', 'رقم الشهادة')->in('reference')->completes(),
                    Field::text('issuer', 'Issued by', 'جهة الإصدار')->required(),
                    Field::note('scope', 'What it covers', 'ما تغطيه')->completes(),
                    Field::date('starts_on', 'Issued on', 'تاريخ الإصدار')->in('starts_on')->required(),
                    Field::date('ends_on', 'Expires on', 'تاريخ الانتهاء')->in('ends_on')->completes(),
                ],
                expires: true,
            ),

            new RecordKind(
                key: 'security_assessment',
                module: Modules::CYBERSECURITY,
                label: 'Security assessment', labelAr: 'تقييم أمني',
                plural: 'Security assessments', pluralAr: 'التقييمات الأمنية',
                about: 'A test or review of security, who did it and what it found.',
                aboutAr: 'اختبار أو مراجعة أمنية، ومَن أجراها وما الذي وجدته.',
                fields: [
                    Field::choice('assessment_kind', 'Kind', 'النوع', [
                        'penetration_test' => ['Penetration test', 'اختبار اختراق'],
                        'vulnerability_scan' => ['Vulnerability scan', 'فحص الثغرات'],
                        'configuration_review' => ['Configuration review', 'مراجعة الإعدادات'],
                        'access_review' => ['Access review', 'مراجعة الصلاحيات'],
                        'supplier_review' => ['Supplier review', 'مراجعة مورّد'],
                        'other' => ['Other', 'أخرى'],
                    ])->required(),
                    Field::text('assessed_by', 'Carried out by', 'الجهة المنفذة')->required(),
                    Field::date('starts_on', 'Carried out on', 'تاريخ التنفيذ')->in('starts_on')->required(),
                    Field::date('review_on', 'Next one due', 'موعد التقييم التالي')->in('review_on')->completes(),
                    Field::number('open_findings', 'Findings still open', 'ملاحظات لم تُغلق')->completes(),
                    Field::note('outcome', 'Outcome', 'النتيجة')->completes(),
                ],
            ),

            new RecordKind(
                key: 'ai_system',
                module: Modules::AI_GOVERNANCE,
                label: 'AI system', labelAr: 'نظام ذكاء اصطناعي',
                plural: 'AI systems', pluralAr: 'أنظمة الذكاء الاصطناعي',
                about: 'An artificial intelligence system the business uses or offers, what it decides and who answers for it.',
                aboutAr: 'نظام ذكاء اصطناعي تستخدمه المنشأة أو تقدمه، وما الذي يقرره ومَن المسؤول عنه.',
                fields: [
                    Field::note('purpose', 'What it is used for', 'الغرض منه')->required(),
                    Field::text('provider', 'Provider or model', 'المزوّد أو النموذج')->required(),
                    Field::choice('our_role', 'Our role', 'دور المنشأة', [
                        'uses' => ['We use it', 'تستخدمه المنشأة'],
                        'offers' => ['We offer it to others', 'تقدمه المنشأة لغيرها'],
                        'develops' => ['We developed it', 'طوّرته المنشأة'],
                    ])->required(),
                    Field::choice('autonomy', 'How far it decides', 'مدى استقلاليته', [
                        'suggests' => ['It suggests, a person decides', 'يقترح ويقرر شخص'],
                        'acts_with_review' => ['It acts and a person reviews', 'يتصرف ويراجع شخص'],
                        'acts_alone' => ['It acts alone', 'يتصرف وحده'],
                        'not_known' => ['Not known', 'غير معروف'],
                    ])->required(),
                    Field::choices('data_categories', 'Data it receives', 'البيانات التي يتلقاها', Choices::DATA_CATEGORIES)->completes(),
                    Field::choice('sensitivity', 'Most sensitive data it receives', 'أعلى درجة حساسية لما يتلقاه', Choices::SENSITIVITY)->completes(),
                    Field::note('risk_classification', 'Risk class and who determined it', 'فئة المخاطر ومَن حدّدها')->completes()->help(
                        'The class a qualified person determined under the rules that apply. This page does not work it out.',
                        'الفئة التي حدّدها شخص مؤهل وفق القواعد المنطبقة. هذه الصفحة لا تستنتجها.',
                    ),
                    Field::text('oversight', 'Who oversees it', 'مَن يشرف عليه')->completes(),
                    Field::yesNo('people_told', 'People are told they are dealing with AI', 'يُبلَّغ الأشخاص بأنهم يتعاملون مع ذكاء اصطناعي')->completes(),
                    Field::records('service', 'Service behind it', 'الخدمة التي يعتمد عليها', 'service_dependency'),
                    Field::date('review_on', 'Next review', 'المراجعة التالية')->in('review_on')->completes(),
                ],
                supplies: ['ai_role' => 'our_role', 'ai_autonomy' => 'autonomy'],
            ),

            new RecordKind(
                key: 'software_licence',
                module: Modules::SOFTWARE_LICENCES,
                label: 'Software licence', labelAr: 'ترخيص برنامج',
                plural: 'Software licences', pluralAr: 'تراخيص البرامج',
                about: 'What the business is entitled to use, how much of it is in use, and when the term ends.',
                aboutAr: 'ما يحق للمنشأة استخدامه، وكم تستخدم منه فعلاً، ومتى تنتهي المدة.',
                fields: [
                    Field::text('licensor', 'Licensor', 'المرخِّص')->required(),
                    Field::text('product', 'Product', 'المنتج')->required(),
                    Field::choice('licence_type', 'Type', 'النوع', [
                        'subscription' => ['Subscription', 'اشتراك'],
                        'perpetual' => ['Perpetual', 'دائم'],
                        'trial' => ['Trial', 'تجريبي'],
                        'usage_based' => ['Usage based', 'بحسب الاستخدام'],
                        'other' => ['Other', 'أخرى'],
                    ])->required(),
                    Field::choice('metric', 'Counted in', 'وحدة العدّ', [
                        'seats' => ['Users', 'مستخدمون'],
                        'devices' => ['Devices', 'أجهزة'],
                        'servers' => ['Servers', 'خوادم'],
                        'cores' => ['Processor cores', 'أنوية معالجة'],
                        'usage' => ['Units of usage', 'وحدات استخدام'],
                    ])->required(),
                    Field::number('entitled', 'Entitled to', 'المستحق')->completes(),
                    Field::number('deployed', 'In use', 'المستخدم')->completes(),
                    Field::date('counted_on', 'Use counted on', 'تاريخ حصر الاستخدام'),
                    Field::amount('annual_cost', 'Yearly cost', 'التكلفة السنوية'),
                    Field::date('starts_on', 'From', 'من')->in('starts_on'),
                    Field::date('ends_on', 'Until', 'حتى')->in('ends_on'),
                    Field::yesNo('open_ended', 'It does not end', 'لا ينتهي'),
                ],
                expires: true,
            ),

            new RecordKind(
                key: 'software_component',
                module: Modules::SOFTWARE_LICENCES,
                label: 'Open-source component', labelAr: 'مكوّن مفتوح المصدر',
                plural: 'Open-source components', pluralAr: 'المكوّنات مفتوحة المصدر',
                about: 'A component inside our software, its licence, and what that licence asks for.',
                aboutAr: 'مكوّن داخل برامج المنشأة، ورخصته وما تشترطه تلك الرخصة.',
                fields: [
                    Field::text('component', 'Component', 'المكوّن')->required(),
                    Field::text('component_version', 'Version', 'الإصدار')->completes(),
                    Field::text('spdx_id', 'Licence identifier', 'معرّف الرخصة')->required()->help(
                        'As the SPDX list writes it, for example MIT or Apache-2.0.',
                        'كما تكتبه قائمة SPDX، مثل MIT أو Apache-2.0.',
                    ),
                    Field::choice('distribution', 'How we ship it', 'طريقة استخدامه', self::DISTRIBUTIONS)->required(),
                    Field::choices('obligations', 'What the licence asks for', 'ما تشترطه الرخصة', [
                        'notice' => ['Keep the notice', 'الإبقاء على الإشعار'],
                        'state_changes' => ['State our changes', 'ذكر التعديلات'],
                        'disclose_source' => ['Offer the source', 'إتاحة المصدر'],
                        'same_licence' => ['Use the same licence', 'استخدام الرخصة نفسها'],
                        'network_use' => ['Offer the source to network users', 'إتاحة المصدر لمستخدمي الشبكة'],
                        'patents' => ['Patent terms', 'شروط براءات الاختراع'],
                        'none_known' => ['Nothing known', 'لا يُعرف لها شرط'],
                    ]),
                    Field::choice('determination', 'What was determined', 'ما تقرر بشأنه', [
                        'compatible' => ['Fine as we use it', 'لا مانع بحسب استخدامنا'],
                        'replace' => ['To be replaced', 'سيُستبدل'],
                        'obligation_met' => ['The obligation is being met', 'يُوفى بالالتزام'],
                    ])->help(
                        'Only a person records this, after looking at how the component is linked and shipped.',
                        'يسجله شخص بعد النظر في طريقة ربط المكوّن وتوزيعه.',
                    ),
                    Field::note('determination_note', 'Why', 'السبب'),
                ],
            ),

            new RecordKind(
                key: 'published_policy',
                module: Modules::E_COMMERCE,
                label: 'Published policy', labelAr: 'سياسة منشورة',
                plural: 'Published policies', pluralAr: 'السياسات المنشورة',
                about: 'A policy customers can read: which text, in which language, from when and approved by whom.',
                aboutAr: 'سياسة يقرؤها العملاء: أي نص، وبأي لغة، ومنذ متى، ومَن اعتمده.',
                fields: [
                    Field::choice('policy_type', 'Policy', 'السياسة', [
                        'terms' => ['Terms of service', 'شروط الخدمة'],
                        'privacy' => ['Privacy policy', 'سياسة الخصوصية'],
                        'subscription' => ['Subscription terms', 'شروط الاشتراك'],
                        'returns' => ['Returns and refunds', 'الاستبدال والاسترجاع'],
                        'cookies' => ['Cookies', 'ملفات تعريف الارتباط'],
                        'delivery' => ['Delivery', 'التوصيل'],
                        'security' => ['Information security', 'أمن المعلومات'],
                        'conduct' => ['Conduct and anti-bribery', 'السلوك ومكافحة الرشوة'],
                        'other' => ['Other', 'أخرى'],
                    ])->required(),
                    Field::choice('locale', 'Language', 'اللغة', [
                        'ar' => ['Arabic', 'العربية'],
                        'en' => ['English', 'الإنجليزية'],
                        'other' => ['Another language', 'لغة أخرى'],
                    ])->required(),
                    Field::text('version_label', 'Version', 'النسخة')->in('reference')->required(),
                    Field::url('location', 'Published at', 'مكان النشر')->completes(),
                    Field::text('approved_by', 'Approved by', 'اعتمده')->completes(),
                    Field::jurisdictions('jurisdictions', 'Markets it covers', 'الأسواق التي تشملها'),
                    Field::date('starts_on', 'In effect from', 'سارية من')->in('starts_on')->required(),
                    Field::date('ends_on', 'Until', 'حتى')->in('ends_on'),
                    Field::date('review_on', 'Next review', 'المراجعة التالية')->in('review_on'),
                ],
                versioned: true,
            ),

            new RecordKind(
                key: 'platform_account',
                module: Modules::PLATFORM_RULES,
                label: 'Developer account', labelAr: 'حساب مطوّر',
                plural: 'Developer accounts', pluralAr: 'حسابات المطوّرين',
                about: 'The account an app store or platform gave the business. Its terms are the platform\'s, not a country\'s law.',
                aboutAr: 'الحساب الذي منحه متجر تطبيقات أو منصة للمنشأة. شروطه شروط المنصة لا قانون دولة.',
                fields: [
                    Field::choice('platform', 'Platform', 'المنصة', Choices::PLATFORMS)->required(),
                    Field::choice('account_type', 'Account type', 'نوع الحساب', [
                        'organisation' => ['Organisation', 'مؤسسة'],
                        'individual' => ['Individual', 'فرد'],
                        'enterprise' => ['Enterprise', 'منشأة كبرى'],
                    ]),
                    Field::text('agreement_version', 'Agreement version accepted', 'نسخة الاتفاقية المقبولة')->completes(),
                    Field::date('starts_on', 'Accepted on', 'تاريخ القبول')->in('starts_on'),
                    Field::date('ends_on', 'Membership ends', 'انتهاء العضوية')->in('ends_on')->completes(),
                ],
                expires: true,
            ),

            new RecordKind(
                key: 'platform_app',
                module: Modules::PLATFORM_RULES,
                label: 'App', labelAr: 'تطبيق',
                plural: 'Apps', pluralAr: 'التطبيقات',
                about: 'One app under an account. Its requirements are kept apart from the account\'s.',
                aboutAr: 'تطبيق واحد ضمن حساب. متطلباته منفصلة عن متطلبات الحساب.',
                fields: [
                    Field::text('bundle_id', 'App identifier', 'معرّف التطبيق')->in('reference')->required(),
                    Field::choice('live_state', 'In the store', 'حالته في المتجر', [
                        'live' => ['Available', 'متاح'],
                        'in_review' => ['In review', 'قيد المراجعة'],
                        'removed' => ['Removed', 'أُزيل'],
                        'not_published' => ['Not published', 'غير منشور'],
                        'not_known' => ['Not known', 'غير معروف'],
                    ])->required()->help(
                        'As a person last saw it. Nothing here asks the store.',
                        'كما رآه شخص آخر مرة. لا شيء هنا يسأل المتجر.',
                    ),
                    Field::date('checked_on', 'Seen on', 'تاريخ الاطلاع')->completes(),
                    Field::yesNo('uses_ai', 'Includes AI features', 'يتضمن خصائص ذكاء اصطناعي'),
                    Field::yesNo('for_children', 'Directed at children', 'موجّه للأطفال'),
                    Field::date('review_on', 'Next review', 'المراجعة التالية')->in('review_on'),
                ],
                parent: 'platform_account',
            ),

            new RecordKind(
                key: 'platform_permission',
                module: Modules::PLATFORM_RULES,
                label: 'Permission granted by a platform', labelAr: 'إذن ممنوح من منصة',
                plural: 'Permissions granted by platforms', pluralAr: 'أذونات المنصات',
                about: 'A scope or permission an app holds, what it obliges the business to do, and when to look at it again.',
                aboutAr: 'نطاق أو إذن يملكه تطبيق، وما يُلزم به المنشأة، ومتى يُعاد النظر فيه.',
                fields: [
                    Field::text('scope', 'Permission', 'الإذن')->in('reference')->required(),
                    Field::note('obligation', 'What it obliges us to do', 'ما يُلزم به')->completes(),
                    Field::text('document', 'Platform document', 'مستند المنصة')->completes(),
                    Field::date('retrieved_on', 'Document read on', 'تاريخ قراءة المستند')->completes(),
                    Field::date('review_on', 'Next review', 'المراجعة التالية')->in('review_on')->completes(),
                ],
                parent: 'platform_app',
            ),

            new RecordKind(
                key: 'digital_service',
                module: Modules::DIGITAL_SERVICES,
                label: 'Digital service in a market', labelAr: 'خدمة رقمية في سوق',
                plural: 'Digital services by market', pluralAr: 'الخدمات الرقمية بحسب السوق',
                about: 'A digital service offered in one market, and how that market classes it. Without a class no duty can be listed.',
                aboutAr: 'خدمة رقمية تُقدَّم في سوق واحد، وتصنيفها فيه. دون تصنيف لا يمكن إدراج أي واجب.',
                fields: [
                    Field::choice('service_type', 'Service', 'الخدمة', [
                        'online_shop' => ['Online shop', 'متجر إلكتروني'],
                        'marketplace' => ['Marketplace', 'سوق إلكترونية'],
                        'hosting' => ['Hosting', 'استضافة'],
                        'software' => ['Online software', 'برمجيات عبر الإنترنت'],
                        'app' => ['Mobile app', 'تطبيق هاتف'],
                        'content' => ['Digital content', 'محتوى رقمي'],
                        'messaging' => ['Messaging', 'مراسلة'],
                        'other' => ['Other', 'أخرى'],
                    ])->required(),
                    Field::choice('classification', 'Class in this market', 'تصنيفها في هذا السوق', self::SERVICE_CLASSES)->completes()->help(
                        'Leave it empty until somebody has determined it. Each market decides for itself.',
                        'اتركه فارغاً إلى أن يُحدَّد. لكل سوق تصنيفه.',
                    ),
                    Field::note('classification_basis', 'Why, and who classed it', 'السبب ومَن صنّفها')->completes(),
                    Field::date('starts_on', 'Offered since', 'تُقدَّم منذ')->in('starts_on'),
                    Field::date('review_on', 'Next review', 'المراجعة التالية')->in('review_on'),
                ],
                supplies: ['service_classification' => 'classification', 'service_type' => 'service_type'],
                inOneCountry: true,
            ),

            new RecordKind(
                key: 'digital_agreement',
                module: Modules::DIGITAL_CONTRACTS,
                label: 'Electronic contract flow', labelAr: 'مسار تعاقد إلكتروني',
                plural: 'Electronic contract flows', pluralAr: 'مسارات التعاقد الإلكتروني',
                about: 'A contract people accept on screen: how they accept it and what proof is kept.',
                aboutAr: 'عقد يقبله الأشخاص على الشاشة: كيف يقبلونه وما الدليل المحفوظ.',
                fields: [
                    Field::choice('acceptance', 'How it is accepted', 'طريقة القبول', [
                        'click' => ['A button or a tick box', 'زر أو مربع اختيار'],
                        'typed_name' => ['A typed name', 'اسم مكتوب'],
                        'one_time_code' => ['A one-time code', 'رمز لمرة واحدة'],
                        'qualified_signature' => ['A qualified electronic signature', 'توقيع إلكتروني مؤهل'],
                        'other' => ['Other', 'أخرى'],
                    ])->required(),
                    Field::choices('proof_kept', 'Proof kept', 'الدليل المحفوظ', [
                        'text_version' => ['The version accepted', 'النسخة المقبولة'],
                        'time' => ['The time', 'الوقت'],
                        'account' => ['The account', 'الحساب'],
                        'address' => ['The network address', 'عنوان الشبكة'],
                        'signature_file' => ['A signature file', 'ملف التوقيع'],
                        'none' => ['Nothing', 'لا شيء'],
                    ])->required(),
                    Field::records('policy', 'Text accepted', 'النص المقبول', 'published_policy'),
                    Field::text('provider', 'Signing provider', 'مزوّد التوقيع'),
                    Field::date('review_on', 'Next review', 'المراجعة التالية')->in('review_on'),
                ],
            ),
        ];
    }
}
