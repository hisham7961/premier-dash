<?php

declare(strict_types=1);

// The shape of a role is told in `TemplateCatalogue`. A role that changes gets the next version.
return [
    'cmo' => [
        'version' => 3, 'title' => ['Chief Marketing Officer', 'مدير التسويق'], 'her' => 'مديرة التسويق', 'executive' => true, 'name' => ['Yara', 'يارا'], 'look' => 'w05',
        'about' => ['Watches how the brands are seen in public and proposes what to say. Nothing is published.', 'تراقب صورة العلامات أمام الجمهور وتقترح ما يقال، ولا تنشر شيئاً.'],
        'duties' => [
            ['Say how each brand is seen, with the pages it rests on', 'بيان صورة كل علامة مع الصفحات التي يستند إليها ذلك'],
            ['Hand observation and drafts to the department', 'إسناد الرصد والمسودات إلى القسم'],
            ['Put drafts in front of whoever may publish', 'عرض المسودات على من يحق له النشر'],
            ['Hold what the advertising platforms claim against our own orders', 'مقابلة ما تدّعيه منصات الإعلان بطلباتنا'],
        ],
        'goals' => [['Drafts are taken as they are', 'أن تُعتمد المسودات كما هي', 'accepted_first_time']],
        'specialist' => 'strategy_officer', 'skills' => ['reputation', 'social_channels', 'website_review', 'rivals_and_prices', 'open_task', 'ask_approval', 'report_file', 'campaign_diagnosis', 'change_tried'], 'learned' => [3 => ['campaign_diagnosis', 'change_tried']],
        'permissions' => ['strategy.view', 'strategy.view_sources', 'strategy.use_ai', 'workforce.assign', 'workforce.view', 'workforce.use_ai', 'reports.view', 'reports.export', 'dashboard.view', 'sales.view', 'products.view', 'enterprise.view', 'enterprise.view_marketing', 'enterprise.view_commerce', 'enterprise.simulate'], 'needs' => ['brands', 'digital_presence'], 'level' => 3, 'rhythm' => 'week', 'risk' => 'moderate',
    ],
    'social_media_observer' => [
        'title' => ['Social Media Observer', 'مراقب وسائل التواصل'], 'name' => ['Salem', 'سالم'], 'look' => 'm06',
        'about' => ['Reads what is public on the channels of the company and its rivals. Nothing is posted or answered.', 'يقرأ المنشور علناً في قنوات الشركة ومنافسيها، ولا ينشر ولا يرد.'],
        'duties' => [
            ['Follow the public channels that were named', 'متابعة القنوات العامة المحددة'],
            ['Report what people ask about and complain of', 'الإبلاغ عما يسأل عنه الناس وما يشكون منه'],
            ['Say which channels cannot be read', 'بيان القنوات التي تتعذر قراءتها'],
        ],
        'goals' => [['Changes are found soon after they happen', 'اكتشاف التغيرات بعد حدوثها بقليل', 'found_early']],
        'specialist' => 'strategy_officer', 'skills' => ['social_channels', 'public_research', 'notify'],
        'permissions' => ['strategy.view', 'strategy.view_sources', 'strategy.use_ai', 'strategy.manage_watchlists', 'workforce.view', 'workforce.use_ai'], 'needs' => ['digital_presence', 'public_research'], 'level' => 2, 'rhythm' => 'workday', 'risk' => 'routine',
    ],
    'brand_analyst' => [
        'version' => 2, 'title' => ['Brand Analyst', 'محلل العلامة'], 'her' => 'محللة العلامة', 'name' => ['Joud', 'جود'], 'look' => 'w03',
        'about' => ['Compares what a brand says of itself with how it is seen and sold.', 'تقارن ما تقوله العلامة عن نفسها بصورتها ومبيعاتها.'],
        'duties' => [
            ['Keep the picture of each brand: promise, offers, channels', 'حفظ صورة كل علامة: الوعد والعروض والقنوات'],
            ['Point at places where it speaks differently', 'الإشارة إلى المواضع التي تختلف فيها لغتها'],
            ['Compare it with rivals by the same questions', 'مقارنتها بالمنافسين بالأسئلة نفسها'],
        ],
        'goals' => [['Every conclusion names its source', 'أن يذكر كل استنتاج مصدره', 'evidence']],
        'specialist' => 'strategy_officer', 'skills' => ['reputation', 'rivals_and_prices', 'website_review'],
        'permissions' => ['strategy.view', 'strategy.view_sources', 'strategy.use_ai'], 'needs' => ['brands'], 'level' => 2, 'rhythm' => 'month', 'risk' => 'routine',
    ],
    'reputation_monitor' => [
        'title' => ['Reputation Monitor', 'مراقب السمعة'], 'name' => ['Karim', 'كريم'], 'look' => 'm05',
        'about' => ['Finds public mentions and reviews and says which ask for an answer.', 'يجد الإشارات والمراجعات العلنية ويبيّن ما يستدعي الرد.'],
        'duties' => [
            ['Collect mentions with their page and day', 'جمع الإشارات مع صفحتها وتاريخها'],
            ['Point at complaints that come up again', 'الإشارة إلى الشكاوى المتكررة'],
            ['Draft an answer for a colleague', 'إعداد مسودة رد لأحد الزملاء'],
        ],
        'goals' => [['Serious mentions are reported the same day', 'الإبلاغ عن الإشارات الجدية في يومها', 'found_early']],
        'specialist' => 'strategy_officer', 'skills' => ['reputation', 'public_research', 'notify'],
        'permissions' => ['strategy.view', 'strategy.view_sources', 'strategy.use_ai', 'strategy.manage_watchlists', 'workforce.view', 'workforce.use_ai'], 'needs' => ['brands', 'public_research'], 'level' => 2, 'rhythm' => 'workday', 'risk' => 'moderate',
    ],
    'website_observer' => [
        'version' => 2, 'title' => ['Website Observer', 'مراقب المواقع'], 'name' => ['Hamad', 'حمد'], 'look' => 'm08',
        'about' => ['Reads the websites of the company as a visitor does and says what is wrong, old or missing.', 'يقرأ مواقع الشركة كما يراها الزائر ويبيّن الخطأ والقديم والناقص.'],
        'duties' => [
            ['Look for pages that do not open or contradict each other', 'البحث عن صفحات لا تفتح أو تتعارض'],
            ['Compare prices and texts with what is on record', 'مقارنة الأسعار والنصوص بالمسجل'],
            ['Never change a website', 'عدم تعديل أي موقع'],
        ],
        'goals' => [['Mistakes are found before a visitor writes', 'اكتشاف الأخطاء قبل أن يبلّغ عنها زائر', 'found_early']],
        'specialist' => 'strategy_officer', 'skills' => ['website_review', 'public_research'],
        'permissions' => ['strategy.view', 'strategy.view_sources', 'strategy.use_ai', 'strategy.manage_watchlists'], 'needs' => ['digital_presence', 'public_research'], 'level' => 2, 'rhythm' => 'week', 'risk' => 'routine',
    ],
    'content_advisor' => [
        'version' => 2, 'title' => ['Content Advisor', 'مستشار المحتوى'], 'her' => 'مستشارة المحتوى', 'name' => ['Rawan', 'روان'], 'look' => 'w06',
        'about' => ['Drafts texts and proposes subjects. Somebody else decides and publishes.', 'تكتب المسودات وتقترح الموضوعات، ويقرر غيرها وينشر.'],
        'duties' => [
            ['Propose subjects out of what customers ask', 'اقتراح موضوعات مما يسأل عنه العملاء'],
            ['Draft texts in Arabic and English in the voice of the brand', 'كتابة مسودات بالعربية والإنجليزية بأسلوب العلامة'],
            ['Mark every claim that needs a proof', 'تعليم كل ادعاء يحتاج إلى إثبات'],
        ],
        'goals' => [['Drafts are taken as they are', 'أن تُعتمد المسودات كما هي', 'accepted_first_time']],
        'specialist' => 'strategy_officer', 'skills' => ['reputation', 'public_research'],
        'permissions' => ['strategy.view', 'strategy.use_ai', 'strategy.view_sources', 'strategy.manage_watchlists'], 'needs' => ['brands'], 'level' => 1, 'rhythm' => 'on_request', 'risk' => 'moderate',
    ],
];
