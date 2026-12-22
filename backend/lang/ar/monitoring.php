<?php

declare(strict_types=1);

/*
 * ما يقوله للقارئ تقويمُ الالتزام ومتابعةُ الأنظمة وسجلُّ الأدلة.
 */
return [
    'notice_needs_no_answer' => 'هذا التنبيه للعلم فقط، ولا يتطلب من أحد أن يتولّاه.',

    'because' => [
        'the_rule_does_not_reach_it' => 'القاعدة النافذة لا تنطبق على هذا الكيان.',
        'an_exemption_lets_it_go' => 'إعفاء معتمد يرفع هذا الالتزام عن الكيان.',
        'nobody_could_tell_whether_it_applies' => 'تنقص معلومة تحتاجها القاعدة، فلا يمكن لأحد أن يجزم بعدُ بانطباق الالتزام.',
        'its_rule_is_not_approved' => 'نسخة القاعدة التي يقوم عليها الالتزام غير معتمدة، فلا يُستنتج منها شيء.',
        'its_rule_was_withdrawn' => 'سُحبت نسخة القاعدة التي يقوم عليها الالتزام بعد نشرها.',
        'its_rule_does_not_cover_the_period' => 'نسخة القاعدة التي يقوم عليها الالتزام لم تكن نافذة في هذه الفترة.',
        'it_names_no_rule' => 'لا توجد نسخة قاعدة مسجَّلة وراء هذا الالتزام.',
        'accepted_evidence_shows_it_was_not_met' => 'دليل مقبول يُظهر أن الالتزام لم يُوفَّ به.',
        'accepted_evidence_shows_it_was_met' => 'دليل مقبول يُظهر أن الالتزام قد وُفِّي به.',
        'evidence_awaits_a_decision' => 'سُجِّل دليل ولم يقبله أحد أو يرفضه بعد.',
        'the_evidence_expired' => 'انتهت صلاحية الدليل المقبول.',
        'the_rule_changed_since_the_evidence_was_accepted' => 'تغيّرت القاعدة بعد قبول الدليل، فلم يعد الدليل يجيب عنها.',
        'the_file_behind_the_evidence_changed' => 'الملف الذي يستند إليه الدليل المقبول لم يعد محفوظًا أو لم يعد هو الملف الذي قُرئ.',
        'its_date_passed_and_nothing_shows_it_was_met' => 'فات موعد الاستحقاق ولا يوجد دليل مقبول على الوفاء. وليس في ذلك إثبات بأنه فات دون وفاء.',
        'its_date_is_near_and_nothing_shows_it_was_met' => 'اقترب موعد الاستحقاق ولا يوجد دليل مقبول على الوفاء.',
        'threshold_forecast_to_be_crossed' => 'الالتزام لا ينطبق اليوم، والتوقعات تشير إلى قرب تجاوز الحد الذي يقوم عليه.',
        'nothing_shows_it_was_met_yet' => 'الالتزام منطبق، ولا يوجد بعدُ دليل مقبول على الوفاء به.',
        'nothing_shows_it_was_met_and_no_date_is_known' => 'الالتزام منطبق، ولا يوجد دليل مقبول على الوفاء به، ولا يُعرف له موعد استحقاق.',
        'an_approved_override' => 'أحلّ شخص تقديره محل الحالة المحسوبة، بسبب مذكور وباعتماد.',
    ],

    'rule_standing' => [
        'in_force' => 'معتمدة ونافذة في هذه الفترة.',
        'stated_by_hand' => 'مسجَّل يدويًا، ومصدره المذكور يقوم مقام القاعدة.',
        'not_approved' => 'غير معتمدة.',
        'withdrawn' => 'سُحبت بعد نشرها.',
        'outside_its_dates' => 'غير نافذة في هذه الفترة.',
        'names_no_rule' => 'لا توجد نسخة قاعدة مسجَّلة.',
    ],

    'evidence_standing' => [
        'stands' => 'مقبول، وما زال يُثبت الوفاء.',
        'awaiting_a_decision' => 'بانتظار من يقبله أو يرفضه.',
        'rejected' => 'مرفوض، ولا يُثبت شيئًا.',
        'replaced' => 'حلّت محله نسخة أحدث.',
        'withdrawn' => 'قُبل ثم سُحب قبوله.',
        'expired' => 'قُبل ثم انتهت صلاحيته.',
        'rule_changed' => 'قُبل في ظل قاعدة تغيّرت بعد ذلك.',
        'file_changed' => 'الملف ليس هو الذي قُبل.',
        'file_gone' => 'الملف الذي قُبل لم يعد محفوظًا.',
    ],

    'gap' => [
        'nobody_recorded_it' => 'لم يسجّل أحد هذه المعلومة للكيان.',
        'recorded_but_not_verified' => 'المعلومة مسجَّلة ولم يوثّقها أحد، فلا يجوز لأي قاعدة أن تعتمد عليها.',
        'the_recorded_fact_does_not_answer_this_input' => 'المعلومة مسجَّلة دون التفصيل الذي تقرؤه هذه القاعدة.',
        'the_recorded_figure_is_not_exact' => 'الرقم المسجَّل نطاق أو تقدير، وهذه القاعدة تقارن رقمًا محدَّدًا.',
        'the_entity_has_several_and_the_rule_reads_one' => 'للكيان أكثر من قيمة من هذا النوع، والقاعدة كُتبت لتقرأ قيمة واحدة.',
        'the_record_states_no_order_for_this_kind' => 'تقارن القاعدة هذه القيم كأن لها ترتيبًا، ولا ترتيب لها.',
        'this_kind_records_one_state_and_not_a_set' => 'تتوقع القاعدة قائمة هنا، والسجل يحمل قيمة واحدة.',
        'no_recorded_fact_answers_this_type' => 'تطلب القاعدة نوعًا من القيم لا تعطيه أي معلومة مسجَّلة.',
        'no_recorded_fact_states_this_unit' => 'تقارن القاعدة بوحدة لا تُسجَّل بها أي معلومة.',
        'input_declares_no_known_fact_key' => 'تشير القاعدة إلى معلومة لا تعرفها المنصة.',
        'the_rule_does_not_say_which_figure_it_means' => 'تقارن القاعدة رقمًا ولا تحدّد أي رقم تقصد.',
        'the_rule_does_not_say_over_what_window' => 'تقارن القاعدة رقمًا ولا تحدّد عن أي أشهر.',
        'no_computed_figure_answers_this_type' => 'تطلب القاعدة من رقم محسوب نوعًا من القيم لا يعطيه.',
        'this_platform_does_not_compute_that_figure' => 'تشير القاعدة إلى رقم لا تحسبه المنصة.',
        'this_platform_cannot_place_that_window_on_a_date' => 'تشير القاعدة إلى مدة زمنية لا تستطيع المنصة تحديد تاريخها.',
        'this_question_is_not_asked_of_a_sale' => 'هذا سؤال يُطرح عن عملية بيع واحدة، والقراءة هنا للكيان كله.',
        'nobody_supplied_it' => 'تنتظر القاعدة من يُدخل هذه القيمة يدويًا، والقراءة المجدولة لا تجد من تسأله.',
        'what_was_read_does_not_fit_the_rule' => 'ما قُرئ ليس بالصيغة التي تتوقعها القاعدة.',
        'the_stored_rule_could_not_be_evaluated' => 'تعذّر تشغيل القاعدة المعتمدة بصيغتها الحالية.',
        'no_company_is_linked_to_this_entity_with_a_verified_link' => 'لا شركة مرتبطة بهذا الكيان برابط موثَّق، فلا يمكن قراءة دفاتره.',
        'this_entity_states_no_currency_and_its_companies_do_not_agree' => 'لا يحدّد الكيان عملة، وشركاته تستخدم عملات مختلفة، فلا يمكن جمع أرقامها.',
        'the_figures_could_not_be_stated_in_one_currency' => 'ينقص سعر صرف، فلا يمكن عرض الأرقام بعملة واحدة.',
        'no_fiscal_period_is_recorded_for_this_entity' => 'لا توجد سنة مالية مسجَّلة لهذا الكيان.',
    ],

    'no_date' => [
        'the_filing_rule_names_no_dating_rule' => 'قاعدة الإقرار لا تذكر القاعدة التي تحدّد موعده.',
        'the_dating_rule_has_no_version_in_force' => 'القاعدة التي تحدّد موعد هذا الإقرار ليست لها نسخة معتمدة لهذه الفترة.',
        'the_dating_rule_does_not_cover_this_entity' => 'القاعدة التي تحدّد موعد هذا الإقرار لا تشمل هذا الكيان.',
        'the_dating_rule_is_undecidable' => 'القاعدة التي تحدّد موعد هذا الإقرار تحتاج معلومة لم يسجّلها أحد.',
        'the_anchor_is_not_one_this_platform_can_place' => 'تحسب القاعدة من حدث لا تستطيع المنصة تحديد تاريخه.',
        'the_anchor_date_is_not_on_record' => 'التاريخ الذي تحسب منه القاعدة غير مسجَّل.',
        'no_jurisdiction_in_the_chain_states_a_timezone' => 'لا توجد منطقة زمنية مسجَّلة لهذا النطاق القضائي ولا لما فوقه.',
        'the_obligation_has_no_period_end' => 'تحسب القاعدة من نهاية فترة، وليس لهذا الالتزام نهاية فترة.',
        'the_obligation_has_no_period_start' => 'تحسب القاعدة من بداية فترة، وليس لهذا الالتزام بداية فترة.',
        'the_entity_has_no_recorded_fiscal_period' => 'تحسب القاعدة من نهاية السنة المالية، ولا سنة مالية مسجَّلة لهذا الكيان.',
        'no_registration_in_this_jurisdiction_states_a_date' => 'تحسب القاعدة من تاريخ التسجيل، ولا يوجد هنا تسجيل يذكر تاريخًا واحدًا محدَّدًا.',
        'the_entity_has_no_recorded_formation_date' => 'تحسب القاعدة من تاريخ التأسيس، ولا تاريخ تأسيس مسجَّل لهذا الكيان.',
    ],

    'remedy' => [
        'record_it' => 'سجّلها على الكيان مع ذكر مصدرها.',
        'verify_it' => 'يلزم أن يوثّق السجلَّ شخصٌ يستطيع أن يشهد بصحته.',
        'complete_it' => 'أكمل السجل بالتفصيل المحدَّد الذي تقرؤه القاعدة.',
        'link_a_company' => 'اربط الكيان بشركته ووثّق الرابط.',
        'state_the_currency' => 'حدّد العملة الخاصة بالكيان.',
        'add_the_rate' => 'أضف سعر الصرف الناقص لهذه الفترة.',
        'correct_the_rule' => 'يلزم تصحيح القاعدة واعتمادها من جديد، ولن يجيب عنها أي تسجيل على الكيان.',
        'approve_a_rule' => 'يلزم مراجعة قاعدة لهذه التواريخ واعتمادها.',
        'state_the_time_zone' => 'سجّل المنطقة الزمنية لهذا النطاق القضائي.',
    ],
];
