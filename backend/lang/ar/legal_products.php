<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| المنتجات والأسواق التي تباع فيها
|--------------------------------------------------------------------------
*/

return [
    'not_saved' => 'لم يُحفظ هذا. الأسباب مذكورة أدناه.',
    'not_found' => 'هذا السجل ليس ضمن ما يمكنك فتحه.',
    'nothing_was_sent' => 'اعتماد النص يسمح لشخص باستخدامه. هذه المنصة لا ترسل شيئاً.',

    'problems' => [
        'the_company_is_not_one_you_hold' => 'ليست لديك صلاحية على هذه الشركة.',
        'the_company_is_not_linked_to_this_entity_by_a_verified_link' => 'هذه الشركة غير مرتبطة بهذا الكيان القانوني، أو لم يُتحقق من الارتباط بعد.',
        'the_product_is_not_in_this_company_s_books' => 'هذا المنتج ليس في دفاتر هذه الشركة.',
        'the_market_is_not_on_record' => 'هذه الدولة غير مسجلة. أضفها من صفحة الدول أولاً.',
        'another_company_keeps_this_file' => 'لهذا المنتج ملف لهذه الدولة بهذا الدور تحتفظ به شركة أخرى تابعة للكيان القانوني نفسه. افتحه من تلك الشركة، أو اطلب ذلك ممّن يمكنه فتحها.',
        'the_role_is_not_one_of_ours' => 'اختر الدور من القائمة.',
        'the_document_is_not_in_this_entity_s_file' => 'هذا المستند لا يخص هذا الكيان القانوني.',
        'the_authority_is_not_on_record' => 'هذه الجهة غير مسجلة. أضفها ضمن الدولة أولاً.',
        'the_end_is_before_the_start' => 'تاريخ النهاية قبل تاريخ البداية.',

        'the_finding_is_not_one_of_ours' => 'اختر النتيجة من القائمة.',
        'a_finding_that_nothing_is_required_needs_a_note' => 'اذكر أين قرأت أن التسجيل غير مطلوب، فليس لدى من يأتي بعدك ما يراجعه سوى ذلك.',
        'a_classification_is_a_scheme_and_a_code_together' => 'أدخل نظام التصنيف والرمز معاً.',
        'a_classification_needs_the_accepted_text_it_was_read_in' => 'اختر المصدر المعتمد الذي قُرئ فيه التصنيف. لا يُحفظ تصنيف من الذاكرة.',
        'the_product_already_has_that_class' => 'للمنتج هذا التصنيف في هذه الأيام، ومن النص نفسه.',
        'say_from_when_the_new_class_holds' => 'للمنتج تصنيف في هذا النظام. اذكر متى يبدأ التصنيف الجديد، أو صحّح التصنيف الآخر.',
        'another_class_of_that_scheme_holds_on_those_days' => 'للمنتج تصنيف آخر في هذا النظام في بعض هذه الأيام، ولا يكون للنظام الواحد إلا تصنيف واحد في اليوم. أنهِ التصنيف الآخر أو صحّحه أولاً.',
        'that_class_no_longer_counts' => 'سبق أن صُحّح هذا التصنيف أو سُحب.',
        'that_class_has_already_ended' => 'لهذا التصنيف يوم أخير مسجَّل.',

        'the_kind_of_paper_is_not_one_of_ours' => 'اختر نوع الوثيقة من القائمة.',
        'the_standing_of_the_paper_is_not_one_of_ours' => 'اختر حالة الوثيقة من القائمة.',
        'a_submission_needs_its_date' => 'أدخل تاريخ التقديم.',
        'an_approval_needs_its_number_its_authority_and_its_date' => 'تحتاج الموافقة إلى رقمها والجهة التي منحتها وتاريخ منحها.',
        'a_conformity_certificate_names_its_standard' => 'اذكر المواصفة التي صدرت الشهادة على أساسها.',
        'this_paper_is_already_in_the_file' => 'هذه الوثيقة موجودة في الملف بالرقم نفسه.',
        'the_formulation_is_not_this_product_s' => 'هذه التركيبة تخص منتجاً آخر.',

        'a_party_needs_a_name' => 'أدخل اسم الطرف.',
        'the_contact_is_not_in_your_books' => 'جهة الاتصال هذه ليست في الدفاتر التي يمكنك رؤيتها.',
        'the_party_is_not_on_record_here' => 'هذا الطرف غير مسجل لهذا الكيان القانوني.',
        'only_a_manufacturer_has_a_site_here' => 'لا يُحدد موقع إنتاج إلا للشركة المصنّعة.',
        'the_site_does_not_belong_to_this_party' => 'هذا الموقع يخص طرفاً آخر.',
        'this_party_already_holds_this_role' => 'يشغل هذا الطرف هذا الدور هنا بالفعل. أنهِه أولاً لتغيير تواريخه.',
        'this_role_has_already_ended' => 'انتهى هذا الدور بالفعل.',
        'a_site_needs_a_name' => 'أدخل اسم الموقع.',
        'the_premises_are_not_this_entity_s' => 'هذا المقر يخص كياناً قانونياً آخر.',
        'the_kind_of_certificate_is_not_one_of_ours' => 'اختر نوع الشهادة من القائمة.',
        'a_site_certificate_needs_its_standard_its_number_and_its_issuer' => 'تحتاج شهادة الموقع إلى المواصفة والرقم والجهة المصدرة.',
        'this_certificate_is_already_withdrawn' => 'هذه الشهادة مسجلة كمسحوبة بالفعل.',
        'the_certificate_is_not_on_record_here' => 'هذه الشهادة غير مسجلة لهذا الكيان القانوني.',
        'the_product_is_not_recorded_as_made_at_that_site' => 'لم يُسجل أن هذا المنتج يُصنع في هذا الموقع. حدد المصنّع وموقعه أولاً.',

        'a_formulation_needs_its_ingredients' => 'أدخل مكوّناً واحداً على الأقل.',
        'an_ingredient_needs_a_name' => 'لكل مكوّن اسم.',
        'an_ingredient_is_listed_twice' => 'أحد المكوّنات مذكور مرتين.',
        'an_ingredient_share_is_not_a_percentage' => 'النسبة رقم من 0 إلى 100 بستة منازل عشرية على الأكثر. اتركها فارغة إن لم تكن معروفة.',
        'the_ingredients_add_up_to_more_than_the_whole' => 'مجموع النسب يتجاوز 100 في المئة.',
        'a_reformulation_needs_a_reason' => 'اذكر سبب تغيير التركيبة.',
        'a_label_edition_follows_the_last_one' => 'أضف لغة إلى الإصدار الحالي أو ابدأ الإصدار التالي.',
        'the_language_is_not_a_language_code' => 'أدخل اللغة برمز من حرفين، مثل en أو ar.',
        'a_label_element_is_not_one_of_ours' => 'اختر عناصر الملصق من القائمة.',
        'say_what_the_label_shows' => 'حدد ما يظهر على الملصق أو اكتب نصه.',
        'this_edition_already_has_that_language' => 'يوجد ملصق بهذه اللغة في هذا الإصدار بالفعل.',

        'a_claim_needs_its_words' => 'اكتب الادعاء كما يراه المشتري.',
        'the_claim_is_about_another_product' => 'هذا الادعاء يخص منتجاً آخر.',
        'the_claim_is_no_longer_made' => 'لم يعد هذا الادعاء مستخدماً.',
        'the_verdict_is_not_one_of_ours' => 'اختر الحكم من القائمة.',
        'a_verdict_needs_a_rule_about_claims_in_force_in_this_market' => 'اختر قاعدة معتمدة عن الادعاءات سارية في هذا السوق.',
        'the_verdict_is_not_what_the_rule_says' => 'تقول القاعدة التي اخترتها شيئاً آخر عن هذا النوع من الادعاءات.',
        'the_rule_behind_it_is_no_longer_in_force' => 'لم تعد القاعدة التي يستند إليها هذا الحكم سارية. اقترحه من جديد وفق القاعدة الحالية.',
        'this_verdict_is_already_settled' => 'سبق البتّ في هذا الحكم.',

        'the_kind_of_safety_document_is_not_one_of_ours' => 'اختر نوع وثيقة السلامة من القائمة.',
        'a_safety_document_needs_a_title' => 'أدخل عنوان وثيقة السلامة.',
        'a_safety_document_needs_its_reviewer_and_the_date' => 'اذكر من راجعها ومتى.',
        'a_restriction_needs_a_rule_about_imports_in_force_in_this_market' => 'اختر قاعدة استيراد معتمدة سارية في هذا السوق.',
        'the_restriction_is_not_what_the_rule_says' => 'تنص القاعدة التي اخترتها على نوع آخر من القيود.',
        'say_what_the_restriction_is' => 'اذكر ما هو القيد.',
        'a_quota_is_a_quantity_and_a_unit_together' => 'أدخل الحصة كمية مع وحدتها.',
        'the_quota_is_not_a_quantity' => 'الحصة المدخلة ليست كمية.',

        'say_who_reported_it_and_how_serious_it_was' => 'اذكر من أبلغ عنها ومدى خطورتها. غير معروف إجابة مقبولة.',
        'it_was_reported_before_it_happened' => 'تاريخ البلاغ قبل تاريخ وقوع الحدث.',
        'a_report_does_not_move_from_there_to_there' => 'لا يمكن نقل البلاغ إلى هذه المرحلة من حيث هو.',
        'an_assessment_needs_its_conclusion' => 'اكتب الخلاصة أولاً، أو سبب إغلاق البلاغ دون تقييم.',
        'the_report_is_closed' => 'هذا البلاغ مغلق. سجّل بلاغاً جديداً إن استجدّ شيء.',
        'nothing_was_changed' => 'لا يختلف ما أدخلته عن المسجَّل. صحّح الخطأ أولاً.',
        'these_words_say_something_about_the_person' => 'يكرر هذا النص شيئاً يحفظه البلاغ عن شخص. احذف الاسم وبيانات التواصل وما قيل عن صحته.',
        'say_whether_it_is_a_recall_or_a_field_action' => 'حدد هل يُسترد المنتج أم يُصحح في مكانه.',
        'a_recall_needs_a_title_and_a_reason' => 'أدخل عنواناً للحالة وسبباً لها.',
        'the_report_is_about_another_product' => 'هذا البلاغ يخص منتجاً آخر.',
        'a_recall_does_not_move_from_there_to_there' => 'لا يمكن نقل الحالة إلى هذه المرحلة من حيث هي.',
        'say_why' => 'اذكر السبب.',
        'somebody_still_has_work_to_do_on_it' => 'ما زالت لأحدهم مهمة مفتوحة على هذه الحالة. أنهِها أو ألغِها أولاً.',
        'the_recall_is_settled' => 'هذه الحالة مغلقة. افتح حالة جديدة إن عادت المشكلة.',
        'this_person_cannot_open_the_case' => 'لا يستطيع هذا الشخص فتح الحالة. اختر من له صلاحية على هذه الشركة وعلى المركز القانوني.',
        'this_person_cannot_open_the_file' => 'لا يستطيع هذا الشخص فتح ملف هذا المنتج. اختر من له صلاحية على هذه الشركة وعلى المركز القانوني.',
        'say_which_markets_or_batches' => 'حدد الدول أو الدفعات التي تريد إضافتها.',
        'say_who_the_text_is_for' => 'حدد لمن هذا النص.',
        'the_text_is_empty' => 'اكتب النص.',
        'this_text_is_no_longer_a_draft' => 'لم يعد هذا النص مسودة.',
    ],

    'findings' => [
        'the_file_does_not_say_whether_the_rule_applies' => 'لا يذكر الملف ما يكفي لمعرفة هل تنطبق هذه القاعدة.',
        'the_rule_does_not_apply_to_this_product' => 'لا تنطبق هذه القاعدة على المنتج وفق تصنيفه.',
        'the_paper_is_not_in_the_file' => 'الوثيقة التي تطلبها غير موجودة في الملف.',
        'the_paper_is_in_the_file_and_in_force' => 'الوثيقة التي تطلبها موجودة في الملف وسارية.',
        'the_paper_was_granted_for_another_version_of_the_product' => 'الوثيقة الموجودة في الملف مُنحت لنسخة أخرى من المنتج.',
        'the_file_does_not_show_that_the_paper_covers_what_is_sold' => 'لا يُظهر الملف أن الوثيقة تشمل التركيبة والملصق المستخدمين.',
        'the_paper_has_run_out' => 'انتهت صلاحية الوثيقة الموجودة في الملف.',
        'the_paper_is_in_the_file_and_not_approved' => 'توجد وثيقة في الملف ولم تُعتمد بعد.',
        'no_site_is_recorded_as_making_it' => 'لم يُسجل موقع إنتاج لهذا المنتج.',
        'the_site_has_no_certificate_on_record' => 'لا توجد شهادة مسجلة لموقع الإنتاج.',
        'the_site_has_no_certificate_for_that_standard' => 'لا توجد لموقع الإنتاج شهادة لهذه المواصفة.',
        'no_certificate_is_recorded_as_reaching_this_market' => 'للموقع شهادة، ولم يسجل أحد أن نطاقها يشمل هذا المنتج هنا.',
        'a_certificate_in_force_reaches_this_market' => 'توجد شهادة موقع سارية تشمل هذا المنتج هنا.',
        'the_certificate_that_reached_this_market_has_lapsed' => 'انتهت أو سُحبت شهادة الموقع التي كانت تشمل هذا المنتج هنا.',
        'somebody_holds_this_role' => 'يوجد من يشغل هذا الدور.',
        'nobody_holds_this_role_any_more' => 'من كان يشغل هذا الدور لم يعد يشغله.',
        'nobody_is_recorded_in_this_role' => 'لم يُسجل أحد في هذا الدور.',
        'no_label_is_recorded' => 'لم يُسجل ملصق لهذا السوق.',
        'the_label_carries_that_language' => 'يحمل الملصق هذه اللغة.',
        'the_label_does_not_carry_that_language' => 'لا يحمل الملصق هذه اللغة.',
        'the_label_shows_it' => 'يظهر ذلك على الملصق.',
        'the_label_does_not_show_it' => 'لا يظهر ذلك على الملصق.',
        'the_label_shows_something_prohibited' => 'يظهر على الملصق ما تحظره هذه القاعدة.',
        'the_label_does_not_show_what_is_prohibited' => 'لا يظهر على الملصق ما تحظره هذه القاعدة.',
        'the_label_says_a_prohibited_phrase' => 'يحمل الملصق عبارة تحظرها هذه القاعدة.',
        'the_words_on_the_label_are_not_recorded' => 'نص الملصق غير مسجل بكل لغاته، فلا يمكن استبعاد وجود العبارة.',
        'the_label_does_not_say_the_prohibited_phrase' => 'لا يحتوي النص المسجل على العبارة المحظورة.',
        'no_formulation_is_recorded' => 'لم تُسجل تركيبة لهذا المنتج.',
        'the_formulation_does_not_list_it' => 'لا تذكر التركيبة هذا المكوّن.',
        'the_formulation_lists_something_prohibited' => 'تذكر التركيبة مكوّناً تحظره هذه القاعدة.',
        'the_share_of_that_ingredient_is_not_recorded' => 'تذكر التركيبة هذا المكوّن دون مقداره.',
        'the_formulation_goes_over_the_limit' => 'تتجاوز التركيبة الحد المسموح لهذا المكوّن.',
        'the_formulation_is_within_the_limit' => 'التركيبة ضمن الحد المسموح لهذا المكوّن.',
        'the_safety_document_is_absent' => 'وثيقة السلامة المطلوبة غير محفوظة.',
        'the_safety_document_is_past_its_review' => 'وثيقة السلامة محفوظة وتجاوزت موعد مراجعتها.',
        'the_safety_document_is_held' => 'وثيقة السلامة محفوظة وحديثة.',
        'a_person_decides_which_claims_this_reaches' => 'يقرر شخص أي الادعاءات تشملها هذه القاعدة.',
        'the_restriction_is_recorded_against_this_product' => 'مسجل أن قاعدة الاستيراد هذه تشمل المنتج.',
        'a_person_decides_whether_this_restriction_reaches_the_product' => 'يقرر شخص هل تشمل قاعدة الاستيراد هذه المنتج.',
        'the_rule_says_something_this_platform_does_not_read' => 'تنص هذه القاعدة على ما لا يمكن التحقق منه هنا.',
    ],

    'batches' => [
        'tracked' => 'الدفعات متتبعة لهذا المنتج.',
        'batch_tracking_is_not_enabled_for_this_account' => 'تتبع الدفعات غير مفعّل لهذا الحساب في أودو، فلا يمكن عرض أي دفعة.',
        'no_batch_has_been_read_from_this_account' => 'لم تُقرأ أي دفعة من هذا الحساب بعد.',
        'this_product_has_no_batches' => 'يتتبع هذا الحساب الدفعات، ولا توجد دفعات لهذا المنتج.',
        'the_moves_of_a_batch_are_not_mirrored' => 'لا يُنسخ هنا مسار الدفعة السابق. المعروض هو مكانها الآن.',
    ],

    // ما يُبلَّغ به المسؤولون فورًا
    'notice' => [
        'report' => [
            'title' => 'بلاغ عن ضرر خطير',
            'body' => ':whose: البلاغ :reference بتاريخ :on. الخطورة: :how. قد لا يترك القانون سوى وقت قصير لإخطار جهة رسمية. افتح البلاغ وكلّف من يتولاه وانظر هل يترتب عليه التزام.',
        ],
        'recall' => [
            'title' => 'فُتحت حالة استرداد',
            'body' => ':whose: الحالة :reference، فُتحت بتاريخ :on. المطلوب: :kind. قد يشترط القانون إخطار جهة رسمية. افتح الحالة وكلّف من يتولاها وانظر هل يترتب عليها التزام.',
        ],
    ],

    // ما يترتب على الحالة حين لا يوجد التزام يُعرض
    'follows' => [
        'it_is_still_being_worked_out' => 'لا يزال ما يترتب على هذه الحالة قيد الاحتساب. عُد بعد بضع دقائق.',
        'a_case_found_not_needed_begins_nothing' => 'تبيّن أن هذه الحالة غير لازمة، فلا يبدأ بها أي التزام.',
        'the_rules_that_speak_of_it_do_not_reach_it' => 'القواعد المعتمدة التي تتناول حالات كهذه لا تنطبق على هذه الحالة. الأسباب في قائمة الالتزامات.',
        'no_approved_rule_names_an_authority_or_a_day' => 'لا توجد قاعدة معتمدة تحدد جهة أو مهلة لهذه الحالة. لا يعني ذلك أن الإخطار غير مطلوب. اطلب التحقق منه في الدول المعنية.',
    ],

    // ما يمكن تصحيحه في بلاغ الضرر
    'report_field' => [
        'severity' => 'الخطورة',
        'jurisdiction_id' => 'الدولة',
        'reported_on' => 'تاريخ البلاغ',
        'occurred_on' => 'تاريخ الحدوث',
        'source' => 'المُبلِّغ',
        'batch' => 'الدفعة',
    ],

    'source' => [
        'consumer' => 'مستهلك',
        'healthcare_professional' => 'ممارس صحي',
        'distributor' => 'موزّع',
        'authority' => 'جهة رسمية',
        'other' => 'جهة أخرى',
    ],

    'severity' => [
        'not_serious' => 'غير خطير',
        'serious' => 'خطير',
        'life_threatening' => 'مهدِّد للحياة',
        'fatal' => 'مميت',
        'not_known' => 'غير معروف',
    ],

    'recall_kind' => [
        'recall' => 'استرداد',
        'field_corrective_action' => 'تصحيح في الموقع',
    ],

    // أي نقص يأتي أولًا
    'first' => [
        'sales_withheld' => 'لا يظهر لك هنا أي المنتجات أكثر مبيعًا.',
        'purchases_withheld' => 'لا يظهر لك هنا ما أوشك على النفاد وما ينبغي طلبه.',
        'sales_never_read' => 'لم تُقرأ أوامر البيع من أودو بعد، فلا يُعرف ما الذي يُباع.',
        'stock_never_read' => 'لم يُقرأ المخزون من أودو بعد، فلا يُعرف ما أوشك على النفاد.',
        'not_ranked' => 'تعذّر ترتيب المنتجات بحسب مبيعاتها.',
        'low_too_many' => 'أكثر من :count منتج عند حده الأدنى في المخزون أو دونه، وهذا أكثر مما يُنظر فيه هنا، فلا يُحسب ما يلزم طلبه.',
    ],

    // ما تُسمّى به كل وثيقة للمنتج وكل دور وكل قيد عليه خارج ملفه
    'paper' => [
        'market_registration' => 'تسجيل في السوق',
        'health_licence' => 'ترخيص صحي',
        'conformity_certificate' => 'شهادة مطابقة',
        'safety_assessment' => 'تقييم السلامة',
        'safety_data_sheet' => 'صحيفة بيانات السلامة',
        'stability_report' => 'تقرير الثبات',
        'challenge_test' => 'اختبار فعالية الحفظ',
        'clinical_evidence' => 'الأدلة السريرية',
        'hazard_and_warning_data' => 'المخاطر والتحذيرات',
        'product_information_file' => 'ملف معلومات المنتج',
        'manufacturer' => 'المصنّع',
        'importer' => 'المستورد',
        'distributor' => 'الموزّع',
        'authorised_representative' => 'الممثل المعتمد',
        'classification' => 'تصنيف',
        'prohibited' => 'الاستيراد محظور',
        'restricted' => 'الاستيراد مقيّد',
        'quota' => 'حصة استيراد',
        'pre_import_approval' => 'موافقة قبل الاستيراد',
        // لموقع تُصنع فيه المنتجات
        'good_manufacturing_practice' => 'ممارسات التصنيع الجيدة',
        'quality_management' => 'إدارة الجودة',
        'factory_licence' => 'ترخيص المصنع',
        'halal_site' => 'إنتاج حلال',
        'other' => 'شهادة لموقع إنتاج',
    ],

    // ما يُباع من المنتج وما في المخزون منه، بجانب ملفاته
    'trade' => [
        'sales_withheld' => 'لا يظهر لك هنا كم يُباع في كل دولة، ولا هل يُباع حيث لا يوجد شيء مسجَّل.',
        'stock_withheld' => 'لا يظهر لك هنا ما في المخزون.',
    ],
];
