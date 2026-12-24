<?php

declare(strict_types=1);

return [
    'not_saved' => 'لم يتغيّر شيء.',
    'not_found' => 'هذا غير موجود.',
    'no_such_request' => 'هذا الطلب غير موجود.',
    'no_such_version' => 'لا توجد نسخة كهذه.',
    'model' => 'خيارات القرار',
    'leave_it' => 'إبقاء الأمور كما هي',
    'failed' => 'تعذّر سؤال هذا الجزء: :part. ولا يُستنتج من صمته شيء.',
    'criteria' => ['money' => 'المال', 'cash' => 'النقد', 'law' => 'القانون', 'goals' => 'الأهداف', 'ability' => 'القدرة على التنفيذ', 'reaction' => 'رد فعل السوق', 'risk' => 'المخاطر'],
    'kinds' => [
        'market_entry' => 'دخول سوق', 'pricing' => 'الأسعار', 'investment' => 'استثمار', 'new_offer' => 'منتج أو خدمة جديدة', 'market_shift' => 'تغيّر في السوق',
        'discontinue' => 'التخلي عن نشاط أو منتج', 'supplier_change' => 'تغيير مورد', 'other' => 'سؤال آخر',
    ],
    'states' => [
        'open' => 'مفتوح', 'draft' => 'قيد الكتابة', 'under_review' => 'أمام المجلس', 'awaiting_approval' => 'ينتظر الاعتماد', 'approved' => 'معتمد', 'rejected' => 'مرفوض', 'deferred' => 'مؤجل',
        'in_progress' => 'قيد التنفيذ', 'closed' => 'مغلق', 'reopened' => 'أعيد فتحه', 'outcome_measured' => 'قيست نتيجته',
    ],
    'session' => ['asked' => 'دُعي إليها', 'sitting' => 'منعقدة', 'heard' => 'انتهت', 'failed' => 'تعذّر عقدها'],
    'because' => ['person' => 'دعا إليها شخص', 'opportunity' => 'وصلت فرصة مع خياراتها', 'alert' => 'ظهر أمر حرج'],
    'levers' => ['selling_price' => 'سعر البيع', 'discount' => 'الخصم', 'sales_volume' => 'حجم المبيعات', 'purchase_cost' => 'تكلفة الشراء', 'operating_expenses' => 'المصروفات التشغيلية'],
    'figures' => ['net_invoiced_sales' => 'صافي المبيعات المفوترة', 'credit_notes' => 'الإشعارات الدائنة', 'net_profit' => 'صافي الربح', 'unclassified_expenses' => 'مصروفات بلا تصنيف', 'receivables' => 'الذمم المدينة', 'payables' => 'الذمم الدائنة', 'cash' => 'النقد'],
    'fields' => [
        'question' => 'السؤال', 'scope' => 'النطاق', 'baseline' => 'الوضع الحالي', 'options' => 'الخيارات', 'weights' => 'الأوزان', 'weights_because' => 'سبب هذه الأوزان', 'assumptions' => 'الافتراضات', 'chosen' => 'الخيار المختار',
        'because' => 'سبب الاختيار', 'responsible' => 'المسؤول', 'holds_until' => 'يسري حتى', 'measure' => 'يُقاس بـ',
    ],
    'sections' => [
        'profile' => 'الأهداف والحدود', 'goal' => 'الأهداف والحدود', 'figures' => 'الأرقام', 'figure' => 'الأرقام', 'forecast' => 'التوقع', 'money' => 'مال الخيارات', 'whatif' => 'محاكاة الخيارات', 'law' => 'القانون',
        'evidence' => 'الأدلة', 'assumptions' => 'الافتراضات', 'lessons' => 'الدروس', 'part' => 'جزء آخر من المركز',
    ],
    'facts' => [
        'goal' => 'هدف: :words', 'limit' => 'حد: :words', 'figure' => ':name', 'figure_waits' => ':name غير معروف بعد، فالدفاتر لم تُقرأ حتى :day.',
        'forecast' => ':name في الأشهر الثلاثة المقبلة إذا استمرت الأمور كما كانت', 'no_forecast' => 'لا يمكن توقع :name للأشهر المقبلة مما قُرئ.',
        'project' => 'حساب الخيار: :option', 'cost_alone' => 'يكلّف :option مبلغ :amount، ولم يُحسب ما سيدرّه.', 'whatif' => 'صافي ربح آخر اثني عشر شهراً لو كان هذا سارياً: :option',
        'own_books_are_not_simulated' => 'تقرأ المحاكاة الدفاتر المتصلة فقط، وهذه الشركة تمسك دفاترها بنفسها.', 'law' => ':country: :standing',
        'evidence' => ':kind', 'evidence_corrected' => ':kind. صُحّح بعد ذلك.', 'evidence_out_of_date' => ':kind. لم يعد حديثاً.', 'assumption' => 'افتراض: :words', 'lesson' => 'درس: :words',
    ],
    'marks' => [
        'nothing' => 'يبقى كل شيء كما هو.',
        'money' => [
            'loses' => 'يخسر في الحالة المرجّحة.', 'even' => 'لا يربح ولا يخسر.', 'earns_without_a_worst' => 'يربح في الحالة المرجّحة، ولم يحسب أحد حالة سيئة.', 'worst_is_unknown' => 'لا يُعرف ما تنتهي إليه الحالة السيئة.',
            'earns_in_the_worst' => 'يربح حتى في الحالة السيئة.', 'loses_in_the_worst' => 'يربح في الحالة المرجّحة ويخسر في السيئة.', 'more_profit' => 'كان الربح سيكون أعلى.', 'less_profit' => 'كان الربح سيكون أقل.',
            'nobody_worked_it_out' => 'لم يحسب أحد ما يدرّه.', 'unknown' => 'لا يمكن معرفة ما يدرّه مما هو متوفر.',
        ],
        'cash' => [
            'nobody_worked_it_out' => 'لم يحسب أحد مقدار النقد الذي يحتاجه.', 'takes_none' => 'لا يحتاج في أي وقت نقداً أكثر مما يجلبه.', 'unknown' => 'نقد الشركة غير معروف حتى آخر يوم.',
            'other_currency' => 'حُسب بعملة غير عملة النقد.', 'not_enough' => 'النقد المتوفر أقل مما يحتاجه في أدنى نقطة.', 'half_is_left' => 'يبقى نصف النقد على الأقل في أدنى نقطة.',
            'a_quarter_is_left' => 'يبقى بين ربع النقد ونصفه في أدنى نقطة.', 'little_is_left' => 'يبقى أقل من ربع النقد في أدنى نقطة.',
        ],
        'law' => [
            'no_country' => 'لم تُذكر دولة، فلم يُسأل عن القانون.', 'blocked' => 'قانون :country يمنع ذلك.', 'open' => 'الوضع القانوني غير محسوم في: :countries.', 'with_conditions' => 'يسمح به القانون بشروط في: :countries.', 'clear' => 'لا يمنعه القانون الذي بُحث فيه.',
        ],
        'goals' => ['none_known' => 'لم تحدد الشركة ما تريد الوصول إليه.', 'serves' => 'يخدم :served من أصل :of من الأهداف.'],
        'ability' => ['enough' => 'تستطيع الشركة تنفيذه. :because', 'tight' => 'تستطيع الشركة تنفيذه بصعوبة. :because', 'not_enough' => 'لا تستطيع الشركة تنفيذه بوضعها الحالي. :because', 'unknown' => 'لم يذكر أحد هل تستطيع الشركة تنفيذه.'],
        'reaction' => ['none' => 'لا يُتوقع رد فعل من السوق. :because', 'mild' => 'يُتوقع رد فعل خفيف من السوق. :because', 'strong' => 'يُتوقع رد فعل قوي من السوق. :because', 'unknown' => 'لم يذكر أحد كيف قد يتصرف السوق.'],
        'risk' => ['none_written' => 'لم يُكتب أي خطر، وهذا لا يعني أنه لا خطر.', 'low' => 'أشد المخاطر بسيط: :text', 'medium' => 'أشد المخاطر متوسط: :text', 'high' => 'أشد المخاطر كبير: :text'],
    ],
    'alternatives' => [
        'money' => 'غيّر سعر :option أو تكلفته أو حجمه، ثم أعد الحساب.', 'cash' => 'ابدأ :option بحجم أصغر، أو على مراحل تموّل كل منها التالية.', 'law' => 'احسم الوضع القانوني لـ:option أولاً، أو اختر مكاناً يكون فيه واضحاً.',
        'goals' => 'حدد أي هدف يخدمه :option، أو عدّله ليخدم هدفاً.', 'ability' => 'نفّذ :option لاحقاً أو مع شريك عندما تتوفر الإمكانات.', 'reaction' => 'جرّب :option في مكان واحد قبل أن يظهر في كل مكان.', 'risk' => 'اكتب كيف يُواجَه أشد مخاطر :option، ثم أعد وزنه.',
    ],
    'voices' => [
        'strategy' => ['name' => 'الاستراتيجية', 'for' => 'هل يخدم الخيار ما تريد الشركة الوصول إليه'], 'finance' => ['name' => 'المالية', 'for' => 'ما يدرّه الخيار ومقدار النقد الذي يحتاجه'],
        'law' => ['name' => 'القانون', 'for' => 'هل يمنعه القانون'], 'business' => ['name' => 'الأعمال', 'for' => 'هل الخيار مجدٍ وقابل للتنفيذ'],
        'market' => ['name' => 'السوق', 'for' => 'كيف قد يتصرف العملاء والمنافسون'], 'operations' => ['name' => 'العمليات', 'for' => 'هل تتوفر الإمكانات للتنفيذ'],
        'risk' => ['name' => 'المخاطر', 'for' => 'ما قد يسوء وما قد يكلّفه'], 'audit' => ['name' => 'التدقيق الداخلي', 'for' => 'ما لا تحمله الأدلة. ولا يختار شيئاً.'],
    ],
    'voice' => [
        'failed' => 'تعذّر سماع هذا الصوت، وسُمعت بقية الأصوات.', 'nothing_of_it_weighs' => 'ما يجيب عنه هذا الصوت لا وزن له في هذا السؤال.', 'about' => ':option: :why', 'not_known' => 'غير معروف عن :option: :why',
        'all_of_it_known' => 'كل ما يجيب عنه معروف.', 'part_of_it_unknown' => 'بعض ما يجيب عنه غير معروف.', 'no_reason_either_way' => 'المعروف لا يرجّح خياراً ولا إبقاء الأمور كما هي.',
        'rests_on_estimates' => 'يستند إلى تقديرات.', 'rests_on_what_was_written' => 'يستند إلى ما كُتب مع الخيارات لا إلى قياس.',
        'agreement_is_no_proof' => 'هذه الأصوات قواعد تُطبّق على الحقائق نفسها، وليست أشخاصاً ولا خبراء معتمدين. واتفاقها لا يثبت شيئاً.',
    ],
    'audit' => [
        'stale' => 'لم يعد صالحاً دليلاً: :what', 'assumed' => 'مفترض ولا يسنده شيء: :what', 'without_proof' => 'قيل إنه مسنود ولم يُذكر مصدره: :what', 'not_known' => 'غير معروف: :what', 'one_way_only' => 'كُتب خيار واحد فقط إلى جانب إبقاء الأمور كما هي.',
        'nothing_open' => 'لم يُعثر على شيء مفتوح فيما عُرض على المجلس.', 'open' => 'نقاط مفتوحة: :count', 'what_it_checks' => 'يتحقق من وجود الدليل ومن أنه ما زال سارياً، لا من صحة الدليل نفسه.',
    ],
    'recommendation' => [
        'nothing_can_be_weighed' => 'لا يمكن التوصية بأي خيار بعد: المعروف عنها كلها قليل، أو هناك ما يمنعها.', 'not_all_can_be_weighed' => 'لا يمكن التوصية بأي خيار بعد: المعروف عن :names قليل.',
        'law_is_open' => 'لا يمكن التوصية بأي خيار بعد: يتقدم :name ووضعه القانوني غير محسوم.', 'too_close' => 'لا يمكن التوصية بأي خيار: يتقدم :first على :second بفارق :lead نقطة فقط.',
        'leads' => 'يتقدم :name برصيد :score نقطة. يليه :second بفارق :lead نقطة.', 'no_other' => 'لا خيار آخر', 'a_weight_turns_it' => 'يتقدم خيار آخر لو تغيّر وزن أحد المعايير.',
        'the_unknown_may_turn_it' => 'ما لم يُعرف بعد قد يقلب الترتيب.', 'a_part_failed' => 'تعذّرت الإجابة عن جزء مما سُئل.', 'rests_on_assumptions' => 'يستند إلى افتراضات لم يسندها أحد، وعددها :count.',
        'kind_was_wrong_before' => 'وُصفت توصيات من هذا النوع بأنها خاطئة من قبل، لذلك تُعرض هذه بثقة أقل.', 'nothing_turns_it' => 'لا يقلب الترتيبَ وزنُ معيار واحد ولا أمر مجهول.',
    ],
    'changed' => [
        'its_day_has_gone' => 'كان سارياً حتى :day.', 'cannot_be_read' => 'لا يمكن قراءة هذا الآن: :what', 'says_something_else' => 'تغيّر هذا: :what', 'is_gone' => 'لم يعد هذا موجوداً: :what',
        'another_goal' => 'أضيفت أهداف بعد ذلك، وعددها :count', 'another_limit' => 'أضيفت حدود بعد ذلك، وعددها :count', 'evidence' => 'أدلة صُحّحت أو لم تعد حديثة، وعددها :count', 'reopened_by' => 'أعاد :name فتح السؤال.',
        'nobody_stands_behind_it' => 'من اعتمده لم يعد يملك صلاحية اعتماده.', 'why_not_asked_any_more' => 'تغيّر ما كان يستند إليه.',
    ],
    'asked' => ['alert' => 'ماذا نفعل حيال هذا: :what', 'something' => 'ماذا نفعل حيال أمر ينتظر: :kind'],
    'outcomes' => ['as_expected' => 'كما كان متوقعاً', 'better' => 'أفضل من المتوقع', 'worse' => 'أسوأ من المتوقع'],
    'outcome' => [
        'figure_is_not_known' => ':name غير معروف لهذه الأيام.', 'another_currency' => 'أصبح الرقم بعملة أخرى، فلا يمكن مقارنة الرقمين.', 'before_is_unknown' => 'لا يُعرف كم كان الرقم من قبل.',
        'own_figure' => 'رقم لا تحفظه الدفاتر', 'is_no_proof' => 'تحرّك الرقم بعد القرار لا يثبت أن القرار هو الذي حرّكه.',
    ],
    'lessons' => ['proposed' => 'مقترح', 'approved' => 'معتمد', 'retired' => 'أوقف العمل به'],
    'marks_of' => ['wrong' => 'خاطئة', 'irrelevant' => 'خارج الموضوع', 'useful' => 'مفيدة', 'incomplete' => 'ناقصة'],
    'calibration' => ['does' => 'تُعرض توصيات هذا النوع بثقة أقل درجة واحدة: :kind. ولا يتغيّر أي رصيد أو رقم أو سؤال.'],
    'waits' => [
        'approval' => ':what ينتظر جوابك: :title', 'your_request' => ':what ينتظر الجواب: :title', 'open' => 'لم يكتب أحد الخيارات بعد: :title', 'draft' => 'يُكتب ثم يُعرض على المجلس: :title',
        'reopened' => 'أعيد فتحه: :title', 'approved' => 'اعتُمد وبقي تنفيذه: :title', 'heard' => 'انتهت جلسة المجلس. اختر وأرسله للاعتماد: :title', 'look_again' => 'تغيّر ما يستند إليه هذا: :title',
        'outcome_to_tell' => 'انتهت أيامه. اذكر نتيجته: :title', 'is_it_done' => 'انتهت أيامه. أغلقه إن اكتمل: :title', 'lesson' => 'درس ينتظر الاعتماد: :text', 'calibration' => 'كثر وصف التوصيات بأنها خاطئة: :kind',
    ],
    'tower' => [
        'title' => 'القرارات', 'none' => 'لا يوجد سؤال مفتوح.', 'open' => 'الأسئلة المفتوحة: :count', 'late' => 'الأسئلة المفتوحة: :count. تجاوز موعده منها: :late', 'again' => 'الأسئلة المفتوحة: :count. يحتاج منها إلى نظر جديد: :again', 'some_are_not_shown' => 'هناك أسئلة تستند إلى ما لا يمكنك الاطلاع عليه.',
    ],
    'brief' => [
        'title' => 'القرارات', 'approved' => 'اعتُمد: :title', 'refused' => 'رُفض: :title', 'not_the_same_any_more' => 'يجب طلبه من جديد لأن ما كان يستند إليه تغيّر: :title', 'look_again' => 'هو قيد التنفيذ وقد تغيّر ما يستند إليه: :title',
        'done' => 'نُفّذ: :title', 'measured' => 'قيست نتيجته: :title', 'proposed' => 'ظهر سؤال: :title',
    ],
    'turn' => ['did' => 'قرارات تقدمت أو طُرحت، وعددها :count', 'failed' => 'قرارات أو أجزاء تعذّر النظر فيها، وعددها :count', 'goes_on' => 'لم يُنظر في كل القرارات، ويكمل الدور التالي.'],
    'steps' => [
        'opened' => 'فُتح السؤال.', 'proposed' => 'طرح المركز السؤال.', 'prepared' => 'أُعدّت نسخة أولى من الخيارات التي وصلت معه.', 'written' => 'عُدّلت كتابته.', 'board_called' => 'دُعي المجلس.', 'board_heard' => 'انتهت جلسة المجلس.',
        'board_failed' => 'تعذّر عقد الجلسة.', 'submitted' => 'أُرسل للاعتماد.', 'withdrawn' => 'سُحب الطلب.', 'approved' => 'اعتُمد.', 'refused' => 'رُفض.', 'deferred' => 'أُجّل حتى :until.',
        'resumed' => 'استُؤنف العمل عليه.', 'its_day_came' => 'حلّ اليوم الذي أُجّل إليه.', 'given' => 'أصبح لدى :name.', 'changed' => 'تغيّر موعده أو أهميته أو سببه.', 'begun' => 'بدأ تنفيذه.', 'done' => 'نُفّذ وأُغلق.', 'dropped' => 'أُغلق دون تنفيذ.',
        'reopened' => 'أعيد فتحه.', 'look_again' => 'تغيّر ما يستند إليه.', 'not_the_same_any_more' => 'تغيّر ما كان يستند إليه، فيجب طلبه من جديد.', 'measured' => 'قيست نتيجته.',
    ],
    'found' => ['decision' => 'القرارات'],
    'inbox' => [
        'could_not_say' => 'أجزاء من المركز تعذّر عليها أن تذكر ما ينتظر، وعددها :count. قد ينقص هذه القائمة شيء.',
        'kinds' => [
            'other' => 'أخرى', 'board_approval' => 'الاعتمادات', 'board_decision' => 'القرارات', 'board_lesson' => 'الدروس', 'board_calibration' => 'توصيات تبيّن خطؤها', 'bridges_task' => 'المهام', 'bridges_task_nobody_holds' => 'مهام بلا مسؤول',
            'guard_incident' => 'الحوادث', 'guard_incident_nobody_took' => 'حوادث لم يتولّها أحد', 'guard_remedy_approved' => 'معالجات معتمدة', 'guard_limits_suggested' => 'حدود الحرّاس', 'spend_budget' => 'ميزانيات البحث', 'spend_used_up' => 'ميزانيات استُنفدت',
            'look_candidate' => 'مرشحون ينتظرون القرار', 'look_run' => 'البحث', 'look_watched' => 'ما تجري متابعته', 'know_conflicts' => 'تعارضات في الملف التعريفي', 'know_facts' => 'حقائق الملف التعريفي', 'know_brands' => 'العلامات التجارية', 'know_offers' => 'المنتجات والخدمات',
            'know_assets' => 'الحضور الرقمي', 'know_version' => 'الملف التعريفي', 'chances_opportunity' => 'الفرص', 'chances_nobody_took' => 'فرص لم يتولّها أحد', 'chances_paper' => 'أوراق الفرص', 'plans_version' => 'الخطط', 'plans_review' => 'مراجعات الخطط', 'markets_gap' => 'فجوات السوق', 'markets_suggested' => 'أسواق مقترحة', 'presence_advice' => 'نصائح المحتوى',
            'presence_finding' => 'ملاحظات على الموقع', 'presence_mention' => 'الإشارات إلى الشركة', 'rivals_match' => 'منتجات متطابقة', 'rivals_response' => 'الردود على المنافسين', 'rivals_suggested' => 'منافسون مقترحون',
        ],
    ],
    'report' => [
        'title' => 'نتائج البحث: :company', 'columns' => ['part' => 'القسم', 'on' => 'اليوم', 'what' => 'الموضوع', 'where' => 'المكان', 'state' => 'الحالة', 'said' => 'المعروف عنه', 'sources' => 'قُرئ في'],
        'parts' => ['run' => 'بحث', 'find' => 'نتيجة', 'change' => 'تغيّر'], 'runs' => ['waiting' => 'ينتظر', 'running' => 'جارٍ', 'paused' => 'متوقف مؤقتاً', 'finished' => 'انتهى', 'stopped' => 'أوقف', 'failed' => 'تعذّر'],
        'finds' => ['suggested' => 'لم يُحسم بعد', 'confirmed' => 'مؤكد', 'excluded' => 'مستبعد', 'rejected' => 'مرفوض'], 'weights' => ['major' => 'كبير', 'notable' => 'ملحوظ', 'minor' => 'بسيط'],
        'looked' => 'بحث', 'gaps' => 'تعذّر الوصول إليه أو قراءته، وعدده :count', 'stands_on_public_sources' => 'قُرئت من مصادر عامة. وما لا تظهره لا يعني أنه غير موجود في السوق.', 'nothing_was_looked_for' => 'لم يبدأ أي بحث في هذه الأيام، فغياب النتائج لا يعني أنه لا شيء.',
        'not_everything_was_reached' => 'أبحاث لم تصل إلى كل ما طلبته، وعددها :count', 'rows_left_out' => 'حُذفت صفوف تستند إلى ما لا يمكنك الاطلاع عليه.', 'there_is_more' => 'ينتهي كل قسم بعد :count صف. اختر أياماً أقل للحصول على الباقي.',
    ],
    'problems' => [
        'not_in_this_state' => 'لا يمكن فعل ذلك والقرار في حالته الحالية.', 'changed_meanwhile' => 'غيّره شخص آخر في هذه الأثناء. أعد قراءته.', 'the_board_is_sitting' => 'المجلس ينظر في هذا السؤال الآن. انتظر حتى ينتهي.',
        'the_board_was_not_heard' => 'لم يُعرض السؤال على المجلس بصيغته الحالية.', 'changed_since_the_board' => 'تغيّر ما استند إليه المجلس. ادعُه من جديد.', 'one_is_open_already' => 'هناك سؤال مفتوح عن الأمر نفسه.',
        'no_option_to_weigh' => 'اكتب خياراً واحداً على الأقل إلى جانب إبقاء الأمور كما هي.', 'nothing_is_chosen' => 'اختر أحد الخيارات.', 'no_reason_for_the_choice' => 'اذكر سبب اختيار هذا الخيار.', 'nobody_is_responsible' => 'حدد من ينفّذه.',
        'no_day_it_holds_until' => 'حدد اليوم الذي يسري حتى نهايته.', 'the_day_has_gone' => 'مضى هذا اليوم. اختر يوماً لاحقاً.', 'nothing_it_is_judged_by' => 'حدد الرقم الذي سيُقاس به.', 'part_not_shown' => 'يستند إلى ما لا يمكنك الاطلاع عليه، فلا يمكنك البتّ فيه ولا تعديله.',
        'changed_since_it_was_asked' => 'تغيّر ما يستند إليه منذ طلبه. يجب عرضه على المجلس من جديد.', 'changed_since_it_was_approved' => 'تغيّر ما يستند إليه منذ اعتماده. يجب اعتماده من جديد.',
        'cannot_be_checked_now' => 'لا يمكن التحقق الآن من أن ما يستند إليه ما زال سارياً. حاول لاحقاً.', 'nobody_stands_behind_it' => 'من اعتمده لم يعد يملك صلاحية اعتماده. يجب اعتماده من جديد.', 'state_moved' => 'تغيّر منذ طلبه. أعد قراءته.',
        'holder_may_not_see_it' => 'لا يمكن لهذا الشخص الاطلاع على قرارات هذه الشركة.', 'responsible_may_not_see_it' => 'لا يمكن لمن سينفّذه الاطلاع على قرارات هذه الشركة.', 'figure_is_not_known' => 'لا يوجد رقم كهذا.', 'figure_is_not_open_to_you' => 'لا يمكنك الاطلاع على هذا الرقم.',
        'money_is_not_open_to_you' => 'لا يمكنك الاطلاع على أموال هذه الشركة، فلا يمكنك كتابة تكلفة أو مشروع.', 'goal_is_not_known' => 'ليس للشركة هدف كهذا.', 'criterion_is_not_known' => 'لا يوجد معيار كهذا.', 'weights_need_a_reason' => 'اذكر سبب اختلاف أوزان المعايير هنا.',
        'basis_needs_a_source' => 'ما ليس افتراضاً يحتاج إلى دليل أو مصدر.', 'evidence_is_not_here' => 'بعض هذه الأدلة غير موجود أو لا يمكنك الاطلاع عليه.', 'project_is_not_right' => 'لا يمكن حساب المشروع بالصيغة المكتوبة.', 'somebody_has_to_tell_it' => 'لا تحفظ الدفاتر هذا الرقم. اذكر كم بلغ.',
        'the_books_tell_it' => 'تحفظ الدفاتر هذا الرقم، فيُقرأ منها ولا يُكتب.', 'its_days_are_not_over' => 'لم تنتهِ بعد الأيام التي يُقاس خلالها.', 'cannot_be_measured_yet' => 'لم تُقرأ دفاتر هذه الأيام بعد.', 'another_currency' => 'الرقم بعملة غير العملة المتوقعة.',
        'marks_do_not_say_so_any_more' => 'لم تعد التقييمات القائمة تقول ذلك.', 'it_does_not_wait' => 'لم يعد هذا ينتظرك.', 'it_is_a_decision_already' => 'هذا قرار بالفعل.', 'no_words_now' => 'لا يمكن سؤال نموذج الآن. وكل ما قاله المجلس قائم من دونه.',
        'words_hold_other_numbers' => 'تضمّن جواب النموذج أرقاماً لم تُعطَ له، فلم يُحفظ.', 'too_many_days' => 'يغطي التقرير سنة واحدة على الأكثر.', 'unknown:record' => 'لم يعد ما طُلب بشأنه موجوداً.',
    ],
];
