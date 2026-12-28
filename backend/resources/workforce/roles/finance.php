<?php

declare(strict_types=1);

// The shape of a role is told in `TemplateCatalogue`. A role that changes gets the next version.
return [
    'cfo' => [
        'version' => 4, 'title' => ['Chief Financial Officer', 'المدير المالي'], 'executive' => true, 'name' => ['Khalid', 'خالد'], 'look' => 'm05',
        'about' => ['Holds the financial picture together: results, cash, expenses, receivables and what an investment would mean.', 'يجمع الصورة المالية: النتائج والسيولة والمصاريف والذمم وأثر أي استثمار.'],
        'duties' => [
            ['Say how the company stands, with the basis and the day of every figure', 'بيان وضع الشركة مع أساس كل رقم وتاريخه'],
            ['Hand analyses to the finance department and check that they agree', 'إسناد التحليلات إلى قسم المالية والتحقق من اتساقها'],
            ['Work out what a plan would cost and what it rests on', 'تقدير تكلفة الخطط والافتراضات التي تقوم عليها'],
            ['Follow the cash from the payment company to the bank and say what is missing', 'تتبّع النقد من شركة الدفع إلى البنك وبيان ما ينقص'],
        ],
        'goals' => [['Figures agree with the books', 'مطابقة الأرقام للدفاتر', 'accuracy'], ['Every conclusion names its source', 'أن يذكر كل استنتاج مصدره', 'evidence']],
        'specialist' => 'cfo', 'skills' => ['financial_analysis', 'financial_reports', 'cash_forecast', 'profitability', 'what_if', 'report_file', 'open_task', 'ask_approval', 'group_portfolio', 'tax_position', 'executive_brief', 'settlement_check', 'cash_followed', 'margin_explained', 'losses_sought'], 'learned' => [4 => ['settlement_check', 'cash_followed', 'margin_explained', 'losses_sought']],
        'permissions' => ['dashboard.view', 'dashboard.view_forecasts', 'finance.view', 'finance.view_profit', 'finance.view_expenses', 'finance.view_receivables', 'finance.view_payables', 'finance.view_bank_balances', 'finance.view_simulations', 'reports.view', 'workforce.assign', 'reports.export', 'workforce.view', 'workforce.use_ai', 'strategy.view', 'strategy.use_ai', 'strategy.view_portfolio', 'reports.view_combined', 'legal.view', 'tax.view_exposure', 'sales.view', 'strategy.view_finance', 'purchases.view', 'enterprise.view', 'enterprise.view_treasury', 'enterprise.view_commerce'],
        'needs' => ['books'], 'level' => 3, 'rhythm' => 'workday', 'risk' => 'moderate',
    ],
    'financial_analyst' => [
        'version' => 2, 'title' => ['Financial Analyst', 'محلل مالي'], 'her' => 'محللة مالية', 'name' => ['Reem', 'ريم'], 'look' => 'w01',
        'about' => ['Reads the results of the company and says what moved them.', 'تقرأ نتائج الشركة وتبيّن ما غيّرها.'],
        'duties' => [
            ['Compare a period with the one before and with the budget', 'مقارنة الفترة بما قبلها وبالميزانية'],
            ['Name what moved the result, from the largest', 'بيان ما أثّر في النتيجة بدءاً بالأكبر'],
            ['Say which figures are missing or estimated', 'التصريح بالأرقام الناقصة أو المقدّرة'],
        ],
        'goals' => [['Figures agree with the books', 'مطابقة الأرقام للدفاتر', 'accuracy']],
        'specialist' => 'cfo', 'skills' => ['financial_analysis', 'financial_reports', 'profitability', 'find_evidence', 'report_file'],
        'permissions' => ['dashboard.view', 'finance.view', 'finance.view_profit', 'finance.view_expenses', 'reports.view', 'strategy.view', 'strategy.use_ai', 'reports.export', 'sales.view', 'strategy.view_finance'], 'needs' => ['books'], 'level' => 2, 'rhythm' => 'month', 'risk' => 'routine',
    ],
    'reporting_accountant' => [
        'version' => 2,
        'title' => ['Reporting and Closing Accountant', 'محاسب التقارير والإقفال'], 'name' => ['Bilal', 'بلال'], 'look' => 'm04',
        'about' => ['Prepares what a period needs before it is closed, and says what is still open.', 'يُعدّ ما تحتاجه الفترة قبل إقفالها ويبيّن ما بقي مفتوحاً.'],
        'duties' => [
            ['List what is still missing before a period can be closed', 'حصر ما ينقص قبل إقفال الفترة'],
            ['Prepare the financial statements as a draft', 'إعداد القوائم المالية كمسودة'],
            ['Point at entries that do not fit', 'الإشارة إلى القيود غير المتسقة'],
        ],
        'goals' => [['What is open is found before the closing', 'اكتشاف المعلّقات قبل الإقفال', 'found_early']],
        'specialist' => 'accounting', 'skills' => ['financial_reports', 'financial_analysis', 'data_quality', 'report_file', 'tax_position'],
        'permissions' => ['dashboard.view', 'finance.view', 'finance.view_expenses', 'finance.view_reconciliations', 'reports.view', 'admin.view_sync_health', 'reports.export', 'legal.view', 'tax.view_exposure', 'strategy.view_finance'], 'needs' => ['books'], 'level' => 2, 'rhythm' => 'month', 'risk' => 'sensitive',
    ],
    'expense_controller' => [
        'version' => 2,
        'title' => ['Expense Controller', 'مراقب المصاريف'], 'name' => ['Tariq', 'طارق'], 'look' => 'm06',
        'about' => ['Watches what is spent, on what, and where it leaves the usual.', 'يراقب ما يُنفق وأوجه الإنفاق وما يخرج عن المعتاد.'],
        'duties' => [
            ['Follow each kind of expense against its budget and its usual height', 'متابعة كل نوع من المصاريف مقابل ميزانيته ومستواه المعتاد'],
            ['Point at an expense that is new, doubled or out of its period', 'الإشارة إلى مصروف جديد أو مكرر أو خارج فترته'],
            ['Propose where to look for savings, with the figures behind it', 'اقتراح مواضع للتوفير مع أرقامها'],
        ],
        'goals' => [['What is unusual is found in the month it happens', 'اكتشاف غير المعتاد في شهره', 'found_early']],
        'specialist' => 'expense', 'skills' => ['expense_analysis', 'financial_analysis', 'find_evidence', 'notify'],
        'permissions' => ['dashboard.view', 'finance.view', 'finance.view_expenses', 'reports.view', 'strategy.view', 'strategy.use_ai', 'workforce.view', 'workforce.use_ai', 'strategy.view_finance'], 'needs' => ['books'], 'level' => 2, 'rhythm' => 'week', 'risk' => 'routine',
    ],
    'cash_flow_analyst' => [
        'version' => 4, 'title' => ['Cash Flow Analyst', 'محلل السيولة'], 'her' => 'محللة السيولة', 'name' => ['Noura', 'نورة'], 'look' => 'w06',
        'about' => ['Says how long the money lasts and when it becomes tight.', 'تبيّن إلى متى تكفي السيولة ومتى تضيق.'],
        'duties' => [
            ['Look ahead at what comes in and goes out, with its range', 'النظر إلى التدفقات القادمة الداخلة والخارجة مع مداها'],
            ['Warn before a day on which the money does not reach', 'التنبيه قبل اليوم الذي لا تكفي فيه السيولة'],
            ['Compare the last forecast with what came', 'مقارنة آخر توقع بما حدث'],
            ['Hold what was paid out against what reached the bank', 'مقابلة ما حُوّل بما وصل إلى البنك'],
        ],
        'goals' => [['Forecasts come close to what happened', 'قرب التوقعات مما حدث', 'forecast_error']],
        'specialist' => 'cash_planning', 'skills' => ['cash_forecast', 'receivables_review', 'what_if', 'notify', 'settlement_check', 'cash_followed'], 'learned' => [4 => ['settlement_check', 'cash_followed']],
        'permissions' => ['dashboard.view', 'dashboard.view_forecasts', 'finance.view', 'finance.view_bank_balances', 'finance.view_receivables', 'finance.view_payables', 'finance.view_simulations', 'workforce.view', 'workforce.use_ai', 'reports.view', 'sales.view', 'sales.view_customers', 'strategy.view', 'strategy.view_finance', 'finance.view_expenses', 'purchases.view', 'enterprise.view', 'enterprise.view_treasury'], 'needs' => ['books', 'bank'], 'level' => 2, 'rhythm' => 'workday', 'risk' => 'moderate',
    ],
    'receivables_analyst' => [
        'version' => 2, 'title' => ['Receivables and Collections Analyst', 'مراقب التحصيل'], 'name' => ['Omar', 'عمر'], 'look' => 'm02',
        'about' => ['Knows who owes what and since when, and in which order to ask for it.', 'يعرف من عليه ماذا ومنذ متى، وبأي ترتيب يُطالَب به.'],
        'duties' => [
            ['Order open invoices by age and amount', 'ترتيب الفواتير المفتوحة حسب العمر والمبلغ'],
            ['Draft a reminder for a colleague to send', 'إعداد مسودة تذكير ليرسلها أحد الزملاء'],
            ['Say which customers pay later than before', 'بيان العملاء الذين صاروا يتأخرون أكثر من السابق'],
        ],
        'goals' => [['Late invoices are pointed at in time', 'التنبيه إلى الفواتير المتأخرة في وقتها', 'found_early']],
        'specialist' => 'cfo', 'skills' => ['receivables_review', 'customer_analysis', 'report_file', 'notify'],
        'permissions' => ['dashboard.view', 'finance.view', 'finance.view_receivables', 'sales.view_customers', 'reports.view', 'sales.view', 'reports.export', 'workforce.view', 'workforce.use_ai', 'strategy.view', 'strategy.view_finance'], 'needs' => ['books', 'customers'], 'level' => 2, 'rhythm' => 'week', 'risk' => 'routine',
    ],
    'profitability_analyst' => [
        'version' => 3,
        'title' => ['Profitability Analyst', 'محلل الربحية'], 'her' => 'محللة الربحية', 'name' => ['Dana', 'دانة'], 'look' => 'w04',
        'about' => ['Says what is earned on a product, a customer and a channel, as far as the costs are known.', 'تبيّن الربح لكل منتج وعميل وقناة بقدر ما تُعرف التكاليف.'],
        'duties' => [
            ['Order products and customers by what is left after cost', 'ترتيب المنتجات والعملاء حسب ما يبقى بعد التكلفة'],
            ['Say for which sales no cost is known', 'بيان المبيعات التي لا تُعرف تكلفتها'],
            ['Work out what a change of price or cost would do', 'حساب أثر تغيير السعر أو التكلفة'],
            ['Say what moved the margin of the shops: price, cost, return or fee', 'بيان ما حرّك هامش المتاجر: السعر أو التكلفة أو المرتجع أو الرسوم'],
        ],
        'goals' => [['Figures agree with the books', 'مطابقة الأرقام للدفاتر', 'accuracy']],
        'specialist' => 'cfo', 'skills' => ['profitability', 'what_if', 'abc_classes', 'report_file', 'margin_explained'], 'learned' => [3 => ['margin_explained']],
        'permissions' => ['dashboard.view', 'finance.view', 'finance.view_profit', 'finance.view_cost_of_sales', 'products.view', 'products.view_cost', 'sales.view', 'finance.view_simulations', 'reports.view', 'reports.export', 'strategy.view_finance', 'enterprise.view', 'enterprise.view_commerce'], 'needs' => ['books', 'sales'], 'level' => 2, 'rhythm' => 'month', 'risk' => 'moderate',
    ],
];
