<?php

declare(strict_types=1);

return [
    'not_saved' => 'لم يتغير شيء.',
    'not_found' => 'لم يُعثر على ذلك.',
    'a_decision_waits' => 'قرار بانتظارك.',

    'problems' => [
        'not_permitted' => 'لا يحق لك هذا في هذا المكتب.',
        'the_work_is_not_open_to_you' => 'يستند هذا العمل إلى ما ليس متاحاً لك، فيجيب عنه شخص آخر.',
        'the_subject_is_not_open_to_you' => 'يخص هذا الطلب ما ليس متاحاً لك، فيبتّ فيه شخص آخر.',
        'nothing_there' => 'لا يوجد شيء كهذا في هذا المكتب.',
        'unknown:record' => 'ما كان هذا الطلب بشأنه لم يعد موجوداً.',
        'state_moved' => 'تغيّر ما كان هذا الطلب بشأنه. اطلع عليه كما هو الآن.',
        'office_is_closed_to_you' => 'هذا المكتب غير متاح لك الآن.',
        'say_why' => 'اذكر السبب، فهو يُحفظ معه.',
        'say_why_it_goes_on' => 'اذكر لماذا يجوز أن يستمر العمل، فالسبب يُحفظ في السجل.',
        'confirm_what_it_means' => 'اقرأ ما سيتوقف في هذه الأثناء ثم أكّده.',

        'employee_not_at_work' => 'هذا الموظف ليس على رأس عمله الآن.',
        'it_rests_already' => 'هو متوقف أصلاً.',
        'hold_is_lifted' => 'رُفع هذا الإيقاف من قبل.',
        'a_stop_is_for_an_office_or_everything' => 'إيقاف الطوارئ لمكتب أو لكل شيء. وما هو أصغر من ذلك يوقف مؤقتاً.',
        'office_is_off' => 'المكتب مغلق، فلا شيء يوقف فيه.',
        'center_is_off' => 'المركز مغلق.',
        'state_not_known' => 'المكتب يعمل أو موقوف مؤقتاً أو موقوف أو مغلق.',

        'act_not_known' => 'ليس هذا مما يستطيع موظف فعله.',
        'never_done_here' => 'لا يفعل أي موظف هذا أبداً، فلا يوجد ما يُمنع أو يُعتمد.',
        'money_is_only_forbidden' => 'يمكن منع الإنفاق هنا. أما مقداره فتحدده الميزانية.',
        'field_not_known' => 'لا يوجد نوع بيانات كهذا.',
        'brand_is_not_here' => 'لا توجد علامة تجارية كهذه في هذا المكتب.',
        'activity_not_known' => 'لا يوجد نشاط كهذا.',
        'department_is_not_here' => 'لا يوجد قسم كهذا في هذا المكتب.',
        'policy_has_ended' => 'انتهت هذه القاعدة من قبل.',

        'name_what_is_lent' => 'اذكر صلاحية واحدة على الأقل.',
        'not_for_an_employee' => 'إحدى هذه الصلاحيات لا يحملها موظف أبداً.',
        'in_its_terms_already' => 'يحمل الموظف هذه الصلاحيات أصلاً.',
        'say_what_for' => 'اذكر الغرض منها وسبب الحاجة إليها.',
        'too_many_days' => 'تُمنح لأيام أقل.',
        'work_is_not_there' => 'ليس لدى هذا الموظف عمل مفتوح كهذا.',
        'grant_is_not_in_force' => 'هذه الصلاحية ليست سارية.',
        'grant_ran_out' => 'انقضت المدة المطلوبة. اطلبها من جديد.',
        'you_do_not_hold_it' => 'لا تمنح إلا ما تحمله بنفسك في كل شركة من شركات المكتب.',

        'answered_on_its_own_page' => 'يُجاب عن هذا في صفحة المركز الذي يتبعه.',
        'provider_is_not_there' => 'لا يوجد مزود أو نموذج كهذا.',
    ],

    'why' => [
        'works_for_its_person_alone' => 'يعمل هذا المساعد لصاحبه وحده.',
        'never_done_here' => 'لا يفعل أي موظف هذا أبداً.',
        'act_not_known' => 'ليس هذا مما يستطيع موظف فعله.',
        'person_has_lost_the_office' => 'من يُنجز هذا لأجله لم يعد يصل إلى المكتب.',
        'held_everything' => 'أُوقف كل شيء.',
        'held_office' => 'المكتب متوقف.',
        'held_department' => 'القسم موقوف مؤقتاً.',
        'held_employee' => 'الموظف موقوف مؤقتاً.',
        'held_schedule' => 'هذا الجدول موقوف مؤقتاً.',
        'held_run' => 'هذا العمل موقوف مؤقتاً.',
        'held_budget' => 'إنفاق المكتب موقوف مؤقتاً.',
        'office_does_not_work' => 'المكتب لا يعمل الآن.',
        'not_permitted' => 'من يُنجز هذا لأجله لا يحق له ذلك.',
        'research_is_paused' => 'البحث في الويب موقوف مؤقتاً.',
        'employee_not_at_work' => 'الموظف ليس على رأس عمله الآن.',
        'not_among_its_skills' => 'لا يحمل الموظف هذه المهارة.',
        'not_among_what_it_passed' => 'يعمل الموظف بحدود، ولم يجتز اختبار هذه المهارة.',
        'beyond_its_terms' => 'شروط عمل الموظف لا تشمل هذا.',
        'level_too_low' => 'مستوى استقلالية الموظف لا يسمح بهذا.',
        'only_when_asked' => 'يفعل الموظف هذا حين يطلبه شخص، ولا يفعله من تلقاء نفسه مهما كان مستواه.',
        'does_not_begin_this_itself' => 'لا يجوز للموظف أن يبدأ هذا من نفسه.',
        'money_is_stopped' => 'إنفاق المكتب موقوف مؤقتاً، ولهذه الخطوة تكلفة.',
        'policy_forbids' => 'تمنع هذا قاعدة من قواعد المكتب.',
        'policy_wants_approval' => 'تشترط قاعدة من قواعد المكتب اعتماداً لهذا.',
        'its_approval_was_refused' => 'رُفض الاعتماد.',
        'it_is_held' => 'موقوف مؤقتاً.',
    ],

    'payer' => [
        'nobody_answers_for_the_cost' => 'لا يدفع مقابل هذا المصدر أحد ممن يحق لهم الإنفاق. يشغّله من يملك هذا الحق.',
        'the_office_has_no_budget_for_it' => 'لا توجد في المكتب ميزانية سارية تذكر هذا المصدر.',
        'a_rule_of_the_office_forbids_spending' => 'تمنع قاعدة من قواعد المكتب موظفيه من الإنفاق.',
        'the_money_of_the_office_rests' => 'إنفاق المكتب موقوف مؤقتاً.',
    ],

    'warnings' => [
        'the_law_is_followed_up_by_nobody' => 'سيتوقف المسؤول القانوني. يستمر سجل الالتزامات في التنبيه بمواعيده، لكن لا أحد في هذا المكتب يتابعها.',
        'the_law_is_not_read_meanwhile' => 'لن تُقرأ في هذه الأثناء تغييرات القوانين في الصفحات العامة.',
        'offices_beyond_yours_rest_as_well' => 'تتوقف أيضاً مكاتب ليست متاحة لك، ولا يشمل هذا العدد ما يجري فيها.',
    ],
    'goes_on' => [
        'work_by_hand' => 'ما ينجزه الناس بأيديهم.',
        'the_older_centers' => 'الشؤون القانونية والاستراتيجية والمالية وكل مركز آخر.',
        'reading_what_stands' => 'الاطلاع على كل ما هو مسجل.',
        'work_that_costs_nothing' => 'عمل الموظفين الذي لا تكلفة له.',
    ],
    'cannot' => [
        'what_was_sent_is_paid' => 'ما أُرسل إلى مزود من قبل تُحتسب تكلفته.',
        'the_step_that_runs' => 'الخطوة الجارية الآن تنتهي أولاً، وتُحجز نتيجتها.',
    ],

    'sources' => ['figures' => 'الأرقام', 'records' => 'السجلات', 'documents' => 'المستندات', 'profile' => 'ملف الشركة', 'knowledge' => 'ما يتذكره المكتب', 'public' => 'الصفحات العامة'],
    'scopes' => [
        'everything' => 'كل شيء', 'office' => 'المكتب كله', 'department' => 'قسم', 'employee' => 'موظف', 'schedule' => 'جدول',
        'run' => 'عمل بكل أجزائه', 'budget' => 'ما له تكلفة',
    ],
    'kinds' => ['pause' => 'إيقاف مؤقت', 'stop' => 'إيقاف طوارئ'],
    'fields' => ['money' => 'المبالغ المالية', 'numbers' => 'الكميات والنسب', 'days' => 'التواريخ', 'names' => 'الأسماء والأوصاف'],
    'rules' => ['forbid' => 'ممنوع', 'approve' => 'باعتماد فقط'],
    'grants' => [
        'asked' => 'بانتظار الرد', 'in_force' => 'سارية', 'refused' => 'مرفوضة', 'withdrawn' => 'سُحب طلبها', 'taken_back' => 'سُحبت', 'ran_out' => 'انقضت مدتها',
    ],
    'switches' => [
        'research_everywhere' => 'البحث في الويب لكل الشركات', 'research_company' => 'البحث في الويب لهذه الشركة',
        'provider' => 'مزود النماذج', 'model' => 'النموذج',
    ],
    'research' => ['reading' => 'لا تُفتح الصفحات', 'research' => 'لا يُبحث عن شيء ولا يُفتح'],

    'levels' => [
        1 => ['name' => 'يجيب', 'says' => 'يقرأ ويفكر ويكتب المسودات حين يُطلب منه.'],
        2 => ['name' => 'يُعدّ', 'says' => 'يُعدّ التقارير والنتائج من نفسه ويخبر بها.'],
        3 => ['name' => 'يشارك', 'says' => 'يفتح المهام ويسأل الزملاء ضمن ما تذكره شروط عمله.'],
        4 => ['name' => 'يقود', 'says' => 'يخطط العمل ويوزعه على غيره ضمن ما تذكره شروط عمله.'],
    ],
    'acts' => [
        'read_records' => 'قراءة السجلات', 'read_figures' => 'قراءة الأرقام', 'simulate' => 'المحاكاة', 'research_public' => 'البحث في الصفحات العامة', 'find_knowledge' => 'الرجوع إلى المعرفة',
        'draft_document' => 'كتابة مسودة مستند', 'make_report' => 'إعداد تقرير', 'ask_approval' => 'طلب اعتماد', 'notify' => 'إشعار شخص', 'review_work' => 'مراجعة عمل',
        'propose_decision' => 'اقتراح قرار', 'propose_strategy' => 'اقتراح استراتيجية', 'propose_purchase' => 'اقتراح شراء', 'propose_staff' => 'اقتراح موظف',
        'open_task' => 'فتح مهمة', 'ask_colleague' => 'سؤال زميل', 'send_message' => 'إرسال رسالة داخلية', 'open_meeting' => 'فتح اجتماع',
        'hand_over' => 'تسليم عمل', 'plan_work' => 'تخطيط العمل', 'spend' => 'إنفاق المال',
    ],
    'never' => [
        'write_odoo' => 'الكتابة في أودو', 'publish' => 'النشر', 'reply_outside' => 'الرد على أي طرف خارجي', 'contact_outside' => 'التواصل مع أي طرف خارجي', 'buy' => 'الشراء', 'pay' => 'الدفع',
        'invest' => 'الاستثمار', 'sign' => 'التوقيع', 'file_with_government' => 'التقديم لدى جهة رسمية', 'advertise' => 'تشغيل إعلان', 'change_website' => 'تغيير موقع إلكتروني',
        'change_account' => 'تغيير حساب', 'change_rights' => 'تغيير الصلاحيات', 'raise_own_budget' => 'رفع ميزانيته', 'approve' => 'الاعتماد', 'make_employee' => 'إنشاء موظف',
        'run_code' => 'تشغيل شيفرة', 'read_table' => 'قراءة جدول مباشرة',
    ],

    'about' => [
        'kept' => 'بشأن سجل غير متاح لك',
        'version' => ':name، الإصدار :number',
        'grant' => 'صلاحيات إضافية لمدة محددة: :name',
        'work' => 'عمل :name: :title',
        'work_of_nobody' => 'عمل: :title',
        'plan' => 'خطة «:title»، الإصدار :number',
        'result' => 'نتيجة «:title»',
    ],
];
