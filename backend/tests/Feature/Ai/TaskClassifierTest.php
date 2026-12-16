<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Ai\Agents\TaskClass;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Analytics\Support\DateRange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Which specialist answers, decided from the question — in both languages.
 *
 * Every case here is a sentence somebody would type, not a keyword. That is the point: a
 * classifier tested on the words it was written from proves nothing, so these are phrased as
 * questions and the Arabic ones carry their articles and conjunctions attached, which is how
 * Arabic is written and the reason the vocabularies match on substrings.
 *
 * The negative cases matter as much as the positive ones. A classifier that places everything
 * is worse than one that admits it cannot: placing a question wrongly hands it a specialist with
 * a different privacy ceiling and a different tool subset, so a tie between two topics is
 * reported as unplaced and the generalist — which may answer anything — takes it.
 */
final class TaskClassifierTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private TaskClassifier $classifier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $this->owner = $this->userWithEverything([$first->id]);
        $this->classifier = new TaskClassifier;
    }

    #[Test]
    public function an_explicit_task_word_beats_the_topic_beside_it(): void
    {
        // "tax" is a topic and "report" is a task. A request for a tax report is a report, and
        // it is the Report specialist that knows a request for one is answered with one.
        $class = $this->classify('Give me a tax report for last quarter');

        self::assertSame('report', $class->task);
        self::assertSame(AgentRegistry::REPORT, $class->agent->key);
        self::assertSame('the question names the task', $class->why);
    }

    #[Test]
    public function a_question_that_asks_whether_a_figure_is_right_goes_to_the_auditor(): void
    {
        $class = $this->classify('Last month you said margin was 31% — is that right?');

        self::assertSame('audit', $class->task);
        self::assertSame(AgentRegistry::AUDIT, $class->agent->key);
        // The auditor re-reads the figures rather than agreeing, so it gets fewer turns and a
        // verdict to produce.
        self::assertSame('verdict', $class->agent->outputSchema);
    }

    #[Test]
    public function topics_go_to_their_own_specialists_in_english(): void
    {
        $cases = [
            'What was our gross profit in June?' => AgentRegistry::CFO,
            'How much did we collect in cash last week?' => AgentRegistry::CFO,
            'Who still owes us money and how overdue is it?' => AgentRegistry::ACCOUNTING,
            'How many invoices did we issue in May?' => AgentRegistry::ACCOUNTING,
            'How is stock looking in the warehouse?' => AgentRegistry::INVENTORY,
            'Which supplier did we buy the most from?' => AgentRegistry::PURCHASING,
            'How much VAT did we charge in the second quarter?' => AgentRegistry::TAX,
            'What is the distribution of order sizes?' => AgentRegistry::STATISTICS,
        ];

        foreach ($cases as $question => $expected) {
            self::assertSame($expected, $this->classify($question)->agent->key, $question);
        }
    }

    #[Test]
    public function topics_go_to_their_own_specialists_in_arabic(): void
    {
        $cases = [
            'كم كانت الأرباح في يونيو؟' => AgentRegistry::CFO,
            'ما قيمة التحصيل خلال الأسبوع الماضي؟' => AgentRegistry::CFO,
            'كم لدينا من ذمم مستحقة على العملاء؟' => AgentRegistry::ACCOUNTING,
            'ما حالة المخزون في المستودع؟' => AgentRegistry::INVENTORY,
            'من هو أكبر مورد تعاملنا معه؟' => AgentRegistry::PURCHASING,
            'كم بلغت ضريبة القيمة المضافة؟' => AgentRegistry::TAX,
            'أعطني تقريرا عن المبيعات' => AgentRegistry::REPORT,
        ];

        foreach ($cases as $question => $expected) {
            $class = $this->classify($question);
            self::assertSame($expected, $class->agent->key, $question);
            // Arabic script in the question means an Arabic answer, whatever interface it came
            // from: the owner moves between the two inside one conversation.
            self::assertSame('ar', $class->language, $question);
        }
    }

    #[Test]
    public function the_screen_the_reader_is_on_places_a_question_the_words_cannot(): void
    {
        // "How is this doing" names no topic and no task. Only the screen knows.
        $class = $this->classify('How is this doing?', $this->onAProductScreen());

        self::assertSame('product', $class->task);
        self::assertSame(AgentRegistry::PRODUCT, $class->agent->key);
        self::assertSame('the record the reader is looking at', $class->why);
    }

    #[Test]
    public function a_tax_question_asked_from_a_product_screen_is_still_a_tax_question(): void
    {
        $class = $this->classify('How much VAT was charged on this?', $this->onAProductScreen());

        self::assertSame('tax', $class->task);
        self::assertSame(AgentRegistry::TAX, $class->agent->key);
        self::assertSame('the question\'s vocabulary', $class->why);
    }

    #[Test]
    public function a_question_that_is_honestly_two_topics_is_left_unplaced(): void
    {
        // Profitability and customer, one word each, and the two words are the same length —
        // which matters, because a hit is scored by how specific the matched phrase is and
        // length is the measure of that. `margin customer` is no longer a tie: `customer` is
        // the longer and more particular word of the two, and the Customer specialist is the
        // better answer for it. What this test is for is the honest tie, where neither word
        // narrows the question more than the other; breaking that by declaration order would
        // make the answer depend on the order of a constant.
        $class = $this->classify('profit client');

        self::assertSame('unclassified', $class->task);
        self::assertSame(AgentRegistry::EXECUTIVE, $class->agent->key);
        self::assertSame('nothing in the question placed it', $class->why);
    }

    #[Test]
    public function a_question_with_nothing_in_it_is_answered_by_the_generalist(): void
    {
        $class = $this->classify('How are we doing?');

        self::assertSame('unclassified', $class->task);
        self::assertSame(AgentRegistry::EXECUTIVE, $class->agent->key);
    }

    #[Test]
    public function a_specialist_the_reader_cannot_reach_hands_the_question_back(): void
    {
        [, $first] = $this->seedCompanies();
        $salesOnly = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW],
            [$first->id],
        );

        $class = $this->classifier->classify(
            'How much VAT did we charge in the second quarter?',
            new ToolContext($salesOnly, $this->contextFor($salesOnly), 'en'),
        );

        // Not a refusal the reader cannot act on, and not the Tax specialist either: the
        // generalist answers under the reader's own ceiling, and the reason says so.
        self::assertSame(AgentRegistry::EXECUTIVE, $class->agent->key);
        self::assertSame('unclassified', $class->task);
        self::assertStringContainsString('permission', $class->why);
    }

    #[Test]
    public function complexity_is_read_from_the_context_the_answer_will_carry(): void
    {
        $short = $this->classify('Revenue?');
        self::assertSame(TaskClass::SIMPLE, $short->complexity);

        $withHistory = $this->classifier->classify(
            'And the month before?',
            $this->context(),
            null,
            [],
            array_fill(0, 4, ['role' => 'user', 'content' => '…']),
        );
        self::assertSame(TaskClass::STANDARD, $withHistory->complexity);

        $long = $this->classifier->classify(
            str_repeat('Compare every company and every brand against the same period last year. ', 12),
            $this->context(),
        );
        self::assertSame(TaskClass::COMPLEX, $long->complexity);
    }

    #[Test]
    public function the_task_and_its_reason_travel_in_the_payload(): void
    {
        $payload = $this->classify('Give me a tax report for last quarter')->toArray();

        self::assertSame('report', $payload['task']);
        self::assertSame(AgentRegistry::REPORT, $payload['agent']['key']);
        // Owner-visible configuration: the limits it ran under, not only its name.
        self::assertSame(['report_definition', 'metric_id', 'period', 'company_scope'], $payload['agent']['evidence']);
        self::assertArrayHasKey('max_turns', $payload['agent']);
        self::assertArrayHasKey('sensitivity_ceiling', $payload['agent']);
        self::assertArrayHasKey('tools', $payload['agent']);
    }

    #[Test]
    public function arabic_written_with_short_vowels_is_still_arabic(): void
    {
        // Tashkeel is optional in written Arabic and a careful writer uses it. The fatha on the
        // ر of يقارَن made a plain substring search for قارن miss, and a question whose first
        // word is "compare" came back unplaced.
        self::assertSame('comparison', $this->classify('كيف يقارَن الشهر الماضي بالشهر الذي سبقه؟')->task);
        self::assertSame('comparison', $this->classify('كيف يقارن الشهر الماضي بالشهر الذي سبقه؟')->task);
    }

    #[Test]
    public function arabic_spelled_without_its_hamza_reaches_the_same_place(): void
    {
        // الايرادات and الإيرادات are one word; so are ضريبه and ضريبة. Phones and keyboards
        // differ on whether the hamza and the taa marbuta are typed at all, and the owner's
        // question must not depend on which one is in their hand.
        self::assertSame('sales', $this->classify('كم بلغت الايرادات الشهر الماضي؟')->task);
        self::assertSame('sales', $this->classify('كم بلغت الإيرادات الشهر الماضي؟')->task);
        self::assertSame('tax', $this->classify('كم ضريبه القيمة المضافة المحصلة؟')->task);
    }

    private function onAProductScreen(): AskedAbout
    {
        return new AskedAbout(
            kind: AskedAbout::PRODUCT,
            id: '42',
            label: 'Olive oil 1L',
            reference: 'OIL-1L',
            companyIds: $this->owner->companies()->pluck('companies.id')->all(),
            range: DateRange::preset('last_30_days'),
            currency: 'KWD',
        );
    }

    private function classify(string $question, ?AskedAbout $about = null): TaskClass
    {
        return $this->classifier->classify($question, $this->context(), $about);
    }

    private function context(): ToolContext
    {
        return new ToolContext($this->owner, $this->contextFor($this->owner), 'en');
    }
}
