<?php

declare(strict_types=1);

/*
 * الإعداد الموجَّه لحساب Odoo، بالكلمات.
 *
 * §13/P2 يطلب رسائل حالة وأخطاء واضحة بالعربية والإنجليزية، وهذه نصفها: كل خطوة تقول ما هي، وكل سبب
 * يقول ما الذي يحول دونها، بلغة المالك لا بلغة العمود الذي جاء منه الجواب.
 */
return [

    'setup' => [
        'state' => [
            'done' => 'تمّت',
            'waiting' => 'التالية',
            'blocked' => 'بانتظار خطوة سابقة',
        ],

        'step' => [
            'host_authorized' => 'الإذن بعنوان الخادم',
            'host_approved' => 'اعتماد العنوان لهذا الحساب',
            'credential' => 'تركيب مفتاح الواجهة',
            'database_name' => 'اسم قاعدة البيانات، إن لزم',
            'connection_tested' => 'اختبار الاتصال',
            'capabilities' => 'كشف ما يتيحه هذا الخادم',
            'read_only_verified' => 'تأكيد القراءة فقط',
            'companies_discovered' => 'قراءة قائمة الشركات',
            'companies_selected' => 'اختيار الشركات المراد حفظها',
            'activated' => 'التحويل من البيانات التجريبية إلى الخادم الحقيقي',
            'synchronised' => 'أول مزامنة',
        ],

        'reason' => [
            'the_base_url_names_no_host' => 'لا عنوان خادم لهذا الحساب بعد.',
            'the_host_is_not_on_this_installations_list' => 'لم يُبلَّغ هذا التركيب بأن له أن يصل إلى ذلك العنوان. أذَن به من هنا، دون تعديل أي ملف على الخادم.',
            'nobody_has_approved_this_host_for_this_account' => 'العنوان مسموح على مستوى التركيب، ولم يعتمده أحد لهذا الحساب بعينه. ولا بد أن يقول الاثنان نعم قبل أن يُقرأ شيء.',
            'no_api_key_is_installed' => 'لم يُركَّب مفتاح واجهة لهذا الحساب.',
            'the_installed_key_has_expired' => 'انتهت صلاحية المفتاح المركَّب. يصدر Odoo 19 مفاتيح لثلاثة أشهر على الأكثر؛ ركِّب مفتاحًا جديدًا.',
            'a_database_name_is_set' => 'اسم قاعدة البيانات مضبوط وسيُرسَل مع كل طلب.',
            'this_installation_needs_no_database_name' => 'لا حاجة لاسم قاعدة بيانات. معظم تركيبات Odoo تخدم قاعدة واحدة ولا تسأل عنه.',
            'no_successful_live_call_has_been_made' => 'لم ينجح أي اتصال حيّ بعد، فنسخة الخادم غير معروفة.',
            'what_this_server_exposes_has_not_been_detected' => 'لم يُقرأ بعد ما يتيحه هذا الخادم، نموذجًا نموذجًا.',
            'read_only_access_has_not_been_confirmed_against_this_server' => 'لم يُؤكَّد وصول القراءة فقط على هذا الخادم. هذه المنصة لا تكتب في Odoo أبدًا؛ والمتحقَّق منه هنا أنها تستطيع قراءة ما تحتاجه.',
            'no_company_has_been_read_from_this_account' => 'لم تُقرأ أي شركة من هذا الحساب بعد.',
            'no_company_from_this_account_has_been_selected' => 'الشركات معروفة ولم تُختَر أي منها. ولا يُحفظ شيء حتى تُختار واحدة.',
            'this_account_is_still_reading_the_demo_dataset' => 'ما زال هذا الحساب يقرأ البيانات التجريبية. فليس ما تراه منه بياناتك.',
            'this_account_is_not_switched_on' => 'هذا الحساب مُعدّ وغير مُشغَّل.',
            'nothing_has_come_across_from_this_account_yet' => 'لم يصل شيء من هذا الحساب بعد.',
            'a_step_before_this_one_is_not_done' => 'لا بد من إتمام خطوة سابقة أولًا.',
        ],
    ],

];
