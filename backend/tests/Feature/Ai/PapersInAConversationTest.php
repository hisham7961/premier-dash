<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Answer\Block;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksTheAssistant;
use Tests\Support\KeepsLegalDocuments;
use Tests\TestCase;

/**
 * An answer about a paper, after it was given.
 *
 * It is replayed to a model with the next question, and it is read again next month. The first may not
 * say whom the paper names, and neither may be a way round what became of the paper since.
 */
final class PapersInAConversationTest extends TestCase
{
    use AsksTheAssistant;
    use KeepsLegalDocuments;
    use RefreshDatabase;

    private const HOLDER = 'Sample Person One';

    /** What the reader was told, with the names put back in it. */
    private const ANSWER = 'It belongs to Sample Person One, who trades as Cedarline Trading.';

    private int $licence;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepLegalDocuments();
        $this->switchTheAssistantOn();
        $this->licence = (int) $this->file($this->pdf([
            "TRADE LICENCE\nLicence No: CN-1234567\nTrade Name: Cedarline Trading\nLicensee: ".self::HOLDER."\nExpiry Date: 31/01/2027",
        ]), 'licence.pdf', ['classification' => DocumentCategory::COMMERCIAL_LICENCE])['id'];
    }

    #[Test]
    public function whoever_a_paper_names_goes_out_as_a_reference_with_the_next_question_too(): void
    {
        $reader = $this->reader();
        $conversation = $this->answered($reader);
        $this->theModelAnswers(1);

        $this->askOn($conversation, $reader);
        $sent = $this->wordsSentToTheModel();

        self::assertStringContainsString('who trades as', $sent, 'the earlier answer was not replayed, so nothing was shown to be missing from it');
        self::assertStringNotContainsString(self::HOLDER, $sent);
        self::assertStringNotContainsString('Cedarline', $sent);
    }

    #[Test]
    public function an_answer_about_a_paper_marked_privileged_since_goes_with_the_paper(): void
    {
        [$reader, $counsel] = [$this->reader(), $this->counsel()];
        [$theirs, $counsels] = [$this->answered($reader, fromItsPage: true), $this->answered($counsel, fromItsPage: true)];
        self::assertStringContainsString(self::HOLDER, $this->readBack($theirs, $reader));

        $this->actingAs($counsel)->postJson($this->documentsUrl().'/'.$this->licence.'/privilege', ['reason' => 'Part of the advice'])->assertOk();

        // To a reader without the key there is no such paper, so neither the answer nor the question is there.
        $shown = $this->readBack($theirs, $reader);
        self::assertSame([2, true], [json_decode($shown, true)['meta']['withheld'], json_decode($shown, true)['data']['title_withheld']]);
        self::assertStringNotContainsString(self::HOLDER, $shown);
        self::assertStringNotContainsString('#'.$this->licence, $shown);
        self::assertStringContainsString(self::HOLDER, $this->readBack($counsels, $counsel));

        // And no model is told it again, whoever is asking.
        $this->theModelAnswers(2);
        $this->askOn($theirs, $reader);
        $this->askOn($counsels, $counsel);

        self::assertCount(2, $this->sentToTheModel());
        self::assertStringNotContainsString('who trades as', $this->wordsSentToTheModel());
    }

    /** A paper can be filed under two companies, and an answer about it given while one of them was on show. */
    #[Test]
    public function an_answer_about_a_paper_goes_with_every_company_the_paper_was_filed_under(): void
    {
        $reader = $this->reader();
        $conversation = $this->answered($reader, fromItsPage: true);
        self::assertStringContainsString(self::HOLDER, $this->readBack($conversation, $reader));

        // They keep the company the answer was given for, and never held the other.
        $file = DB::table('legal_documents')->where('id', $this->licence)->value('ai_attachment_id');
        DB::table('ai_attachments')->where('id', $file)->update(['company_ids' => json_encode([(int) $this->cedarBooks->id, (int) $this->harbourBooks->id])]);

        $shown = $this->readBack($conversation, $reader);
        self::assertSame([2, true], [json_decode($shown, true)['meta']['withheld'], json_decode($shown, true)['data']['title_withheld']]);
        self::assertStringNotContainsString(self::HOLDER, $shown);

        $this->theModelAnswers(1);
        $this->askOn($conversation, $reader);
        self::assertCount(1, $this->sentToTheModel());
        self::assertStringNotContainsString('who trades as', $this->wordsSentToTheModel());
    }

    private function reader(): User
    {
        return $this->person([Permissions::AI_USE, Permissions::LEGAL_VIEW]);
    }

    private function counsel(): User
    {
        return $this->person([
            Permissions::AI_USE, Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
            Permissions::LEGAL_VIEW_PRIVILEGED, Permissions::LEGAL_MANAGE_DOCUMENTS,
        ]);
    }

    /** A conversation in which the paper was read out, as it is kept. */
    private function answered(User $reader, bool $fromItsPage = false): AiConversation
    {
        $scope = ['company_ids' => [(int) $this->cedarBooks->id], 'connection_ids' => [(int) $this->cedarBooks->odoo_connection_id]];
        $turn = $scope + ['state' => AiMessage::ANSWERED, 'legal_entity_ids' => [(int) $this->cedar->id], 'created_at' => now()];
        $conversation = AiConversation::query()->create($scope + ['user_id' => $reader->id, 'locale' => 'en', 'title' => 'Whose is this?']);

        $conversation->messages()->create($turn + [
            'role' => AiMessage::USER, 'content' => 'Whose is this?',
            'asked_about' => $fromItsPage ? ['kind' => AskedAbout::AGREEMENT, 'id' => (string) $this->licence, 'label' => '#'.$this->licence] : null,
        ]);
        $conversation->messages()->create($turn + [
            'role' => AiMessage::ASSISTANT, 'content' => self::ANSWER, 'blocks' => [Block::paragraph(self::ANSWER)], 'required_permissions' => [Permissions::LEGAL_VIEW],
        ])->sources()->create([
            'kind' => 'legal_document', 'record_id' => (string) $this->licence, 'label' => 'Commercial licence', 'legal_entity_id' => (int) $this->cedar->id,
        ]);

        return $conversation;
    }

    /** One engine for all the questions of a test, because a route keeps the one it was first given. */
    private function theModelAnswers(int $times): void
    {
        $this->instance(Answers::class, $this->answererWith(array_fill(0, $times, $this->modelSays('It ends in January.')), app(ToolRegistry::class)));
    }

    private function askOn(AiConversation $conversation, User $by): void
    {
        $this->actingAs($by)->postJson('/api/v1/ai/conversations/ask', ['conversation_id' => $conversation->id, 'question' => 'And when does it end?'])->assertCreated();
    }

    private function readBack(AiConversation $conversation, User $by): string
    {
        return (string) $this->actingAs($by)->getJson('/api/v1/ai/conversations/'.$conversation->id)->assertOk()->getContent();
    }
}
