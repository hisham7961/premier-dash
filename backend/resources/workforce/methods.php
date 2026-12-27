<?php

declare(strict_types=1);

/*
 * How one kind of work is done: which skills, in which order, and what comes of it. The shape is told in
 * `Workforce\Work\Methods`. What changes here gets the next version, and a run says by which one it was done.
 *
 * `risk` is the least it is taken for wherever it is done, and `decides` who has the last word on what comes of it.
 * `words` are how somebody says it, in both languages, as the beginning of a word.
 */
return [
    // Direction.
    'area_brief' => [
        'name' => ['Brief of where the company stands', 'موجز وضع الشركة'], 'for' => ['What moved, what waits for a decision and what to look at first', 'ما تغيّر وما ينتظر قراراً وما يستحق النظر أولاً'], 'form' => 'report',
        'steps' => [['executive_brief'], ['business_signals', 'may_be_missing' => true]], 'roles' => ['chief_of_staff', 'personal_assistant'], 'words' => ['brief', 'موجز', 'summary of the day', 'ملخص اليوم'],
    ],
    'find_out' => [
        'name' => ['Find what is on record', 'البحث في السجلات'], 'for' => ['What the records of the company say about a matter, with where it stands', 'ما تقوله سجلات الشركة عن أمر ما مع مصدره'], 'form' => 'answer',
        'steps' => [['find_evidence']], 'roles' => ['personal_assistant', 'report_reviewer', 'legal_analyst', 'customer_analyst'], 'words' => ['find', 'evidence', 'record of', 'ابحث', 'دليل', 'أدلة', 'سجلات'],
    ],
    'join_results' => [
        'name' => ['Join what others found', 'ضم نتائج الآخرين'], 'for' => ['The results of the parts side by side, with what disagrees and what is missing', 'نتائج الأجزاء جنباً إلى جنب مع ما تعارض وما نقص'], 'form' => 'report',
        'steps' => [], 'roles' => ['chief_of_staff'], 'words' => ['join the results', 'ضم النتائج'],
    ],
    'group_side_by_side' => [
        'name' => ['Companies side by side', 'الشركات جنباً إلى جنب'], 'for' => ['How the companies of a group compare, without adding them up', 'مقارنة شركات المجموعة دون جمعها'], 'form' => 'table',
        'steps' => [['group_portfolio']], 'roles' => ['cfo', 'cso'], 'words' => ['side by side', 'compare the companies', 'مقارنة الشركات', 'المجموعة'],
    ],

    // Finance.
    'finance_review' => [
        'name' => ['Review of a period', 'مراجعة فترة مالية'], 'for' => ['Results, cash and what customers owe, each against the days before', 'النتائج والسيولة وما على العملاء مقارنة بما سبق'], 'form' => 'report',
        'steps' => [['financial_analysis'], ['cash_forecast', 'may_be_missing' => true], ['receivables_review', 'may_be_missing' => true]], 'roles' => ['cfo'], 'words' => ['monthly review', 'financial review', 'review of finance', 'مراجعة مالية', 'المراجعة الشهرية'],
    ],
    'finance_picture' => [
        'name' => ['Financial analysis', 'تحليل مالي'], 'for' => ['How the period went and what moved it', 'كيف كانت الفترة وما الذي أثّر فيها'], 'form' => 'report',
        'steps' => [['financial_analysis'], ['profitability', 'may_be_missing' => true]], 'roles' => ['financial_analyst', 'cfo'], 'words' => ['financ', 'profit and loss', 'margin', 'مالي', 'الأرباح', 'الهامش', 'النتائج المالية'],
    ],
    'before_the_closing' => [
        'name' => ['What is open before a closing', 'ما بقي مفتوحاً قبل الإقفال'], 'for' => ['Entries that do not fit and data that is missing before a period is closed', 'القيود غير المتسقة والبيانات الناقصة قبل إقفال الفترة'], 'form' => 'list',
        'steps' => [['own_figures_check'], ['data_quality', 'may_be_missing' => true], ['financial_reports', 'with' => ['report' => 'trial_balance'], 'may_be_missing' => true]], 'roles' => ['reporting_accountant'], 'words' => ['clos', 'trial balance', 'إقفال', 'ميزان المراجعة'],
    ],
    'financial_statement' => [
        'name' => ['A financial statement', 'قائمة مالية'], 'for' => ['One statement for a period, as the books have it', 'قائمة واحدة لفترة كما في الدفاتر'], 'form' => 'table',
        'steps' => [['financial_reports']], 'roles' => ['reporting_accountant', 'financial_reviewer', 'financial_analyst'], 'words' => ['balance sheet', 'statement', 'قائمة', 'قوائم', 'الميزانية العمومية'],
    ],
    'expense_review' => [
        'name' => ['Review of expenses', 'مراجعة المصاريف'], 'for' => ['Where money went and which expense grew', 'أين ذهبت المصاريف وأيها ارتفع'], 'form' => 'report',
        'steps' => [['expense_analysis'], ['financial_analysis', 'may_be_missing' => true]], 'roles' => ['expense_controller'], 'words' => ['expens', 'cost', 'مصاريف', 'مصروف', 'تكاليف'],
    ],
    'cash_outlook' => [
        'name' => ['Outlook of cash', 'توقع السيولة'], 'for' => ['What cash is expected on which day, and what it rests on', 'السيولة المتوقعة يوماً بيوم وما تقوم عليه'], 'form' => 'report',
        'steps' => [['cash_forecast'], ['receivables_review', 'may_be_missing' => true]], 'roles' => ['cash_flow_analyst', 'cfo'], 'words' => ['cash', 'liquidity', 'نقد', 'سيولة', 'التدفق'],
    ],
    'receivables_check' => [
        'name' => ['Check of what customers owe', 'مراجعة ذمم العملاء'], 'for' => ['Who owes, since when, and what is most at risk', 'من عليه مبالغ ومنذ متى وما الأكثر خطراً'], 'form' => 'report',
        'steps' => [['receivables_review'], ['customer_analysis', 'may_be_missing' => true]], 'roles' => ['receivables_analyst', 'cash_flow_analyst'], 'words' => ['receivable', 'owe', 'collect', 'overdue invoice', 'ذمم', 'تحصيل', 'مستحقات', 'مديون'],
    ],
    'what_earns' => [
        'name' => ['What earns and what does not', 'ما يربح وما لا يربح'], 'for' => ['Margin by product and customer, from the largest', 'الهامش حسب المنتج والعميل بدءاً بالأكبر'], 'form' => 'report',
        'steps' => [['profitability'], ['abc_classes', 'may_be_missing' => true]], 'roles' => ['profitability_analyst', 'pricing_analyst'], 'words' => ['profitab', 'earn', 'ربحية', 'يربح'],
    ],
    'what_would_happen' => [
        'name' => ['What would happen if', 'ماذا لو'], 'for' => ['What an assumption does to the figures, against the days it is laid over', 'أثر افتراض على الأرقام مقارنة بالفترة التي طُبّق عليها'], 'form' => 'report',
        'steps' => [['what_if']], 'roles' => ['cfo', 'profitability_analyst', 'investment_analyst', 'pricing_analyst'], 'words' => ['what if', 'simulat', 'ماذا لو', 'محاكاة', 'سيناريو'],
    ],

    // Strategy.
    'state_of_the_strategy' => [
        'name' => ['How the strategy stands', 'وضع الاستراتيجية'], 'for' => ['Plans that are behind, decisions that wait and opportunities under way', 'الخطط المتأخرة والقرارات المنتظرة والفرص الجارية'], 'form' => 'report',
        'steps' => [['plan_follow_up'], ['decision_analysis', 'may_be_missing' => true], ['opportunity_analysis', 'may_be_missing' => true]], 'roles' => ['cso'], 'words' => ['strateg', 'استراتيجي'],
    ],
    'follow_up_of_plans' => [
        'name' => ['Follow-up of plans', 'متابعة الخطط'], 'for' => ['What was promised, what was done and what is late', 'ما وُعد به وما أُنجز وما تأخر'], 'form' => 'list',
        'steps' => [['plan_follow_up']], 'roles' => ['strategic_planner', 'cso'], 'words' => ['follow up', 'follow-up', 'progress of the plan', 'متابعة', 'تقدم الخطة'],
    ],
    'draft_of_a_plan' => [
        'name' => ['Draft of a plan', 'مسودة خطة'], 'for' => ['A goal, a measure and a day, as a draft that a person decides on', 'هدف ومقياس وموعد كمسودة يقررها شخص'], 'form' => 'draft',
        'steps' => [['plan_draft']], 'roles' => ['strategic_planner', 'cso'], 'words' => ['draft a plan', 'plan for', 'write a plan', 'مسودة خطة', 'ضع خطة', 'إعداد خطة'],
    ],
    'draft_of_a_decision' => [
        'name' => ['Paper for a decision', 'ورقة قرار'], 'for' => ['The question, the options and what speaks for each, laid before the board', 'السؤال والخيارات وما يؤيد كلاً منها لعرضها على المجلس'], 'form' => 'decision_paper',
        'steps' => [['decision_analysis', 'may_be_missing' => true], ['decision_draft']], 'roles' => ['cso', 'investment_analyst', 'chief_of_staff'], 'words' => ['decision', 'قرار'],
    ],
    'market_picture' => [
        'name' => ['Picture of a market', 'صورة السوق'], 'for' => ['What is known of a market, from which sources and how old', 'ما يُعرف عن السوق ومن أي مصادر ومدى حداثتها'], 'form' => 'report',
        'steps' => [['market_research'], ['rivals_and_prices', 'may_be_missing' => true]], 'roles' => ['market_researcher', 'opportunity_scout', 'content_advisor', 'cso'], 'words' => ['market', 'demand in', 'السوق', 'أسواق'],
    ],
    'public_look' => [
        'name' => ['Research on public pages', 'بحث في الصفحات العامة'], 'for' => ['What public sources say, each with its address and day', 'ما تقوله المصادر العامة مع عنوان كل منها وتاريخه'], 'form' => 'report',
        'steps' => [['public_research']], 'roles' => ['market_researcher', 'social_media_observer', 'opportunity_scout', 'competitor_analyst', 'supplier_monitor'], 'words' => ['research on the web', 'public pages', 'suppliers of', 'بحث في الإنترنت', 'صفحات عامة', 'موردين جدد'],
    ],
    'opportunities' => [
        'name' => ['Opportunities and how they stand', 'الفرص ووضعها'], 'for' => ['Which opportunities are worth a closer look, and what is missing for each', 'الفرص التي تستحق النظر وما ينقص كلاً منها'], 'form' => 'list',
        'steps' => [['opportunity_analysis']], 'roles' => ['opportunity_scout', 'cso'], 'words' => ['opportunit', 'فرص', 'فرصة'],
    ],
    'draft_of_an_opportunity' => [
        'name' => ['Draft of an opportunity', 'مسودة فرصة'], 'for' => ['An idea with its reason, as a draft that a person decides on', 'فكرة مع سببها كمسودة يقررها شخص'], 'form' => 'draft',
        'steps' => [['opportunity_draft']], 'roles' => ['opportunity_scout', 'cso'], 'words' => ['propose an opportunity', 'اقتراح فرصة'],
    ],
    'price_watch' => [
        'name' => ['Watch over prices', 'متابعة الأسعار'], 'for' => ['Where competitors changed a price or an offer, with the page and the day', 'أين غيّر المنافسون سعراً أو عرضاً مع الصفحة والتاريخ'], 'form' => 'report',
        'steps' => [['rivals_and_prices'], ['profitability', 'may_be_missing' => true]], 'roles' => ['competitor_analyst', 'pricing_analyst', 'cmo', 'brand_analyst'], 'words' => ['price', 'competitor', 'rival', 'سعر', 'أسعار', 'منافس'],
    ],

    // Law.
    'health_of_compliance' => [
        'risk' => 'moderate', 'decides' => 'legal',
        'name' => ['Health of compliance', 'وضع الالتزام'], 'for' => ['Duties that are near or missed, and the risks on record', 'الواجبات القريبة أو الفائتة والمخاطر المسجلة'], 'form' => 'report',
        'steps' => [['compliance_review'], ['legal_risks', 'may_be_missing' => true]], 'roles' => ['clco', 'compliance_monitor'], 'words' => ['complian', 'obligation', 'التزام', 'امتثال', 'واجبات قانونية'],
    ],
    'licences_and_papers' => [
        'risk' => 'moderate', 'decides' => 'legal',
        'name' => ['Licences and papers', 'التراخيص والوثائق'], 'for' => ['Which licence or paper ends when, and what its renewal needs', 'موعد انتهاء كل ترخيص أو وثيقة وما يحتاجه التجديد'], 'form' => 'list',
        'steps' => [['compliance_review']], 'roles' => ['license_monitor'], 'words' => ['licen', 'renew', 'ترخيص', 'رخصة', 'تجديد'],
    ],
    'legal_question' => [
        'risk' => 'moderate', 'decides' => 'legal',
        'name' => ['A question of law', 'سؤال قانوني'], 'for' => ['What the rules on record say for a place and a day, for qualified review', 'ما تقوله القواعد المسجلة لمكان وتاريخ لمراجعة مختص'], 'form' => 'answer',
        'steps' => [['rule_lookup'], ['legal_risks', 'may_be_missing' => true]], 'roles' => ['legal_analyst', 'clco', 'tax_monitor', 'compliance_monitor'], 'words' => ['law', 'legal', 'rule', 'قانون', 'قاعدة', 'قانوني'],
    ],
    'search_for_the_law' => [
        'risk' => 'moderate', 'decides' => 'legal',
        'name' => ['Search for the law', 'البحث عن القانون'], 'for' => ['Official sources for a place and a topic, for somebody to review', 'مصادر رسمية لمكان وموضوع ليراجعها مختص'], 'form' => 'list',
        'steps' => [['legal_research']], 'roles' => ['legal_analyst', 'clco'], 'words' => ['official source', 'search for the law', 'مصدر رسمي', 'مصادر رسمية'],
    ],
    'tax_position' => [
        'risk' => 'moderate', 'decides' => 'legal',
        'name' => ['Position in tax', 'الموقف الضريبي'], 'for' => ['What a period means for tax by the approved rules, and what is not known', 'أثر الفترة ضريبياً وفق القواعد المعتمدة وما لا يُعرف'], 'form' => 'report',
        'steps' => [['tax_position'], ['tax_facts', 'may_be_missing' => true]], 'roles' => ['tax_monitor', 'clco'], 'words' => ['tax', 'vat', 'ضريب', 'زكاة'],
    ],
    'papers_for_a_filing' => [
        'risk' => 'moderate', 'decides' => 'legal',
        'name' => ['Papers for a filing', 'أوراق إقرار'], 'for' => ['What a period has on record for a review, as a draft', 'ما لدى الفترة من سجلات للمراجعة كمسودة'], 'form' => 'report',
        'steps' => [['filing_papers']], 'roles' => ['tax_monitor', 'clco'], 'words' => ['filing', 'return', 'إقرار'],
    ],
    'review_of_a_contract' => [
        'risk' => 'moderate', 'decides' => 'legal',
        'name' => ['Review of a contract', 'مراجعة عقد'], 'for' => ['Dates, duties and terms that need a look, for qualified review', 'التواريخ والالتزامات والبنود التي تحتاج نظراً لمراجعة مختص'], 'form' => 'report',
        'steps' => [['contract_review'], ['read_document', 'may_be_missing' => true]], 'roles' => ['contract_reviewer'], 'words' => ['contract', 'agreement', 'عقد', 'اتفاقية'],
    ],
    'draft_of_a_contract' => [
        'risk' => 'moderate', 'decides' => 'legal',
        'name' => ['Draft of a contract', 'مسودة عقد'], 'for' => ['A draft out of the approved clauses, for qualified review', 'مسودة من البنود المعتمدة لمراجعة مختص'], 'form' => 'report', 'offers' => ['contract_type'],
        'steps' => [['contract_draft']], 'roles' => ['contract_reviewer', 'clco'], 'words' => ['draft a contract', 'write a contract', 'مسودة عقد', 'صياغة عقد'],
    ],
    'rules_for_a_product' => [
        'risk' => 'moderate', 'decides' => 'legal',
        'name' => ['Rules for a product', 'قواعد منتج'], 'for' => ['What the rules on record ask of a product in a place', 'ما تطلبه القواعد المسجلة من منتج في مكان'], 'form' => 'report',
        'steps' => [['product_rules']], 'roles' => ['product_regulation_reviewer'], 'words' => ['regulation of', 'product rule', 'registration of the product', 'اشتراطات', 'تسجيل المنتج'],
    ],
    'rules_of_a_country' => [
        'risk' => 'moderate', 'decides' => 'legal',
        'name' => ['Rules of a new country', 'قواعد بلد جديد'], 'for' => ['What a new country would ask, from what is on record', 'ما يطلبه بلد جديد وفق المسجل'], 'form' => 'report', 'offers' => ['places'],
        'steps' => [['new_country_rules']], 'roles' => ['clco'], 'words' => ['new country', 'enter', 'بلد جديد', 'دولة جديدة'],
    ],

    // Operations.
    'operations_brief' => [
        'name' => ['How operations stand', 'وضع العمليات'], 'for' => ['Orders, deliveries, stock and suppliers, with what is late', 'الطلبات والتسليم والمخزون والموردون وما تأخر'], 'form' => 'report',
        'steps' => [['commerce'], ['stock_and_reorder', 'may_be_missing' => true], ['supplier_performance', 'may_be_missing' => true]], 'roles' => ['coo', 'operations_analyst'], 'words' => ['operation', 'deliver', 'عمليات', 'تسليم', 'توصيل'],
    ],
    'stock_plan' => [
        'name' => ['Plan of stock', 'خطة المخزون'], 'for' => ['What runs out when, and what to order for it', 'ما سينفد ومتى وما ينبغي طلبه'], 'form' => 'table',
        'steps' => [['stock_and_reorder', 'advises' => ['Order what this list names, in these quantities. It is worked out from sales, stock and delivery times', 'اطلب ما في هذه القائمة وبهذه الكميات. حُسبت من المبيعات والمخزون ومدد التوريد']], ['demand_forecast', 'with' => ['metric' => 'qty_ordered'], 'may_be_missing' => true]],
        'roles' => ['inventory_monitor', 'purchase_planner', 'coo', 'supply_monitor'], 'words' => ['stock', 'reorder', 'inventory', 'purchase', 'مخزون', 'إعادة الطلب', 'نفاد', 'مشتريات'],
    ],
    'demand_outlook' => [
        'name' => ['Outlook of demand', 'توقع الطلب'], 'for' => ['What is likely to be ordered, with its range', 'ما يُتوقع طلبه مع نطاقه'], 'form' => 'report',
        'steps' => [['demand_forecast', 'with' => ['metric' => 'qty_ordered']]], 'roles' => ['demand_analyst'], 'words' => ['demand', 'demand forecast', 'sales forecast', 'توقع الطلب', 'الطلب المتوقع'],
    ],
    'supplier_check' => [
        'name' => ['Check of suppliers', 'مراجعة الموردين'], 'for' => ['Which suppliers deliver late, short or dearer than before', 'أي الموردين يتأخر أو ينقص أو يرتفع سعره'], 'form' => 'report',
        'steps' => [['supplier_performance']], 'roles' => ['supply_monitor', 'supplier_monitor', 'cpo'], 'words' => ['supplier', 'vendor', 'مورد'],
    ],

    // Commerce and customers.
    'sales_review' => [
        'name' => ['Review of sales', 'مراجعة المبيعات'], 'for' => ['Orders, delivery and what sold, against the days before', 'الطلبات والتسليم وما بيع مقارنة بما سبق'], 'form' => 'report',
        'steps' => [['commerce'], ['product_analysis', 'may_be_missing' => true]], 'roles' => ['cco', 'sales_analyst'], 'words' => ['sale', 'sold', 'مبيعات', 'بيع'],
    ],
    'customer_review' => [
        'name' => ['Review of customers', 'مراجعة العملاء'], 'for' => ['Who buys, who stopped and who is new', 'من يشتري ومن توقف ومن هو جديد'], 'form' => 'report',
        'steps' => [['customer_analysis']], 'roles' => ['customer_analyst', 'cco'], 'words' => ['customer', 'client', 'عميل', 'عملاء', 'زبائن'],
    ],
    'keeping_customers' => [
        'name' => ['Keeping customers', 'الاحتفاظ بالعملاء'], 'for' => ['Who may be lost, and what was seen before others left', 'من قد نخسره وما ظهر قبل مغادرة غيره'], 'form' => 'report',
        'steps' => [['customer_analysis'], ['subscriptions', 'may_be_missing' => true]], 'roles' => ['retention_analyst'], 'words' => ['retention', 'churn', 'lost customer', 'احتفاظ', 'تسرب'],
    ],
    'subscription_review' => [
        'name' => ['Review of subscriptions', 'مراجعة الاشتراكات'], 'for' => ['What was won, renewed and lost', 'ما كُسب وما جُدد وما فُقد'], 'form' => 'report',
        'steps' => [['subscriptions']], 'roles' => ['subscription_analyst', 'retention_analyst'], 'words' => ['subscri', 'renewal rate', 'اشتراك'],
    ],

    // Marketing.
    'reputation_check' => [
        'name' => ['What is said of the brand', 'ما يقال عن العلامة'], 'for' => ['Public reviews and mentions, with their pages', 'المراجعات والإشارات العامة مع صفحاتها'], 'form' => 'report',
        'steps' => [['reputation'], ['social_channels', 'may_be_missing' => true]], 'roles' => ['cmo', 'brand_analyst', 'reputation_monitor', 'content_advisor'], 'words' => ['reputation', 'review of the brand', 'mention', 'brand', 'سمعة', 'العلامة'],
    ],
    'channels_check' => [
        'name' => ['Public social channels', 'القنوات الاجتماعية العامة'], 'for' => ['What the public pages show, and which could not be read', 'ما تظهره الصفحات العامة وما تعذر قراءته'], 'form' => 'table',
        'steps' => [['social_channels']], 'roles' => ['social_media_observer', 'cmo'], 'words' => ['social', 'channel', 'تواصل', 'قنوات'],
    ],
    'website_check' => [
        'name' => ['Look at a website', 'مراجعة موقع'], 'for' => ['What the public pages of a site say and lack', 'ما تقوله صفحات الموقع العامة وما ينقصها'], 'form' => 'report',
        'steps' => [['website_review']], 'roles' => ['website_observer', 'brand_analyst'], 'words' => ['website', 'web page', 'site', 'موقع'],
    ],

    // Products.
    'product_review' => [
        'name' => ['Review of products', 'مراجعة المنتجات'], 'for' => ['Which products carry the sales and which stand still', 'المنتجات التي تحمل المبيعات والراكدة'], 'form' => 'report',
        'steps' => [['product_analysis'], ['abc_classes', 'may_be_missing' => true]], 'roles' => ['cpo', 'product_analyst'], 'words' => ['product', 'item', 'منتج', 'أصناف'],
    ],

    // Data and artificial intelligence.
    'coverage_check' => [
        'name' => ['How far Odoo was read', 'مدى قراءة أودو'], 'for' => ['Which records are read, how fresh they are and what is not reached', 'السجلات المقروءة وحداثتها وما لا يُصل إليه'], 'form' => 'table',
        'steps' => [['odoo_coverage'], ['data_quality', 'may_be_missing' => true]], 'roles' => ['cdo', 'odoo_monitor', 'operations_analyst'], 'words' => ['odoo', 'sync', 'coverage', 'أودو', 'مزامنة'],
    ],
    'data_check' => [
        'name' => ['Check of data', 'فحص البيانات'], 'for' => ['What is missing, double or does not fit, by how much it matters', 'الناقص والمكرر وغير المتسق حسب أهميته'], 'form' => 'list',
        'steps' => [['data_quality'], ['own_figures_check', 'may_be_missing' => true]], 'roles' => ['data_quality_monitor', 'cdo'], 'words' => ['data quality', 'missing data', 'duplicate', 'جودة البيانات', 'بيانات ناقصة', 'مكرر'],
    ],
    'model_comparison' => [
        'name' => ['Comparison of models', 'مقارنة النماذج'], 'for' => ['Which approved model did which work how well, by the cases it was tried on', 'أداء كل نموذج معتمد حسب الحالات التي جُرّب عليها'], 'form' => 'table',
        'steps' => [['model_benchmark']], 'roles' => ['model_manager', 'ai_cost_monitor', 'ai_reviewer'], 'words' => ['model', 'benchmark', 'نموذج', 'نماذج'],
    ],

    // Audit.
    'figures_examined' => [
        'name' => ['Figures examined', 'فحص الأرقام'], 'for' => ['Whether figures agree with the books, and what does not', 'مطابقة الأرقام للدفاتر وما لا يتطابق'], 'form' => 'report',
        'steps' => [['financial_analysis'], ['own_figures_check', 'may_be_missing' => true], ['data_quality', 'may_be_missing' => true]], 'roles' => ['chief_auditor', 'financial_reviewer'], 'words' => ['examine', 'agree with the books', 'audit', 'تدقيق', 'مطابقة'],
    ],
    'risk_check' => [
        'risk' => 'moderate', 'decides' => 'person',
        'name' => ['Check of risks', 'فحص المخاطر'], 'for' => ['The risks on record, with who answers for each and what is late', 'المخاطر المسجلة ومن يتولاها وما تأخر'], 'form' => 'list',
        'steps' => [['legal_risks'], ['decision_analysis', 'may_be_missing' => true]], 'roles' => ['risk_reviewer', 'chief_auditor'], 'words' => ['risk', 'مخاطر', 'خطر'],
    ],
    'review_of_a_result' => [
        'name' => ['Review of a result', 'مراجعة نتيجة'], 'for' => ['A second look at finished work, by somebody who did not make it', 'نظرة ثانية على عمل منجز ممن لم يعدّه'], 'form' => 'answer',
        'steps' => [['review_work']], 'roles' => ['chief_auditor', 'financial_reviewer', 'report_reviewer', 'risk_reviewer', 'ai_reviewer', 'model_manager'], 'words' => ['review the result', 'second look', 'مراجعة نتيجة', 'نظرة ثانية'],
    ],

    // For several.
    'report_as_a_file' => [
        'name' => ['A report as a file', 'تقرير كملف'], 'for' => ['One of the reports of the platform, made as a file', 'أحد تقارير المنصة كملف'], 'form' => 'draft', 'offers' => ['format'],
        'steps' => [['report_file']], 'roles' => ['report_reviewer', 'sales_analyst', 'product_analyst'], 'words' => ['as a file', 'excel', 'spreadsheet', 'ملف', 'إكسل'],
    ],

    // Over the connectivity center. Each is one question to it, so that a plan hands on what was found and never the records.
    'campaign_check' => [
        'name' => ['Diagnosis of campaigns', 'تشخيص الحملات'], 'for' => ['What each campaign cost and what our own orders say it brought', 'كم كلّفت كل حملة وماذا تقول طلباتنا إنها جلبت'], 'form' => 'report',
        'steps' => [['campaign_diagnosis']], 'roles' => ['cmo'], 'words' => ['campaign', 'advertis', 'الحملات', 'حملة', 'الإعلانات'],
    ],
    'alternatives' => [
        'name' => ['Alternatives tried out', 'تجربة البدائل'], 'for' => ['What another budget, price or way would bring, with what speaks against it', 'ماذا تجلب ميزانية أو سعر أو طريقة أخرى، وما الذي يعارضها'], 'form' => 'report',
        'steps' => [['change_tried']], 'roles' => ['cmo', 'cfo', 'cso'], 'words' => ['alternatives', 'another budget', 'try out', 'البدائل', 'ميزانية أخرى', 'تجربة تغيير'],
    ],
    'margin_check' => [
        'name' => ['What moved the margin', 'ما الذي حرّك الهامش'], 'for' => ['Price, cost, returns and fees of what the shops sold, beside the days before', 'السعر والتكلفة والمرتجعات والرسوم لما باعته المتاجر مقارنة بما سبق'], 'form' => 'report',
        'steps' => [['margin_explained']], 'roles' => ['profitability_analyst', 'cfo', 'cco', 'cpo'], 'words' => ['why did the margin', 'margin of the shop', 'margin fell', 'هامش المتجر', 'انخفض الهامش', 'تراجع الهامش'],
    ],
    'settlement_review' => [
        'name' => ['Check of settlements', 'فحص التسويات'], 'for' => ['Whether what was paid out reached the bank whole, and what was kept back', 'هل وصل ما حُوّل إلى البنك كاملًا وما الذي اقتُطع'], 'form' => 'report',
        'steps' => [['settlement_check']], 'roles' => ['cash_flow_analyst', 'cfo', 'chief_auditor', 'financial_reviewer'], 'words' => ['settlement', 'payout', 'التسويات', 'تسوية', 'تحويلات شركة الدفع'],
    ],
    'cash_trail' => [
        'name' => ['The way of the cash', 'مسار النقد'], 'for' => ['What stands in the accounts, what is due and what is on its way', 'ما في الحسابات وما هو مستحق وما هو في الطريق'], 'form' => 'report',
        'steps' => [['cash_followed']], 'roles' => ['cash_flow_analyst', 'cfo'], 'words' => ['where is the cash', 'follow the cash', 'أين النقد', 'مسار النقد'],
    ],
    'consignment_check' => [
        'name' => ['Look at consignments', 'متابعة الشحنات'], 'for' => ['Which consignment is late, where it waits and what it cost so far', 'أي شحنة متأخرة وأين تنتظر وكم كلّفت حتى الآن'], 'form' => 'report',
        'steps' => [['consignment_followed'], ['carrier_judged', 'may_be_missing' => true]], 'roles' => ['supply_monitor', 'coo'], 'words' => ['consignment', 'shipment', 'الشحنات', 'شحنة'],
    ],
    'carrier_review' => [
        'name' => ['Judgement of carriers', 'تقييم شركات التوصيل'], 'for' => ['Time, returns, cost and the cash carriers hold for us', 'المدة والمرتجعات والتكلفة والنقد الذي تحتفظ به شركات التوصيل'], 'form' => 'report',
        'steps' => [['carrier_judged']], 'roles' => ['coo', 'supply_monitor'], 'words' => ['carrier', 'courier', 'شركات التوصيل', 'شركة التوصيل'],
    ],
    'service_check' => [
        'name' => ['Look at services and clouds', 'متابعة الخدمات والاستضافة'], 'for' => ['What ran, what failed and what it cost', 'ما الذي عمل وما الذي تعطّل وكم كلّف'], 'form' => 'report',
        'steps' => [['service_looked_at']], 'roles' => ['cdo', 'ai_cost_monitor', 'risk_reviewer'], 'words' => ['cloud', 'hosting', 'outage', 'service is down', 'الاستضافة', 'السحابة', 'تعطل الخدمة'],
    ],
    'process_check' => [
        'name' => ['Trace of a process', 'تتبّع مسار العمل'], 'for' => ['The way work really takes, where it waits and what comes back', 'الطريق الفعلي للعمل وأين ينتظر وما الذي يتكرر'], 'form' => 'report',
        'steps' => [['process_traced']], 'roles' => ['coo', 'cso'], 'words' => ['bottleneck', 'where does work wait', 'اختناق', 'أين ينتظر العمل'],
    ],
    'source_check' => [
        'name' => ['Check of the sources', 'فحص المصادر'], 'for' => ['Which connected system stopped, contradicts another or is incomplete', 'أي نظام مرتبط توقف أو ناقض غيره أو كان ناقصًا'], 'form' => 'report',
        'steps' => [['source_checked']], 'roles' => ['odoo_monitor', 'cdo', 'risk_reviewer'], 'words' => ['connected system', 'which source', 'الأنظمة المرتبطة', 'أي مصدر'],
    ],
    'figure_check' => [
        'name' => ['Check of a figure', 'التحقق من رقم'], 'for' => ['The rule, the sources and the records behind one figure', 'القاعدة والمصادر والسجلات وراء رقم واحد'], 'form' => 'report',
        'steps' => [['figure_traced']], 'roles' => ['chief_auditor'], 'words' => ['where does the figure', 'trace the figure', 'مصدر الرقم', 'تتبع الرقم'],
    ],
    'improvement_review' => [
        'name' => ['Review of improvements', 'مراجعة التحسينات'], 'for' => ['What the improvements were expected to bring and what was measured', 'ما كان منتظرًا من التحسينات وما قيس فعلًا'], 'form' => 'report',
        'steps' => [['improvement_weighed']], 'roles' => ['cso', 'chief_of_staff', 'chief_auditor'], 'words' => ['improvement', 'التحسينات', 'تحسين'],
    ],
    'promises_review' => [
        'name' => ['What contracts promised', 'ما وعدت به العقود'], 'for' => ['Verified terms beside what happened: rebates, fees, days and service', 'الشروط الموثّقة مقابل ما حدث: الخصومات والرسوم والمواعيد والخدمة'], 'form' => 'report',
        'steps' => [['promises_checked']], 'roles' => ['clco', 'cpo'], 'words' => ['what the contract promised', 'rebate', 'agreed fee', 'ما وعد به العقد', 'خصم متفق عليه'], 'decides' => 'legal',
    ],
    'loss_search' => [
        'name' => ['Search for losses', 'البحث عن المفقود'], 'for' => ['What was not billed, collected or handed over, each with its ground', 'ما لم يُفوتر أو لم يُحصَّل أو لم يُسلَّم، كلٌ بأساسه'], 'form' => 'report',
        'steps' => [['losses_sought']], 'roles' => ['chief_auditor', 'cfo'], 'words' => ['what are we losing', 'leak', 'lost money', 'ما الذي نخسره', 'أموال ناقصة', 'الأموال الناقصة'],
    ],
];
