<?php

declare(strict_types=1);

namespace App\Domain\Ai\Agents;

use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Tools\ToolContext;
use App\Models\AiAttachment;

/**
 * What kind of question this is, decided here, in PHP, before anything leaves the building.
 *
 * Until V2.1 nothing classified the task at all. The one method called `classify` returned a
 * *privacy* level read from the reader's permissions, and which routing profile answered was
 * whatever the client sent — a field the controller validated as `['sometimes', 'string']`, so
 * a browser could name any profile key it liked. §17 asks for classification by task category,
 * complexity, required tools, language, context size, output structure, privacy and budget;
 * the first of those did not exist, and the brief is blunt about what does not count:
 * *"Do not confuse an ordered fallback list with intelligent task classification."*
 *
 * ## Why this is not a model call
 *
 * Classifying with a model would mean a second request per question — slower, costlier, and
 * non-deterministic in the one place in the pipeline that decides which tools and which privacy
 * ceiling the *first* request runs under. A model that misclassifies a tax question as an
 * overview hands it a profile with a different ceiling. So this reads the words, in both
 * languages, and `TaskClassifierTest` pins every rule with the sentences a person would
 * actually type. It is a router, not a judge: when the signals do not agree it says
 * `unclassified` and the Executive generalist answers, which is what used to happen to every
 * question.
 *
 * ## The order the signals are read in, and why
 *
 * 1. **The screen the reader is on**, when it names a record. Someone who opens a product and
 *    asks "how is this doing" means that product; the words alone cannot tell you. A subject is
 *    the strongest signal there is, because the application resolved it rather than inferring
 *    it — but it is not the *only* signal, so a tax question asked from a product page is still
 *    a tax question. Hence: subject first, then an explicit task word that overrides it.
 * 2. **The explicit ask.** "Report", "forecast", "check this", "is that right" name a task
 *    outright, in either language, and they beat a topic word.
 * 3. **The topic.** Margin, stock, supplier, VAT and so on, scored by how many of each
 *    vocabulary the question uses, so one stray word does not swing it.
 * 4. **What the reader may reach.** A specialist whose permissions the reader does not hold
 *    never answers; the task falls back rather than producing a refusal the reader cannot act
 *    on. This is the step that makes classification safe to run before authorisation: it
 *    cannot route someone to a specialist they are not allowed.
 */
final class TaskClassifier
{
    /**
     * Topic vocabularies, scored by how many words of each the question uses.
     *
     * Deliberately plain words in both languages rather than stems or a tokeniser. Arabic
     * attaches its articles and conjunctions to the word, so `mb_stripos` on a bare noun
     * matches "الأرباح" inside "والأرباح" the way a whole-word match would not — which is why
     * these are substrings and why the English entries are long enough not to collide (`cost`
     * would match "costume"; `cost of sales` and `تكلفة` do not collide with anything here).
     *
     * @var array<string, list<string>>
     */
    private const TOPICS = [
        'profitability' => [
            'profit', 'margin', 'gross', 'net income', 'cost of sales', 'profitable',
            'ربح', 'أرباح', 'هامش', 'مربح', 'تكلفة المبيعات', 'التكلفة',
        ],
        'cash' => [
            // `payment` was in no vocabulary at all, in either language, so "what was the average
            // payment we received last month" and "كم عدد الدفعات المستلمة؟" were both unplaced.
            'cash', 'collected', 'collection', 'receipts', 'paid in', 'bank balance',
            'payment', 'payments',
            'نقد', 'محصل', 'تحصيل', 'مقبوضات', 'رصيد البنك', 'دفعة', 'دفعات', 'مدفوعات',
        ],
        'receivables' => [
            'receivable', 'outstanding', 'overdue', 'owes', 'owed', 'ageing', 'aging', 'unpaid',
            'ذمم', 'مستحق', 'متأخر', 'أعمار الديون', 'غير مسدد',
        ],
        'invoicing' => [
            'invoice', 'invoiced', 'credit note', 'billing', 'billed',
            // `فوتر` is the stem, and it is here because `فاتورة` and `مفوتر` between them miss
            // the verb: "كم فوترنا؟" and "المبيعات المفوترة" are both ordinary ways to ask, and
            // both were unclassified.
            'فاتورة', 'فواتير', 'فوتر', 'إشعار دائن',
        ],
        'sales' => [
            // `sell` rather than only `sold`, because "what did we sell last month" is the more
            // natural question of the two and matched nothing; it covers "selling" and "sells"
            // too. `selling price` is listed separately so a question about price outscores the
            // bare verb inside it.
            // `order` rather than `orders`, for the same reason `sell` is here rather than only
            // `sold`: "how many units were ordered last month" matched nothing, and the stem
            // covers order, orders, ordered and ordering at once. `deliver` and `return` are
            // here because delivery status and returns are attributes of an order in this
            // application — `delivery_rate`, `returned_qty` and `return_rate` are all sales
            // metrics — and a question about either matched no vocabulary at all.
            'sales', 'revenue', 'order', 'sold', 'sell', 'selling price', 'turnover',
            'deliver', 'return', 'salesperson', 'discount',
            // `الطلب` beside `طلبات`: Arabic asks about the average value of *the order*,
            // singular, and the plural does not contain it.
            // `بيع` is the verbal noun and covers البيع, نبيع and بيعت; `بعنا` is the past
            // tense, which drops the ي and so is not covered by it. "كم وحدة بعنا؟" is an
            // ordinary way to ask and matched nothing.
            'مبيعات', 'إيراد', 'إيرادات', 'طلبات', 'الطلب', 'بيع', 'بعنا', 'مندوب', 'خصم',
        ],
        'product' => [
            'product', 'sku', 'item', 'brand', 'category',
            'منتج', 'منتجات', 'صنف', 'علامة', 'فئة',
        ],
        'customer' => [
            'customer', 'client', 'buyer', 'account', 'segment',
            // `كل عميل` and `لكل عميل` because مشتريات means both "purchases" and, of a
            // customer, "what they bought from us". "ما إجمالي مشتريات كل عميل؟" was read as a
            // procurement question; the phrase "each customer" is what settles it.
            'عميل', 'عملاء', 'زبون', 'شريحة', 'كل عميل', 'لكل عميل',
        ],
        'inventory' => [
            'stock', 'inventory', 'on hand', 'warehouse', 'running out', 'expiry', 'valuation',
            'مخزون', 'المخزن', 'مستودع', 'نفاد', 'انتهاء الصلاحية', 'تقييم المخزون',
        ],
        'purchasing' => [
            'supplier', 'vendor', 'purchase', 'purchasing', 'procurement',
            'مورد', 'موردين', 'شراء', 'مشتريات', 'توريد',
        ],
        'tax' => [
            'tax', 'vat', 'zakat', 'taxable', 'tax return',
            'ضريبة', 'ضرائب', 'القيمة المضافة', 'خاضع للضريبة', 'إقرار ضريبي',
        ],
        'statistics' => [
            'distribution', 'share of', 'concentration', 'spread', 'average per', 'median',
            'توزيع', 'حصة', 'تركز', 'الوسيط', 'متوسط لكل',
        ],
        /*
         * V3 §41's Expense Analysis specialist. A topic rather than an explicit ask, because
         * "why are operating expenses higher this month" names no task — it names a figure and
         * asks which parts of it moved, which is what the specialist is for. `التكلفة` stays
         * with profitability: cost of sales and operating expenses are different questions and
         * the second is not a kind of the first.
         */
        'expense' => [
            'expense', 'expenses', 'operating cost', 'opex', 'overhead', 'spend on', 'spending',
            'مصروف', 'مصاريف', 'المصروفات', 'نفقات', 'النفقات', 'الإنفاق', 'الانفاق',
        ],
    ];

    /**
     * Vocabulary entries whose length misrepresents how specific they are.
     *
     * Weight is otherwise the phrase's length, which is a good proxy — an entry is longer
     * precisely when another word has narrowed it. It fails for the handful of words that name
     * a whole domain in three or four characters. "What tax do we owe on last month's sales?"
     * scored `tax` at three against `sales` at five and went to the Sales specialist, though
     * `tax` is by far the more particular of the two and the question has a specialist of its
     * own. The same held for `vat`, `sku` and `opex`.
     *
     * Only entries that name a domain outright are listed. A generic noun is never given a
     * weight here to make it win an argument; if one needs that, the vocabulary is wrong.
     *
     * @var array<string, int>
     */
    private const WEIGHTS = [
        'tax' => 8,
        'vat' => 8,
        'zakat' => 8,
        'sku' => 8,
        'opex' => 8,
    ];

    /**
     * Phrases that mention a domain without asking about it.
     *
     * "What did we invoice last month, before tax?" is an invoicing question. So is "and what
     * did we invoice including tax?". In both, the tax words qualify how the figure is to be
     * stated — before it, including it — rather than naming what is being asked. Giving `tax`
     * a weight that beat a generic noun also made it beat `invoice`, which is the wrong reading
     * of both, and tuning the weight down until those two cases passed would have been fitting a
     * constant to a test rather than naming the difference.
     *
     * A phrase listed here is removed from the question before any vocabulary is scored, so the
     * words inside it count for nothing. `taxable` and `tax return` are untouched, because they
     * do name the subject.
     *
     * @var list<string>
     */
    private const QUALIFIERS = [
        'before tax', 'including tax', 'excluding tax', 'net of tax', 'after tax',
        'قبل الضريبة', 'شامل الضريبة', 'شاملة الضريبة', 'بدون ضريبة', 'بعد الضريبة',
    ];

    /**
     * Words that name a task outright and beat any topic.
     *
     * @var array<string, list<string>>
     */
    private const EXPLICIT = [
        /*
         * V4 §27's ten legal question kinds come FIRST, ahead of everything, and the ordering is
         * the whole mechanism — `firstMatch()` returns the first group with any match, in
         * declaration order.
         *
         * Each of the ten would otherwise be taken by a word that is in the sentence but is not
         * what the sentence is about. "What corrective action should we take on the overdue VAT
         * return?" reaches `decisions` on "what should we"; "prepare the file for our accountant"
         * reaches `report` on "prepare"/"file"; "are we compliant?" reaches `audit` on nothing at
         * all and falls to the generalist. In each case the answer would come from a specialist
         * with no legal tool in its subset, which is the quiet version of the failure: not a
         * refusal, but a confident answer from the wrong engine.
         *
         * Every group is narrow on purpose. A legal word that also lives in ordinary finance
         * vocabulary — "liability", "due", "filing" on its own — is NOT here, because taking an
         * existing finance question away from the CFO or the Tax specialist would be a regression
         * dressed as a feature. `legal_tax_due` is the tightest of the ten for exactly that
         * reason: it matches the statutory framing ("tax obligation", "statutory tax") and leaves
         * "how much tax did we collect" where it has always gone.
         *
         * A reader who lacks `legal.view` still classifies to one of these keys and then falls
         * back at the permission step in `classify()`, with task `unclassified` and the
         * generalist answering — which is the existing behaviour for every specialist and means a
         * reader without legal access is never shown that legal tooling exists.
         */
        'legal_contract' => [
            'review this contract', 'review the contract', 'contract review', 'check this contract',
            'review this agreement', 'clauses in this contract', 'contract clause',
            'draft a contract', 'draft the contract', 'draft an agreement', 'draft a lease', 'write a contract',
            'write the contract', 'prepare a contract', 'prepare the contract', 'contract draft', 'draft of the contract',
            'draft of a contract',
            'مراجعة العقد', 'راجع هذا العقد', 'راجع العقد', 'بنود العقد', 'مراجعة هذه الاتفاقية',
            'مسودة عقد', 'مسودة العقد', 'مسودة للعقد', 'صياغة عقد', 'صياغة العقد', 'اكتب عقد', 'اكتب العقد', 'جهز عقد',
            'إعداد عقد', 'صياغة اتفاقية', 'مسودة اتفاقية',
        ],
        'legal_expansion' => [
            'open a company in', 'open an entity in', 'set up a company in', 'incorporate in',
            'incorporation', 'expand into', 'expanding into', 'establish in', 'new market',
            // Not a bare 'branch in': *which law applies to a branch in Dubai* is a question
            // about the law, and the expansion advisor has nothing to say about it.
            'what do we need to open', 'open a branch in', 'set up a branch in',
            'فتح شركة في', 'تأسيس شركة', 'التأسيس في', 'التوسع إلى', 'التوسع في سوق',
            'سوق جديد', 'فتح فرع في', 'ماذا نحتاج لفتح',
        ],
        'legal_workpapers' => [
            'for our accountant', 'for the accountant', 'for our lawyer', 'for the lawyer',
            'for our auditor', 'advisor pack', 'workpaper', 'work paper', 'audit file',
            'file for the accountant', 'pack for the accountant',
            'لمحاسبنا', 'للمحاسب', 'لمحامينا', 'للمحامي', 'لمدققنا', 'ملف المحاسب',
            'ملف المراجعة', 'حزمة المستشار',
        ],
        'legal_documents' => [
            'documents are missing', 'missing documents', 'documents do we need',
            'which documents', 'what documents', 'missing licence', 'missing license',
            'missing certificate', 'expired licence', 'expired license',
            'المستندات الناقصة', 'مستندات ناقصة', 'ما المستندات', 'أي مستندات',
            'رخصة منتهية', 'شهادة ناقصة', 'الرخصة المنتهية',
        ],
        'legal_remediation' => [
            'corrective action', 'corrective actions', 'how do we fix', 'how do we become compliant',
            'what do we need to do to comply', 'remediate', 'remediation', 'put it right',
            'إجراء تصحيحي', 'إجراءات تصحيحية', 'الإجراء التصحيحي', 'الإجراءات التصحيحية',
            'كيف نصحح', 'كيف نمتثل', 'ماذا نفعل لنمتثل',
            'معالجة المخالفة',
        ],
        /*
         * Before `legal_obligations`, because *what tax obligation do we have* is a question
         * about statutory tax and the obligations list would take it on the word "obligation".
         * Both reach the same profile, so what this ordering decides is which of the ten the
         * execution history records — and a reader auditing why the tax reading ran is owed the
         * right one.
         */
        'legal_tax_due' => [
            'tax obligation', 'tax obligations', 'statutory tax', 'statutory liability',
            'tax we owe the authority', 'taxes we owe', 'tax registration threshold',
            'الالتزام الضريبي', 'الالتزامات الضريبية', 'الضريبة النظامية', 'الضرائب المستحقة علينا',
            'حد التسجيل الضريبي',
        ],
        'legal_obligations' => [
            'obligation', 'obligations', 'overdue filing', 'filings are due', 'filing due',
            'statutory deadline', 'compliance deadline', 'legal deadline', 'returns are due',
            'what is overdue', 'what do we owe the authority',
            'التزام قانوني', 'الالتزامات', 'التزاماتنا', 'موعد قانوني', 'المواعيد القانونية',
            'إقرارات مستحقة', 'الإقرارات المتأخرة', 'ما المتأخر',
        ],
        'legal_risk' => [
            'legal risk', 'legal risks', 'legal exposure', 'penalty exposure', 'legal case',
            'legal cases', 'litigation', 'our legal risk',
            'مخاطر قانونية', 'المخاطر القانونية', 'التعرض القانوني', 'تعرض الغرامات',
            'قضية قانونية', 'القضايا القانونية', 'تقاض',
        ],
        'legal_law' => [
            'which law applies', 'what law applies', 'applicable law', 'applicable laws',
            'which regulation', 'what regulation', 'legal basis for', 'under which article',
            'أي قانون ينطبق', 'ما القانون المطبق', 'القوانين المطبقة', 'القانون الواجب التطبيق',
            'أي لائحة', 'الأساس القانوني',
        ],
        'legal_standing' => [
            'legal standing', 'legal position', 'are we compliant', 'are we in good standing',
            'compliance status', 'our compliance', 'compliant with', 'regulatory standing',
            'legally in order', 'legal status of',
            'الموقف القانوني', 'الوضع القانوني', 'هل نحن ممتثلون', 'حالة الامتثال', 'امتثالنا',
            'سلامة الوضع النظامي', 'الوضع النظامي',
        ],
        // What names the strategic center, after every question of law: a word like "competitor" would otherwise
        // be read as a comparison of our own figures.
        ...StrategyTasks::WORDS,
        /*
         * V3 §41's five named questions come first, ahead of `report`, `forecast` and
         * `comparison`, because each of them would otherwise be caught by a word that is in the
         * sentence but is not what the sentence is about. §41's own examples are the proof:
         * *"Generate a cash flow forecast for the next 90 days"* matches `generate a` and
         * `forecast` before it reaches anything about cash, and *"Compare the recurring revenue
         * of my SaaS companies"* matches `compare` and would be answered by the generalist, which
         * cannot reach the subscription engine at all. A question about recurring revenue is a
         * subscription question whether or not it says compare.
         */
        'cash_planning' => [
            'cash flow forecast', 'cash flow for the next', 'cash flow over the next',
            'cash flow statement', 'runway', 'run out of cash', 'running out of cash',
            'enough cash', 'cash shortfall', 'short of cash', 'cash position over',
            // A plan is what this specialist produces, so the word reaches it however the
            // sentence is built around it. Without these, "what does the cash plan look like"
            // was read as the CFO's general cash topic, which has no plan to show.
            'cash plan', 'plan cash', 'plan of cash', 'cash in the bank',
            'التدفق النقدي', 'نفاد النقد', 'عجز نقدي', 'السيولة القادمة', 'يكفي النقد',
            'خطة النقد', 'خطة التدفق', 'الخطة النقدية',
        ],
        'scenario' => [
            'what happens if', 'what happens to', 'what if', 'simulate', 'scenario',
            'ماذا لو', 'محاكاة', 'سيناريو',
        ],
        'reorder' => [
            'reorder', 're-order', 'should i order', 'should we order', 'restock', 'replenish',
            'how much should i buy', 'how much to order', 'what to order',
            'إعادة الطلب', 'اعادة الطلب', 'نعيد الطلب', 'كم نطلب', 'تجديد المخزون',
        ],
        'concentration' => [
            'abc analysis', 'abc classification', 'pareto', '% of revenue', 'per cent of revenue',
            'account for most', 'how concentrated', 'what share of', 'how dependent',
            'تحليل abc', 'باريتو', 'ما حصة', 'مدى التركز', 'نسبة من الإيراد',
        ],
        /*
         * Before `comparison`, after nothing. §41's first example is a comparison *of* recurring
         * revenue, and the subscription specialist compares it perfectly well — with the coverage
         * caveat the generalist would not know to give.
         */
        'subscription' => [
            'subscription', 'subscriptions', 'recurring revenue', ' mrr', ' arr', 'churn',
            'renewal', 'renewals', 'net revenue retention', 'cohort',
            'اشتراك', 'الاشتراكات', 'الإيراد المتكرر', 'الايراد المتكرر', 'تجديد العقد',
            'التسرب', 'معدل الاحتفاظ',
            // Arabic puts the qualifier between the two words, so a phrase matched as a
            // substring has to carry it: `الإيراد الشهري المتكرر` does not contain
            // `الإيراد المتكرر`.
            'الإيراد الشهري المتكرر', 'الإيراد السنوي المتكرر',
            'الايراد الشهري المتكرر', 'الايراد السنوي المتكرر',
        ],
        /*
         * After `reorder`, so "should I order" is sized by the reorder engine rather than
         * answered as a general recommendation.
         */
        'decisions' => [
            'what should i do', 'what should we do', 'what do you recommend', 'your recommendation',
            'what needs my attention', 'what should i look at', 'what should i worry about',
            'ماذا أفعل', 'ماذا افعل', 'ما توصيتك', 'ما الخطوة التالية', 'ما الذي يحتاج انتباهي',
        ],
        'report' => [
            'report', 'export', 'pdf', 'spreadsheet', 'xlsx', 'csv', 'generate a',
            'تقرير', 'تقريرا', 'تصدير', 'ملف',
        ],
        'forecast' => [
            'forecast', 'predict', 'projection', 'project ', 'expect', 'next month',
            'next quarter', 'trend',
            'توقع', 'تنبؤ', 'إسقاط', 'الشهر القادم', 'الربع القادم', 'اتجاه',
        ],
        'audit' => [
            'audit', 'the books', 'verify', 'check this', 'is that right', 'are you sure',
            'double check', 'reconcile',
            'تحقق', 'تأكد', 'راجع', 'هل هذا صحيح', 'تدقيق', 'مطابقة', 'الدفاتر',
        ],
        'freshness' => [
            'up to date', 'last sync', 'synchronis', 'synchroniz', 'how fresh', 'stale',
            'محدث', 'حداثة', 'آخر مزامنة', 'مزامنة', 'قديمة',
        ],
        /*
         * V3 §30's question, which is not §30's other question. *"Check whether the sales data
         * imported from Odoo is complete"* — §41's eighth example — read as an ordinary sales
         * question before this existed, and would have been answered with a revenue figure. It
         * is a separate task from `freshness` because the answers differ: a mirror written an
         * hour ago can still be missing a year of product costs, and the Data Quality specialist
         * answers both with a different tool for each.
         */
        'completeness' => [
            'data imported', 'imported from', 'is complete', 'are complete', 'data quality',
            'missing data', 'data missing', 'trust the data', 'data is correct', 'anything missing',
            // Not a bare `مكتملة`: the corpus asks about "the last three completed months", and a
            // question about a period is not a question about the data in it.
            'اكتمال البيانات', 'البيانات مكتملة', 'هل البيانات', 'المستوردة من', 'جودة البيانات',
            'بيانات ناقصة', 'بيانات مفقودة', 'نثق بالبيانات',
        ],
        'comparison' => [
            'compare', 'versus', ' vs ', 'against last', 'year on year', 'month on month',
            // Plain English for a comparison that never says the word. The corpus found
            // "Did we write more orders last month than the month before?" reading as a flat
            // sales question, which is the one thing it is not.
            'than the month before', 'than the previous', 'than last month', 'than last year',
            'قارن', 'مقارنة', 'مقابل', 'مقارنة بالعام', 'عن الشهر الماضي', 'عن الشهر السابق',
        ],
        'ranking' => [
            'top ', 'best selling', 'worst', 'ranked', 'ranking', 'biggest', 'highest', 'lowest',
            // `أعلى` not bare `أفضل`, to match what English does here. The English list has no
            // bare "best" — only the phrase "best selling" — so "Which products sold best?"
            // falls through to the product specialist, which knows about products. Arabic had
            // bare `أفضل`, so "ما أفضل المنتجات مبيعاً؟" — the most natural way to ask it —
            // was caught by this list instead and answered by the generic ranking specialist.
            // Two languages, one question, two specialists. `الأكثر مبيع` still catches the
            // Arabic for "best selling" as a phrase, exactly as English does.
            'أعلى', 'أقل', 'ترتيب', 'الأكثر مبيع',
        ],
    ];

    /**
     * Which task a subject screen implies, where the words add nothing.
     *
     * @var array<string, string>
     */
    private const SUBJECTS = [
        AskedAbout::PRODUCT => 'product',
        AskedAbout::CUSTOMER => 'customer',
        AskedAbout::SUPPLIER => 'purchasing',
        AskedAbout::ORDER => 'sales',
        AskedAbout::INVOICE => 'invoicing',
        AskedAbout::REPORT => 'report',
        AskedAbout::DASHBOARD => 'overview',
        AskedAbout::METRIC => 'overview',
        AskedAbout::LEGAL_ENTITY => 'legal_standing',
        AskedAbout::AGREEMENT => 'legal_contract',
        AskedAbout::STRATEGY_COMPANY => StrategyTasks::OVERVIEW,
    ];

    /**
     * @param  list<AiAttachment>  $attachments
     * @param  list<array<string, mixed>>  $history
     */
    /**
     * One spelling of a question, so vocabulary can be matched against it.
     *
     * Lower-cased for Latin, and for Arabic: tashkeel and tatweel removed, the four alef forms
     * folded to one, ى folded to ي and ة to ه. Arabic is written both with and without short
     * vowels and with the hamza left off, and the same word is the same word either way. The
     * evaluation corpus found this: "كيف يقارَن الشهر الماضي بالشهر الذي سبقه؟" carries a
     * fatha on the ر of يقارَن, and a plain substring search for قارن missed it, so a question
     * whose first word is "compare" was left unplaced.
     *
     * Applied to both sides of every comparison, so folding can only join spellings of one
     * word — it never makes two different words match.
     */
    private static function fold(string $text): string
    {
        $folded = preg_replace(
            ['/[\x{064B}-\x{0652}\x{0670}\x{0640}\x{06D6}-\x{06ED}]/u', '/[\x{0622}\x{0623}\x{0625}]/u', '/\x{0649}/u', '/\x{0629}/u'],
            ['', "\u{0627}", "\u{064A}", "\u{0647}"],
            trim($text),
        );

        return mb_strtolower($folded ?? trim($text));
    }

    public function classify(
        string $question,
        ToolContext $context,
        ?AskedAbout $about = null,
        array $attachments = [],
        array $history = [],
    ): TaskClass {
        $text = self::fold($question);

        $explicit = self::firstMatch($text, self::EXPLICIT);
        $topic = self::bestScored($text, self::TOPICS);
        $subject = $about?->kind !== null ? (self::SUBJECTS[$about->kind] ?? null) : null;

        // An explicit task word wins: "give me a tax report" is a report, and "check last
        // month's margin" is an audit, whatever topic vocabulary sits beside it.
        $task = $about?->task ?? $explicit ?? $topic ?? $subject ?? 'unclassified';
        $why = match (true) {
            // A review asks each executive for their own step, whatever words it is asked in.
            $about?->task !== null => 'the step of a review this was asked for',
            $explicit !== null => 'the question names the task',
            $topic !== null => 'the question\'s vocabulary',
            $subject !== null => 'the record the reader is looking at',
            default => 'nothing in the question placed it',
        };

        // A topic that the subject screen agrees with is reported as both, because that is the
        // case the owner is most likely to be looking at in the execution history.
        if ($about?->task === null && $explicit === null && $topic !== null && $subject === $topic) {
            $why = 'the question\'s vocabulary and the record the reader is looking at';
        }

        $profile = AgentRegistry::forTask($task);

        // A contract is opened by one specialist alone. A question put beside one goes there whatever words
        // it is asked in: "is the payment term usual" is about that paper, and not about this month's cash.
        if ($about?->task === null && $about?->kind === AskedAbout::AGREEMENT && $profile->key !== AgentRegistry::LEGAL) {
            $profile = AgentRegistry::get(AgentRegistry::LEGAL);
            $task = self::SUBJECTS[AskedAbout::AGREEMENT];
            $why = 'the contract the reader is looking at, which no other specialist opens';
        }

        // In the workspace of a company every question is about that company, and only the one on strategy reads
        // its center. A question of law still goes to whoever may state what the law says.
        if ($about?->task === null && $about?->kind === AskedAbout::STRATEGY_COMPANY && ! in_array($profile->key, [AgentRegistry::LEGAL, AgentRegistry::STRATEGY], true)) {
            $profile = AgentRegistry::get(AgentRegistry::STRATEGY);
            $task = StrategyTasks::OVERVIEW;
            $why = 'the strategic center of the company the reader is looking at';
        }

        // The reader's permissions decide last. A specialist they cannot reach does not answer
        // and does not refuse: the generalist takes it, under the reader's own ceiling.
        if (! $profile->permits($context)) {
            $profile = AgentRegistry::get(AgentRegistry::FALLBACK);
            $task = 'unclassified';
            $why = 'the specialist for this question needs a permission the reader does not hold';
        }

        // With no company in scope there are no books, and one specialist alone reads anything else. A step
        // of a review keeps its own: what it cannot read is not somebody else's to put into words.
        if ($about?->task === null && ! in_array($profile->key, [AgentRegistry::LEGAL, AgentRegistry::STRATEGY], true)
            && $context->holdsLegalRecordsOnly() && AgentRegistry::get(AgentRegistry::LEGAL)->permits($context)) {
            $profile = AgentRegistry::get(AgentRegistry::LEGAL);
            $task = 'legal_standing';
            $why = 'no company from Odoo is in scope, and this specialist reads the records of a legal entity';
        } elseif ($about?->task === null && $profile->key === AgentRegistry::FALLBACK
            && $context->holdsLegalRecordsOnly() && AgentRegistry::get(AgentRegistry::STRATEGY)->permits($context)) {
            $profile = AgentRegistry::get(AgentRegistry::STRATEGY);
            $task = StrategyTasks::OVERVIEW;
            $why = 'no company from Odoo is in scope, and this specialist reads the strategic center of a company';
        }

        return new TaskClass(
            task: $task,
            agent: $profile,
            why: $why,
            complexity: self::complexity($text, $history, $attachments),
            language: self::language($question, $context),
            hasAttachments: $attachments !== [],
            historyTurns: count($history),
        );
    }

    /**
     * @param  array<string, list<string>>  $groups
     * @return string|null the first group with any match, in declaration order
     */
    private static function firstMatch(string $text, array $groups): ?string
    {
        foreach ($groups as $key => $words) {
            foreach ($words as $word) {
                if (mb_strpos($text, self::fold($word)) !== false) {
                    return $key;
                }
            }
        }

        return null;
    }

    /**
     * Whether the text lying between two equally-weighted topics joins them rather than
     * subordinating one to the other.
     *
     * English joiners are words with spaces around them and can sit anywhere in the segment.
     * Arabic writes its conjunction attached to the word that follows, so there is nothing to
     * find by searching for a word: `و` is also the first letter of ordinary words — `وحدة`
     * (unit), `وقت` (time) — and treating any waw as a conjunction reads those as one. Telling
     * them apart in general needs a lexicon. It is not needed in general: the conjunction that
     * matters is the one immediately before the second topic, so the waw is required at the end
     * of the segment, optionally carrying the definite article it attaches to. "النقد والربح"
     * leaves "نقد وال" and conjoins; a waw-initial word earlier in the segment does not.
     */
    private static function conjoins(string $between): bool
    {
        foreach ([' and ', ' plus ', ' alongside ', ' together with '] as $joiner) {
            if (mb_strpos($between, $joiner) !== false) {
                return true;
            }
        }

        return (bool) preg_match('/(^|\s)و(ال)?$/u', $between);
    }

    /**
     * The group the question uses most words of, or null when nothing matches.
     *
     * A tie is broken by where the words sit in the question, not by declaration order. The
     * original rule refused a tie outright, on the ground that preferring the earlier *constant*
     * would make the answer depend on the order of an array — which was right about constants
     * and wrong about questions. Both languages name the thing being asked about before the
     * dimension it is broken down by: "Rank the products by revenue", "كم عدد العملاء لكل علامة
     * تجارية". A person reads the first as a product question and the second as a customer one,
     * and `unclassified` is the one reading of either that nobody would defend. So a tie now goes
     * to whichever vocabulary the question reaches first, which is a fact about the sentence
     * rather than about this file.
     *
     * Two phrases can still tie at the same position, when one contains the other
     * (`cost of sales` and `sales` both begin at the same character). Weight settles those, as
     * it did before.
     *
     * @param  array<string, list<string>>  $groups
     */
    private static function bestScored(string $text, array $groups): ?string
    {
        $scores = [];
        $earliest = [];

        foreach (self::QUALIFIERS as $qualifier) {
            $text = str_replace(self::fold($qualifier), ' ', $text);
        }

        foreach ($groups as $key => $words) {
            $score = 0;

            foreach ($words as $word) {
                $at = mb_strpos($text, self::fold($word));

                if ($at !== false) {
                    $earliest[$key] = min($earliest[$key] ?? $at, $at);
                    /*
                     * Weighted by how specific the phrase is, which is approximated by how long
                     * it is.
                     *
                     * Counting hits alone made a precise phrase tie with a generic noun that
                     * happens to sit inside it. "What was the cost of sales?" scored one for
                     * `cost of sales` and one for `sales`, tied, and came out unclassified — the
                     * one reading of that sentence nobody would defend. The Arabic pair
                     * `تكلفة المبيعات` and `مبيعات` did the same, and
                     * "كم بلغت المبيعات المفوترة شاملة الضريبة؟" tied three ways at once.
                     *
                     * Length is a crude measure of specificity and it is the right crudeness
                     * here: a vocabulary entry is longer precisely when it has been narrowed by
                     * another word. It does not stop several generic words from outweighing one
                     * precise phrase, and that is intended — a sentence carrying `sales`,
                     * `revenue` and `orders` really is a sales question.
                     */
                    $score += self::WEIGHTS[$word] ?? mb_strlen($word);
                }
            }

            if ($score > 0) {
                $scores[$key] = $score;
            }
        }

        if ($scores === []) {
            return null;
        }

        $best = max($scores);
        $winners = array_keys($scores, $best, true);

        if (count($winners) === 1) {
            return $winners[0];
        }

        // Tied on weight. Two readings are possible and the sentence says which.
        //
        // "Rank the products by revenue" subordinates one topic to the other: the products are
        // the subject and the revenue is the dimension they are ranked by. "Show me stock and
        // last month's sales side by side" conjoins them: it is honestly two questions, and the
        // generalist — which can call both sets of tools — is the right reader. The difference
        // is the word between them, `by` against `and`, so that is what is tested. Without this
        // the positional rule would hand a genuine two-topic question to whichever topic
        // happened to be named first, which is the artefact the rule exists to remove.
        $positions = array_map(static fn (string $k): int => $earliest[$k], $winners);
        sort($positions);

        // Each consecutive pair, not the whole span: with three tied topics an `and` between the
        // second and third would otherwise be read as joining the first to the third.
        for ($i = 1; $i < count($positions); $i++) {
            $between = mb_substr($text, $positions[$i - 1], $positions[$i] - $positions[$i - 1]);

            if (self::conjoins($between)) {
                return null;
            }
        }

        // `usort` is not used here because it is not stable across equal keys in every PHP
        // build, and two vocabularies can legitimately begin at the same character.
        $first = min($positions);
        $atFirst = array_values(array_filter($winners, static fn (string $k): bool => $earliest[$k] === $first));

        return count($atFirst) === 1 ? $atFirst[0] : null;
    }

    /**
     * How much work the answer is likely to be, for the router's model choice.
     *
     * Three bands, from things that are actually knowable before the answer exists: how long
     * the question is, how much conversation it carries, and whether a file has to be read.
     * Not a guess at difficulty — a measure of context size, which is what §17 asks to classify
     * on.
     *
     * @param  list<array<string, mixed>>  $history
     * @param  list<AiAttachment>  $attachments
     * @return TaskClass::COMPLEXITY_*
     */
    private static function complexity(string $text, array $history, array $attachments): string
    {
        $weight = (int) ceil(mb_strlen($text) / 120) + count($history) + (count($attachments) * 3);

        return match (true) {
            $weight >= 8 => TaskClass::COMPLEX,
            $weight >= 3 => TaskClass::STANDARD,
            default => TaskClass::SIMPLE,
        };
    }

    /**
     * The language to answer in, read from the question rather than from the interface.
     *
     * The reader's locale says which interface they opened, not which language they typed in,
     * and the owner moves between the two mid-conversation. Arabic script is unambiguous, so a
     * question containing any is answered in Arabic; anything else follows the interface.
     */
    private static function language(string $question, ToolContext $context): string
    {
        return preg_match('/\p{Arabic}/u', $question) === 1 ? 'ar' : ($context->isArabic() ? 'ar' : 'en');
    }
}
