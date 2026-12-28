<?php

declare(strict_types=1);

/*
 * How several work on one matter: the steps, who has each and what it waits for. The shape is told in
 * `Workforce\Plans\WrittenPlaybooks`. What changes here gets the next version, and a plan says by which one it was made.
 *
 * A step is `[title, role, method]`, with `after` (steps before it), `with` (fields of its skills; `{subject}`, `{country}`,
 * `{countries}`, `{document}` and `{today}` stand for what was asked), `may_be_missing` (the rest goes on without it and says
 * so) and `risk`. Whoever has the role `chief_of_staff` joins the results.
 */
return [
    'launch' => [
        'name' => ['Launch of a brand or a line', 'إطلاق علامة أو خط منتجات'], 'for' => ['Whether a new brand or line is worth launching in a place, and what it takes', 'هل يستحق إطلاق علامة أو خط جديد في بلد ما وما الذي يتطلبه'],
        'words' => ['launch', 'new brand', 'new line', 'introduce', 'إطلاق', 'اطلاق', 'نطلق', 'علامة جديدة', 'خط جديد', 'طرح'],
        'takes' => ['subject' => true, 'country' => true], 'decides' => 'strategic', 'kind' => 'new_offer', 'period' => 'last_365_days',
        'result' => ['Market, rivals, product, suppliers, money, law and marketing side by side, with what is missing, for a decision', 'السوق والمنافسون والمنتج والموردون والمال والقانون والتسويق جنباً إلى جنب مع ما ينقص، لاتخاذ قرار'],
        'steps' => [
            'market' => [['What is known of the market', 'ما يُعرف عن السوق'], 'market_researcher', 'market_picture'],
            'demand' => [['What public sources say of the demand', 'ما تقوله المصادر العامة عن الطلب'], 'opportunity_scout', 'public_look', 'with' => ['kind' => 'market', 'words' => ['{subject}'], 'countries' => ['{country}']], 'may_be_missing' => true],
            'rivals' => [['Competitors and their prices', 'المنافسون وأسعارهم'], 'competitor_analyst', 'price_watch', 'may_be_missing' => true],
            'product' => [['Our own products beside it', 'منتجاتنا القريبة منه'], 'product_analyst', 'product_review', 'may_be_missing' => true],
            'suppliers' => [['Who could make or supply it', 'من يمكنه تصنيعه أو توريده'], 'supplier_monitor', 'public_look', 'with' => ['kind' => 'manufacturer', 'words' => ['{subject}'], 'countries' => ['{country}']], 'may_be_missing' => true],
            'money' => [['What the company can carry', 'ما تتحمله الشركة مالياً'], 'cfo', 'finance_review'],
            'law' => [['What the rules ask of the product', 'ما تطلبه القواعد من المنتج'], 'product_regulation_reviewer', 'rules_for_a_product', 'with' => ['place' => '{country}', 'as_of' => '{today}', 'about' => 'product_requirement'], 'may_be_missing' => true, 'risk' => 'moderate'],
            'marketing' => [['What the brand stands on today', 'ما تقوم عليه العلامة اليوم'], 'brand_analyst', 'reputation_check', 'may_be_missing' => true],
            'fit' => [['How it fits what is under way', 'مدى انسجامه مع ما هو قائم'], 'cso', 'opportunities', 'after' => ['market', 'rivals', 'money'], 'may_be_missing' => true],
        ],
    ],
    'enter_a_market' => [
        'name' => ['Entering a market', 'دخول سوق'], 'for' => ['Whether to begin in another country, and what it would ask of us', 'هل نبدأ في بلد آخر وما الذي يتطلبه ذلك'],
        'words' => ['enter', 'expand', 'expansion', 'open in', 'new market', 'new country', 'دخول', 'توسع', 'التوسع', 'سوق جديد', 'بلد جديد', 'نفتح في'],
        'takes' => ['countries' => true], 'decides' => 'strategic', 'kind' => 'market_entry', 'period' => 'last_365_days',
        'result' => ['The market, its rules, its rivals and our money side by side, for a decision', 'السوق وقواعده ومنافسوه وأموالنا جنباً إلى جنب، لاتخاذ قرار'],
        'steps' => [
            'market' => [['What is known of the market', 'ما يُعرف عن السوق'], 'market_researcher', 'market_picture'],
            'public' => [['What public sources say of it', 'ما تقوله المصادر العامة عنه'], 'opportunity_scout', 'public_look', 'with' => ['kind' => 'market', 'countries' => '{countries}'], 'may_be_missing' => true],
            'rules' => [['What the country would ask', 'ما يطلبه البلد'], 'clco', 'rules_of_a_country', 'with' => ['places' => '{countries}'], 'may_be_missing' => true, 'risk' => 'moderate'],
            'rivals' => [['Competitors and their prices', 'المنافسون وأسعارهم'], 'competitor_analyst', 'price_watch', 'may_be_missing' => true],
            'money' => [['What the company can carry', 'ما تتحمله الشركة مالياً'], 'cfo', 'finance_review'],
            'fit' => [['How it fits what is under way', 'مدى انسجامه مع ما هو قائم'], 'cso', 'opportunities', 'after' => ['market', 'money'], 'may_be_missing' => true],
        ],
    ],
    'month_of_finance' => [
        'name' => ['Monthly review of finance', 'المراجعة المالية الشهرية'], 'for' => ['How the month went, what moved it and what is open before it is closed', 'كيف كان الشهر وما الذي أثّر فيه وما بقي مفتوحاً قبل إقفاله'],
        'words' => ['monthly review', 'review of the month', 'month end', 'monthly finance', 'financial review', 'مراجعة شهرية', 'المراجعة الشهرية', 'مراجعة الشهر', 'نهاية الشهر', 'المراجعة المالية', 'مراجعة مالية'],
        'decides' => 'none', 'period' => 'last_month',
        'result' => ['Results, expenses, cash and what is owed for the month, with what does not fit', 'نتائج الشهر ومصاريفه وسيولته وذممه مع ما لا يتسق'],
        'steps' => [
            'results' => [['Results of the month', 'نتائج الشهر'], 'financial_analyst', 'finance_picture'],
            'expenses' => [['Expenses of the month', 'مصاريف الشهر'], 'expense_controller', 'expense_review', 'may_be_missing' => true],
            'cash' => [['Outlook of cash', 'توقع السيولة'], 'cash_flow_analyst', 'cash_outlook', 'may_be_missing' => true],
            'owed' => [['What customers owe', 'ما على العملاء'], 'receivables_analyst', 'receivables_check', 'may_be_missing' => true],
            'checks' => [['Figures looked at a second time', 'نظرة ثانية على الأرقام'], 'financial_reviewer', 'figures_examined', 'after' => ['results'], 'may_be_missing' => true],
        ],
    ],
    'pressure_on_cash' => [
        'name' => ['Pressure on cash', 'ضغط على السيولة'], 'for' => ['Whether cash gets short, on which day, and what can be done inside the house', 'هل ستنقص السيولة ومتى وما الذي يمكن فعله داخلياً'],
        'words' => ['cash pressure', 'pressure on cash', 'short of cash', 'cash is low', 'cash problem', 'liquidity', 'ضغط السيولة', 'ضغط على السيولة', 'نقص السيولة', 'السيولة', 'نقص النقد'],
        'decides' => 'person', 'period' => 'last_90_days',
        'result' => ['The days cash gets low, who owes, what can wait and what is ordered, for a decision', 'الأيام التي تنخفض فيها السيولة ومن عليه مبالغ وما يمكن تأجيله وما هو مطلوب شراؤه، لاتخاذ قرار'],
        'steps' => [
            'cash' => [['Outlook of cash', 'توقع السيولة'], 'cash_flow_analyst', 'cash_outlook'],
            'owed' => [['What customers owe', 'ما على العملاء'], 'receivables_analyst', 'receivables_check', 'may_be_missing' => true],
            'expenses' => [['Expenses that grew', 'المصاريف التي ارتفعت'], 'expense_controller', 'expense_review', 'may_be_missing' => true],
            'stock' => [['What has to be ordered, and what can wait', 'ما يجب طلبه وما يمكن تأجيله'], 'purchase_planner', 'stock_plan', 'may_be_missing' => true],
            'weighed' => [['The whole weighed by finance', 'وزن الصورة كاملة مالياً'], 'cfo', 'finance_review', 'after' => ['cash', 'owed'], 'may_be_missing' => true],
        ],
    ],
    'collecting' => [
        'name' => ['Collecting what is owed', 'تحصيل المستحقات'], 'for' => ['Who owes, since when, and whom to speak to first', 'من عليه مبالغ ومنذ متى وبمن نبدأ'],
        'words' => ['collect', 'receivable', 'what is owed', 'owes us', 'overdue', 'تحصيل', 'مستحقات', 'ذمم', 'الديون', 'ديون العملاء'],
        'decides' => 'person', 'period' => 'last_90_days',
        'result' => ['The customers to speak to first, with what each owes and since when', 'العملاء الذين نبدأ بهم مع ما على كل منهم ومنذ متى'],
        'steps' => [
            'owed' => [['Who owes and since when', 'من عليه مبالغ ومنذ متى'], 'receivables_analyst', 'receivables_check'],
            'customers' => [['How these customers buy', 'كيف يشتري هؤلاء العملاء'], 'customer_analyst', 'customer_review', 'may_be_missing' => true],
            'cash' => [['What it means for cash', 'أثره على السيولة'], 'cash_flow_analyst', 'cash_outlook', 'after' => ['owed'], 'may_be_missing' => true],
        ],
    ],
    'reorder' => [
        'name' => ['What to order again', 'إعادة الطلب'], 'for' => ['What runs out when, from whom to order it, and whether cash allows it', 'ما سينفد ومتى وممن نطلبه وهل تسمح السيولة'],
        'words' => ['reorder', 'order again', 'restock', 'stock plan', 'run out', 'running out', 'إعادة الطلب', 'اعادة الطلب', 'نفاد المخزون', 'خطة المخزون', 'ينفد', 'المخزون'],
        'decides' => 'person', 'period' => 'last_90_days',
        'result' => ['What to order, how much and by when, as a proposal: nothing is ordered', 'ما ينبغي طلبه وكميته وموعده كاقتراح: لا يُطلب شيء'],
        'steps' => [
            'demand' => [['What will be asked for', 'الطلب المتوقع'], 'demand_analyst', 'demand_outlook', 'with' => ['metric' => 'qty_ordered'], 'may_be_missing' => true],
            'stock' => [['What runs out and when', 'ما سينفد ومتى'], 'purchase_planner', 'stock_plan', 'after' => ['demand']],
            'suppliers' => [['How suppliers deliver', 'أداء الموردين'], 'supplier_monitor', 'supplier_check', 'may_be_missing' => true],
            'cash' => [['Whether cash allows it', 'هل تسمح السيولة'], 'cash_flow_analyst', 'cash_outlook', 'may_be_missing' => true],
        ],
    ],
    'dear_month' => [
        'name' => ['A dear month of expenses', 'شهر مرتفع المصاريف'], 'for' => ['Which expenses grew, why, and which entries do not fit', 'أي المصاريف ارتفعت ولماذا وأي القيود لا يتسق'],
        'words' => ['expenses are high', 'high expenses', 'expenses grew', 'expenses went up', 'costs went up', 'spending', 'expenses', 'ارتفاع المصاريف', 'المصاريف مرتفعة', 'ارتفعت المصاريف', 'المصاريف', 'المصروفات'],
        'decides' => 'person', 'period' => 'last_month',
        'result' => ['The expenses that grew, by how much, and what they rest on', 'المصاريف التي ارتفعت ومقدارها وما تقوم عليه'],
        'steps' => [
            'expenses' => [['Which expenses grew', 'أي المصاريف ارتفعت'], 'expense_controller', 'expense_review'],
            'entries' => [['Entries that do not fit', 'القيود غير المتسقة'], 'financial_reviewer', 'before_the_closing', 'may_be_missing' => true],
            'suppliers' => [['Which suppliers got dearer', 'أي الموردين ارتفع سعره'], 'supplier_monitor', 'supplier_check', 'may_be_missing' => true],
            'margin' => [['What it did to the margin', 'أثره على الهامش'], 'profitability_analyst', 'what_earns', 'after' => ['expenses'], 'may_be_missing' => true],
        ],
    ],
    'compliance_health' => [
        'name' => ['Health of compliance', 'وضع الالتزام'], 'for' => ['Which duties are near or missed, which papers end, and which risks are open', 'أي الواجبات قريب أو فائت وأي الوثائق تنتهي وأي المخاطر مفتوح'],
        'words' => ['compliance', 'obligations', 'legal health', 'licences', 'licenses', 'التزام', 'الالتزام', 'امتثال', 'الامتثال', 'التراخيص', 'الواجبات القانونية'],
        'decides' => 'legal', 'period' => 'last_month',
        'result' => ['Duties, papers, tax and risks side by side, for qualified review', 'الواجبات والوثائق والضريبة والمخاطر جنباً إلى جنب لمراجعة مختص'],
        'steps' => [
            'duties' => [['Duties that are near or missed', 'الواجبات القريبة أو الفائتة'], 'compliance_monitor', 'health_of_compliance', 'risk' => 'moderate'],
            'papers' => [['Licences and papers', 'التراخيص والوثائق'], 'license_monitor', 'licences_and_papers', 'may_be_missing' => true, 'risk' => 'moderate'],
            'tax' => [['Position in tax', 'الموقف الضريبي'], 'tax_monitor', 'tax_position', 'with' => ['from' => '{from}', 'to' => '{to}'], 'may_be_missing' => true, 'risk' => 'moderate'],
            'risks' => [['Risks that are open', 'المخاطر المفتوحة'], 'risk_reviewer', 'risk_check', 'after' => ['duties'], 'may_be_missing' => true, 'risk' => 'moderate'],
        ],
    ],
    'rules_of_a_product' => [
        'name' => ['A new product and its rules', 'منتج جديد وقواعده'], 'for' => ['What the rules ask of a product in a place before it is offered there', 'ما تطلبه القواعد من منتج في بلد قبل عرضه فيه'],
        'words' => ['register the product', 'product registration', 'rules for the product', 'product rules', 'requirements for', 'تسجيل المنتج', 'تسجيل منتج', 'اشتراطات', 'متطلبات المنتج', 'قواعد المنتج'],
        'takes' => ['subject' => true, 'country' => true], 'decides' => 'legal', 'period' => 'last_365_days',
        'result' => ['The rules on record for the product in that place, and what is not on record, for qualified review', 'القواعد المسجلة للمنتج في ذلك البلد وما لم يُسجّل، لمراجعة مختص'],
        'steps' => [
            'rules' => [['What the rules ask of the product', 'ما تطلبه القواعد من المنتج'], 'product_regulation_reviewer', 'rules_for_a_product', 'with' => ['place' => '{country}', 'as_of' => '{today}', 'about' => 'product_requirement'], 'risk' => 'moderate'],
            'sources' => [['Official sources to read', 'مصادر رسمية للاطلاع'], 'legal_analyst', 'search_for_the_law', 'with' => ['place' => '{country}', 'topic' => 'sector_specific'], 'may_be_missing' => true, 'risk' => 'moderate'],
            'product' => [['Our own products beside it', 'منتجاتنا القريبة منه'], 'product_analyst', 'product_review', 'may_be_missing' => true],
        ],
    ],
    'contract' => [
        'name' => ['A contract', 'عقد'], 'for' => ['What a contract binds us to, until when, and what needs a look', 'ما يلزمنا به العقد وإلى متى وما يحتاج نظراً'],
        'words' => ['contract', 'agreement', 'عقد', 'العقد', 'اتفاقية', 'الاتفاقية'],
        'takes' => ['document' => true, 'subject' => false], 'decides' => 'legal',
        'result' => ['Dates, duties and terms that need a look, beside the risks on record, for qualified review', 'التواريخ والواجبات والبنود التي تحتاج نظراً بجانب المخاطر المسجلة، لمراجعة مختص'],
        'steps' => [
            'terms' => [['Dates, duties and terms', 'التواريخ والواجبات والبنود'], 'contract_reviewer', 'review_of_a_contract', 'with' => ['document_id' => '{document}'], 'risk' => 'moderate'],
            'risks' => [['Risks on record', 'المخاطر المسجلة'], 'risk_reviewer', 'risk_check', 'after' => ['terms'], 'may_be_missing' => true, 'risk' => 'moderate'],
            'suppliers' => [['How our suppliers deliver', 'أداء موردينا'], 'supply_monitor', 'supplier_check', 'may_be_missing' => true],
        ],
    ],
    'move_of_a_rival' => [
        'name' => ["A competitor's move", 'تحرك منافس'], 'for' => ['What a competitor changed, whom it touches and what can be answered', 'ما الذي غيّره المنافس ومن يمسه وبمَ يمكن الرد'],
        'words' => ['competitor', 'rival', 'cut its price', 'lowered prices', 'منافس', 'المنافس', 'المنافسون', 'خفض السعر', 'خفّض أسعاره'],
        'takes' => ['subject' => false], 'decides' => 'strategic', 'kind' => 'pricing', 'period' => 'last_90_days',
        'result' => ['What changed, what it does to our products and prices, for a decision', 'ما تغيّر وأثره على منتجاتنا وأسعارنا، لاتخاذ قرار'],
        'steps' => [
            'change' => [['What the competitor changed', 'ما الذي غيّره المنافس'], 'competitor_analyst', 'price_watch'],
            'margin' => [['What our own prices leave', 'ما تتركه أسعارنا'], 'pricing_analyst', 'what_earns', 'may_be_missing' => true],
            'sales' => [['What happened to our sales', 'ما حدث لمبيعاتنا'], 'sales_analyst', 'sales_review', 'may_be_missing' => true],
            'voice' => [['What customers say', 'ما يقوله العملاء'], 'reputation_monitor', 'reputation_check', 'may_be_missing' => true],
            'answer' => [['What can be answered', 'بمَ يمكن الرد'], 'cso', 'state_of_the_strategy', 'after' => ['change', 'margin'], 'may_be_missing' => true],
        ],
    ],
    'keeping_subscribers' => [
        'name' => ['Keeping subscribers', 'الاحتفاظ بالمشتركين'], 'for' => ['Who may leave, what was seen before others left, and what it costs', 'من قد يغادر وما ظهر قبل مغادرة غيره وكم يكلف'],
        'words' => ['subscriber', 'subscription', 'churn', 'retention', 'renewal', 'مشترك', 'المشتركين', 'اشتراك', 'الاشتراكات', 'تجديد الاشتراك', 'الاحتفاظ'],
        'decides' => 'person', 'period' => 'last_90_days', 'fits' => ['saas', 'services', 'software'],
        'result' => ['Who may be lost and what can be done for them inside the house', 'من قد نخسره وما يمكن فعله له داخلياً'],
        'steps' => [
            'won_and_lost' => [['What was won, renewed and lost', 'ما كُسب وما جُدد وما فُقد'], 'subscription_analyst', 'subscription_review'],
            'who' => [['Who may be lost', 'من قد نخسره'], 'retention_analyst', 'keeping_customers', 'after' => ['won_and_lost'], 'may_be_missing' => true],
            'voice' => [['What customers say', 'ما يقوله العملاء'], 'reputation_monitor', 'reputation_check', 'may_be_missing' => true],
        ],
    ],
    'quality_of_data' => [
        'name' => ['Quality of data', 'جودة البيانات'], 'for' => ['What is missing, double or does not fit, and which reports it touches', 'ما ينقص أو يتكرر أو لا يتسق وأي التقارير يمسه'],
        'words' => ['data quality', 'quality of data', 'missing data', 'clean the data', 'duplicates', 'جودة البيانات', 'البيانات الناقصة', 'تنظيف البيانات', 'التكرار'],
        'decides' => 'none', 'period' => 'last_month',
        'result' => ['Faults in the data, the heaviest first, with who can correct each in Odoo', 'أخطاء البيانات بدءاً بالأهم مع من يصححها في أودو'],
        'steps' => [
            'faults' => [['What is missing, double or does not fit', 'الناقص والمكرر وغير المتسق'], 'data_quality_monitor', 'data_check'],
            'reach' => [['How far Odoo was read', 'مدى قراءة أودو'], 'odoo_monitor', 'coverage_check', 'may_be_missing' => true],
            'figures' => [['What it does to the figures', 'أثره على الأرقام'], 'financial_reviewer', 'figures_examined', 'after' => ['faults'], 'may_be_missing' => true],
        ],
    ],
    'plan_of_a_quarter' => [
        'name' => ['Plan of a quarter', 'خطة ربع سنوية'], 'for' => ['Where the company stands and what the next quarter should be about', 'أين تقف الشركة وعلام ينبغي أن يركز الربع القادم'],
        'words' => ['quarter plan', 'plan of the quarter', 'plan for the quarter', 'next quarter', 'quarterly plan', 'خطة الربع', 'الربع القادم', 'خطة ربع', 'الخطة الربعية'],
        'decides' => 'person', 'period' => 'last_quarter',
        'result' => ['What was promised and kept, money, demand, chances and risks, for a plan a person writes', 'ما وُعد به وما أُنجز والمال والطلب والفرص والمخاطر، لخطة يكتبها شخص'],
        'steps' => [
            'strategy' => [['Plans, decisions and what is behind', 'الخطط والقرارات وما تأخر'], 'cso', 'state_of_the_strategy'],
            'money' => [['How the last quarter went', 'كيف كان الربع الماضي'], 'cfo', 'finance_review'],
            'demand' => [['What will be asked for', 'الطلب المتوقع'], 'demand_analyst', 'demand_outlook', 'with' => ['metric' => 'qty_ordered'], 'may_be_missing' => true],
            'sales' => [['Sales and delivery', 'المبيعات والتسليم'], 'sales_analyst', 'sales_review', 'may_be_missing' => true],
            'chances' => [['Chances worth a look', 'فرص تستحق النظر'], 'opportunity_scout', 'opportunities', 'after' => ['strategy'], 'may_be_missing' => true],
            'risks' => [['Risks on record', 'المخاطر المسجلة'], 'risk_reviewer', 'risk_check', 'may_be_missing' => true, 'risk' => 'moderate'],
        ],
    ],
    'investment' => [
        'name' => ['An investment', 'استثمار'], 'for' => ['Whether the company can carry an investment, and what speaks for and against it', 'هل تتحمل الشركة استثماراً وما الذي يؤيده وما يعارضه'],
        'words' => ['invest', 'investment', 'acquire', 'buy a company', 'استثمار', 'الاستثمار', 'نستثمر', 'استحواذ'],
        'takes' => ['subject' => true], 'decides' => 'strategic', 'kind' => 'investment', 'period' => 'last_365_days',
        'result' => ['Cash, earnings, the market and the risks side by side, for a decision. Nothing is invested', 'السيولة والأرباح والسوق والمخاطر جنباً إلى جنب، لاتخاذ قرار. لا يُستثمر شيء'],
        'steps' => [
            'cash' => [['What cash allows', 'ما تسمح به السيولة'], 'cash_flow_analyst', 'cash_outlook'],
            'earnings' => [['How the company earns today', 'كيف تربح الشركة اليوم'], 'financial_analyst', 'finance_picture'],
            'market' => [['What is known of the market', 'ما يُعرف عن السوق'], 'investment_analyst', 'market_picture', 'may_be_missing' => true],
            'risks' => [['Risks on record', 'المخاطر المسجلة'], 'risk_reviewer', 'risk_check', 'may_be_missing' => true, 'risk' => 'moderate'],
            'fit' => [['How it fits the strategy', 'مدى انسجامه مع الاستراتيجية'], 'cso', 'state_of_the_strategy', 'after' => ['cash', 'earnings'], 'may_be_missing' => true],
        ],
    ],
    'morning' => [
        'name' => ['The morning', 'بداية اليوم'], 'for' => ['What moved since yesterday, what is due and what waits for a decision', 'ما تغيّر منذ أمس وما يستحق اليوم وما ينتظر قراراً'],
        'words' => ['morning', 'start of the day', 'today first', 'الصباح', 'صباح', 'بداية اليوم', 'موجز الصباح'],
        'decides' => 'none', 'period' => 'yesterday',
        'result' => ['One page for the day: what moved, what is due, what waits', 'صفحة واحدة لليوم: ما تغيّر وما يستحق وما ينتظر'],
        'steps' => [
            'brief' => [['Where the company stands', 'وضع الشركة'], 'cfo', 'area_brief'],
            'cash' => [['Cash of the coming days', 'سيولة الأيام القادمة'], 'cash_flow_analyst', 'cash_outlook', 'may_be_missing' => true],
            'sales' => [['What was sold yesterday', 'ما بيع أمس'], 'sales_analyst', 'sales_review', 'may_be_missing' => true],
            'data' => [['How far Odoo was read', 'مدى قراءة أودو'], 'odoo_monitor', 'coverage_check', 'may_be_missing' => true],
        ],
    ],
    'end_of_the_day' => [
        'name' => ['The end of the day', 'نهاية اليوم'], 'for' => ['What was done today, what stayed open and what tomorrow begins with', 'ما أُنجز اليوم وما بقي مفتوحاً وبمَ يبدأ الغد'],
        'words' => ['end of the day', 'close of the day', 'evening', 'نهاية اليوم', 'ختام اليوم', 'المساء'],
        'decides' => 'none', 'period' => 'today',
        'result' => ['One page: what was sold, delivered and left open today', 'صفحة واحدة: ما بيع وما سُلّم وما بقي مفتوحاً اليوم'],
        'steps' => [
            'sales' => [['Sales of today', 'مبيعات اليوم'], 'sales_analyst', 'sales_review'],
            'operations' => [['Orders, deliveries and stock', 'الطلبات والتسليم والمخزون'], 'operations_analyst', 'operations_brief', 'may_be_missing' => true],
            'plans' => [['What was promised and is late', 'ما وُعد به وتأخر'], 'strategic_planner', 'follow_up_of_plans', 'may_be_missing' => true],
        ],
    ],

    // Over the connectivity center. Whoever finds does not check: that is somebody of another department, by the rule and the
    // records behind the figure. Each sees what its own rights open and hands on what it found with its references.
    'falling_margin' => [
        'name' => ['A margin that falls', 'هامش يتراجع'], 'for' => ['What pulls the margin down, whether the figure holds, and what could be done', 'ما الذي يخفض الهامش وهل الرقم صحيح وما الذي يمكن فعله'],
        'words' => ['margin falls', 'margin is falling', 'margin dropped', 'الهامش يتراجع', 'تراجع الهامش', 'انخفاض الهامش'],
        'decides' => 'person', 'period' => 'last_90_days',
        'result' => ['What pulls the margin down, checked, with what could be done and what is missing, for a decision', 'أسباب تراجع الهامش بعد التحقق منها، مع ما يمكن فعله وما ينقص، لاتخاذ قرار'],
        'steps' => [
            'margin' => [['What moved the margin', 'ما الذي حرّك الهامش'], 'profitability_analyst', 'margin_check'],
            'campaigns' => [['What advertising cost and brought', 'كم كلّف الإعلان وماذا جلب'], 'cmo', 'campaign_check', 'may_be_missing' => true],
            'fees' => [['What was kept back as fees', 'ما اقتُطع رسومًا'], 'cash_flow_analyst', 'settlement_review', 'may_be_missing' => true],
            'agreed' => [['What suppliers and payers had agreed to', 'ما اتُّفق عليه مع الموردين وشركات الدفع'], 'clco', 'promises_review', 'may_be_missing' => true],
            'checked' => [['Whether the figure holds, by its rule and its records', 'هل الرقم صحيح بحسب قاعدته وسجلاته'], 'chief_auditor', 'figure_check', 'with' => ['figure' => 'store_article_profit'], 'after' => ['margin'], 'may_be_missing' => true],
            'money' => [['What it means for the result', 'أثره في النتيجة'], 'cfo', 'finance_picture', 'after' => ['margin', 'fees'], 'may_be_missing' => true],
            'open' => [['What was already tried and what it brought', 'ما جُرّب من قبل وماذا جلب'], 'cso', 'improvement_review', 'after' => ['margin'], 'may_be_missing' => true],
        ],
    ],
    'missing_payout' => [
        'name' => ['A payout that is missing', 'تحويل لم يصل'], 'for' => ['Which payout did not reach the bank, what was agreed, and what it does to the cash', 'أي تحويل لم يصل إلى البنك وما المتفق عليه وأثره في النقد'],
        'words' => ['payout is missing', 'missing payout', 'payout did not arrive', 'تحويل لم يصل', 'لم يصل التحويل', 'تحويل ناقص'],
        'decides' => 'person', 'period' => 'last_90_days',
        'result' => ['The payout that is missing, checked, with what was agreed and what it does to the cash', 'التحويل الناقص بعد التحقق منه مع المتفق عليه وأثره في النقد'],
        'steps' => [
            'payout' => [['Which payout is missing and since when', 'أي تحويل ناقص ومنذ متى'], 'cash_flow_analyst', 'settlement_review'],
            'agreed' => [['What was agreed on days and fees', 'ما اتُّفق عليه من مواعيد ورسوم'], 'clco', 'promises_review', 'may_be_missing' => true],
            'checked' => [['The same settlement looked at a second time by somebody else', 'النظر في التسوية نفسها مرة ثانية من شخص آخر'], 'chief_auditor', 'loss_search', 'after' => ['payout'], 'may_be_missing' => true],
            'cash' => [['What it does to the cash', 'أثره في النقد'], 'cfo', 'cash_trail', 'after' => ['payout'], 'may_be_missing' => true],
        ],
    ],
    'source_ended' => [
        'name' => ['A source that ended', 'مصدر توقف'], 'for' => ['Which connected system stopped, what rests on it, and what is not known since', 'أي نظام مرتبط توقف وما الذي يستند إليه وما الذي لم يعد معروفًا'],
        'words' => ['source ended', 'source stopped', 'stopped sending', 'مصدر توقف', 'توقف المصدر', 'انقطع المصدر'],
        'decides' => 'person', 'period' => 'last_90_days',
        'result' => ['What is no longer known and since when, and what it touches', 'ما لم يعد معروفًا ومنذ متى وما الذي يتأثر به'],
        'steps' => [
            'source' => [['Which source stopped and how far it was read', 'أي مصدر توقف وإلى أي مدى قُرئ'], 'odoo_monitor', 'source_check'],
            'figure' => [['Which records the sales still rest on', 'ما السجلات التي ما زالت المبيعات تستند إليها'], 'chief_auditor', 'figure_check', 'with' => ['figure' => 'store_sales'], 'after' => ['source'], 'may_be_missing' => true],
            'risk' => [['What depends on it and what cannot wait', 'ما الذي يعتمد عليه وما الذي لا يحتمل الانتظار'], 'risk_reviewer', 'service_check', 'after' => ['source'], 'may_be_missing' => true],
            'money' => [['What is on its way and no longer seen', 'ما هو في الطريق ولم يعد ظاهرًا'], 'cash_flow_analyst', 'cash_trail', 'after' => ['source'], 'may_be_missing' => true],
        ],
    ],
    'late_consignment' => [
        'name' => ['A consignment that is late', 'شحنة متأخرة'], 'for' => ['Where it waits, what was promised, and what runs out before it comes', 'أين تنتظر وما الموعود وما الذي ينفد قبل وصولها'],
        'words' => ['consignment is late', 'shipment is late', 'late shipment', 'شحنة متأخرة', 'تأخرت الشحنة', 'تأخر الشحنة'],
        'decides' => 'person', 'period' => 'last_90_days',
        'result' => ['Where it waits, what was promised, what runs out and what could be done', 'أين تنتظر وما الموعود وما الذي ينفد وما يمكن فعله'],
        'steps' => [
            'consignment' => [['Where it is and how late it is', 'أين هي وكم تأخرت'], 'supply_monitor', 'consignment_check'],
            'agreed' => [['What the supplier promised', 'ما وعد به المورد'], 'clco', 'promises_review', 'may_be_missing' => true],
            'stock' => [['What runs out before it comes', 'ما الذي ينفد قبل وصولها'], 'inventory_monitor', 'stock_plan', 'may_be_missing' => true],
            'checked' => [['Whether the sales by which the days are counted hold, by their rule and their records', 'هل المبيعات التي تُحسب بها الأيام صحيحة بحسب قاعدتها وسجلاتها'], 'chief_auditor', 'figure_check', 'with' => ['figure' => 'store_items_sold'], 'after' => ['consignment'], 'may_be_missing' => true],
            'way' => [['Where the work around it waits', 'أين ينتظر العمل حولها'], 'coo', 'process_check', 'after' => ['consignment'], 'may_be_missing' => true],
        ],
    ],
    'dearer_cloud' => [
        'name' => ['A cloud that got dearer', 'استضافة ارتفعت تكلفتها'], 'for' => ['What grew, whether it was used more, and what could be spared', 'ما الذي ارتفع وهل زاد استخدامه وما الذي يمكن توفيره'],
        'words' => ['cloud got dearer', 'cloud costs', 'cloud bill', 'hosting costs', 'تكلفة السحابة', 'ارتفعت تكلفة الاستضافة', 'تكلفة الاستضافة'],
        'decides' => 'person', 'period' => 'last_90_days',
        'result' => ['What got dearer and why, checked, with what could be spared, for a decision', 'ما ارتفعت تكلفته وسببه بعد التحقق مع ما يمكن توفيره، لاتخاذ قرار'],
        'steps' => [
            'cloud' => [['Which service got dearer and by how much', 'أي خدمة ارتفعت تكلفتها وبكم'], 'ai_cost_monitor', 'service_check'],
            'spent' => [['What was booked for it', 'ما قُيّد لها في الدفاتر'], 'expense_controller', 'expense_review', 'may_be_missing' => true],
            'checked' => [['Whether the cost holds, by its rule and its records', 'هل التكلفة صحيحة بحسب قاعدتها وسجلاتها'], 'chief_auditor', 'figure_check', 'with' => ['figure' => 'service_cost'], 'after' => ['cloud'], 'may_be_missing' => true],
            'open' => [['What was already spared and what it brought', 'ما وُفّر من قبل وماذا جلب'], 'cso', 'improvement_review', 'after' => ['cloud'], 'may_be_missing' => true],
        ],
    ],
    'campaign_in_question' => [
        'name' => ['A campaign in question', 'حملة موضع سؤال'], 'for' => ['Whether a campaign pays, by our own orders, what is left of it, and what the stock allows', 'هل الحملة مجدية بحسب طلباتنا وماذا يبقى منها وما يسمح به المخزون'],
        'words' => ['does the campaign pay', 'campaign costs too much', 'stop the campaign', 'هل الحملة مجدية', 'الحملة مكلفة', 'إيقاف الحملة'],
        'decides' => 'person', 'period' => 'last_90_days',
        'result' => ['Whether the campaign pays, checked, and what a person may recommend. Nothing is changed in any platform', 'هل الحملة مجدية بعد التحقق، وما يمكن أن يوصي به شخص. ولا يُغيَّر شيء في أي منصة'],
        'steps' => [
            'campaign' => [['What it cost and what our orders say it brought', 'كم كلّفت وماذا تقول طلباتنا إنها جلبت'], 'cmo', 'campaign_check'],
            'other' => [['What another budget would bring, with what speaks against it', 'ماذا تجلب ميزانية أخرى وما الذي يعارضها'], 'cmo', 'alternatives', 'with' => ['question' => 'marketing_budget'], 'after' => ['campaign'], 'may_be_missing' => true],
            'left' => [['What is left of it after cost and fees', 'ماذا يبقى منها بعد التكلفة والرسوم'], 'cfo', 'margin_check', 'after' => ['campaign'], 'may_be_missing' => true],
            'stock' => [['Whether the stock and the season allow more of it', 'هل يسمح المخزون والموسم بالمزيد منها'], 'inventory_monitor', 'stock_plan', 'may_be_missing' => true],
            'checked' => [['Whether the spending holds, by its rule and its records', 'هل الإنفاق صحيح بحسب قاعدته وسجلاته'], 'chief_auditor', 'figure_check', 'with' => ['figure' => 'ad_spend'], 'after' => ['campaign'], 'may_be_missing' => true],
        ],
    ],
];
