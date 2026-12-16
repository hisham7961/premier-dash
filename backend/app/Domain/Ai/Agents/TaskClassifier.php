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
            'ربح', 'أرباح', 'هامش', 'مربح', 'تكلفة المبيعات',
        ],
        'cash' => [
            'cash', 'collected', 'collection', 'receipts', 'paid in', 'bank balance',
            'نقد', 'محصل', 'تحصيل', 'مقبوضات', 'رصيد البنك',
        ],
        'receivables' => [
            'receivable', 'outstanding', 'overdue', 'owes', 'owed', 'ageing', 'aging', 'unpaid',
            'ذمم', 'مستحق', 'متأخر', 'أعمار الديون', 'غير مسدد',
        ],
        'invoicing' => [
            'invoice', 'invoiced', 'credit note', 'billing', 'billed',
            'فاتورة', 'فواتير', 'مفوتر', 'إشعار دائن',
        ],
        'sales' => [
            'sales', 'revenue', 'orders', 'sold', 'turnover', 'salesperson', 'discount',
            'مبيعات', 'إيراد', 'إيرادات', 'طلبات', 'مندوب', 'خصم',
        ],
        'product' => [
            'product', 'sku', 'item', 'brand', 'category',
            'منتج', 'منتجات', 'صنف', 'علامة', 'فئة',
        ],
        'customer' => [
            'customer', 'client', 'buyer', 'account', 'segment',
            'عميل', 'عملاء', 'زبون', 'شريحة',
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
    ];

    /**
     * Words that name a task outright and beat any topic.
     *
     * @var array<string, list<string>>
     */
    private const EXPLICIT = [
        'report' => [
            'report', 'export', 'pdf', 'spreadsheet', 'xlsx', 'csv', 'generate a',
            'تقرير', 'تقريرا', 'تصدير', 'ملف',
        ],
        'forecast' => [
            'forecast', 'predict', 'projection', 'expect', 'next month', 'next quarter', 'trend',
            'توقع', 'تنبؤ', 'إسقاط', 'الشهر القادم', 'الربع القادم', 'اتجاه',
        ],
        'audit' => [
            'audit', 'the books', 'verify', 'check this', 'is that right', 'are you sure',
            'double check', 'reconcile',
            'تحقق', 'تأكد', 'راجع', 'هل هذا صحيح', 'تدقيق', 'مطابقة', 'الدفاتر',
        ],
        'freshness' => [
            'up to date', 'last sync', 'synchronis', 'synchroniz', 'how fresh', 'stale',
            'محدث', 'آخر مزامنة', 'مزامنة', 'قديمة',
        ],
        'comparison' => [
            'compare', 'versus', ' vs ', 'against last', 'year on year', 'month on month',
            'قارن', 'مقارنة', 'مقابل', 'مقارنة بالعام',
        ],
        'ranking' => [
            'top ', 'best selling', 'worst', 'ranked', 'ranking', 'biggest', 'highest', 'lowest',
            'أفضل', 'أعلى', 'أقل', 'ترتيب', 'الأكثر مبيع',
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
    public function classify(
        string $question,
        ToolContext $context,
        ?AskedAbout $about = null,
        array $attachments = [],
        array $history = [],
    ): TaskClass {
        $text = mb_strtolower(trim($question));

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
                if (mb_strpos($text, mb_strtolower($word)) !== false) {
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
            $hits = 0;

            foreach ($words as $word) {
                if (mb_strpos($text, mb_strtolower($word)) !== false) {
                    $hits++;
                }
            }

            if ($hits > 0) {
                $scores[$key] = $hits;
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
