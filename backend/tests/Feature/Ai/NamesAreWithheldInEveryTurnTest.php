<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Chat\Conversations;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\Definitions\SyncStatusTool;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Company;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksTheAssistant;
use Tests\TestCase;

/**
 * A conversation of several turns with a hosted model: whom the first turn withheld, the next ones do.
 *
 * The names here are the owner's own companies, which a lookup speaks of and nobody cites.
 */
final class NamesAreWithheldInEveryTurnTest extends TestCase
{
    use AsksTheAssistant, RefreshDatabase;

    private Company $alpha;

    private Company $beta;

    private User $reader;

    private ToolRegistry $tools;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [$one, $this->alpha, , $two, $this->beta] = $this->seedTwoConnections();
        $this->alpha->update(['name' => 'Aldebaran Trading']);
        $this->beta->update(['name' => 'Betelgeuse Foods', 'display_name_override' => 'Betelgeuse Kitchen']);

        foreach ([[$one, $this->alpha, 3], [$two, $this->beta, 900]] as [$connection, $company, $hours]) {
            SyncCheckpoint::query()->create([
                'odoo_connection_id' => $connection->id, 'company_id' => $company->id, 'step_key' => 'sale.order', 'model' => 'sale.order',
                'last_success_at' => now()->subHours($hours),
            ]);
        }

        $this->reader = $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW_COMBINED], [$this->alpha->id, $this->beta->id]);
        $this->actingAs($this->reader);
        $this->tools = new ToolRegistry([new SyncStatusTool]);
    }

    #[Test]
    public function a_company_that_left_as_a_reference_leaves_as_one_when_the_answer_is_replayed(): void
    {
        $this->anApprovedModel(Classification::INTERNAL, local: false);
        $scope = app(CompanyContext::class)->resolve($this->reader);
        $chat = $this->chatThatSays([$this->modelCalls('data_freshness', []), $this->modelSays('Read last: [[O1]].'), $this->modelSays('Yes.')]);
        $talk = $chat->start($this->reader, $scope);

        $first = $chat->ask($this->reader, $scope, $talk, 'How fresh are the figures?');
        self::assertSame('Read last: Aldebaran Trading.', $first->reply->content, 'the reader reads the name');

        $chat->ask($this->reader, $scope, $talk, 'Is that serious?');

        $sent = $this->wordsSentToTheModel();
        self::assertStringContainsString('Is that serious?', $sent);
        self::assertStringContainsString('Read last: [[O', $sent, 'the first answer went along');
        self::assertStringNotContainsString('Aldebaran', $sent);
        self::assertStringNotContainsString('Betelgeuse', $sent);
    }

    #[Test]
    public function a_turn_keeps_whom_its_words_name_and_nobody_else_and_no_client_is_given_the_list(): void
    {
        $this->anApprovedModel(Classification::CONFIDENTIAL);
        $scope = app(CompanyContext::class)->resolve($this->reader);
        $chat = $this->chatThatSays([$this->modelCalls('data_freshness', []), $this->modelSays('Read last: Betelgeuse Kitchen.')]);
        $talk = $chat->start($this->reader, $scope);
        $reply = $chat->ask($this->reader, $scope, $talk, 'How fresh are the figures?')->reply;

        // A model on the owner's own machine, which is told the names: the next turn may go to another.
        self::assertSame([['kind' => 'company', 'id' => $this->beta->id, 'name' => 'Betelgeuse Kitchen']], $reply->evidence['identities']);

        $seen = $this->getJson($this->acrossCompanies('/api/v1/ai/conversations/'.$talk->id))->assertOk()->getContent();
        self::assertStringContainsString('Betelgeuse Kitchen', $seen);
        self::assertStringNotContainsString('identities', $seen);
    }

    #[Test]
    public function an_answer_kept_without_its_names_is_replayed_without_those_of_the_companies_it_was_about(): void
    {
        $this->anApprovedModel(Classification::INTERNAL, local: false);
        $entity = $this->entityOf($this->alpha, 'Capella Holding');
        $scope = app(CompanyContext::class)->resolve($this->reader);
        app(LegalEntityContext::class)->resolve($this->reader);
        $chat = $this->chatThatSays([$this->modelSays('Yes.')]);
        $talk = $chat->start($this->reader, $scope);
        $this->kept($talk, AiMessage::USER, 'Who is late?', []);
        $this->kept($talk, AiMessage::ASSISTANT, 'Betelgeuse Kitchen, which is Betelgeuse Foods in Odoo, and Capella Holding.', ['legal_entity_ids' => [$entity->id]]);

        $chat->ask($this->reader, $scope, $talk, 'Is that serious?');

        $sent = $this->wordsSentToTheModel();
        self::assertMatchesRegularExpression('/\[\[O\d\]\], which is \[\[O\d\]\] in Odoo, and \[\[L1\]\]/', $sent);
        self::assertStringNotContainsString('Betelgeuse', $sent);
        self::assertStringNotContainsString('Capella', $sent);
    }

    #[Test]
    public function an_answer_whose_names_nobody_wrote_down_is_not_sent_again_while_names_are_withheld(): void
    {
        $this->anApprovedModel(Classification::INTERNAL, local: false);
        $scope = app(CompanyContext::class)->resolve($this->reader);
        $chat = $this->chatThatSays([$this->modelSays('Yes.')]);
        $talk = $chat->start($this->reader, $scope);
        $this->kept($talk, AiMessage::USER, 'Who owes us most?', []);
        // As the release before kept it: what was looked up, and no word on whom the answer names.
        $this->kept($talk, AiMessage::ASSISTANT, 'Vega Trading owes the most.', ['evidence' => ['calls' => [['tool' => 'finance_summary', 'rows' => 1]]]]);
        $this->kept($talk, AiMessage::ASSISTANT, 'It has been so since March.', ['evidence' => ['calls' => [['tool' => 'finance_summary', 'rows' => 1]], 'identities' => []]]);

        $chat->ask($this->reader, $scope, $talk, 'Is that serious?');

        $sent = $this->wordsSentToTheModel();
        self::assertStringNotContainsString('Vega', $sent);
        self::assertStringContainsString('It has been so since March.', $sent);
        self::assertSame(1, $talk->messages()->where('content', 'like', 'Vega%')->count(), 'The reader keeps the answer; it is only not handed on.');
    }

    /** @param list<array<string, mixed>> $replies */
    private function chatThatSays(array $replies): Conversations
    {
        return new Conversations($this->answererWith($replies, $this->tools), $this->tools);
    }

    /** @param array<string, mixed> $with */
    private function kept(AiConversation $talk, string $role, string $words, array $with): void
    {
        $talk->messages()->create($with + [
            'role' => $role, 'content' => $words, 'state' => AiMessage::ANSWERED, 'company_ids' => [$this->alpha->id, $this->beta->id],
            'connection_ids' => [$this->alpha->odoo_connection_id, $this->beta->odoo_connection_id], 'evidence' => ['calls' => []], 'created_at' => now(),
        ]);
    }
}
