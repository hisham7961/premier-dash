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
     * Words that name a task outright and beat any topic.
     *
     * @var array<string, list<string>>
     */
    private const EXPLICIT = [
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
        $task = $explicit ?? $topic ?? $subject ?? 'unclassified';
        $why = match (true) {
            $explicit !== null => 'the question names the task',
            $topic !== null => 'the question\'s vocabulary',
            $subject !== null => 'the record the reader is looking at',
            default => 'nothing in the question placed it',
        };

        // A topic that the subject screen agrees with is reported as both, because that is the
        // case the owner is most likely to be looking at in the execution history.
        if ($explicit === null && $topic !== null && $subject === $topic) {
            $why = 'the question\'s vocabulary and the record the reader is looking at';
        }

        $profile = AgentRegistry::forTask($task);

        // The reader's permissions decide last. A specialist they cannot reach does not answer
        // and does not refuse: the generalist takes it, under the reader's own ceiling.
        if (! $profile->permits($context)) {
            $profile = AgentRegistry::get(AgentRegistry::FALLBACK);
            $task = 'unclassified';
            $why = 'the specialist for this question needs a permission the reader does not hold';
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
     * The group the question uses most words of, or null on a tie or a blank.
     *
     * A tie is deliberately *not* broken by declaration order. "What margin did this customer
     * buy at" is honestly both profitability and customer, and picking the earlier one would
     * make the answer depend on the order of a constant. Unresolved falls to the subject, then
     * to the generalist — which is the one specialist allowed to answer anything.
     *
     * @param  array<string, list<string>>  $groups
     */
    private static function bestScored(string $text, array $groups): ?string
    {
        $scores = [];

        foreach ($groups as $key => $words) {
            $score = 0;

            foreach ($words as $word) {
                if (mb_strpos($text, self::fold($word)) !== false) {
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
                    $score += mb_strlen($word);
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

        return count($winners) === 1 ? $winners[0] : null;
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
