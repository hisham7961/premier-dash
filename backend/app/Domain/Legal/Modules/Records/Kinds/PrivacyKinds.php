<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records\Kinds;

use App\Domain\Legal\Modules\ComplianceModuleRegistry as Modules;
use App\Domain\Legal\Modules\Records\RecordField as Field;
use App\Domain\Legal\Modules\Records\RecordKind;
use App\Domain\Legal\Modules\Records\RecordVocabulary as Words;

/**
 * Privacy, hosting and where data sits.
 */
final class PrivacyKinds
{
    /** The exact keys of the approved rules that date a breach notice and an answer to a request. */
    public const BREACH_CLOCK = 'privacy.breach_notice';

    public const REQUEST_CLOCK = 'privacy.data_subject_request';

    public const MECHANISMS = [
        'adequacy' => ['Adequacy decision', 'قرار ملاءمة'],
        'standard_clauses' => ['Standard contractual clauses', 'بنود تعاقدية قياسية'],
        'binding_rules' => ['Binding corporate rules', 'قواعد مؤسسية ملزمة'],
        'derogation' => ['Derogation for a specific case', 'استثناء لحالة محددة'],
        'explicit_consent' => ['Explicit consent', 'موافقة صريحة'],
        'unknown' => ['Not known', 'غير معروفة'],
    ];

    /** The grounds on which the regulation may reach a business, and the answer that it does not. */
    public const REGIME_BASES = [
        'eu_establishment' => ['Established in the EU or EEA', 'منشأة قائمة في الاتحاد أو المنطقة الاقتصادية الأوروبية'],
        'offers_to_eu' => ['Offers goods or services to people in the EU', 'تعرض سلعاً أو خدمات على أشخاص في الاتحاد الأوروبي'],
        'monitors_eu' => ['Monitors behaviour of people in the EU', 'ترصد سلوك أشخاص في الاتحاد الأوروبي'],
        'not_applicable' => ['Does not apply', 'لا ينطبق'],
    ];

    /** @return list<RecordKind> */
    public static function all(): array
    {
        return [
            new RecordKind(
                key: 'processing_activity',
                module: Modules::PRIVACY,
                label: 'Processing activity', labelAr: 'نشاط معالجة',
                plural: 'Processing activities', pluralAr: 'أنشطة المعالجة',
                about: 'One purpose for which the business uses personal data, and on what basis.',
                aboutAr: 'غرض واحد تستخدم المنشأة البيانات الشخصية من أجله، والأساس الذي تستند إليه.',
                fields: [
                    Field::note('purpose', 'Purpose', 'الغرض')->required(),
                    Field::choice('lawful_basis', 'Lawful basis', 'الأساس القانوني', [
                        'consent' => ['Consent', 'الموافقة'],
                        'contract' => ['Performing a contract', 'تنفيذ عقد'],
                        'legal_obligation' => ['Legal obligation', 'التزام قانوني'],
                        'vital_interests' => ['Vital interests', 'مصالح حيوية'],
                        'public_task' => ['Public task', 'مهمة عامة'],
                        'legitimate_interests' => ['Legitimate interests', 'مصالح مشروعة'],
                    ])->completes()->help(
                        'The basis a qualified person determined. Leave it empty until somebody has.',
                        'الأساس الذي حدّده شخص مؤهل. اتركه فارغاً إلى أن يُحدَّد.',
                    ),
                    Field::choices('data_categories', 'Data used', 'البيانات المستخدمة', Choices::DATA_CATEGORIES)->required(),
                    Field::choices('subject_categories', 'Whose data', 'أصحاب البيانات', Choices::SUBJECT_CATEGORIES)->required(),
                    Field::choice('sensitivity', 'Sensitivity', 'درجة الحساسية', Choices::SENSITIVITY),
                    Field::text('kept_for', 'Kept for', 'مدة الاحتفاظ')->completes(),
                    Field::words('recipients', 'Shared with', 'الجهات التي تُشارَك معها'),
                    Field::records('services', 'Services used', 'الخدمات المستخدمة', 'service_dependency'),
                    Field::date('starts_on', 'Since', 'منذ')->in('starts_on'),
                ],
            ),

            new RecordKind(
                key: 'regime_determination',
                module: Modules::PRIVACY,
                label: 'GDPR determination', labelAr: 'تحديد انطباق اللائحة الأوروبية',
                plural: 'GDPR determinations', pluralAr: 'قرارات انطباق اللائحة الأوروبية',
                about: 'Whether the European data protection regulation applies, decided by a named person on stated evidence.',
                aboutAr: 'هل تنطبق اللائحة الأوروبية لحماية البيانات؟ يقرره شخص مسمّى استناداً إلى دليل مذكور.',
                fields: [
                    Field::choice('basis', 'Basis', 'الأساس', self::REGIME_BASES)->required(),
                    Field::note('reasoning', 'What it rests on', 'ما يستند إليه')->required(),
                    Field::text('determined_by', 'Determined by', 'مَن حدّده')->required(),
                    Field::date('starts_on', 'Determined on', 'تاريخ التحديد')->in('starts_on')->required(),
                ],
                versioned: true,
            ),

            new RecordKind(
                key: 'data_subject_request',
                module: Modules::PRIVACY,
                label: 'Data subject request', labelAr: 'طلب صاحب بيانات',
                plural: 'Data subject requests', pluralAr: 'طلبات أصحاب البيانات',
                about: 'A person asking about their own data. The name and contact details are kept only as long as the register says.',
                aboutAr: 'شخص يسأل عن بياناته. يُحتفظ باسمه وبيانات اتصاله للمدة المذكورة في السجل فقط.',
                fields: [
                    Field::choice('request_type', 'Asks for', 'المطلوب', [
                        'access' => ['A copy of their data', 'نسخة من بياناته'],
                        'rectification' => ['Correction', 'تصحيح'],
                        'erasure' => ['Erasure', 'محو'],
                        'restriction' => ['Restriction', 'تقييد المعالجة'],
                        'portability' => ['Transfer to another provider', 'نقل إلى مزوّد آخر'],
                        'objection' => ['Objection', 'اعتراض'],
                        'consent_withdrawal' => ['Withdrawal of consent', 'سحب الموافقة'],
                        'other' => ['Something else', 'طلب آخر'],
                    ])->required(),
                    Field::moment('received_at', 'Received', 'تاريخ الاستلام')->in('known_at')->required(),
                    Field::choice('channel', 'How it arrived', 'قناة الاستلام', [
                        'email' => ['Email', 'بريد إلكتروني'],
                        'form' => ['Website or app form', 'نموذج في الموقع أو التطبيق'],
                        'letter' => ['Letter', 'رسالة ورقية'],
                        'phone' => ['Phone', 'هاتف'],
                        'in_person' => ['In person', 'حضورياً'],
                    ]),
                    Field::choice('identity_check', 'Identity', 'التحقق من الهوية', [
                        'not_checked' => ['Not checked yet', 'لم يُتحقَّق بعد'],
                        'confirmed' => ['Confirmed', 'مؤكَّدة'],
                        'not_confirmed' => ['Could not be confirmed', 'تعذّر تأكيدها'],
                    ])->completes(),
                    Field::text('person_name', 'Name', 'الاسم')->personal()->required(),
                    Field::text('person_contact', 'Contact details', 'بيانات الاتصال')->personal(),
                    Field::note('request_text', 'What they wrote', 'نص الطلب')->personal(),
                    Field::jurisdictions('jurisdictions', 'Countries whose rules apply', 'الدول التي تنطبق قواعدها'),
                ],
                statuses: Words::EVENT,
                namesPeople: true,
                clock: self::REQUEST_CLOCK,
                notices: ['request_answer'],
            ),

            new RecordKind(
                key: 'breach',
                module: Modules::PRIVACY,
                label: 'Breach or security incident', labelAr: 'خرق بيانات أو حادث أمني',
                plural: 'Breaches and incidents', pluralAr: 'الخروقات والحوادث',
                about: 'What happened to data, when it happened and when the business learnt of it. The two times are never merged.',
                aboutAr: 'ما الذي أصاب البيانات، ومتى وقع، ومتى علمت به المنشأة. لا يُدمج التوقيتان أبداً.',
                fields: [
                    Field::moment('detected_at', 'Happened or detected', 'وقت الوقوع أو الاكتشاف')->in('occurred_at')->required(),
                    Field::moment('aware_at', 'The business became aware', 'وقت علم المنشأة')->in('known_at')->completes()->help(
                        'A statutory clock runs from here. Without it no deadline can be stated.',
                        'منه تبدأ المهلة النظامية. ودونه لا يمكن ذكر أي موعد.',
                    ),
                    Field::choices('data_categories', 'Data affected', 'البيانات المتأثرة', Choices::DATA_CATEGORIES)->completes(),
                    Field::number('subject_count', 'People affected', 'عدد الأشخاص المتأثرين')->completes()->help(
                        'Leave it empty while nobody knows. Zero means nobody was affected.',
                        'اتركه فارغاً ما دام العدد غير معروف. الصفر يعني أن أحداً لم يتأثر.',
                    ),
                    Field::choice('severity', 'Severity', 'الخطورة', Choices::severities())->completes(),
                    Field::choices('effect', 'What was lost', 'نوع الضرر', [
                        'confidentiality' => ['Confidentiality', 'السرية'],
                        'integrity' => ['Integrity', 'سلامة البيانات'],
                        'availability' => ['Availability', 'إتاحة البيانات'],
                    ]),
                    Field::note('containment', 'Containment and repair', 'الاحتواء والمعالجة')->completes(),
                    Field::jurisdictions('jurisdictions', 'Countries whose rules apply', 'الدول التي تنطبق قواعدها'),
                ],
                statuses: Words::EVENT,
                clock: self::BREACH_CLOCK,
                notices: ['authority_notice', 'subject_notice'],
            ),

            new RecordKind(
                key: 'data_transfer',
                module: Modules::PRIVACY,
                label: 'Cross-border transfer', labelAr: 'نقل بيانات عبر الحدود',
                plural: 'Cross-border transfers', pluralAr: 'عمليات نقل البيانات عبر الحدود',
                about: 'Personal data leaving for another country, and the legal mechanism that allows it.',
                aboutAr: 'بيانات شخصية تُنقل إلى دولة أخرى، والآلية القانونية التي تجيز ذلك.',
                fields: [
                    Field::place('destination', 'Destination', 'الوجهة')->required(),
                    Field::records('importer', 'Received by', 'الجهة المستقبِلة', 'service_dependency'),
                    Field::choices('data_categories', 'Data transferred', 'البيانات المنقولة', Choices::DATA_CATEGORIES)->required(),
                    Field::choice('mechanism', 'Legal mechanism', 'الآلية القانونية', self::MECHANISMS)->required(),
                    Field::text('mechanism_reference', 'Mechanism document and version', 'مستند الآلية ونسخته')->completes(),
                    Field::date('starts_on', 'Valid from', 'سارية من')->in('starts_on'),
                    Field::date('ends_on', 'Valid until', 'سارية حتى')->in('ends_on'),
                ],
            ),

            new RecordKind(
                key: 'processing_agreement',
                module: Modules::PRIVACY,
                label: 'Data processing agreement', labelAr: 'اتفاقية معالجة بيانات',
                plural: 'Data processing agreements', pluralAr: 'اتفاقيات معالجة البيانات',
                about: 'The signed agreement with a party that handles personal data for the business, or for whom it does.',
                aboutAr: 'الاتفاقية الموقّعة مع جهة تعالج بيانات شخصية لحساب المنشأة، أو تعالجها المنشأة لحسابها.',
                fields: [
                    Field::text('counterparty', 'Other party', 'الطرف الآخر')->personal()->required(),
                    Field::choice('role', 'Our role', 'دور المنشأة', Choices::PROCESSING_ROLES)->required(),
                    Field::text('signed_version', 'Signed version', 'النسخة الموقّعة')->completes(),
                    Field::date('starts_on', 'In effect from', 'سارية من')->in('starts_on')->required(),
                    Field::date('ends_on', 'Ends on', 'تنتهي في')->in('ends_on'),
                    Field::yesNo('open_ended', 'No end date is agreed', 'لم يُتفق على تاريخ انتهاء'),
                    Field::words('subprocessors', 'Approved subprocessors', 'المعالجون الفرعيون المعتمدون'),
                    Field::yesNo('audit_right', 'Right to audit', 'حق التدقيق'),
                    Field::yesNo('assistance_duty', 'Duty to assist with requests and breaches', 'واجب المساعدة في الطلبات والخروقات'),
                ],
                versioned: true,
                expires: true,
            ),

            new RecordKind(
                key: 'service_dependency',
                module: Modules::HOSTING,
                label: 'Service the business depends on', labelAr: 'خدمة تعتمد عليها المنشأة',
                plural: 'Services the business depends on', pluralAr: 'الخدمات التي تعتمد عليها المنشأة',
                about: 'A provider behind a digital service: hosting, payments, analytics, an SDK, an AI service.',
                aboutAr: 'مزوّد يقف خلف خدمة رقمية: استضافة أو دفع أو تحليلات أو مكتبة برمجية أو خدمة ذكاء اصطناعي.',
                fields: [
                    Field::text('provider', 'Provider', 'المزوّد')->required(),
                    Field::choice('service_kind', 'Kind of service', 'نوع الخدمة', [
                        'hosting' => ['Hosting', 'استضافة'],
                        'data_centre' => ['Data centre', 'مركز بيانات'],
                        'analytics' => ['Analytics', 'تحليلات'],
                        'payment' => ['Payment', 'دفع'],
                        'sdk' => ['Software kit inside an app', 'مكتبة برمجية داخل تطبيق'],
                        'ai_service' => ['AI service', 'خدمة ذكاء اصطناعي'],
                        'messaging' => ['Email or messaging', 'بريد أو رسائل'],
                        'support' => ['Customer support', 'دعم العملاء'],
                        'other' => ['Other', 'أخرى'],
                    ])->required(),
                    Field::choice('role', 'Its role', 'دورها', Choices::PROCESSING_ROLES)->required(),
                    Field::choices('data_categories', 'Data it handles', 'البيانات التي تعالجها', Choices::DATA_CATEGORIES),
                    Field::place('hosting_region', 'Where it stores data', 'مكان تخزين البيانات')->completes(),
                    Field::records('agreement', 'Processing agreement', 'اتفاقية المعالجة', 'processing_agreement'),
                    Field::records('transfer', 'Transfer record', 'سجل النقل', 'data_transfer'),
                    Field::records('residency', 'Residency record', 'سجل موقع البيانات', 'residency_record'),
                ],
            ),

            new RecordKind(
                key: 'residency_record',
                module: Modules::HOSTING,
                label: 'Data location requirement', labelAr: 'متطلب موقع البيانات',
                plural: 'Data location requirements', pluralAr: 'متطلبات موقع البيانات',
                about: 'Where a set of data has to be stored, who asks for it, and where it actually is.',
                aboutAr: 'أين يجب أن تُخزَّن مجموعة بيانات، ومَن يشترط ذلك، وأين هي فعلاً.',
                fields: [
                    Field::places('required_places', 'Has to be in', 'يجب أن تكون في')->required(),
                    Field::place('actual_place', 'Is in', 'موجودة في')->completes(),
                    Field::choice('asked_by', 'Asked for by', 'الجهة التي تشترط ذلك', [
                        'statute' => ['A law', 'قانون'],
                        'contract' => ['A contract', 'عقد'],
                        'internal_policy' => ['Our own policy', 'سياسة داخلية'],
                    ])->required(),
                    Field::text('asked_by_reference', 'The rule or clause', 'القاعدة أو البند')->required(),
                    Field::date('starts_on', 'From', 'من')->in('starts_on'),
                    Field::date('ends_on', 'Until', 'حتى')->in('ends_on'),
                ],
            ),
        ];
    }
}
