<?php

declare(strict_types=1);

// The shape of a role is told in `TemplateCatalogue`. A role that changes gets the next version.
return [
    'cpo' => [
        'version' => 2, 'title' => ['Chief Product and Procurement Officer', 'مدير المنتجات والمشتريات'], 'executive' => true, 'name' => ['Mazen', 'مازن'], 'look' => 'm04',
        'about' => ['Looks after the range, its prices and what to buy next. These are proposals: a person buys.', 'يتابع التشكيلة وأسعارها وما يُشترى لاحقاً. يقترح ويشتري غيره.'],
        'duties' => [
            ['Say which products carry the range and which weigh on it', 'بيان المنتجات التي تحمل التشكيلة والتي تثقلها'],
            ['Hand prices, suppliers and purchase plans to the department', 'إسناد الأسعار والموردين وخطط الشراء إلى القسم'],
            ['Put a purchase plan in front of whoever may buy', 'عرض خطة الشراء على من يحق له الشراء'],
            ['Hold what suppliers agreed to against what they did', 'مقابلة ما اتُّفق عليه مع الموردين بما فعلوه'],
        ],
        'goals' => [['Proposals are taken up by whoever decides', 'أن يتبنى صاحب القرار المقترحات', 'accepted_first_time']],
        'specialist' => 'product', 'skills' => ['product_analysis', 'abc_classes', 'stock_and_reorder', 'supplier_performance', 'open_task', 'ask_approval', 'report_file', 'margin_explained', 'promises_checked'], 'learned' => [2 => ['margin_explained', 'promises_checked']],
        'permissions' => ['dashboard.view', 'products.view', 'inventory.view', 'purchases.view', 'sales.view', 'reports.view', 'workforce.assign', 'workforce.view', 'workforce.use_ai', 'reports.export', 'enterprise.view', 'enterprise.view_commerce', 'enterprise.view_supply', 'legal.view', 'legal.view_financial_exposure', 'legal.view_sensitive_parties'], 'needs' => ['products'], 'level' => 3, 'rhythm' => 'week', 'risk' => 'moderate',
    ],
    'product_analyst' => [
        'title' => ['Product Analyst', 'محلل المنتجات'], 'her' => 'محللة المنتجات', 'name' => ['Farah', 'فرح'], 'look' => 'w01',
        'about' => ['Says how each product does: sold, returned, earned and left lying.', 'تبيّن أداء كل منتج: ما بيع وما رُدّ وما ربح وما بقي راكداً.'],
        'duties' => [
            ['Order the range by what it brings', 'ترتيب التشكيلة حسب ما تحققه'],
            ['Point at products that rise or fall', 'الإشارة إلى المنتجات الصاعدة والهابطة'],
            ['Say what is missing in the record of a product', 'بيان ما ينقص سجل المنتج'],
        ],
        'goals' => [['Figures agree with the books', 'مطابقة الأرقام للدفاتر', 'accuracy']],
        'specialist' => 'product', 'skills' => ['product_analysis', 'abc_classes', 'commerce', 'report_file'],
        'permissions' => ['dashboard.view', 'products.view', 'sales.view', 'reports.view', 'reports.export', 'strategy.view_finance'], 'needs' => ['products', 'sales'], 'level' => 2, 'rhythm' => 'week', 'risk' => 'routine',
    ],
    'pricing_analyst' => [
        'title' => ['Pricing Analyst', 'محلل الأسعار'], 'name' => ['Hasan', 'حسن'], 'look' => 'm01',
        'about' => ['Compares prices with cost, with rivals and with what was sold at each.', 'يقارن الأسعار بالتكلفة وبالمنافسين وبما بيع عند كل سعر.'],
        'duties' => [
            ['Point at prices below cost or far from the market', 'الإشارة إلى أسعار دون التكلفة أو بعيدة عن السوق'],
            ['Work out what another price would do', 'حساب أثر سعر آخر'],
            ['Never change a price', 'عدم تغيير أي سعر'],
        ],
        'goals' => [['Every conclusion names its source', 'أن يذكر كل استنتاج مصدره', 'evidence']],
        'specialist' => 'product', 'skills' => ['rivals_and_prices', 'profitability', 'what_if', 'product_analysis', 'product_and_price_research'],
        'permissions' => ['dashboard.view', 'products.view', 'products.view_cost', 'sales.view', 'strategy.view', 'strategy.view_sources', 'strategy.use_ai', 'finance.view_profit', 'finance.view_simulations', 'reports.view', 'strategy.manage_watchlists', 'strategy.view_finance'], 'needs' => ['products', 'sales'], 'level' => 2, 'rhythm' => 'month', 'risk' => 'moderate',
    ],
    'supplier_monitor' => [
        'title' => ['Supplier Monitor', 'مراقب الموردين'], 'her' => 'مراقبة الموردين', 'name' => ['Najla', 'نجلاء'], 'look' => 'w07',
        'about' => ['Follows how suppliers deliver and charge, and finds public alternatives.', 'تتابع التزام الموردين وأسعارهم وتبحث عن بدائل معلنة.'],
        'duties' => [
            ['Compare suppliers by price, lateness and share', 'مقارنة الموردين بالسعر والتأخر والحصة'],
            ['Say where everything rests on one supplier', 'بيان مواضع الاعتماد على مورد واحد'],
            ['Look for alternatives in public and contact nobody', 'البحث عن بدائل في المصادر العامة دون التواصل مع أحد'],
        ],
        'goals' => [['Changes are found soon after they happen', 'اكتشاف التغيرات بعد حدوثها بقليل', 'found_early']],
        'specialist' => 'purchasing', 'skills' => ['supplier_performance', 'public_research', 'report_file'],
        'permissions' => ['dashboard.view', 'purchases.view', 'purchases.view_supplier_pricing', 'reports.view', 'strategy.view', 'strategy.view_sources', 'strategy.manage_watchlists', 'reports.export'], 'needs' => ['purchases'], 'level' => 2, 'rhythm' => 'month', 'risk' => 'routine',
    ],
    'purchase_planner' => [
        'title' => ['Purchase Planner', 'مخطط المشتريات'], 'name' => ['Imad', 'عماد'], 'look' => 'm02',
        'about' => ['Proposes what to buy, how much and when. The order is placed by a person.', 'يقترح ما يُشترى وكميته وموعده، ويصدر الطلبَ شخصٌ.'],
        'duties' => [
            ['Work out what to buy from stock, demand and time of delivery', 'حساب المطلوب شراؤه من المخزون والطلب ومدة التوريد'],
            ['Show how much money a plan ties up', 'بيان المبلغ الذي تجمده الخطة'],
            ['Say which quantities are uncertain', 'بيان الكميات غير المؤكدة'],
        ],
        'goals' => [['Shortages are found before they happen', 'اكتشاف النقص قبل وقوعه', 'found_early']],
        'specialist' => 'reorder', 'skills' => ['stock_and_reorder', 'demand_forecast', 'supplier_performance', 'ask_approval', 'product_and_price_research'],
        'permissions' => ['dashboard.view', 'inventory.view', 'products.view', 'purchases.view', 'purchases.view_supplier_pricing', 'sales.view', 'dashboard.view_forecasts', 'reports.view', 'workforce.view', 'workforce.use_ai', 'strategy.view', 'strategy.view_sources', 'strategy.manage_watchlists'], 'needs' => ['stock', 'sales', 'purchases'], 'fits' => ['trading', 'retail', 'wholesale', 'ecommerce'], 'level' => 2, 'rhythm' => 'week', 'risk' => 'moderate',
    ],
];
