<?php

declare(strict_types=1);

return [
    'as_said' => ':text',
    'not_saved' => 'لم تتغير المهمة.',

    'books' => [
        'none' => 'لم تُؤكَّد أي شركة على أودو بأنها هذه الشركة، ولم تُدخل قيود لدفاترها الخاصة.',
        'not_confirmed' => 'توجد شركة على أودو مقترحة على أنها هذه الشركة، ولم يؤكدها أحد بعد.',
        'not_all_yours' => 'لهذه الشركة دفاتر في شركات أكثر مما هو ضمن صلاحيتك، فلا تُعرض أرقامها مجتزأة.',
    ],

    'law' => [
        'activity_not_verified' => 'النشاط ":activity" ليس من الأنشطة المؤكدة لهذه الشركة، فيلزم التأكد مما يسمح به الترخيص هناك.',
        'not_permitted' => ':about: غير مسموح. :text (بحسب ما قُرئ في :day)',
        'capped' => ':about: مسموح حتى :percent%. :text (بحسب ما قُرئ في :day)',
        'depends' => ':about: مسموح ضمن حدود. :text (بحسب ما قُرئ في :day)',
        'open' => ':about: جرى بحثه في :day ولم يُحسم الجواب بعد.',
        'asked' => ':about: :text (بحسب ما قُرئ في :day)',
        'risk' => 'خطر محتمل: :text (بحسب ما قُرئ في :day)',
        'cost' => ':about، بحسب ما قُرئ في :day',
        'read_long_ago' => 'بعض ما ورد هنا قُرئ آخر مرة في :day، أي قبل أكثر من :days يومًا، ولا يُعرف إن كان قد تغيّر منذ ذلك الحين.',
        'only_above' => 'لا توجد قواعد معتمدة خاصة بـ:place نفسها. القواعد المذكورة هنا هي قواعد ما تتبعه.',
        'missing' => [
            'nobody_has_researched_it' => ':about: لم يبحثه أحد.',
            'nobody_has_reviewed_it' => ':about: جرى بحثه ولم يراجعه أحد بعد.',
            'two_versions_claim_the_day' => ':about: نسختان من القاعدة تسريان في اليوم نفسه، فلا تُعتمد أي منهما.',
            'no_approved_rule_states_it' => ':about: لا توجد قاعدة معتمدة تنص عليه.',
        ],
        'rule' => 'قاعدة سارية: :title.',
        'rule_states' => ':title: :states',
        'more_rules' => 'قواعد أخرى سارية هناك: :count، وهي مدرجة في مركز الامتثال.',
        'two_versions' => ':title: نسختان من القاعدة تسريان في اليوم نفسه، فلا تُعتمد أي منهما.',
        'late' => 'التزامات متأخرة على هذه الشركة هناك: :count.',
        'limit_passed' => 'تجاوزت هذه الشركة حد :title.',
        'tax_owed' => ':tax غير مسددة وفق السجلات، من :from إلى :to',
    ],

    'between' => [
        'not_linked' => 'لم يعتمد أحد النظر إلى هاتين الشركتين معاً، فلم يُقارن ما سجّله كل طرف.',
        'link_waits' => 'طُلب النظر إلى هاتين الشركتين معاً، والطلب بانتظار الموافقة.',
        'agreed' => ':kind، سجّلته :ours مع :theirs، منذ :from.',
        'agreed_until' => ':kind، سجّلته :ours مع :theirs، من :from إلى :to.',
        'ended' => ':kind، سجّلته :ours مع :theirs، انتهى في :day.',
        'lacks' => ':kind، سجّلته :ours مع :theirs: :text',
        'tax_waits' => ':kind، سجّلته :ours مع :theirs: مسألة استقطاع الضريبة من المدفوع بانتظار المراجعة.',
        'price_settled' => 'سعر :kind بين :ours و:theirs: يوجد ملف معتمد حتى :to.',
        'price_waits' => 'سعر :kind بين :ours و:theirs: الملف مسودة لم يعتمدها أحد.',
        'price_ended' => 'سعر :kind بين :ours و:theirs: انتهى الملف المعتمد في :to.',
        'price_moved' => 'سعر :kind بين :ours و:theirs: تغيّر ما بُني عليه الملف المعتمد منذ اعتماده.',
    ],

    'kinds' => [
        'goods' => 'بضائع', 'services' => 'خدمات', 'loan' => 'قرض', 'shared_expense' => 'مصروف مشترك',
        'management_fee' => 'أتعاب إدارة', 'royalty' => 'إتاوة', 'dividend' => 'توزيع أرباح',
    ],

    'work' => [
        'untitled' => 'مهمة على سجل استراتيجي',
        'yours' => 'مطلوب منك: :title',
        'nobody_holds' => 'مهمة لم تُسند إلى أحد: :title',
        'left_behind' => 'مهمة لم يعد بإمكان المسندة إليه تنفيذها: :title',
    ],

    'problems' => [
        'unknown_kind' => 'لا يوجد هذا النوع من المهام.',
        'unknown_state' => 'لا توجد هذه الحالة للمهام.',
        'this_kind_is_about_something_else' => 'هذا النوع من المهام يخص نوعاً آخر من السجلات.',
        'this_kind_names_somebody' => 'حدّد من ينفذها، فهذه المهمة لا تُترك دون مسؤول.',
        'this_work_is_not_yours_to_give' => 'ليست لديك صلاحية إسناد هذه المهمة.',
        'somebody_has_to_give_it' => 'المهمة المسندة إلى شخص تذكر من أسندها.',
        'this_person_cannot_hold_it' => 'لا يمكن إسناد المهمة إلى هذا الشخص: لا تشمل صلاحيته الشركة أو هذا النوع من المهام.',
        'the_person_has_no_active_account' => 'ليس لهذا الشخص حساب فعّال.',
        'the_person_may_not_read_legal_work' => 'لا يحق لهذا الشخص الاطلاع على هذا النوع من المهام.',
        'the_person_may_not_read_this_area' => 'لا يحق لهذا الشخص الاطلاع على هذا النوع من المهام.',
        'the_person_does_not_reach_this_entity' => 'لا تشمل صلاحية هذا الشخص هذه الشركة.',
        'the_person_is_from_outside' => 'لا تُسند هذه المهمة إلى شخص من خارج المؤسسة.',
        'only_whoever_gives_it_may' => 'إلغاء المهمة أو تغيير موعدها لمن يملك صلاحية إسنادها.',
        'target_on_is_no_day' => 'الموعد المطلوب ليس تاريخاً.',
        'not_a_date' => 'الموعد المطلوب ليس تاريخاً.',
        'one_is_open_already' => 'توجد مهمة مفتوحة من هذا النوع على هذا السجل، وتفاصيلها تختلف عما طُلب هنا.',
        'title_is_blank' => 'اكتب بإيجاز ما المطلوب.',
        'blocked_states_no_reason' => 'اذكر ما الذي يعطلها.',
        'an_employee_has_this_work' => 'هذا العمل لدى موظف ذكاء اصطناعي وهو من يبدؤه. أسنده إلى شخص لينجزه بنفسه.',
        'it_waits_for_an_approval' => 'ينتظر هذا العمل اعتمادًا، ويستمر بعد صدوره.',
        'its_parts_are_still_open' => 'ما زالت أجزاء من هذا العمل مفتوحة في مركز القوى العاملة.',
        'the_reviewer_says_whether_it_is_finished' => 'لهذا العمل من يراجعه، وينتهي بكلمته.',
        'the_reviewer_did_the_work' => 'هو من يراجع هذا العمل، فلا يقوم به أيضًا.',
        'this_kind_closes_on_evidence' => 'اذكر ما الذي أُنجز قبل إغلاقها.',
        'already_done' => 'انتهت هذه المهمة، وما يأتي بعدها مهمة جديدة.',
        'already_cancelled' => 'انتهت هذه المهمة، وما يأتي بعدها مهمة جديدة.',
        'evidence_is_for_finished_work' => 'يُذكر ما أُنجز عند انتهاء المهمة.',
    ],
];
