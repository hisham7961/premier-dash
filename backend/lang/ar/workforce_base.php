<?php

declare(strict_types=1);

/*
 * Why an office is closed, and what stood in the way of an act on one. Each piece keeps its own sentences in
 * `workforce_<piece>.php`.
 */
return [
    'not_saved' => 'لم يتغير شيء.',
    'not_found' => 'لم يُعثر على ذلك.',

    'closed' => [
        'off' => 'مركز القوى العاملة غير مُشغَّل هنا. ما سُجّل فيه محفوظ، ويمكن لمن يدير المركز تشغيله.',
        'part_of_the_books' => 'بيدك بعض الدفاتر خلف هذا المكتب فقط. وما يُستخلص فيه يستند إليها جميعاً، فلا يُفتح إلا لمن بيده كل واحد منها.',
        'not_permitted' => 'لا يجوز لك فتح هذا المكتب.',
        'not_there' => 'لم يُعثر على ذلك.',
    ],

    'problems' => [
        'not_permitted' => 'لا يجوز لك فعل ذلك في هذا المكتب.',
        'center_is_off' => 'مركز القوى العاملة موقوف للجميع. شغّله أولاً، ثم لكل مكتب.',
        'office_is_off' => 'المكتب غير مشغّل، فلا شيء فيه يُوقَف.',
        'state_not_known' => 'حالة المكتب إما مُشغَّل أو غير مشغّل أو موقوف مؤقتاً أو متوقف فوراً.',
        'say_why' => 'اذكر سبب توقف المكتب. سيقرؤه من يعمل فيه.',
        'say_why_it_goes_on' => 'اذكر سبب رفع الإيقاف. سيقرؤه من يعمل في المكتب.',
        'name_several_companies' => 'اذكر شركتين على الأقل للمجموعة. ولا تتغير الشركات بعد ذلك.',
        'name_the_group' => 'أعطِ المجموعة اسماً بالعربية وبالإنجليزية.',
    ],

    // What a record of an office is called where it stands. The same codes as in the database.
    'words' => [
        'office' => [
            'off' => 'موقوف',
            'on' => 'مُشغَّل',
            'paused' => 'موقوف مؤقتاً',
            'stopped' => 'متوقف فوراً',
        ],
        'employee' => [
            'dedicated' => 'خاص بشركة واحدة',
            'shared' => 'مشترك بين الشركات',
            'group' => 'خاص بالمجموعة',
            'personal' => 'مساعد شخصي',
        ],
        'deployment' => [
            'draft' => 'قيد الإعداد',
            'testing' => 'قيد الاختبار',
            'in_review' => 'قيد المراجعة',
            'approved' => 'معتمد ولم يبدأ',
            'active' => 'يعمل',
            'limited' => 'يعمل بحدود',
            'suspended' => 'موقوف مؤقتاً',
            'retired' => 'انتهى عمله',
        ],
        'version' => [
            'draft' => 'قيد الإعداد',
            'testing' => 'قيد الاختبار',
            'in_review' => 'قيد المراجعة',
            'approved' => 'معتمد',
            'refused' => 'مرفوض',
            'replaced' => 'حلّ محله إصدار أحدث',
        ],
        'part' => [
            'manager' => 'مدير',
            'reviewer' => 'مراجع',
            'member' => 'عضو',
            'expert' => 'خبير',
        ],
        'standing' => [
            'available' => 'متاح',
            'busy' => 'مشغول',
            'away' => 'غائب',
            'off' => 'خارج الدوام',
        ],
        'stage' => [
            'requested' => 'مطلوب',
            'draft' => 'قيد الصياغة',
            'planned' => 'مخطط',
            'queued' => 'في قائمة الانتظار',
            'waiting' => 'بانتظار عمل آخر',
            'retry_scheduled' => 'ستُعاد المحاولة',
            'reopened' => 'أُعيد فتحه',
            'running' => 'قيد التنفيذ',
            'in_review' => 'قيد المراجعة',
            'stopping' => 'قيد الإيقاف',
            'needs_answer' => 'بانتظار إجابة',
            'needs_approval' => 'بانتظار الاعتماد',
            'blocked' => 'متعطل',
            'paused' => 'موقوف مؤقتاً',
            'failed' => 'لم ينجح',
            'completed' => 'اكتمل',
            'closed' => 'أُغلق',
            'cancelled' => 'أُلغي',
        ],
    ],
];
