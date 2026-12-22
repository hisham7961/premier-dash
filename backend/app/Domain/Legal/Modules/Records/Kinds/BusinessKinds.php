<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records\Kinds;

use App\Domain\Legal\Modules\ComplianceModuleRegistry as Modules;
use App\Domain\Legal\Modules\Records\RecordField as Field;
use App\Domain\Legal\Modules\Records\RecordKind;
use App\Domain\Legal\Modules\Records\RecordVocabulary as Words;

/**
 * Contracts, parties, trade, people, property, cover, permits and conduct.
 *
 * Parties to a contract, employees, declarants of an interest and people checked for a bank are all
 * people or name people, so those fields are personal: encrypted, masked without the parties key,
 * and gone when their retention ends.
 */
final class BusinessKinds
{
    public const COVER_TYPES = [
        'property' => ['Property', 'الممتلكات'],
        'stock' => ['Stock and goods in transit', 'المخزون والبضائع المنقولة'],
        'public_liability' => ['Public liability', 'المسؤولية تجاه الغير'],
        'employer_liability' => ['Employer liability and work injury', 'مسؤولية صاحب العمل وإصابات العمل'],
        'health' => ['Employee health', 'التأمين الصحي للموظفين'],
        'professional_indemnity' => ['Professional indemnity', 'المسؤولية المهنية'],
        'product_liability' => ['Product liability', 'المسؤولية عن المنتجات'],
        'cyber' => ['Cyber', 'المخاطر الإلكترونية'],
        'vehicle' => ['Vehicles', 'المركبات'],
        'directors' => ['Directors and officers', 'أعضاء مجلس الإدارة والمديرين'],
        'other' => ['Other', 'أخرى'],
    ];

    public const PERMIT_TYPES = [
        'trade_licence' => ['Trade licence', 'رخصة تجارية'],
        'industrial_licence' => ['Industrial licence', 'رخصة صناعية'],
        'municipal_permit' => ['Municipal permit', 'تصريح بلدي'],
        'health_permit' => ['Health permit', 'تصريح صحي'],
        'fire_safety' => ['Fire and civil defence', 'الدفاع المدني والسلامة'],
        'environmental' => ['Environmental permit', 'تصريح بيئي'],
        'signage' => ['Signage', 'لوحات إعلانية'],
        'import_permit' => ['Import permit', 'تصريح استيراد'],
        'product_approval' => ['Product approval', 'اعتماد منتج'],
        'other' => ['Other', 'أخرى'],
    ];

    /** The parts of a contract worth a line of its own, and whether acting on one unread is dangerous. */
    public const OBLIGATION_TYPES = [
        'payment' => ['Payment', 'سداد'],
        'delivery' => ['Delivery or service', 'توريد أو خدمة'],
        'notice' => ['Notice', 'إشعار'],
        'renewal' => ['Renewal', 'تجديد'],
        'termination' => ['Termination', 'إنهاء'],
        'penalty' => ['Penalty', 'غرامة'],
        'confidentiality' => ['Confidentiality', 'سرية'],
        'data_protection' => ['Data protection', 'حماية البيانات'],
        'insurance' => ['Insurance', 'تأمين'],
        'other' => ['Other', 'أخرى'],
    ];

    /** @return list<RecordKind> */
    public static function all(): array
    {
        return [
            new RecordKind(
                key: 'contract',
                module: Modules::CONTRACTS,
                label: 'Contract', labelAr: 'عقد',
                plural: 'Contracts', pluralAr: 'العقود',
                about: 'A signed or draft agreement, with its value, its dates and the document it rests on. A draft is not in force until somebody else approves it.',
                aboutAr: 'اتفاق موقّع أو مسودة، بقيمته ومواعيده والمستند الذي يستند إليه. لا تسري المسودة قبل أن يعتمدها شخص آخر.',
                fields: [
                    Field::choice('contract_type', 'Type', 'النوع', [
                        'supply' => ['Supply', 'توريد'],
                        'customer' => ['Customer', 'عميل'],
                        'service' => ['Service', 'خدمة'],
                        'lease' => ['Lease', 'إيجار'],
                        'distribution' => ['Distribution or agency', 'توزيع أو وكالة'],
                        'loan' => ['Loan or facility', 'قرض أو تسهيل'],
                        'intercompany' => ['Between our own companies', 'بين شركات المجموعة'],
                        'confidentiality' => ['Confidentiality', 'عدم إفصاح'],
                        'other' => ['Other', 'أخرى'],
                    ])->required(),
                    Field::words('parties', 'Parties', 'الأطراف')->personal()->required(),
                    Field::amount('value', 'Value', 'القيمة')->completes(),
                    Field::choice('value_basis', 'The value is', 'القيمة محسوبة', [
                        'total' => ['For the whole term', 'عن المدة كاملة'],
                        'yearly' => ['Per year', 'سنوياً'],
                        'monthly' => ['Per month', 'شهرياً'],
                        'estimate' => ['An estimate', 'تقديرية'],
                    ]),
                    Field::text('governing_law', 'Governing law', 'القانون الحاكم')->completes(),
                    Field::date('starts_on', 'From', 'من')->in('starts_on')->completes(),
                    Field::date('ends_on', 'Until', 'حتى')->in('ends_on'),
                    Field::yesNo('open_ended', 'No end date is agreed', 'لم يُتفق على تاريخ انتهاء'),
                    Field::choice('renewal', 'At the end', 'عند الانتهاء', [
                        'automatic' => ['Renews by itself', 'يتجدد تلقائياً'],
                        'by_agreement' => ['Renews if both agree', 'يتجدد باتفاق الطرفين'],
                        'none' => ['Ends', 'ينتهي'],
                        'not_known' => ['Not known', 'غير معروف'],
                    ])->completes(),
                    Field::date('due_on', 'Last day to give notice', 'آخر يوم للإشعار')->in('due_on'),
                    Field::text('premises', 'Premises, for a lease', 'العقار، لعقد الإيجار'),
                ],
                versioned: true,
                decided: true,
                expires: true,
            ),

            new RecordKind(
                key: 'contract_obligation',
                module: Modules::CONTRACTS,
                label: 'Contract obligation', labelAr: 'التزام تعاقدي',
                plural: 'Contract obligations', pluralAr: 'الالتزامات التعاقدية',
                about: 'One thing a contract asks for, with the passage it comes from. What a machine read stays unusable until a person confirms it.',
                aboutAr: 'أمر واحد يشترطه عقد، مع الفقرة التي ورد فيها. ما قرأته الآلة لا يُعتمد عليه قبل أن يؤكده شخص.',
                fields: [
                    Field::choice('obligation_type', 'Kind', 'النوع', self::OBLIGATION_TYPES)->required(),
                    Field::choice('owed_by', 'Owed by', 'على مَن', [
                        'us' => ['Us', 'المنشأة'],
                        'them' => ['The other party', 'الطرف الآخر'],
                        'both' => ['Both', 'الطرفين'],
                    ])->required(),
                    Field::note('wording', 'What the contract says', 'نص العقد')->required(),
                    Field::amount('amount', 'Amount', 'المبلغ'),
                    Field::date('due_on', 'Due', 'موعد الاستحقاق')->in('due_on'),
                ],
                statuses: Words::EVENT,
                parent: 'contract',
                extractable: true,
            ),

            new RecordKind(
                key: 'kyc_party',
                module: Modules::BANKING_KYC,
                label: 'Party verified for a bank', labelAr: 'طرف يُتحقَّق منه لأغراض البنك',
                plural: 'Parties verified for banks', pluralAr: 'الأطراف المتحقَّق منهم لأغراض البنوك',
                about: 'A person or company a bank asks about: which documents are held, and who confirmed them.',
                aboutAr: 'شخص أو شركة يسأل عنها البنك: ما المستندات المحفوظة ومَن أكدها.',
                fields: [
                    Field::choice('party_role', 'Role', 'الصفة', [
                        'shareholder' => ['Shareholder', 'مساهم'],
                        'beneficial_owner' => ['Beneficial owner', 'مستفيد حقيقي'],
                        'director' => ['Director', 'مدير'],
                        'signatory' => ['Signatory', 'مفوّض بالتوقيع'],
                        'customer' => ['Customer', 'عميل'],
                        'supplier' => ['Supplier', 'مورّد'],
                    ])->required(),
                    Field::choice('party_kind', 'It is', 'نوعه', [
                        'person' => ['A person', 'شخص'],
                        'company' => ['A company', 'شركة'],
                    ])->required(),
                    Field::text('party_name', 'Name', 'الاسم')->personal()->required(),
                    Field::text('identity_number', 'Identity or register number', 'رقم الهوية أو السجل')->personal(),
                    Field::choices('documents_held', 'Documents held', 'المستندات المحفوظة', [
                        'identity' => ['Identity document', 'وثيقة هوية'],
                        'address' => ['Proof of address', 'إثبات عنوان'],
                        'register_extract' => ['Register extract', 'مستخرج سجل'],
                        'ownership_chart' => ['Ownership chart', 'هيكل الملكية'],
                        'source_of_funds' => ['Source of funds', 'مصدر الأموال'],
                        'authority_letter' => ['Letter of authority', 'خطاب تفويض'],
                    ])->completes(),
                    Field::date('ends_on', 'Identity document expires', 'انتهاء وثيقة الهوية')->in('ends_on')->completes(),
                    Field::date('review_on', 'Verify again by', 'إعادة التحقق قبل')->in('review_on')->completes(),
                ],
                namesPeople: true,
                decided: true,
                expires: true,
                answers: 'documents_held',
            ),

            new RecordKind(
                key: 'aml_risk_assessment',
                module: Modules::AML,
                label: 'Money-laundering risk assessment', labelAr: 'تقييم مخاطر غسل الأموال',
                plural: 'Money-laundering risk assessments', pluralAr: 'تقييمات مخاطر غسل الأموال',
                about: 'The assessment an applicable rule asks for, signed off by a named person.',
                aboutAr: 'التقييم الذي تشترطه قاعدة منطبقة، يعتمده شخص مسمّى.',
                fields: [
                    Field::note('scope', 'What was assessed', 'ما جرى تقييمه')->required(),
                    Field::choice('overall', 'Overall level', 'المستوى العام', Choices::severities())->required(),
                    Field::note('measures', 'Measures decided', 'الإجراءات المقررة')->completes(),
                    Field::date('starts_on', 'Assessed on', 'تاريخ التقييم')->in('starts_on')->required(),
                    Field::date('review_on', 'Assess again by', 'إعادة التقييم قبل')->in('review_on')->completes(),
                ],
                versioned: true,
                decided: true,
                needsAnApplicableRule: true,
            ),

            new RecordKind(
                key: 'aml_review',
                module: Modules::AML,
                label: 'Transaction put forward for review', labelAr: 'معاملة محالة للمراجعة',
                plural: 'Transactions put forward for review', pluralAr: 'المعاملات المحالة للمراجعة',
                about: 'A transaction somebody asked to have looked at. Only a named person concludes anything about it; nothing here does.',
                aboutAr: 'معاملة طلب أحدهم النظر فيها. لا يخلص إلى نتيجة بشأنها إلا شخص مسمّى، ولا شيء هنا يفعل ذلك.',
                fields: [
                    Field::text('transaction_reference', 'Transaction', 'المعاملة')->in('reference')->required(),
                    Field::note('why', 'Why it was put forward', 'سبب الإحالة')->personal()->required(),
                    Field::date('starts_on', 'Put forward on', 'تاريخ الإحالة')->in('starts_on')->required(),
                    Field::date('due_on', 'Decide by', 'القرار قبل')->in('due_on'),
                ],
                statuses: Words::EVENT,
                namesPeople: true,
                decided: true,
                needsAnApplicableRule: true,
            ),

            new RecordKind(
                key: 'customs_declaration',
                module: Modules::CUSTOMS,
                label: 'Customs declaration', labelAr: 'بيان جمركي',
                plural: 'Customs declarations', pluralAr: 'البيانات الجمركية',
                about: 'An import or export declaration as it was made to customs elsewhere. Nothing here is lodged.',
                aboutAr: 'بيان استيراد أو تصدير كما قُدّم إلى الجمارك خارج هذا النظام. لا يُقدَّم شيء من هنا.',
                fields: [
                    Field::choice('direction', 'Direction', 'الاتجاه', [
                        'import' => ['Import', 'استيراد'],
                        'export' => ['Export', 'تصدير'],
                        're_export' => ['Re-export', 'إعادة تصدير'],
                    ])->required(),
                    Field::text('declaration_number', 'Declaration number', 'رقم البيان')->in('reference')->completes(),
                    Field::text('classification_code', 'Goods classification code', 'رمز تصنيف السلعة')->completes()->help(
                        'From the declaration itself. Without it the declaration is incomplete.',
                        'من البيان نفسه. ودونه يبقى البيان غير مكتمل.',
                    ),
                    Field::text('goods', 'Goods', 'السلع')->required(),
                    Field::place('origin', 'Country of origin', 'بلد المنشأ')->completes(),
                    Field::amount('customs_value', 'Customs value', 'القيمة الجمركية')->completes(),
                    Field::amount('duty', 'Duty charged', 'الرسم المفروض'),
                    Field::choice('duty_status', 'Where the duty stands', 'حالة الرسم', [
                        'owed' => ['Owed, not paid yet', 'مستحق ولم يُدفع بعد'],
                        'paid' => ['Paid', 'مدفوع'],
                        'suspended' => ['Suspended or deferred', 'معلّق أو مؤجَّل'],
                        'none' => ['No duty was due', 'لا رسم مستحق'],
                    ])->completes(),
                    Field::date('due_on', 'Duty to be paid by', 'آخر موعد لسداد الرسم')->in('due_on'),
                    Field::date('starts_on', 'Declared on', 'تاريخ البيان')->in('starts_on')->required(),
                    Field::date('ends_on', 'Period ends', 'نهاية الفترة')->in('ends_on'),
                ],
                statuses: [Words::ACTIVE, Words::CLOSED],
            ),

            new RecordKind(
                key: 'workforce_document',
                module: Modules::EMPLOYMENT_LABOUR,
                label: 'Employee document', labelAr: 'وثيقة موظف',
                plural: 'Employee documents', pluralAr: 'وثائق الموظفين',
                about: 'A contract, permit or residence document that ties a person to the business, and when it runs out.',
                aboutAr: 'عقد أو تصريح أو إقامة تربط شخصاً بالمنشأة، ومتى تنتهي.',
                fields: [
                    Field::choice('document_type', 'Document', 'الوثيقة', [
                        'employment_contract' => ['Employment contract', 'عقد عمل'],
                        'work_permit' => ['Work permit', 'تصريح عمل'],
                        'residence' => ['Residence permit', 'إقامة'],
                        'visa' => ['Visa', 'تأشيرة'],
                        'health_card' => ['Health card', 'بطاقة صحية'],
                        'professional_licence' => ['Professional licence', 'ترخيص مهني'],
                    ])->required(),
                    Field::text('person_name', 'Employee', 'الموظف')->personal()->required(),
                    Field::text('document_number', 'Document number', 'رقم الوثيقة')->personal(),
                    Field::date('starts_on', 'From', 'من')->in('starts_on'),
                    Field::date('ends_on', 'Expires on', 'تنتهي في')->in('ends_on')->completes(),
                    Field::yesNo('open_ended', 'No end date is agreed', 'لم يُتفق على تاريخ انتهاء'),
                ],
                namesPeople: true,
                expires: true,
            ),

            new RecordKind(
                key: 'ip_asset',
                module: Modules::INTELLECTUAL_PROPERTY,
                label: 'Trademark, patent or domain', labelAr: 'علامة تجارية أو براءة أو نطاق',
                plural: 'Trademarks, patents and domains', pluralAr: 'العلامات التجارية والبراءات والنطاقات',
                about: 'A right the business owns or uses, where it is registered and when it has to be renewed.',
                aboutAr: 'حق تملكه المنشأة أو تستخدمه، وأين سُجّل ومتى يجب تجديده.',
                fields: [
                    Field::choice('asset_type', 'Type', 'النوع', [
                        'trademark' => ['Trademark', 'علامة تجارية'],
                        'patent' => ['Patent', 'براءة اختراع'],
                        'design' => ['Design', 'نموذج صناعي'],
                        'copyright' => ['Copyright', 'حق مؤلف'],
                        'domain' => ['Domain name', 'اسم نطاق'],
                        'trade_name' => ['Trade name', 'اسم تجاري'],
                    ])->required(),
                    Field::text('registration_number', 'Registration number', 'رقم التسجيل')->in('reference')->completes(),
                    Field::choice('registration_state', 'Registration', 'حالة التسجيل', [
                        'registered' => ['Registered', 'مسجّل'],
                        'applied' => ['Applied for', 'طلب مقدَّم'],
                        'unregistered' => ['Not registered', 'غير مسجّل'],
                        'opposed' => ['Opposed', 'عليه اعتراض'],
                    ])->required(),
                    Field::words('classes', 'Classes or subject', 'الفئات أو الموضوع'),
                    Field::choice('held_as', 'We are', 'صفة المنشأة', [
                        'owner' => ['The owner', 'المالك'],
                        'licensee' => ['A licensee', 'مرخَّص له'],
                    ])->required(),
                    Field::date('starts_on', 'Registered on', 'تاريخ التسجيل')->in('starts_on'),
                    Field::date('ends_on', 'Protected until', 'الحماية حتى')->in('ends_on')->completes(),
                    Field::date('due_on', 'Renew by', 'التجديد قبل')->in('due_on')->completes(),
                    Field::yesNo('open_ended', 'It does not expire', 'لا تنتهي مدته'),
                ],
                expires: true,
            ),

            new RecordKind(
                key: 'insurance_policy',
                module: Modules::INSURANCE,
                label: 'Insurance policy', labelAr: 'وثيقة تأمين',
                plural: 'Insurance policies', pluralAr: 'وثائق التأمين',
                about: 'Cover the business holds: what it covers, up to how much, and until when.',
                aboutAr: 'تغطية تحملها المنشأة: ما الذي تغطيه، وبأي حد، وحتى متى.',
                fields: [
                    Field::choice('cover_type', 'Cover', 'نوع التغطية', self::COVER_TYPES)->required(),
                    Field::text('insurer', 'Insurer', 'شركة التأمين')->required(),
                    Field::text('policy_number', 'Policy number', 'رقم الوثيقة')->in('reference')->completes(),
                    Field::amount('insured_sum', 'Insured up to', 'حد التغطية')->completes(),
                    Field::amount('premium', 'Premium', 'القسط'),
                    Field::note('exclusions', 'Main exclusions', 'أهم الاستثناءات'),
                    Field::date('starts_on', 'From', 'من')->in('starts_on')->required(),
                    Field::date('ends_on', 'Until', 'حتى')->in('ends_on')->completes(),
                ],
                expires: true,
                answers: 'cover_type',
            ),

            new RecordKind(
                key: 'permit',
                module: Modules::LICENCES_PERMITS,
                label: 'Licence or permit', labelAr: 'رخصة أو تصريح',
                plural: 'Licences and permits', pluralAr: 'الرخص والتصاريح',
                about: 'A permission an authority gave: for what, by whom, and until when.',
                aboutAr: 'إذن منحته جهة رسمية: لأي نشاط، ومن أي جهة، وحتى متى.',
                fields: [
                    Field::choice('permit_type', 'Type', 'النوع', self::PERMIT_TYPES)->required(),
                    Field::text('permit_number', 'Number', 'الرقم')->in('reference')->completes(),
                    Field::text('covers', 'What it allows', 'ما الذي يجيزه')->completes(),
                    Field::date('starts_on', 'Issued on', 'تاريخ الإصدار')->in('starts_on'),
                    Field::date('ends_on', 'Expires on', 'تاريخ الانتهاء')->in('ends_on')->completes(),
                    Field::date('due_on', 'Renew by', 'التجديد قبل')->in('due_on'),
                ],
                expires: true,
                answers: 'permit_type',
            ),

            new RecordKind(
                key: 'interest_declaration',
                module: Modules::INTERNAL_CONTROLS,
                label: 'Declaration of interest', labelAr: 'إفصاح عن مصلحة',
                plural: 'Declarations of interest', pluralAr: 'الإفصاحات عن المصالح',
                about: 'An interest a person declared that could conflict with their work, and what was decided about it.',
                aboutAr: 'مصلحة أفصح عنها شخص قد تتعارض مع عمله، وما تقرر بشأنها.',
                fields: [
                    Field::choice('interest_type', 'Interest', 'المصلحة', [
                        'ownership' => ['Ownership', 'ملكية'],
                        'family' => ['Family relationship', 'صلة قرابة'],
                        'outside_work' => ['Outside work', 'عمل خارجي'],
                        'supplier_link' => ['Link to a supplier', 'صلة بمورّد'],
                        'customer_link' => ['Link to a customer', 'صلة بعميل'],
                        'none' => ['Nothing to declare', 'لا يوجد ما يُفصح عنه'],
                    ])->required(),
                    Field::text('person_name', 'Declared by', 'المُفصِح')->personal()->required(),
                    Field::note('details', 'Details', 'التفاصيل')->personal(),
                    Field::note('measures', 'What was put in place', 'الإجراءات المتخذة')->completes(),
                    Field::date('starts_on', 'Declared on', 'تاريخ الإفصاح')->in('starts_on')->required(),
                    Field::date('review_on', 'Declare again by', 'تجديد الإفصاح قبل')->in('review_on')->completes(),
                ],
                namesPeople: true,
                decided: true,
            ),

            new RecordKind(
                key: 'gift_entry',
                module: Modules::INTERNAL_CONTROLS,
                label: 'Gift or hospitality', labelAr: 'هدية أو ضيافة',
                plural: 'Gifts and hospitality', pluralAr: 'الهدايا والضيافة',
                about: 'Something of value given or received, so anti-bribery rules can be checked against a record.',
                aboutAr: 'شيء ذو قيمة قُدّم أو استُلم، لتُراجَع قواعد مكافحة الرشوة على سجل موثّق.',
                fields: [
                    Field::choice('direction', 'Direction', 'الاتجاه', [
                        'received' => ['Received', 'مستلَمة'],
                        'given' => ['Given', 'مقدَّمة'],
                        'refused' => ['Offered and refused', 'عُرضت ورُفضت'],
                    ])->required(),
                    Field::text('person_name', 'Our person', 'الموظف')->personal()->required(),
                    Field::text('other_party', 'Other party', 'الطرف الآخر')->personal()->required(),
                    Field::yesNo('public_official', 'A public official is involved', 'أحد أطرافها موظف عام')->required(),
                    Field::text('what', 'What it was', 'وصفها')->required(),
                    Field::amount('worth', 'Worth', 'قيمتها')->completes(),
                    Field::date('starts_on', 'Date', 'التاريخ')->in('starts_on')->required(),
                ],
                namesPeople: true,
                decided: true,
            ),
        ];
    }
}
