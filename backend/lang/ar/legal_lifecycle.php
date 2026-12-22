<?php

declare(strict_types=1);

/** تأسيس شركة وإغلاقها وطلب حساب بنكي: الخطوات، وأين تقف كل منها، وما الذي يثبتها، ولماذا رُفض الطلب. */
return [
    'not_saved' => 'لم يُحفظ شيء، وهذا ما يمنعه.',
    'not_found' => 'لا سجل بهذا، أو أنه ليس مما يمكنك فتحه.',

    'what_this_is' => 'هذه متابعة للعمل، ولا تؤسس شركة ولا تغلقها بذاتها. الشركة قائمة حين يقول السجل التجاري ذلك، وتزول حين يقوله.',

    'problems' => [
        ...(require __DIR__.'/legal_governance.php')['problems'],

        'this_company_is_already_formed' => 'هذه الشركة مسجلة بالفعل.',
        'this_company_was_never_formed' => 'هذه الشركة ما زالت مخططا لها، فلا شيء يُغلق.',
        'this_company_is_already_dissolved' => 'هذه الشركة محلولة بالفعل.',
        'this_work_is_already_open' => 'هذا العمل مفتوح للشركة بالفعل.',
        'a_step_is_missing' => 'إحدى الخطوات المتروكة لا يقوم هذا العمل بدونها.',
        'the_work_is_closed' => 'انتهى هذا العمل.',
        'the_step_is_finished' => 'هذه الخطوة منتهية. لتعديلها اذكر ما كان خطأ.',
        'this_step_is_what_the_work_is_for' => 'هذه الخطوة هي الغاية من العمل، فلا يمكن تركها.',
        'an_earlier_step_is_open' => 'قبل هذه الخطوة خطوة لم تنته. أنهها، أو اذكر لماذا لا حاجة إليها.',

        'needs_a_paper' => 'اختر المستند الذي يثبتها.',
        'needs_a_decision' => 'اختر القرار الذي يثبتها.',
        'needs_a_registration' => 'اختر التسجيل الضريبي الذي نتج عنها.',
        'needs_an_open_account' => 'اختر الحساب الذي فتحه البنك.',
        'that_is_not_a_tax_registration' => 'هذا ليس تسجيلا ضريبيا.',
        'that_registration_is_not_in_force' => 'هذا التسجيل ليس ساريا.',
        'the_registration_is_still_open' => 'ما زال هذا التسجيل قائما لدى جهته. دوّن يوم انتهائه، أو اذكر لماذا يبقى قائما.',
        'the_bank_has_not_opened_it' => 'لم يفتح البنك هذا الحساب.',

        'the_bank_has_answered' => 'انتهى هذا الطلب. لإعادة الطلب أنشئ طلبا جديدا.',
        'nothing_is_decided_yet' => 'لم يقرر البنك بعد، فلا سبب يُحفظ الآن.',
        'not_the_next_state' => 'لا ينتقل الطلب من وضعه الحالي إلى هذا الوضع.',

        'blocked_states_no_reason' => 'اذكر ما الذي يعطلها.',
        'the_person_has_no_active_account' => 'ليس لهذا الشخص حساب نشط.',
        'the_person_may_not_read_legal_work' => 'لا يستطيع هذا الشخص فتح السجلات القانونية.',
        'the_person_does_not_reach_this_entity' => 'لا يستطيع هذا الشخص فتح هذه الشركة.',
        'the_person_is_from_outside' => 'هذا الشخص مستشار خارجي، والخطوات تبقى مع أهل الشركة.',
    ],

    'cases' => [
        'incorporation' => 'تأسيس الشركة',
        'dissolution' => 'إغلاق الشركة',
    ],

    'states' => [
        'open' => 'قيد التنفيذ',
        'finished' => 'انتهت كل الخطوات',
        'given_up' => 'توقف العمل',
    ],

    'steps' => [
        'name_reservation' => 'حجز الاسم',
        'constitutional_documents' => 'عقد التأسيس والنظام الأساسي',
        'capital_deposit' => 'إيداع رأس المال',
        'commercial_registration' => 'القيد في السجل التجاري',
        'licence' => 'إصدار الرخصة',
        'tax_registration' => 'التسجيل الضريبي',
        'bank_opening' => 'فتح الحساب البنكي',
        'resolution_to_liquidate' => 'قرار إغلاق الشركة',
        'liquidator_appointment' => 'تعيين المصفي',
        'creditor_clearance' => 'تسوية حقوق الدائنين',
        'tax_clearance' => 'براءة الذمة الضريبية',
        'deregistration' => 'إنهاء التسجيل',
        'final_deregistration' => 'الشطب من السجل التجاري',
    ],

    'status' => [
        'waiting' => 'لم تبدأ',
        'in_progress' => 'قيد التنفيذ',
        'blocked' => 'معطلة',
        'awaiting_proof' => 'أُنجزت، ولا شيء هنا يثبتها بعد',
        'refused' => 'مرفوضة',
        'done' => 'تمت',
        'not_needed' => 'لا حاجة إليها',
    ],

    'proof' => [
        'paper' => 'مستند يثبت إتمامها',
        'decision' => 'القرار المدوّن',
        'registered_decision' => 'القرار بعد أن تسجله جهته، ومعه المستند الذي يقول ذلك',
        'registration' => 'تسجيل ضريبي سارٍ',
        'ended_registration' => 'التسجيل بعد أن تنهيه جهته، ومعه المستند الذي يقول ذلك',
        'open_account' => 'الحساب الذي فتحه البنك',
    ],

    'bank' => [
        'requested' => 'قُدم الطلب',
        'in_review' => 'لدى البنك',
        'opened' => 'فُتح الحساب',
        'refused' => 'رُفض',
        'withdrawn' => 'سُحب الطلب',
    ],
];
