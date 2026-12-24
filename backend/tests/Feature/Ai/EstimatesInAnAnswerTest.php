<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Answer\Block;
use App\Domain\Ai\Chat\Conversations;
use App\Domain\Ai\Chat\QuantitiesSince;
use App\Domain\Ai\Tools\Definitions\ReportTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Company;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksTheAssistant;
use Tests\Support\KeepsBooks;
use Tests\TestCase;

/**
 * What a model says of a quantity the engine calls an estimate, and what is said of an answer it gave
 * before the quantities were corrected.
 *
 * The model is a script. Whether the reader is told is the platform's own doing in every case below.
 */
final class EstimatesInAnAnswerTest extends TestCase
{
    use AsksTheAssistant;
    use KeepsBooks;
    use RefreshDatabase;

    private const NOVEMBER = ['metrics' => ['invoiced_qty'], 'range' => 'custom', 'start' => '2026-11-01', 'end' => '2026-11-30'];

    private Company $company;

    private Company $lost;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->company, $this->lost] = $this->seedCompanies();
        $this->reader = $this->userWithEverything([$this->company->id]);
        $this->switchTheAssistantOn();

        // Three sales of a unit each in November, and one given back.
        foreach (['10', '11', '12'] as $day) {
            $this->document($this->company, '2026-11-'.$day, '40.000');
        }

        $this->document($this->company, '2026-11-20', '40.000', type: 'out_refund');
    }

    #[Test]
    public function an_estimate_given_as_a_fact_is_named_and_the_reason_stands_under_the_answer(): void
    {
        $this->forgetTheKindOf('out_invoice', 1);
        $answer = $this->answered('2 units were invoiced in November.');

        $sent = $this->wordsSentToTheModel();
        self::assertStringContainsString('1 of the 4 invoice lines', $sent, 'the model is told with the figure');
        self::assertStringContainsString('In the same sentence as such a figure, say that it is an estimate', $sent);

        self::assertContains('These figures in the answer are estimates and were not measured: 2.', $this->notesOf($answer));
        self::assertStringContainsString('is an estimate for this period and not a measured figure. 1 of the 4 invoice lines', implode("\n", $this->notesOf($answer)));
        self::assertSame(['invoiced_qty'], $answer->evidence[0]['doubted']);
    }

    #[Test]
    public function a_sentence_that_says_it_is_an_estimate_is_left_alone_in_either_language(): void
    {
        $this->forgetTheKindOf('out_invoice', 1);

        foreach ([
            'en' => 'An estimate of 2 units were invoiced in November, because one line has no kind.',
            'ar' => 'الكمية المفوترة في نوفمبر تقدير يبلغ 2 وحدة، لأن سطراً واحداً لا يسجّل نوعه.',
        ] as $locale => $words) {
            self::assertStringNotContainsString($locale === 'ar' ? 'تقديرات ولم تُقَس' : 'are estimates and were not measured', implode("\n", $this->notesOf($this->answered($words, $locale), $locale)));
        }
    }

    #[Test]
    public function a_measured_quantity_carries_no_remark_at_all(): void
    {
        $answer = $this->answered('2 units were invoiced in November.');

        self::assertSame([], $answer->evidence[0]['doubted'], 'and that it was looked at is on the record');
        self::assertDoesNotMatchRegularExpression('/(?:is an|are) estimate/', implode("\n", $this->notesOf($answer)));
    }

    /** The engine counts what is here, and what never arrived counts to nought. */
    #[Test]
    public function over_orders_odoo_has_not_handed_over_no_figure_counts_as_measured(): void
    {
        $orders = ['metrics' => ['revenue']] + self::NOVEMBER;
        $answer = $this->answered('Nothing was ordered in November.', with: $orders);

        self::assertStringContainsString('This data has not been synchronised from Odoo yet.', implode("\n", $this->notesOf($answer)));
        self::assertStringContainsString('never state a nought among them as something that was measured', $this->wordsSentToTheModel());
        self::assertSame(['revenue'], $answer->evidence[0]['doubted']);

        foreach (['sales_orders' => 'sale.order', 'sales_order_lines' => 'sale.order.line'] as $step => $model) {
            SyncCheckpoint::query()->create([
                'odoo_connection_id' => $this->company->odoo_connection_id, 'step_key' => $step, 'model' => $model, 'last_success_at' => now(),
            ]);
        }

        $answer = $this->answered('Nothing was ordered in November.', with: $orders);
        self::assertSame([], $answer->evidence[0]['doubted'], 'a month without an order is a measurement once the orders were read');
        self::assertStringNotContainsString('synchronised from Odoo', implode("\n", $this->notesOf($answer)));
    }

    #[Test]
    public function a_change_from_an_estimate_is_drawn_as_one_where_the_figure_itself_was_measured(): void
    {
        $this->forgetTheKindOf('out_invoice', 1);

        // The twelfth and the day after it, against the two days before, whose first sale has no kind.
        $answer = $this->answered('It fell by half.', with: ['start' => '2026-11-12', 'end' => '2026-11-13', 'compare' => 'previous_period'] + self::NOVEMBER);
        $drawn = json_encode($answer->rendered(false), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        self::assertStringContainsString('% vs. compared period, estimated)', $drawn);
        self::assertStringNotContainsString('1 (estimated)', $drawn, 'the figure of the period itself was measured');
    }

    #[Test]
    public function a_report_the_assistant_runs_says_it_of_its_quantities_as_well(): void
    {
        $this->forgetTheKindOf('out_refund', 1);
        $this->actingAs($this->reader);
        $read = app(ReportTool::class)->run(
            ['report' => 'returns_and_credits', 'range' => 'custom', 'start' => '2026-11-01', 'end' => '2026-11-30'],
            new ToolContext($this->reader, app(CompanyContext::class)->resolve($this->reader), 'en'),
        );

        self::assertContains('returned_qty', $read->doubted);
        self::assertNotContains('returned_value', $read->doubted, 'the money is right without the kind of the line');
        self::assertNotNull($read->direction);
        self::assertStringContainsString('سطور الفواتير', $read->note['ar']);
    }

    #[Test]
    public function a_stored_answer_says_what_became_of_its_quantities_each_time_it_is_opened(): void
    {
        $quantity = $this->stored('Invoiced quantity in November was 6 units.', ['invoiced_qty']);
        $money = $this->stored('Revenue in November was 80.000 KWD.', ['revenue']);

        self::assertNull($this->remarkOn($quantity), 'every line is known');

        $this->forgetTheKindOf('out_invoice', 1);
        self::assertSame(QuantitiesSince::NOT_YET['en'], $this->remarkOn($quantity));
        self::assertSame(QuantitiesSince::NOT_YET['ar'], $this->remarkOn($quantity, 'ar'));

        $this->readAgainAndTakeOutTheCostOfASale();
        self::assertSame(QuantitiesSince::CORRECTED['en'], $this->remarkOn($quantity));
        self::assertNull($this->remarkOn($money), 'the money in an answer was right all along');

        // An answer given after the correction rests on lines that are known.
        $this->travelTo(now()->addDay());
        self::assertNull($this->remarkOn($this->stored('Invoiced quantity in November was 2 units.', ['invoiced_qty'])));

        self::assertSame(['Invoiced quantity in November was 6 units.'], array_column(AiMessage::query()->findOrFail($quantity)->blocks, 'text'), 'the answer itself is kept as it was given');
    }

    #[Test]
    public function of_an_answer_that_is_withheld_nothing_is_said_about_quantities(): void
    {
        $this->forgetTheKindOf('out_invoice', 1);
        $turn = $this->stored('Invoiced quantity was 6 units.', ['invoiced_qty'], [$this->company->id, $this->lost->id]);
        $shown = $this->shown($turn);

        self::assertSame(AiMessage::WITHHELD, $shown['state']);
        self::assertCount(1, $shown['blocks']);
        self::assertStringNotContainsString('uantit', json_encode($shown, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function an_earlier_answer_goes_to_a_model_with_what_became_of_its_quantities(): void
    {
        $turn = AiMessage::query()->findOrFail($this->stored('Invoiced quantity in November was 6 units.', ['invoiced_qty']));
        $this->readAgainAndTakeOutTheCostOfASale();
        $this->actingAs($this->reader);
        $tools = app(ToolRegistry::class);

        (new Conversations($this->answererWith([$this->modelSays('I will look it up again.')], $tools), $tools))
            ->ask($this->reader, app(CompanyContext::class)->resolve($this->reader), $turn->conversation, 'And what was it again?');

        $sent = $this->wordsSentToTheModel();
        self::assertStringContainsString('was 6 units.', $sent);
        self::assertStringContainsString('Quantities from invoices have been corrected since this answer was given.', $sent);
        self::assertStringContainsString('Read these figures again before you use them.', $sent);
    }

    /** @param  array<string, mixed>|null  $with */
    private function answered(string $says, string $locale = 'en', ?array $with = null): Answer
    {
        return $this->ask($this->reader, 'How many units were invoiced in November?', [
            $this->modelCalls('query_metrics', $with ?? self::NOVEMBER), $this->modelSays($says),
        ], $locale);
    }

    /** @return list<string> every note drawn on the answer */
    private function notesOf(Answer $answer, string $locale = 'en'): array
    {
        return array_values(array_map(
            static fn (array $block): string => (string) $block['text'],
            array_filter($answer->rendered($locale === 'ar'), static fn (array $block): bool => $block['type'] === 'note'),
        ));
    }

    /**
     * An answer kept from an earlier version, with what it had looked up.
     *
     * @param  list<string>  $metrics
     * @param  list<int>|null  $companies
     */
    private function stored(string $words, array $metrics, ?array $companies = null): int
    {
        $scope = ['company_ids' => $companies ?? [$this->company->id], 'connection_ids' => [(int) $this->company->odoo_connection_id]];
        $conversation = AiConversation::query()->create($scope + ['user_id' => $this->reader->id, 'locale' => 'en', 'title' => 'Units', 'title_company_ids' => $scope['company_ids']]);

        return (int) $conversation->messages()->create($scope + [
            'role' => AiMessage::ASSISTANT, 'state' => AiMessage::ANSWERED, 'content' => $words, 'blocks' => [Block::paragraph($words)],
            'legal_entity_ids' => [], 'required_permissions' => [Permissions::SALES_VIEW],
            'evidence' => ['calls' => [['tool' => 'query_metrics', 'arguments' => ['metrics' => $metrics], 'rows' => 1]], 'identities' => []], 'created_at' => now(),
        ])->id;
    }

    /** @return array<string, mixed> the turn as a client is sent it */
    private function shown(int $turn, string $locale = 'en'): array
    {
        $conversation = AiMessage::query()->findOrFail($turn)->ai_conversation_id;

        return $this->actingAs($this->reader)->withHeader('X-Locale', $locale)
            ->getJson("/api/v1/ai/conversations/{$conversation}")->assertOk()->json('data.messages.0');
    }

    private function remarkOn(int $turn, string $locale = 'en'): ?string
    {
        $first = $this->shown($turn, $locale)['blocks'][0];

        return $first['type'] === 'note' ? $first['text'] : null;
    }

    /** What an Odoo that was not asked for the kind of its lines leaves behind. */
    private function forgetTheKindOf(string $type, int $lines): void
    {
        $ids = DB::table('invoice_items')->where('move_type', $type)->orderBy('id')->limit($lines)->pluck('id');
        DB::table('invoice_items')->whereIn('id', $ids)->update(['display_type' => null]);
    }

    /** A reconciliation an hour from now: the kinds are read, and the two halves of a cost are marked gone. */
    private function readAgainAndTakeOutTheCostOfASale(): void
    {
        $product = DB::table('products')->insertGetId([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 77, 'name' => 'Fixture product', 'currency_code' => $this->company->currency_code,
            'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $sale = DB::table('invoice_items')->where('move_type', 'out_invoice')->orderBy('id')->value('id');
        DB::table('invoice_items')->whereNull('display_type')->update(['display_type' => 'product']);
        DB::table('invoice_items')->where('id', $sale)->update(['product_id' => $product]);
        $row = (array) DB::table('invoice_items')->find($sale);
        unset($row['id']);

        foreach ([88_001, 88_002] as $half) {
            DB::table('invoice_items')->insert(['odoo_id' => $half, 'display_type' => null, 'removed_at' => now()->addHour()] + $row);
        }
    }
}
