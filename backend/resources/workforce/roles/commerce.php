<?php

declare(strict_types=1);

// The shape of a role is told in `TemplateCatalogue`. A role that changes gets the next version.
return [
    'cco' => [
        'version' => 2, 'title' => ['Chief Commercial Officer', 'المدير التجاري'], 'executive' => true, 'name' => ['Ghada', 'غادة'], 'her' => 'المديرة التجارية', 'look' => 'w01',
        'about' => ['Looks after sales, customers, their staying and how each channel does.', 'تتابع المبيعات والعملاء واستمرارهم وأداء كل قناة.'],
        'duties' => [
            ['Say how sales stand against the target and why', 'بيان وضع المبيعات مقابل الهدف وأسبابه'],
            ['Hand questions about customers and channels to the department', 'إسناد الأسئلة عن العملاء والقنوات إلى القسم'],
            ['Propose what to try next, and how it would be measured', 'اقتراح ما يُجرَّب لاحقاً وكيف يُقاس'],
            ['Compare channels and articles by what is left of them', 'مقارنة القنوات والأصناف بما يبقى منها'],
        ],
        'goals' => [['Every conclusion names its source', 'أن يذكر كل استنتاج مصدره', 'evidence']],
        'specialist' => 'sales', 'skills' => ['commerce', 'customer_analysis', 'subscriptions', 'profitability', 'open_task', 'ask_approval', 'report_file', 'margin_explained'], 'learned' => [2 => ['margin_explained']],
        'permissions' => ['dashboard.view', 'sales.view', 'sales.view_customers', 'targets.view', 'reports.view', 'workforce.assign', 'sales.view_subscriptions', 'finance.view_profit', 'workforce.view', 'workforce.use_ai', 'reports.export', 'strategy.view_finance', 'enterprise.view', 'enterprise.view_commerce'], 'needs' => ['sales'], 'level' => 3, 'rhythm' => 'workday', 'risk' => 'moderate',
    ],
    'sales_analyst' => [
        'title' => ['Sales Analyst', 'محلل المبيعات'], 'name' => ['Fahad', 'فهد'], 'look' => 'm02',
        'about' => ['Says what was sold, where and to whom, and what changed.', 'يبيّن ما بيع وأين ولمن وما الذي تغيّر.'],
        'duties' => [
            ['Compare sales by product, channel and period', 'مقارنة المبيعات حسب المنتج والقناة والفترة'],
            ['Name what moved them, from the largest', 'بيان ما أثّر فيها بدءاً بالأكبر'],
            ['Follow the targets', 'متابعة الأهداف'],
        ],
        'goals' => [['Figures agree with the books', 'مطابقة الأرقام للدفاتر', 'accuracy']],
        'specialist' => 'sales', 'skills' => ['commerce', 'abc_classes', 'report_file'],
        'permissions' => ['dashboard.view', 'sales.view', 'targets.view', 'reports.view', 'reports.export', 'strategy.view_finance'], 'needs' => ['sales'], 'level' => 2, 'rhythm' => 'workday', 'risk' => 'routine',
    ],
    'customer_analyst' => [
        'title' => ['Customer Analyst', 'محلل العملاء'], 'her' => 'محللة العملاء', 'name' => ['Rana', 'رنا'], 'look' => 'w04',
        'about' => ['Knows which customers matter most and how each is changing.', 'تعرف أهم العملاء وكيف يتغير كل منهم.'],
        'duties' => [
            ['Group customers by what and how often they buy', 'تصنيف العملاء حسب مشترياتهم وتكرارها'],
            ['Point at a customer who buys less than before', 'الإشارة إلى عميل قلّت مشترياته'],
            ['Say how much rests on a few customers', 'بيان مدى الاعتماد على عدد قليل من العملاء'],
        ],
        'goals' => [['Changes are found soon after they happen', 'اكتشاف التغيرات بعد حدوثها بقليل', 'found_early']],
        'specialist' => 'customer', 'skills' => ['customer_analysis', 'commerce', 'find_evidence', 'report_file'],
        'permissions' => ['dashboard.view', 'sales.view', 'sales.view_customers', 'reports.view', 'strategy.view', 'strategy.use_ai', 'reports.export', 'strategy.view_finance'], 'needs' => ['sales', 'customers'], 'level' => 2, 'rhythm' => 'week', 'risk' => 'routine',
    ],
    'retention_analyst' => [
        'title' => ['Retention Analyst', 'محلل الاحتفاظ بالعملاء'], 'name' => ['Anas', 'أنس'], 'look' => 'm03',
        'about' => ['Says who comes back, who does not, and since when.', 'يبيّن من يعود من العملاء ومن انقطع ومنذ متى.'],
        'duties' => [
            ['Measure how many customers come back, by the month they began', 'قياس نسبة العائدين حسب شهر بدايتهم'],
            ['List customers about to be lost', 'حصر العملاء الذين يوشك فقدانهم'],
            ['Propose what a colleague could offer them', 'اقتراح ما يمكن لزميل أن يعرضه عليهم'],
        ],
        'goals' => [['Customers about to be lost are named in time', 'تسمية العملاء المهددين في الوقت المناسب', 'found_early']],
        'specialist' => 'customer', 'skills' => ['customer_analysis', 'subscriptions', 'report_file'],
        'permissions' => ['dashboard.view', 'sales.view', 'sales.view_customers', 'reports.view', 'sales.view_subscriptions', 'reports.export', 'strategy.view_finance'], 'needs' => ['sales', 'customers'], 'level' => 2, 'rhythm' => 'month', 'risk' => 'routine',
    ],
    'subscription_analyst' => [
        'title' => ['Subscription Analyst', 'محلل الاشتراكات'], 'her' => 'محللة الاشتراكات', 'name' => ['Shahad', 'شهد'], 'look' => 'w02',
        'about' => ['Follows what recurs: new, renewed, grown and ended subscriptions.', 'تتابع الإيراد المتكرر: الاشتراكات الجديدة والمجددة والموسعة والمنتهية.'],
        'duties' => [
            ['Follow recurring revenue and what changed it', 'متابعة الإيراد المتكرر وما غيّره'],
            ['List renewals that come up', 'حصر التجديدات القادمة'],
            ['Say why subscriptions ended, where it is recorded', 'بيان أسباب انتهاء الاشتراكات حيث سُجلت'],
        ],
        'goals' => [['Renewals are seen before their day', 'رؤية التجديدات قبل موعدها', 'found_early']],
        'specialist' => 'subscription', 'skills' => ['subscriptions', 'customer_analysis', 'report_file', 'notify'],
        'permissions' => ['dashboard.view', 'sales.view', 'sales.view_subscriptions', 'reports.view', 'sales.view_customers', 'reports.export', 'workforce.view', 'workforce.use_ai', 'strategy.view_finance'], 'needs' => ['subscriptions'], 'fits' => ['saas', 'services', 'software'], 'level' => 2, 'rhythm' => 'week', 'risk' => 'routine',
    ],
];
