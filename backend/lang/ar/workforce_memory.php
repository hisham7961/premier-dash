<?php

declare(strict_types=1);

/* What an office remembers: the parts of a company's profile, the words of its states, and what stood in the way. */
return [
    'not_saved' => 'لم يتغير شيء.',
    'not_found' => 'لم يُعثر على ذلك.',

    'sections' => [
        'identity' => 'هوية الشركة', 'activities' => 'الأنشطة', 'brands' => 'العلامات التجارية', 'offers' => 'المنتجات والخدمات', 'markets' => 'الأسواق', 'segments' => 'فئات العملاء', 'channels' => 'قنوات البيع',
        'positioning' => 'التموضع', 'goals' => 'الأهداف', 'limits' => 'الحدود', 'exclusions' => 'ما تبتعد عنه الشركة', 'assets' => 'المواقع والقنوات', 'aliases' => 'أسماء أخرى', 'operations' => 'العمليات',
    ],

    'words' => [
        'layer' => ['company' => 'الشركة', 'work' => 'القسم', 'employee' => 'الموظف', 'person' => 'تفضيلاتي', 'public' => 'المعرفة العامة'],
        'kind' => ['fact' => 'حقيقة', 'instruction' => 'توجيه', 'observation' => 'ملاحظة', 'inference' => 'استنتاج', 'draft' => 'مسودة', 'correction' => 'تصحيح', 'lesson' => 'درس', 'preference' => 'تفضيل', 'law' => 'قانون عام', 'concept' => 'مفهوم', 'template' => 'قالب'],
        'state' => ['proposed' => 'بانتظار الموافقة', 'approved' => 'معتمد', 'refused' => 'مرفوض', 'expired' => 'لم يعد سارياً', 'replaced' => 'حلّ محله تصحيح', 'withdrawn' => 'مسحوب'],
        'authority' => ['source' => 'من السجل نفسه', 'reviewed' => 'راجعه شخص', 'person' => 'قاله شخص', 'employee' => 'استنتجه موظف'],
        'visibility' => ['office' => 'كل من في المكتب', 'department' => 'القسم', 'close' => 'المسؤولون عنه'],
        'confidence' => ['high' => 'عالية', 'medium' => 'متوسطة', 'low' => 'منخفضة'],
        'out_of_date' => [
            'is_over' => 'انقضى آخر يوم له.',
            'the_source_says_something_else_now' => 'مصدره يقول غير ذلك الآن.',
            'figures_of_an_earlier_day' => 'أرقام من يوم سابق. اقرأ الحالية في التقارير.',
        ],
        'withheld' => ['forgotten' => 'أُزيل النص.', 'source_is_closed' => 'يستند النص إلى سجل لم يعد موجوداً أو ليس متاحاً لك.'],
        'forgotten' => ['private' => 'خاص', 'wrong' => 'خاطئ', 'not_needed' => 'لم يعد لازماً', 'asked_for' => 'طلب أحدهم إزالته', 'by_term' => 'انقضت المدة المتفق عليها', 'its_source' => 'أُزيل ما استند إليه'],
        'purpose' => ['recall' => 'استُخدم في عمل', 'search' => 'بحث', 'opened' => 'فتح', 'preview' => 'معاينة'],
        'preference' => ['language' => 'اللغة', 'format' => 'شكل التقارير', 'briefing' => 'مواعيد الموجز', 'priority' => 'أولوية', 'working_rule' => 'طريقة العمل', 'decision' => 'قرار اتخذته'],
        'why_nothing' => ['employee_may_not_look' => 'لا يجوز لهذا الموظف البحث عن شيء حالياً.'],
    ],

    'problems' => [
        'not_permitted' => 'لا يجوز لك فعل ذلك هنا.',
        'not_found' => 'لم يُعثر على ذلك.',
        'part_of_the_books' => 'بعض الدفاتر خلف هذا المكتب فقط متاح لك.',
        'off' => 'مركز القوى العاملة غير مُشغَّل هنا.',
        'office_does_not_work' => 'المكتب معلَّق أو موقوف، فلا يضيف الموظفون شيئاً.',
        'held_up' => 'هذا الموظف متوقف ولا يضيف شيئاً.',
        'kind_not_known' => 'اختر نوعاً من الأنواع المعروضة.',
        'place_not_known' => 'اختر الشركة أو قسماً أو موظفاً، ومن يجوز له القراءة.',
        'place_not_there' => 'لا يمكنك الكتابة لهذا القسم أو الموظف.',
        'say_about_what' => 'اذكر موضوعه.',
        'say_something' => 'اكتب ما ينبغي تذكره.',
        'too_long' => 'النص طويل جداً. اختصره أو قسّمه إلى اثنين.',
        'holds_a_secret' => 'يبدو أن في النص كلمة مرور أو مفتاحاً أو رابطاً خاصاً. احذفه ثم احفظ من جديد.',
        'its_person_says_it' => 'لا يحفظ التفضيل إلا صاحبه.',
        'one_of_two_languages' => 'اختر العربية أو الإنجليزية.',
        'too_many' => 'بلغت أقصى عدد من التفضيلات. احذف واحداً أولاً.',
        'the_source_says_it' => 'هذا مذكور في سجلات الشركة ويُقرأ منها، ولا حاجة إلى حفظه مرة أخرى.',
        'a_figure_is_read' => 'تُقرأ الأرقام من التقارير في كل مرة. احفظ ما تستنتجه منها بدلاً من ذلك.',
        'source_is_gone' => 'السجل الذي يستند إليه لم يعد موجوداً أو ليس متاحاً لك.',
        'source_moved_on' => 'تغيّر السجل الذي يستند إليه منذ ذلك الحين. اقرأه من جديد واقترح نسخة جديدة.',
        'is_over' => 'انقضى آخر يوم. حدد يوماً لاحقاً.',
        'days_not_in_order' => 'آخر يوم يسبق أول يوم.',
        'not_seen_yet' => 'يوم الملاحظة لم يأتِ بعد.',
        'said_already' => 'النص نفسه محفوظ من قبل.',
        'decided_already' => 'بتّ أحدهم في هذا من قبل.',
        'does_not_hold' => 'ليس معتمداً الآن، فلا شيء يُنهى.',
        'not_ones_own' => 'يجب أن يوافق شخص آخر على ما اقترحته.',
        'reads_like_an_order' => 'يبدو النص كأمر موجَّه إلى نظام. اقرأه وأكّد أنك قرأته قبل الموافقة عليه.',
        'replaced_already' => 'استُبدل أو أُنهي في هذه الأثناء. افتح النسخة الحالية.',
        'forgotten_already' => 'أُزيل النص من قبل.',
        'legal_hold' => 'عليه أو على ما يتبعه حجز قانوني. يبقى إلى أن يُرفع الحجز.',
        'say_why' => 'اذكر سبب وجوب حفظه.',
        'a_person_agrees_to_these' => 'لا يُقبل من دون شخص إلا الملاحظات والمسودات.',
        'names_a_company' => 'يذكر النص شركة أو علامة تجارية. المعرفة العامة لا تذكر أحداً.',
        'names_a_person' => 'في النص بريد إلكتروني أو رقم هاتف. احذفه.',
    ],
];
