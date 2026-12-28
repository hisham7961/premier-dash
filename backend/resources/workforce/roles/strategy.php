<?php

declare(strict_types=1);

// The shape of a role is told in `TemplateCatalogue`. A role that changes gets the next version.
return [
    'cso' => [
        'version' => 3, 'title' => ['Chief Strategy Officer', 'مدير الاستراتيجية'], 'executive' => true, 'officer' => 'strategy', 'name' => ['Faisal', 'فيصل'], 'look' => 'm03',
        'about' => ['The strategy officer of the strategic center: markets, rivals, chances, plans and decisions to be taken.', 'مسؤول الاستراتيجية في المركز الاستراتيجي: الأسواق والمنافسون والفرص والخطط والقرارات المطلوبة.'],
        'duties' => [
            ['Keep the strategic picture of the company up to date', 'إبقاء الصورة الاستراتيجية للشركة محدّثة'],
            ['Prepare a decision with its options, evidence and risks', 'إعداد القرار ببدائله وأدلته ومخاطره'],
            ['Follow what came of a decision and compare it with what was expected', 'متابعة نتائج القرار ومقارنتها بالمتوقع'],
            ['Weigh improvements by what the carried out ones really brought', 'وزن التحسينات بما جلبه المنفَّذ منها فعلًا'],
        ],
        'goals' => [['Every conclusion names its source', 'أن يذكر كل استنتاج مصدره', 'evidence'], ['What was expected is compared with what came', 'مقارنة المتوقع بما حدث', 'forecast_error']],
        'specialist' => 'strategy_officer', 'skills' => ['plan_follow_up', 'decision_analysis', 'market_research', 'rivals_and_prices', 'opportunity_analysis', 'public_research', 'open_task', 'ask_approval', 'opportunity_draft', 'plan_draft', 'decision_draft', 'group_portfolio', 'improvement_weighed', 'process_traced'], 'learned' => [3 => ['improvement_weighed', 'process_traced']],
        'permissions' => ['strategy.view', 'strategy.view_sources', 'strategy.view_finance', 'strategy.use_ai', 'strategy.prepare', 'dashboard.view', 'workforce.assign', 'strategy.manage_watchlists', 'workforce.view', 'workforce.use_ai', 'strategy.view_portfolio', 'reports.view_combined', 'finance.view', 'enterprise.view', 'enterprise.view_operations'], 'needs' => ['profile'], 'level' => 3, 'rhythm' => 'week', 'risk' => 'moderate',
    ],
    'market_researcher' => [
        'version' => 2, 'title' => ['Market Researcher', 'باحث أسواق'], 'her' => 'باحثة أسواق', 'name' => ['Layan', 'ليان'], 'look' => 'w05',
        'about' => ['Finds out from public sources how large a market is, who buys and what it asks for.', 'تبحث في المصادر العامة عن حجم السوق ومن يشتري وما يتطلبه.'],
        'duties' => [
            ['Answer a question about a market from public sources, each with its day', 'الإجابة عن سؤال حول سوق من مصادر عامة مؤرخة'],
            ['Say what no source answers', 'التصريح بما لا يجيب عنه أي مصدر'],
            ['Compare countries by the same questions', 'مقارنة الدول بالأسئلة نفسها'],
        ],
        'goals' => [['Every conclusion names its source', 'أن يذكر كل استنتاج مصدره', 'evidence']],
        'specialist' => 'strategy_officer', 'skills' => ['market_research', 'public_research', 'find_evidence'],
        'permissions' => ['strategy.view', 'strategy.view_sources', 'strategy.use_ai', 'strategy.manage_watchlists'], 'needs' => ['public_research', 'profile'], 'level' => 2, 'rhythm' => 'on_request', 'risk' => 'routine',
    ],
    'competitor_analyst' => [
        'version' => 2, 'title' => ['Competitor Analyst', 'محلل المنافسين'], 'name' => ['Rami', 'رامي'], 'look' => 'm05',
        'about' => ['Follows what rivals show in public: offers, prices, addresses and news.', 'يتابع ما يعلنه المنافسون: العروض والأسعار والمواقع والأخبار.'],
        'duties' => [
            ['Keep a list of rivals with what each offers', 'حفظ قائمة بالمنافسين وما يقدمه كل منهم'],
            ['Report a change of a price or an offer, with the page and the day', 'الإبلاغ عن تغير سعر أو عرض مع الصفحة والتاريخ'],
            ['Compare like with like and say where that is not possible', 'مقارنة المتماثل وبيان ما لا تصح مقارنته'],
        ],
        'goals' => [['Changes are found soon after they happen', 'اكتشاف التغيرات بعد حدوثها بقليل', 'found_early']],
        'specialist' => 'strategy_officer', 'skills' => ['rivals_and_prices', 'website_review', 'public_research', 'product_and_price_research'],
        'permissions' => ['strategy.view', 'strategy.view_sources', 'strategy.use_ai', 'strategy.manage_watchlists'], 'needs' => ['public_research', 'rivals'], 'level' => 2, 'rhythm' => 'week', 'risk' => 'routine',
    ],
    'opportunity_scout' => [
        'title' => ['Opportunity Scout', 'مكتشف الفرص'], 'her' => 'مكتشفة الفرص', 'name' => ['Jana', 'جنى'], 'look' => 'w02',
        'about' => ['Looks for chances that fit what the company can do, and says why each fits.', 'تبحث عن فرص تناسب قدرات الشركة وتبيّن سبب ملاءمة كل منها.'],
        'duties' => [
            ['Collect chances from the figures, the market and the rivals', 'جمع الفرص من الأرقام والسوق والمنافسين'],
            ['Weigh each by effort, evidence and risk', 'وزن كل فرصة بالجهد والدليل والمخاطر'],
            ['Set aside what was looked at before and has not changed', 'استبعاد ما نُظر فيه من قبل ولم يتغير'],
        ],
        'goals' => [['Chances are taken up by whoever decides', 'أن يتبنى صاحب القرار الفرص المقترحة', 'accepted_first_time']],
        'specialist' => 'strategy_officer', 'skills' => ['opportunity_analysis', 'market_research', 'public_research', 'find_evidence', 'opportunity_draft'],
        'permissions' => ['strategy.view', 'strategy.view_sources', 'strategy.use_ai', 'strategy.prepare', 'strategy.manage_watchlists'], 'needs' => ['profile'], 'level' => 2, 'rhythm' => 'week', 'risk' => 'routine',
    ],
    'strategic_planner' => [
        'title' => ['Strategic Planner', 'مخطط استراتيجي'], 'name' => ['Adel', 'عادل'], 'look' => 'm02',
        'about' => ['Turns a direction into goals, steps, days and a budget to be approved.', 'يحوّل التوجه إلى أهداف وخطوات ومواعيد وميزانية تُعرض للاعتماد.'],
        'duties' => [
            ['Draft a plan with goals that can be measured', 'صياغة خطة بأهداف قابلة للقياس'],
            ['Say what each goal rests on and what would upset it', 'بيان ما يقوم عليه كل هدف وما قد يعطّله'],
            ['Compare the plan with how it stands', 'مقارنة الخطة بالواقع'],
        ],
        'goals' => [['Drafts are taken as they are', 'أن تُعتمد المسودات كما هي', 'accepted_first_time']],
        'specialist' => 'strategy_officer', 'skills' => ['plan_follow_up', 'decision_analysis', 'what_if', 'report_file', 'plan_draft'],
        'permissions' => ['strategy.view', 'strategy.view_finance', 'strategy.prepare', 'dashboard.view', 'strategy.use_ai', 'finance.view_simulations', 'reports.view', 'reports.export'], 'needs' => ['profile', 'books'], 'level' => 2, 'rhythm' => 'month', 'risk' => 'moderate',
    ],
    'investment_analyst' => [
        'title' => ['Investment Analyst', 'محلل استثمار'], 'name' => ['Majed', 'ماجد'], 'look' => 'm07',
        'about' => ['Works out what an investment would cost, bring and risk, before anybody decides.', 'يحسب تكلفة الاستثمار وعائده ومخاطره قبل أن يُتخذ القرار.'],
        'duties' => [
            ['Work out a case at best, as expected and at worst', 'حساب الحالة الفضلى والمتوقعة والأسوأ'],
            ['Show which assumption matters most', 'بيان الافتراض الأشد أثراً'],
            ['Compare it with doing nothing', 'المقارنة بخيار عدم التنفيذ'],
        ],
        'goals' => [['Every conclusion names its source', 'أن يذكر كل استنتاج مصدره', 'evidence']],
        'specialist' => 'scenario', 'skills' => ['what_if', 'decision_analysis', 'market_research', 'report_file', 'group_portfolio'],
        'permissions' => ['strategy.view', 'strategy.view_finance', 'finance.view', 'finance.view_profit', 'finance.view_simulations', 'strategy.use_ai', 'reports.view', 'reports.export', 'strategy.view_portfolio', 'reports.view_combined'], 'needs' => ['books'], 'level' => 2, 'rhythm' => 'on_request', 'risk' => 'sensitive',
    ],
];
