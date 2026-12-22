<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| الأعمال عبر الحدود، وبين شركات المالك نفسه
|--------------------------------------------------------------------------
*/

return [
    'not_saved' => 'لم يُحفظ هذا. الأسباب مذكورة أدناه.',
    'not_found' => 'لم نجد هذا السجل ضمن ما يمكنك فتحه.',

    'fields' => [
        'supply_kind' => 'هل هو سلعة أم خدمة أم توريد إلكتروني',
        'supplier_country' => 'بلد المورّد',
        'customer_country' => 'بلد العميل',
        'storage_country' => 'مكان تخزين البضاعة',
        'dispatch_country' => 'البلد الذي أُرسل منه',
        'destination_country' => 'البلد الذي أُرسل إليه',
        'customer_is_a_business' => 'هل العميل منشأة تجارية',
        'data_category' => 'نوع البيانات',
        'presence_kind' => 'نوع الوجود في البلد',
        'has_premises' => 'هل يوجد مقر هناك',
        'personnel_count' => 'عدد العاملين هناك',
        'days_present' => 'عدد أيام الوجود هناك',
        'agent_concludes_contracts' => 'هل يبرم وكيل عقوداً هناك',
        'payment_kind' => 'سبب الدفعة',
        'payer_country' => 'بلد الجهة الدافعة',
        'recipient_country' => 'بلد الإقامة الضريبية للمستفيد',
        'recipient_shareholding_percent' => 'نسبة ملكية المستفيد في الشركة الدافعة',
        'recipient_is_beneficial_owner' => 'هل الدخل ملك للمستفيد فعلاً',
    ],

    'reasons' => [
        'something_is_not_recorded' => 'لم يُسجَّل بعد: :names.',
        'a_record_is_not_verified' => 'مسجَّل ولم يتحقق منه أحد: :names.',
        'no_country_is_recorded' => 'لا يوجد بلد مسجَّل لهذه العملية، فلا قانون يمكن الرجوع إليه.',
        'the_country_is_not_on_the_register' => 'هذه البلدان غير موجودة في سجل البلدان: :names.',
        'no_approved_rule_in_that_country' => 'لا توجد قاعدة معتمدة في هذه المسألة لـ :names.',
        'no_approved_rule_covers_it' => 'رُجع إلى القواعد المعتمدة ولم تغطِّ أي منها هذه الحالة.',
        'a_rule_could_not_be_run' => 'تعذّرت قراءة إحدى القواعد المعتمدة، وعلى المسؤول عن القواعد إصلاحها.',
        'two_versions_of_a_rule_both_claim_the_date' => 'نسختان من قاعدة واحدة تشملان هذا التاريخ: :names.',
        'the_rules_name_different_countries' => 'تشير القواعد إلى بلدان مختلفة: :names.',
        'the_country_named_has_no_approved_rule' => 'تشير القواعد إلى :names، ولم تُعتمد أي قاعدة لذلك البلد.',
        'the_recorded_place_is_another_one' => 'المكان المسجَّل يختلف عن المكان الذي تحدده القواعد: :names.',
        'nothing_is_recorded_there' => 'لم يعد هناك شيء مسجَّل في هذا البلد.',
        'nobody_has_approved_a_rule_on_establishments_there' => 'يوجد نشاط مسجَّل في هذا البلد، ولا توجد قاعدة معتمدة تبيّن أثره.',
        'a_rule_indicates_exposure' => 'تشير قاعدة معتمدة إلى احتمال التعرّض. أما وجود منشأة دائمة فيقرره مستشار مؤهل.',
        'no_rule_says_there_is_no_exposure' => 'لم تشر أي قاعدة إلى تعرّض، ولم تنفِه أي قاعدة أيضاً.',
        'the_paying_country_is_not_known' => 'بلد الجهة الدافعة غير مؤكد.',
        'no_approved_rate_in_the_paying_country' => 'لم تُعتمد نسبة استقطاع للبلد الدافع.',
        'the_rules_state_different_rates' => 'تذكر القواعد المعتمدة نسباً مختلفة: :names.',
        'more_than_one_treaty_version_governs_the_date' => 'أكثر من نسخة من الاتفاقية تشمل هذا التاريخ.',
        'no_treaty_between_the_two_is_on_record' => 'لا توجد اتفاقية معتمدة مسجَّلة بين البلدين لهذا التاريخ.',
        'a_rule_indicates_it' => 'تشير قاعدة معتمدة إلى ذلك، والقول الفصل لمستشار مؤهَّل.',
        'the_rules_asked_indicate_nothing' => 'لا تشير القواعد المعتمدة التي سُئلت إلى ذلك، وليس هذا خلاصة، فالخلاصة يقدّمها مستشار مؤهَّل.',
        'nobody_has_approved_a_rule_on_this' => 'لا تتناول أي قاعدة معتمدة هذا الأمر هنا، فيجب أن ينظر فيه مستشار مؤهَّل.',
    ],

    'problems' => [
        'the_record_is_not_one_of_ours' => 'اختر توريداً أو نقل بيانات.',
        'name_the_document_or_the_class' => 'اختر مستنداً من الدفاتر، أو أعطِ فئة التوريدات اسماً.',
        'a_transfer_of_data_is_described_as_a_class' => 'يُوصف نقل البيانات بمفرده، لا على مستند.',
        'a_transfer_of_data_has_no_kind_of_supply' => 'نقل البيانات ليس سلعة ولا خدمة. اترك هذه الخانة فارغة.',
        'only_a_transfer_of_data_has_a_data_category' => 'نوع البيانات خاص بنقل البيانات فقط.',
        'say_something_about_it' => 'املأ إجابة واحدة على الأقل.',
        'the_kind_of_supply_is_not_one_of_ours' => 'اختر سلعة أو خدمة أو توريداً إلكترونياً.',
        'say_what_the_classification_rests_on' => 'اذكر ما يستند إليه التصنيف.',
        'the_source_is_not_one_to_rely_on' => 'لم يُقبل هذا المصدر بعد، فلا يمكن الاستناد إليه.',
        'the_product_is_not_in_these_books' => 'هذا المنتج ليس في الدفاتر التي يمكنك فتحها لهذا الكيان القانوني.',
        'the_document_is_not_in_these_books' => 'هذا المستند ليس في الدفاتر التي يمكنك فتحها لهذا الكيان القانوني.',
        'the_supplier_is_not_in_these_books' => 'هذا المورّد ليس في الدفاتر التي يمكنك فتحها لهذا الكيان القانوني.',
        'the_country_is_not_on_the_register' => 'هذا البلد غير موجود في السجل. أضفه من صفحة البلدان أولاً.',
        'the_kind_of_presence_is_not_one_of_ours' => 'اختر نوع الوجود من القائمة.',
        'the_premises_are_not_this_entity_s' => 'هذا المقر يخص كياناً قانونياً آخر.',
        'the_document_is_not_in_this_entity_s_file' => 'هذا المستند لا يخص هذا الكيان القانوني.',
        'say_from_when' => 'حدّد التاريخ الذي يسري منه.',
        'the_end_is_before_the_start' => 'تاريخ الانتهاء يسبق تاريخ البدء.',

        'it_is_already_confirmed' => 'هذا مؤكد من قبل.',
        'it_has_been_replaced' => 'حلّ سجل أحدث محل هذا السجل.',
        'it_has_already_ended' => 'هذا منتهٍ من قبل.',
        'a_document_is_corrected_and_not_ended' => 'ما سُجّل عن مستند يخص تاريخه هو. صحّحه بدل إنهائه.',
        'say_what_it_was_checked_against' => 'اذكر الورقة التي تحققت منها.',

        // الأطراف ذات العلاقة
        'the_basis_is_not_one_of_ours' => 'اختر من القائمة سبب العلاقة بين الطرفين.',
        'give_its_name_in_law' => 'اكتب الاسم كما هو في أوراقه الرسمية.',
        'the_counterparty_is_not_in_these_books' => 'جهة الاتصال هذه ليست في الدفاتر التي يمكنك فتحها لهذا الكيان القانوني.',
        'the_other_entity_was_not_found' => 'اختر كياناً قانونياً آخر يمكنك فتحه.',
        'it_is_already_on_the_register' => 'هذا الطرف مدرج في السجل عن جزء من هذه المدة. صحّح ذلك القيد بدل إضافة غيره.',
        'the_fact_is_not_one_of_ours' => 'اختر من القائمة ما تسجّله.',
        'give_the_country_it_is_resident_in' => 'حدّد البلد الذي يقيم فيه ضريبياً.',
        'say_whether_the_income_is_its_own' => 'حدّد هل الدخل له فعلاً.',

        // قراءة كيانين من كيانات المالك معاً
        'choose_two_entities_you_hold' => 'اختر كيانين قانونيين مختلفين يمكنك فتحهما بجميع شركاتهما.',
        'say_what_it_is_for' => 'اذكر الغرض من الربط.',
        'the_two_are_already_linked' => 'هذان الكيانان مربوطان من قبل.',
        'a_request_is_already_waiting' => 'هناك طلب لربط هذين الكيانين ما زال بانتظار الرد.',
        'this_is_not_waiting_for_an_answer' => 'لم يعد هذا الطلب بانتظار الرد.',
        'it_was_already_taken_back' => 'أُلغي هذا الربط من قبل.',
        'say_why_it_is_taken_back' => 'اذكر سبب إلغاء الربط.',
        'the_other_side_is_not_open' => 'لا يمكن وضع الطرفين جنباً إلى جنب إلا ما دام بينهما ربط معتمد وكان بإمكانك فتح كليهما.',
        'the_period_holds_too_many_documents' => 'مستندات هذه الفترة أكثر مما يمكن مقارنته دفعة واحدة. اختر فترة أقصر.',
        'that_row_is_not_between_these_two' => 'أحد هذين ليس بين الكيانين.',
        'they_are_not_two_ends_of_one_movement' => 'هذان ليسا طرفي معاملة واحدة. يُطابَق البيع بشراء، والمبلغ المدفوع بمبلغ مقبوض.',
        'one_of_them_is_already_paired' => 'أحد هذين مطابَق من قبل. ألغِ تلك المطابقة أولاً.',

        'this_is_not_about_an_establishment' => 'هذه الإجابة لا تتعلق بمنشأة في الخارج.',
        'a_newer_answer_has_replaced_it' => 'تغيّرت السجلات أو القواعد منذ ذلك الحين، وهناك إجابة أحدث.',
        'it_already_has_a_conclusion' => 'لهذه الحالة استنتاج مسجَّل.',
        'the_conclusion_is_not_one_of_ours' => 'اختر استنتاجاً من القائمة.',
        'a_conclusion_needs_its_reasons' => 'اذكر أسباب الاستنتاج.',
    ],

    'notes' => [
        'same_country' => 'لا تُعرض المستندات التي طرفاها في بلد واحد. إذا أُرسلت بضاعة أحدها إلى الخارج فسجّل ذلك على المستند.',
        'not_a_conclusion' => 'هذا ما تقوله القواعد المعتمدة عمّا هو مسجَّل، وليس رأياً قانونياً.',
        'asked_of_a_document' => 'يُقرأ من المستند ومما سُجّل عنه، ولا يُكتب شيء في الدفاتر.',
        'declared_by_people' => 'كل طرف هنا أعلنه شخص. لا تستنتج المنصة علاقةً من تشابه الأسماء.',
        'as_declared_on_the_day' => 'تُدرج المعاملة إذا كان طرفها الآخر معلَناً طرفاً ذا علاقة في يوم المعاملة.',
        'two_ledgers' => 'يُقرأ كل طرف من دفاتره ولا يُكتب شيء في أيٍّ منهما. تُعرض المقارنة بينهما بلا مقاصّة.',
        'one_ledger' => 'هذا طرف هذا الكيان وحده. لا يُعرض الطرف الآخر إلا ما دام بين الكيانين ربط معتمد وكان بإمكانك فتح كليهما.',
        'what_a_link_allows' => 'يتيح الربط لمن يستطيع فتح الكيانين أن يقرأهما جنباً إلى جنب. وهو لا يدمج حساباتهما ولا يمنح أحداً حق الدخول إلى أيٍّ منهما.',
    ],

    'ledgers' => [
        'ours_has_no_books' => 'لا دفاتر شركة مربوطة بهذا الكيان، فلا شيء من جهته يُقارَن.',
        'theirs_has_no_books' => 'لا دفاتر شركة مربوطة بالكيان الآخر، فلا شيء من جهته يُقارَن.',
        'ours_names_nobody' => 'لم يحدد أحد أيُّ جهة اتصال في دفاتر هذا الكيان هي الكيان الآخر، فلا يمكن قراءة طرفه.',
        'theirs_names_nobody' => 'لم يحدد أحد أيُّ جهة اتصال في دفاتر الكيان الآخر هي هذا الكيان، فلا يمكن قراءة الطرف الآخر.',
        'ours_was_read_before_the_end' => 'آخر قراءة لدفاتر هذا الكيان كانت في :date، قبل نهاية الفترة.',
        'theirs_was_read_before_the_end' => 'آخر قراءة لدفاتر الكيان الآخر كانت في :date، قبل نهاية الفترة.',
        'kept_in_two_accounts' => 'دفاتر أحد الطرفين في أكثر من حساب أودو. يُجمع كل حساب على حدة، فلا يوجد فرق واحد.',
    ],
];
