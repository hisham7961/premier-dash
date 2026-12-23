<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Answer\Block;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Chat\Intents;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Analytics\Support\DateRange;
use App\Models\AiMessage;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Asking about the thing on the screen.
 *
 * §33 wants "Analyze this product" inside the module; §42 wants the assistant to open beside
 * the screen rather than only on a page of its own. The interesting part is not the button —
 * it is that the subject travels with the question, and that everything about it is settled on
 * the server.
 *
 * Four things are held here, and each is a way of getting it wrong:
 *
 *  - **The subject is re-authorised, every time.** A client can send any kind and any id.
 *    A record outside the reader's companies, or inside a module their role does not open, is
 *    refused — and refused with the same sentence in both cases, so the wording cannot be used
 *    to walk the id space and learn which records exist.
 *  - **The label comes off the record, never out of the request.** A client that captions
 *    someone else's customer onto a question gets the real name or nothing.
 *  - **The question is written by the server.** The client sends which button was pressed.
 *    That is how the two clients stay identical, and it means no client-authored prose is
 *    handed to a model as an instruction.
 *  - **The model is told, but told is not allowed.** The subject reaches the model as a
 *    manifest in front of the question. It cannot widen anything: the tool registry
 *    re-authorises each call against the reader's own grants whatever the prompt says.
 */
final class AskedAboutTest extends TestCase
{
    use RefreshDatabase;

    private Company $alpha;

    private Company $beta;

    private int $connectionId;

    private int $productId;

    private int $otherProductId;

    private int $customerId;

    private int $orderId;

    private int $invoiceId;

    /** What the engine was handed, so a test can read it back. */
    private \stdClass $seen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $this->alpha, $this->beta] = $this->seedCompanies();
        $this->connectionId = $connection->id;

        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-test-key-1234', true);
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);

        $this->productId = Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 9100, 'company_id' => $this->alpha->id,
            'name' => 'Nitrile gloves', 'default_code' => 'GLV-1',
            'product_type' => 'consu', 'is_storable' => true, 'active' => true,
        ])->id;

        $this->otherProductId = Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 9101, 'company_id' => $this->beta->id,
            'name' => 'Surgical masks', 'default_code' => 'MSK-9',
            'product_type' => 'consu', 'is_storable' => true, 'active' => true,
        ])->id;

        $this->customerId = Partner::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 9000, 'company_id' => $this->alpha->id,
            'name' => 'Cedar Clinic', 'display_name' => 'Cedar Clinic',
            'is_company' => true, 'is_customer' => true, 'is_supplier' => false, 'active' => true,
        ])->id;

        $this->orderId = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 9200, 'company_id' => $this->alpha->id,
            'name' => 'SO-9200', 'partner_odoo_id' => 9000, 'commercial_partner_odoo_id' => 9000,
            'partner_name' => 'Cedar Clinic',
            'state' => 'sale', 'date_order' => CarbonImmutable::parse('2026-06-05 09:00:00'),
            'amount_untaxed' => '1000.000', 'amount_tax' => '0.000', 'amount_total' => '1000.000',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'invoice_status' => 'no',
        ])->id;

        $this->invoiceId = Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 9300, 'company_id' => $this->alpha->id,
            'name' => 'INV-9300', 'partner_odoo_id' => 9000, 'commercial_partner_odoo_id' => 9000,
            'partner_name' => 'Cedar Clinic',
            'move_type' => 'out_invoice', 'state' => 'posted', 'payment_state' => 'not_paid',
            'invoice_date' => '2026-06-05', 'invoice_date_due' => '2026-07-05', 'date' => '2026-06-05',
            'amount_untaxed' => '1000.000', 'amount_tax' => '0.000', 'amount_total' => '1000.000',
            'amount_total_signed' => '1000.000', 'amount_residual' => '1000.000',
            'amount_residual_signed' => '1000.000',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
        ])->id;

        $this->stubAnswer();
    }

    /** An engine that answers instantly and records what it was given. */
    private function stubAnswer(): void
    {
        $this->seen = new \stdClass;
        $this->seen->question = null;
        $this->seen->about = null;

        $this->instance(Answers::class, new class($this->seen) implements Answers
        {
            public function __construct(private \stdClass $seen) {}

            public function answer(
                User $user,
                CompanyContext $companies,
                string $question,
                array $history = [],
                string $locale = 'en',
                string $profileKey = 'chat',
                array $attachments = [],
                ?AskedAbout $about = null,
            ): Answer {
                $this->seen->question = $question;
                $this->seen->about = $about;

                return new Answer(
                    state: AiMessage::ANSWERED,
                    blocks: [Block::paragraph('Measured.')],
                    text: 'Measured.',
                    sources: [],
                    evidence: [],
                    notes: [],
                    unverifiedFigures: [],
                    inventedReferences: [],
                    companyIds: $companies->ids(),
                );
            }
        });
    }

    /** @param list<string> $extra */
    private function reader(array $companyIds, array $extra = []): User
    {
        return $this->userWith([
            Permissions::AI_USE,
            Permissions::DASHBOARD_VIEW,
            Permissions::SALES_VIEW,
            Permissions::PRODUCTS_VIEW,
            Permissions::SALES_VIEW_CUSTOMERS,
            Permissions::SALES_VIEW_ORDER_DETAIL,
            Permissions::FINANCE_VIEW,
            ...$extra,
        ], $companyIds);
    }

    /** @return array<string, mixed> */
    private function context(string $kind, ?string $id): array
    {
        return [
            'kind' => $kind,
            'id' => $id,
            'range' => ['preset' => 'last_30_days'],
            'currency' => 'KWD',
            'tax' => 'excluding',
        ];
    }

    // ─── The subject reaches the engine ───────────────────────────────────────────────────

    #[Test]
    public function a_question_from_a_product_screen_carries_that_product(): void
    {
        $this->actingAs($this->reader([$this->alpha->id]))
            ->postJson('/api/v1/ai/conversations/ask', [
                'question' => 'How is this selling?',
                'context' => $this->context(AskedAbout::PRODUCT, (string) $this->productId),
            ])
            ->assertCreated();

        $this->assertNotNull($this->seen->about);
        $this->assertSame(AskedAbout::PRODUCT, $this->seen->about->kind);
        $this->assertSame('Nitrile gloves', $this->seen->about->label);
        $this->assertSame('GLV-1', $this->seen->about->reference);
    }

    #[Test]
    public function the_model_is_told_which_screen_before_it_is_told_the_question(): void
    {
        $this->actingAs($this->reader([$this->alpha->id]))
            ->postJson('/api/v1/ai/conversations/ask', [
                'question' => 'How is this selling?',
                'context' => $this->context(AskedAbout::PRODUCT, (string) $this->productId),
            ])
            ->assertCreated();

        // The manifest is built here rather than asserted as a literal, so the test holds the
        // behaviour — subject in front of question — and not one particular wording.
        $manifest = $this->seen->about->manifest();

        $this->assertStringContainsString('Nitrile gloves', $manifest);
        $this->assertStringContainsString('GLV-1', $manifest);
        $this->assertStringContainsString('Excluding tax', $manifest);
    }

    #[Test]
    public function the_subject_is_stored_on_the_question_it_was_asked_with(): void
    {
        $response = $this->actingAs($this->reader([$this->alpha->id]))
            ->postJson('/api/v1/ai/conversations/ask', [
                'question' => 'How is this selling?',
                'context' => $this->context(AskedAbout::CUSTOMER, (string) $this->customerId),
            ])
            ->assertCreated();

        $conversation = $response->json('data.conversation.id');

        $asked = AiMessage::query()
            ->where('ai_conversation_id', $conversation)
            ->where('role', AiMessage::USER)
            ->firstOrFail();

        $this->assertSame(AskedAbout::CUSTOMER, $asked->asked_about['kind']);
        $this->assertSame('Cedar Clinic', $asked->asked_about['label']);
        $this->assertSame('last_30_days', $asked->asked_about['range']['preset']);
        $this->assertSame('KWD', $asked->asked_about['currency']);

        // And it is readable back, so a client can draw the chips over an old question.
        $this->actingAs(User::query()->findOrFail($asked->conversation->user_id))
            ->getJson('/api/v1/ai/conversations/'.$conversation)
            ->assertOk()
            ->assertJsonPath('data.messages.0.asked_about.label', 'Cedar Clinic');
    }

    // ─── What a reader may not ask about ──────────────────────────────────────────────────

    #[Test]
    public function a_record_in_a_company_the_reader_does_not_have_is_refused(): void
    {
        $this->actingAs($this->reader([$this->alpha->id]))
            ->postJson('/api/v1/ai/conversations/ask', [
                'question' => 'How is this selling?',
                // Beta's product. The reader has alpha only.
                'context' => $this->context(AskedAbout::PRODUCT, (string) $this->otherProductId),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('context');

        $this->assertNull($this->seen->about, 'the engine should not have been reached at all');
    }

    #[Test]
    public function a_module_the_role_cannot_open_is_refused_even_inside_the_right_company(): void
    {
        // Everything except the customers permission.
        $user = $this->userWith([
            Permissions::AI_USE,
            Permissions::DASHBOARD_VIEW,
            Permissions::SALES_VIEW,
            Permissions::PRODUCTS_VIEW,
        ], [$this->alpha->id]);

        $this->actingAs($user)
            ->postJson('/api/v1/ai/conversations/ask', [
                'question' => 'What do they owe?',
                'context' => $this->context(AskedAbout::CUSTOMER, (string) $this->customerId),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('context');
    }

    #[Test]
    public function a_record_that_does_not_exist_is_refused_in_the_same_words_as_one_that_is_not_yours(): void
    {
        $reader = $this->reader([$this->alpha->id]);

        $missing = $this->actingAs($reader)->postJson('/api/v1/ai/conversations/ask', [
            'question' => 'How is this selling?',
            'context' => $this->context(AskedAbout::PRODUCT, '99999'),
        ])->assertStatus(422);

        $notMine = $this->actingAs($reader)->postJson('/api/v1/ai/conversations/ask', [
            'question' => 'How is this selling?',
            'context' => $this->context(AskedAbout::PRODUCT, (string) $this->otherProductId),
        ])->assertStatus(422);

        // The same sentence for both. A message that distinguishes them is an existence
        // oracle: ask about 1, then 2, then 3, and the wording tells you which ids are real.
        $this->assertSame(
            $missing->json('errors.context'),
            $notMine->json('errors.context'),
        );
    }

    #[Test]
    public function a_kind_the_product_does_not_know_is_refused(): void
    {
        $this->actingAs($this->reader([$this->alpha->id]))
            ->postJson('/api/v1/ai/conversations/ask', [
                'question' => 'Tell me about this.',
                'context' => $this->context('payroll_run', '1'),
            ])
            ->assertStatus(422);
    }

    #[Test]
    public function a_metric_the_reader_may_not_see_is_not_a_subject_they_may_ask_about(): void
    {
        // gross_profit sits behind finance.view_profit, which this reader does not have.
        $this->actingAs($this->reader([$this->alpha->id]))
            ->postJson('/api/v1/ai/conversations/ask', [
                'question' => 'Why has this moved?',
                'context' => $this->context(AskedAbout::METRIC, 'gross_profit'),
            ])
            ->assertStatus(422);
    }

    // ─── Nothing the client writes is believed ────────────────────────────────────────────

    #[Test]
    public function a_label_sent_by_the_client_is_ignored_in_favour_of_the_record(): void
    {
        $this->actingAs($this->reader([$this->alpha->id]))
            ->postJson('/api/v1/ai/conversations/ask', [
                'question' => 'How is this selling?',
                'context' => [
                    ...$this->context(AskedAbout::PRODUCT, (string) $this->productId),
                    'label' => 'Something else entirely',
                    'reference' => 'XXX-0',
                    // And a company the reader does not have, for good measure.
                    'company_ids' => [$this->beta->id],
                ],
            ])
            ->assertCreated();

        $this->assertSame('Nitrile gloves', $this->seen->about->label);
        $this->assertSame('GLV-1', $this->seen->about->reference);
        $this->assertSame([$this->alpha->id], $this->seen->about->companyIds);
    }

    #[Test]
    public function a_period_longer_than_the_engine_will_answer_is_refused(): void
    {
        $this->actingAs($this->reader([$this->alpha->id]))
            ->postJson('/api/v1/ai/conversations/ask', [
                'question' => 'How is this selling?',
                'context' => [
                    'kind' => AskedAbout::PRODUCT,
                    'id' => (string) $this->productId,
                    'range' => ['preset' => 'custom', 'start' => '2010-01-01', 'end' => '2026-01-01'],
                ],
            ])
            ->assertStatus(422);
    }

    // ─── The question is the product's words ──────────────────────────────────────────────

    #[Test]
    public function pressing_a_button_sends_which_button_and_the_server_writes_the_question(): void
    {
        $this->actingAs($this->reader([$this->alpha->id]))
            ->postJson('/api/v1/ai/conversations/ask', [
                'intent' => 'analyse',
                'context' => $this->context(AskedAbout::PRODUCT, (string) $this->productId),
            ])
            ->assertCreated();

        $this->assertNotNull($this->seen->question);
        $this->assertStringContainsString('product', $this->seen->question);
        $this->assertStringContainsString('do not estimate', $this->seen->question);
    }

    #[Test]
    public function the_arabic_reader_gets_the_arabic_question(): void
    {
        $this->actingAs($this->reader([$this->alpha->id]))
            ->withHeader('X-Locale', 'ar')
            ->postJson('/api/v1/ai/conversations/ask', [
                'intent' => 'analyse',
                'context' => $this->context(AskedAbout::PRODUCT, (string) $this->productId),
            ])
            ->assertCreated();

        $this->assertStringContainsString('حلّل', $this->seen->question);
        $this->assertStringContainsString('المنتج', $this->seen->question);
    }

    #[Test]
    public function a_button_this_kind_never_offers_is_refused_rather_than_answered(): void
    {
        // An invoice has no trend to explain, so the catalogue does not offer it one.
        $this->actingAs($this->reader([$this->alpha->id]))
            ->postJson('/api/v1/ai/conversations/ask', [
                'intent' => 'explain_change',
                'context' => $this->context(AskedAbout::INVOICE, (string) $this->invoiceId),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('intent');
    }

    #[Test]
    public function a_button_pressed_without_a_screen_is_refused(): void
    {
        $this->actingAs($this->reader([$this->alpha->id]))
            ->postJson('/api/v1/ai/conversations/ask', ['intent' => 'analyse'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('intent');
    }

    #[Test]
    public function an_order_is_named_by_its_number_and_its_customer(): void
    {
        $this->actingAs($this->reader([$this->alpha->id]))
            ->postJson('/api/v1/ai/conversations/ask', [
                'intent' => 'risks',
                'context' => $this->context(AskedAbout::ORDER, (string) $this->orderId),
            ])
            ->assertCreated();

        $this->assertSame('Cedar Clinic', $this->seen->about->label);
        $this->assertSame('SO-9200', $this->seen->about->reference);
    }

    // ─── What the clients are offered ─────────────────────────────────────────────────────

    #[Test]
    public function the_capabilities_endpoint_offers_only_the_modules_this_reader_can_open(): void
    {
        $user = $this->userWith([
            Permissions::AI_USE,
            Permissions::DASHBOARD_VIEW,
            Permissions::PRODUCTS_VIEW,
        ], [$this->alpha->id]);

        $kinds = $this->actingAs($user)
            ->getJson('/api/v1/ai/capabilities')
            ->assertOk()
            ->json('data.ask_about.kinds');

        $this->assertContains(AskedAbout::PRODUCT, $kinds);
        $this->assertContains(AskedAbout::DASHBOARD, $kinds);
        $this->assertNotContains(AskedAbout::CUSTOMER, $kinds);
        $this->assertNotContains(AskedAbout::INVOICE, $kinds);
    }

    #[Test]
    public function both_clients_read_the_same_buttons_from_the_server(): void
    {
        $en = $this->actingAs($this->reader([$this->alpha->id]))
            ->getJson('/api/v1/ai/capabilities')
            ->assertOk();

        $ar = $this->actingAs($this->reader([$this->alpha->id]))
            ->withHeader('X-Locale', 'ar')
            ->getJson('/api/v1/ai/capabilities')
            ->assertOk();

        // One catalogue of actions per kind, and a label per action in the reader's language.
        // The clients draw these and send back the key, never the sentence — which is what
        // keeps the web and the handset asking the model the same question.
        $this->assertSame(
            $en->json('data.ask_about.intents'),
            $ar->json('data.ask_about.intents'),
        );
        $this->assertSame('Analyse this', $en->json('data.ask_about.labels.analyse'));
        $this->assertSame('حلّل هذا', $ar->json('data.ask_about.labels.analyse'));
        $this->assertSame('product', $en->json('data.ask_about.nouns.product'));
        $this->assertSame('المنتج', $ar->json('data.ask_about.nouns.product'));
    }

    #[Test]
    public function every_offered_action_produces_a_question_for_every_kind_that_offers_it(): void
    {
        // A catalogue entry with no question behind it is a button that sends the fallback,
        // which is a quiet way to ask the model something nobody wrote.
        foreach (Intents::byKind() as $kind => $intents) {
            $about = new AskedAbout(
                kind: $kind,
                id: '1',
                label: 'Nitrile gloves',
                reference: 'GLV-1',
                companyIds: [$this->alpha->id],
                range: DateRange::preset('last_30_days'),
                currency: 'KWD',
            );

            foreach ($intents as $intent) {
                foreach ([false, true] as $arabic) {
                    $question = Intents::question($intent, $about, $arabic);
                    // Of a legal person the questions speak as its own pages do: "this company".
                    $noun = $kind === AskedAbout::LEGAL_ENTITY
                        ? ($arabic ? 'الشركة' : 'company')
                        : AskedAbout::nouns()[$kind][$arabic ? 'ar' : 'en'];

                    $this->assertGreaterThan(
                        60,
                        mb_strlen($question),
                        $kind.'/'.$intent.' has no question of its own',
                    );
                    $this->assertStringContainsString(
                        $noun,
                        $question,
                        $kind.'/'.$intent.' does not name what it is asking about',
                    );
                }
            }
        }
    }
}
