<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

/**
 * A deterministic stand-in for a model, for development, demos and the test suite.
 *
 * The brief allows this and fences it in the same sentence: *"Demo mode may use explicitly
 * labeled deterministic mock AI responses. Never silently substitute mock answers in
 * production."* Both halves are built in here.
 *
 * **It is labelled.** Every answer begins with a marker, in both languages, that says it was
 * not produced by a model. A screen cannot show one of these as a real answer by forgetting to
 * check a flag, because the label is in the text.
 *
 * **It cannot be substituted silently.** It is reached only by routing to a provider whose kind
 * is `mock` — a provider somebody added, approved and enabled. There is no fallback path from
 * a failed real model to this one, which is the substitution the brief is warning about.
 *
 * And it invents no figures. Asked something it has no fixture for, it says so. A mock that
 * makes up plausible revenue is worse than no mock at all: the number looks right, reads right,
 * and is nothing.
 */
final class MockChat implements ChatClient
{
    public const LABEL_EN = '[Mock answer — no model was called.]';

    public const LABEL_AR = '[جواب تجريبي — لم يُستدعَ أي نموذج.]';

    /** @var array<string, string> Keyed by a phrase in the question. */
    private array $fixtures;

    /** @param array<string, string> $fixtures */
    public function __construct(array $fixtures = [])
    {
        $this->fixtures = $fixtures;
    }

    /**
     * The demo-mode answer set: what the assistant says when no model is reachable.
     *
     * Every one of these describes **where a figure would come from** and contains no figure.
     * That is the whole point. A mock that answers "revenue was 412,556.230 KWD" produces a
     * sentence indistinguishable from a real answer the moment it is copied out of the screen
     * it was labelled on, and the brief's line — *"Never silently replace real data with demo
     * data"* — is not a labelling requirement, it is a content one. So these say what the
     * question needs and that demo mode cannot supply it.
     *
     * They are also deliberately useful: each one names the metric, the tool and the filter
     * that a configured system would use, so a demo shows the shape of the product rather than
     * a dead end. They are matched on a phrase appearing anywhere in the question, longest
     * intent first, in both languages.
     *
     * @return array<string, string>
     */
    public static function businessFixtures(): array
    {
        return [
            // English.
            'compare' => 'A comparison reads the same metric over two periods through the '
                .'comparison engine and reports both totals, the difference and the percentage '
                .'change. Demo mode has no figures to compare, so no totals are shown here.',
            'forecast' => 'Forecasts are produced by the statistical forecasting engine from '
                .'the synchronised history, never by a model. Demo mode has no history loaded, '
                .'so no forecast is available.',
            'top' => 'A ranking is produced by the analytics query tool, grouped by the '
                .'dimension you name and sorted across the whole filtered set. Demo mode '
                .'returns no rows, so there is nothing to rank.',
            'revenue' => 'Revenue comes from the metric catalogue as a single additive total '
                .'over the selected period and companies. Demo mode reads no figures, so this '
                .'answer carries none.',
            'profit' => 'Gross profit and margin are recalculated from the underlying revenue '
                .'and cost totals rather than averaged from row margins. Demo mode has neither, '
                .'so no margin is given.',
            'customer' => 'Customer questions are answered through the analytics query tool '
                .'grouped by customer identity, with names replaced by references before '
                .'anything is sent to a model. Demo mode has no customers loaded.',
            'stock' => 'Stock quantity and inventory value are point-in-time figures and are '
                .'never summed across dates. Demo mode holds no inventory snapshot.',
            'tax' => 'Tax figures are read from the tax amounts Odoo actually recorded, never '
                .'from an assumed rate. Demo mode has no recorded tax to read.',
            'sync' => 'Synchronisation freshness comes from the data_freshness tool, which '
                .'reports when each dataset was last read from Odoo. Demo mode has never '
                .'synchronised.',
            'how are you' => 'Working, and reading nothing: this is demo mode, so no model was '
                .'called and no business data was read.',

            // Arabic. The same answers, not translations of a different idea.
            'قارن' => 'المقارنة تقرأ المقياس نفسه عبر فترتين ثم تعرض الإجماليين والفرق ونسبة '
                .'التغيّر. لا أرقام في وضع التجربة للمقارنة بينها.',
            'مقارنة' => 'المقارنة تقرأ المقياس نفسه عبر فترتين ثم تعرض الإجماليين والفرق ونسبة '
                .'التغيّر. لا أرقام في وضع التجربة للمقارنة بينها.',
            'توقع' => 'التوقعات يُنتجها محرّك التنبؤ الإحصائي من التاريخ المُزامَن، لا نموذج '
                .'لغوي. لا تاريخ محمّل في وضع التجربة، فلا توقع متاح.',
            'أعلى' => 'الترتيب يُنتجه محرّك الاستعلام التحليلي مجمَّعاً حسب البُعد المطلوب '
                .'ومرتَّباً على كامل المجموعة المُرشَّحة. لا صفوف في وضع التجربة.',
            'أفضل' => 'الترتيب يُنتجه محرّك الاستعلام التحليلي مجمَّعاً حسب البُعد المطلوب '
                .'ومرتَّباً على كامل المجموعة المُرشَّحة. لا صفوف في وضع التجربة.',
            'إيراد' => 'الإيراد يأتي من سجلّ المقاييس كإجمالي تجميعي واحد للفترة والشركات '
                .'المحددة. وضع التجربة لا يقرأ أرقاماً، فلا رقم في هذا الجواب.',
            'الإيرادات' => 'الإيراد يأتي من سجلّ المقاييس كإجمالي تجميعي واحد للفترة والشركات '
                .'المحددة. وضع التجربة لا يقرأ أرقاماً، فلا رقم في هذا الجواب.',
            'ربح' => 'الربح الإجمالي وهامشه يُعاد حسابهما من إجمالي الإيراد والتكلفة، لا من '
                .'متوسط هوامش الصفوف. لا بيانات في وضع التجربة، فلا هامش.',
            'عميل' => 'أسئلة العملاء تُجاب عبر محرّك الاستعلام التحليلي مجمَّعاً حسب هوية '
                .'العميل، والأسماء تُستبدل بمراجع قبل أي إرسال. لا عملاء في وضع التجربة.',
            'عملاء' => 'أسئلة العملاء تُجاب عبر محرّك الاستعلام التحليلي مجمَّعاً حسب هوية '
                .'العميل، والأسماء تُستبدل بمراجع قبل أي إرسال. لا عملاء في وضع التجربة.',
            'مخزون' => 'كمية المخزون وقيمته رقمان لحظيان لا يُجمعان عبر التواريخ. لا لقطة '
                .'مخزون في وضع التجربة.',
            'ضريبة' => 'أرقام الضريبة تُقرأ من مبالغ الضريبة المسجّلة فعلاً في أودو، لا من نسبة '
                .'مفترضة. لا ضريبة مسجّلة تُقرأ في وضع التجربة.',
            'مزامنة' => 'حداثة المزامنة تأتي من أداة data_freshness التي تذكر آخر قراءة لكل '
                .'مجموعة بيانات من أودو. وضع التجربة لم يُزامن قط.',
        ];
    }

    public function complete(string $model, array $messages, array $options = []): AiAnswer
    {
        $question = $this->lastUserMessage($messages);
        $arabic = $this->looksArabic($question);
        $label = $arabic ? self::LABEL_AR : self::LABEL_EN;

        foreach ($this->fixtures as $phrase => $answer) {
            if ($phrase !== '' && str_contains(mb_strtolower($question), mb_strtolower($phrase))) {
                return $this->answer($label.' '.$answer, $model);
            }
        }

        return $this->answer(
            $label.' '.($arabic
                ? 'لا جواب مُهيّأ لهذا السؤال في وضع التجربة.'
                : 'There is no prepared answer for that question in demo mode.'),
            $model,
        );
    }

    private function answer(string $content, string $model): AiAnswer
    {
        return new AiAnswer(
            content: $content,
            finishReason: 'stop',
            // Deliberately counted, so a conversation's token figures are not null in
            // development and every reader of them is exercised. The cost is a measured zero:
            // nothing was called, so nothing was spent — which is a different fact from a cost
            // nobody reported, and is recorded as the measurement it is.
            promptTokens: 0,
            completionTokens: mb_strlen($content),
            totalTokens: mb_strlen($content),
            cost: '0',
            model: $model,
            callId: 'mock-'.substr(hash('sha256', $content), 0, 12),
        );
    }

    /** @param list<array<string, mixed>> $messages */
    private function lastUserMessage(array $messages): string
    {
        foreach (array_reverse($messages) as $message) {
            if (($message['role'] ?? '') === 'user') {
                return is_string($message['content'] ?? null) ? $message['content'] : '';
            }
        }

        return '';
    }

    private function looksArabic(string $text): bool
    {
        return preg_match('/\p{Arabic}/u', $text) === 1;
    }
}
