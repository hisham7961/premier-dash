<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Answer\Block;
use App\Domain\Ai\Tools\Definitions\LegalContractDraftTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Legal\Documents\Contracts\ClauseAsked;
use App\Domain\Legal\Documents\Contracts\ClauseWorded;
use App\Domain\Legal\Documents\Contracts\WordsAClause;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerCycle;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Approval;
use App\Models\LegalContractText;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalOfficerMandate;
use App\Models\LegalOfficerRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Reporting\RequiresPdfToolchain;
use Tests\Support\KeepsLegalDocuments;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * Writing a contract: whose yes its words need, what stays open in them, what a model is told, and who
 * reads any of it. The clauses are invented and say nothing a contract would.
 */
final class ContractDraftingTest extends TestCase
{
    use KeepsLegalDocuments;
    use RefreshDatabase;
    use RequiresPdfToolchain;
    use SignsInAfresh;

    private const LABEL = 'Distribution in the north';

    private const THEM = 'Sample Distribution FZE';

    private const PRICED = ['value' => ['amount' => '12500.500', 'currency' => 'KWD']];

    private User $writer;

    private User $approver;

    /** @var WordsAClause&object{said: ClauseWorded, asked: list<ClauseAsked>} */
    private object $model;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-20 09:00', 'Asia/Kuwait'));
        $this->keepLegalDocuments();

        $reads = [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::FINANCE_VIEW];
        $this->writer = $this->person([...$reads, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::AI_USE]);
        $this->approver = $this->person([...$reads, Permissions::LEGAL_APPROVE_ACTIONS]);

        $this->model = new class implements WordsAClause
        {
            public ClauseWorded $said;

            /** @var list<ClauseAsked> */
            public array $asked = [];

            public function whyNot(): ?array
            {
                return null;
            }

            public function word(ClauseAsked $asked, User $payer): ClauseWorded
            {
                $this->asked[] = $asked;

                return $this->said;
            }
        };
        $this->app->instance(WordsAClause::class, $this->model);
    }

    #[Test]
    public function a_draft_begins_from_words_that_were_approved_and_from_no_later_ones(): void
    {
        $template = $this->template(approved: false);
        $asked = $this->on($template, 'approval-request')->assertCreated()->json('data.approval');

        // Writing words is no right to approve them, and asking for a yes is not one.
        $this->decide($asked, $this->writer)->assertForbidden();
        $this->begin($template)->assertUnprocessable()->assertJsonPath('problems', ['template_not_in_use']);

        $this->decide($asked)->assertOk();
        $first = $this->begin($template)->assertCreated()->json('data');
        self::assertSame(['id' => $template, 'version' => 1], array_intersect_key($first['template'], ['id' => 1, 'version' => 1]));

        // A change is approved by nobody yet, and drafts go on being made from what was.
        $clauses = $this->read($template)['clauses'];
        $clauses[0]['text'] .= ' Changed since.';
        $this->on($template, 'versions', ['based_on_version' => 1, 'clauses' => $clauses])->assertOk()
            ->assertJsonPath('data.state', 'in_work')->assertJsonPath('data.version_in_use', 1);
        self::assertStringNotContainsString('Changed since', (string) json_encode($this->begin($template)->assertCreated()->json('data.clauses')));
    }

    #[Test]
    public function a_draft_the_assistant_offered_is_begun_once(): void
    {
        $asked = ['kind' => 'draft', 'template_id' => $this->template()];
        $conversation = AiConversation::query()->create(['user_id' => $this->writer->id, 'locale' => 'en', 'title' => 'A contract', 'company_ids' => [], 'connection_ids' => []]);
        $answer = $conversation->messages()->create([
            'role' => AiMessage::ASSISTANT, 'state' => AiMessage::ANSWERED, 'content' => 'It can be begun.', 'company_ids' => [], 'connection_ids' => [], 'created_at' => now(),
            'blocks' => [Block::offer(['key' => 'legal_contract_draft', 'path' => '/legal/entities/'.$this->cedar->id.'/contract-texts', 'parameters' => $asked, 'can_make' => true])],
        ]);

        $first = $this->callAs($this->writer, 'POST', $this->texts(), $asked + ['offered_in' => $answer->id])->assertCreated()->json('data.id');
        $this->callAs($this->writer, 'POST', $this->texts(), $asked + ['offered_in' => $answer->id])->assertOk()->assertExactJson(['data' => ['id' => $first, 'legal_entity_id' => $this->cedar->id]]);
        self::assertSame(1, LegalContractText::query()->withoutGlobalScopes()->where('kind', 'draft')->count());
    }

    #[Test]
    public function what_is_not_on_record_stays_open_by_name_and_keeps_the_draft_from_being_approved(): void
    {
        $draft = $this->draft($this->entry());

        self::assertStringContainsString('between Cedarline Trading and '.self::THEM, (string) $draft['clauses'][0]['text']);
        // Neither guessed nor left out.
        self::assertStringContainsString('[Storage terms]', (string) $draft['clauses'][1]['text']);
        self::assertSame(['Storage terms'], array_column($draft['open']['places'], 'name'));
        $this->on($draft['id'], 'approval-request')->assertUnprocessable()->assertJsonPath('problems', ['open_places']);

        $filled = $this->on($draft['id'], 'places', ['based_on_version' => 1, 'places' => [['name' => 'Storage terms', 'value' => 'Kept dry.']]])
            ->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.open_places', 0)->json('data');
        $asked = $this->on($draft['id'], 'approval-request')->assertCreated()->json('data.approval');

        // Changed while it waits: nobody is left deciding on words that are gone.
        $clauses = $filled['clauses'];
        $clauses[1]['text'] .= ' And cool.';
        $this->on($draft['id'], 'versions', ['based_on_version' => 2, 'clauses' => $clauses])->assertOk();
        self::assertSame(Approval::SUPERSEDED, Approval::query()->withoutGlobalScopes()->findOrFail($asked['id'])->status);

        $this->decide($this->on($draft['id'], 'approval-request')->assertCreated()->json('data.approval'))->assertOk();
        self::assertSame('approved', $this->read($draft['id'])['state']);

        // And the yes was to that version.
        $clauses[1]['text'] = 'Somewhere else.';
        $after = $this->on($draft['id'], 'versions', ['based_on_version' => 3, 'clauses' => $clauses])->assertOk()->json('data');
        self::assertSame('in_work', $after['state']);
        self::assertSame([4 => false, 3 => true, 2 => false, 1 => false], array_column($after['versions'], 'approved', 'version'));
    }

    #[Test]
    public function a_model_is_told_what_a_clause_is_about_and_its_words_wait_for_a_person(): void
    {
        $draft = $this->draft($this->entry());
        $key = $draft['clauses'][1]['key'];
        $words = fn (string $says): TestResponse => $this->on($draft['id'], 'wording', ['based_on_version' => 1, 'clause' => $key, 'says' => $says]);

        foreach (['Say what Cedarline Trading does' => 'names_somebody', 'Say what '.self::THEM.' does' => 'names_somebody', 'Say that 40 is due' => 'gives_a_figure'] as $says => $why) {
            $words($says)->assertUnprocessable()->assertJsonPath('problems', [$why]);
        }

        self::assertSame([], $this->model->asked);

        // A figure and a law are what it would have made up, and nobody is shown them.
        foreach (['Pay within thirty days.' => 'model_gave_a_figure', 'As the Civil Code says.' => 'model_named_a_law'] as $answer => $why) {
            $this->model->said = ClauseWorded::said($answer, null, 'synthetic-model');
            $words('Say who looks after the goods')->assertUnprocessable()->assertJsonPath('problems', [$why])->assertDontSee($answer);
        }

        self::assertEquals(new ClauseAsked('Distribution or agency', 'Storage', 'Say who looks after the goods', ['en']), $this->model->asked[0]);

        $this->model->said = ClauseWorded::said('[Our name] looks after the goods.', null, 'synthetic-model');
        $worded = $words('Say who looks after the goods')->assertOk()->assertJsonPath('data.by_model', 1)->json('data.clauses.1');
        self::assertSame(['model', 'synthetic-model', '[Our name] looks after the goods.'], [$worded['by'], $worded['model'], $worded['text']]);

        $this->on($draft['id'], 'places', ['based_on_version' => 2])->assertOk()->assertJsonPath('data.open_places', 0);
        $this->on($draft['id'], 'approval-request')->assertUnprocessable()->assertJsonPath('problems', ['by_a_model']);

        // Taken out and put in again they are the model's words still, in the next version or in a later one.
        $save = fn (int $on, array $clauses): array => $this->on($draft['id'], 'versions', ['based_on_version' => $on, 'clauses' => array_values($clauses)])->assertOk()->json('data');
        $clauses = $this->read($draft['id'])['clauses'];
        $sent = static fn (array $clause): array => array_intersect_key($clause, array_flip(['key', 'heading', 'heading_ar', 'text', 'text_ar']));
        $bare = [...array_map($sent, $clauses), 1 => array_diff_key($sent($clauses[1]), ['key' => null])];
        $bare[0]['heading'] = 'Another heading';
        self::assertSame(1, $save(3, $bare)['by_model']);
        self::assertSame(0, $save(4, array_diff_key($bare, [1 => null]))['by_model']);
        $back = $save(5, $bare);
        self::assertSame([1, 'model'], [$back['by_model'], $back['clauses'][1]['by']]);
        $key = $back['clauses'][1]['key'];
        $this->on($draft['id'], 'approval-request')->assertUnprocessable()->assertJsonPath('problems', ['by_a_model']);

        // Somebody who read it makes it the company's own, and it stays said where it came from.
        $taken = $this->on($draft['id'], 'wording-accepted', ['based_on_version' => 6, 'clause' => $key])->assertOk()->json('data.clauses.1');
        self::assertSame(['person', 'synthetic-model', $this->writer->name], [$taken['by'], $taken['model'], $taken['taken_over_by']]);
        $this->on($draft['id'], 'approval-request')->assertCreated();
    }

    #[Test]
    public function having_a_clause_worded_takes_the_use_of_the_assistant(): void
    {
        $draft = $this->draft($this->entry());
        $this->model->said = ClauseWorded::said('[Our name] looks after the goods.', null, 'synthetic-model');
        $writes = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_DOCUMENTS]);

        $this->callAs($writes, 'GET', $this->texts('/'.$draft['id']))->assertOk()->assertJsonPath('data.may_write', true)
            ->assertJsonPath('data.model', ['can_be_asked' => false, 'why_not' => MissingPermission::field(Permissions::AI_USE, $writes)]);
        $this->on($draft['id'], 'wording', ['based_on_version' => 1, 'clause' => $draft['clauses'][1]['key'], 'says' => 'Say who looks after the goods'], $writes)
            ->assertForbidden();

        self::assertSame([], $this->model->asked);
        self::assertSame(['can_be_asked' => true, 'why_not' => null], $this->read($draft['id'])['model']);
    }

    /** What is asked of a model is searched for the names on record. Whoever may not read them learns nothing from trying some. */
    #[Test]
    public function a_guess_at_whom_a_contract_is_with_is_not_answered(): void
    {
        $draft = $this->draft($this->entry());
        $noNames = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::AI_USE]);

        foreach ([self::THEM, 'Another Distribution FZE'] as $guess) {
            foreach ([$draft['clauses'][1]['key'], 'no-such-clause'] as $clause) {
                $this->on($draft['id'], 'wording', ['based_on_version' => 1, 'clause' => $clause, 'says' => 'Say what '.$guess.' does'], $noNames)
                    ->assertUnprocessable()->assertJsonPath('problems', ['needs:'.Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
            }
        }

        self::assertSame([], $this->model->asked);
    }

    #[Test]
    public function whoever_may_not_read_the_names_reads_no_word_of_a_draft_and_neither_writes_nor_approves_one(): void
    {
        $draft = $this->draft($this->entry(self::PRICED), priced: true);
        self::assertStringContainsString('12,500.500', (string) $draft['clauses'][2]['text']);
        $asked = $this->finished($draft);

        $noNames = $this->person([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_APPROVE_ACTIONS]);
        // The price in a draft costs what it costs in the register.
        $noMoney = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_APPROVE_ACTIONS]);

        foreach ([[$noNames, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES], [$noMoney, Permissions::FINANCE_VIEW]] as [$reader, $lacks]) {
            $seen = $this->callAs($reader, 'GET', $this->texts('/'.$draft['id']))->assertOk()
                ->assertDontSee(self::THEM)->assertDontSee('12,500.500')->json('data');
            self::assertSame([[], [], false], [$seen['clauses'], $seen['filled'], $seen['may_write']]);
            self::assertFalse($seen['approval']['may_decide'], 'nobody says yes to words they may not read');
            self::assertSame([], $this->callAs($reader, 'GET', $this->texts('/'.$draft['id'].'/versions/1'))->assertOk()->assertDontSee(self::THEM)->json('data.clauses'));

            $this->on($draft['id'], 'places', ['based_on_version' => 2], $reader)->assertUnprocessable()->assertJsonPath('problems', ['needs:'.$lacks]);
            $this->decide($asked, $reader)->assertForbidden();
        }

        // Its title may say whom it is with.
        $this->on($draft['id'], 'versions', ['based_on_version' => 2, 'clauses' => []], $this->onlooker())->assertForbidden();
        self::assertTrue($this->callAs($noNames, 'GET', $this->texts('?kind=draft'))->assertOk()->json('data.0.masked'));
        self::assertSame(Approval::PENDING, Approval::query()->withoutGlobalScopes()->findOrFail($asked['id'])->status);
    }

    #[Test]
    public function nothing_of_another_company_is_written_from_or_come_to(): void
    {
        $theirs = $this->person($this->writer->permissionKeys(), $this->harbour, $this->harbourBooks);
        $approves = $this->person($this->approver->permissionKeys(), $this->harbour, $this->harbourBooks);
        $template = $this->template(by: $theirs, approver: $approves, for: $this->harbour);
        $entry = $this->entry(by: $theirs, for: $this->harbour);
        $mine = $this->draft($this->entry());

        $this->begin($template)->assertUnprocessable()->assertJsonPath('problems', ['template_not_in_use']);
        $this->begin($mine['template']['id'], $entry)->assertUnprocessable()->assertJsonPath('problems', ['unknown_contract']);

        // Neither under their own company nor under this one.
        foreach ([$this->cedar, $this->harbour] as $under) {
            $this->callAs($this->writer, 'GET', $this->texts('/'.$template, $under))->assertNotFound();
            $this->callAs($this->writer, 'POST', $this->texts('/'.$template.'/ending', $under), ['because' => 'Not ours'])->assertNotFound();
            $this->callAs($theirs, 'GET', $this->texts('/'.$mine['id'], $under))->assertNotFound();
        }

        self::assertNull(LegalContractText::query()->withoutLegalEntityScope()->findOrFail($template)->ended_at);
    }

    #[Test]
    public function one_contract_is_written_in_one_place_at_a_time(): void
    {
        $entry = $this->entry();
        $draft = $this->draft($entry);
        $again = fn (): TestResponse => $this->begin($draft['template']['id'], $entry);

        $again()->assertUnprocessable()->assertJsonPath('problems', ['already_being_drafted']);
        $this->on($draft['id'], 'ending', ['because' => 'Begun from the wrong words'])->assertOk()->assertJsonPath('data.state', 'put_aside');
        $this->on($draft['id'], 'places', ['based_on_version' => 1])->assertUnprocessable()->assertJsonPath('problems', ['ended']);

        $again()->assertCreated();
    }

    /** The draft is a paper in the archive, and no contract. */
    #[Test]
    public function the_paper_of_a_draft_says_so_and_goes_nowhere(): void
    {
        $this->requireHeadlessBrowser();
        $this->requirePdfText();
        $entry = $this->entry();
        $draft = $this->draft($entry);
        // Long enough for more than one page.
        $clauses = $draft['clauses'];
        $clauses[1]['text'] = str_repeat('Invented words that say nothing. ', 250);
        $this->on($draft['id'], 'versions', ['based_on_version' => 1, 'clauses' => $clauses])->assertOk();
        $this->decide($this->on($draft['id'], 'approval-request')->assertCreated()->json('data.approval'))->assertOk();

        $printed = $this->read($draft['id'])['paper'];
        self::assertSame(2, $printed['of_version'], 'the paper is of the words that were approved');
        $paper = LegalDocument::query()->withoutLegalEntityScope()->findOrFail($printed['id']);
        self::assertSame([LegalDocument::DRAFT, 'contract'], [$paper->state, $paper->classification]);
        $its = $this->documentsUrl().'/'.$paper->id;
        $this->callAs($this->writer, 'GET', $its)->assertOk()->assertJsonPath('data.drafted_as.id', $draft['id'])
            ->assertJsonPath('data.file.state', 'extracted')->assertJsonPath('data.may_be_redacted', false);

        // Its words are the draft's own. No reader puts its guess in their place, and no copy leaves "draft" out.
        $this->callAs($this->writer, 'POST', $its.'/readings')->assertUnprocessable()->assertJsonPath('problems', ['is_a_draft:document']);
        $this->callAs($this->writer, 'POST', $its.'/redacted-copies', ['passages' => [['text' => self::THEM, 'kind' => 'commercial']], 'reason' => 'For the bank'])
            ->assertUnprocessable()->assertJsonPath('problems', ['paper_is_a_draft']);

        $pages = $this->pagesOf($this->callAs($this->writer, 'GET', $its.'/download')->assertOk()->streamedContent());
        self::assertGreaterThan(1, count($pages));

        foreach ($pages as $page) {
            self::assertStringContainsString('Draft, version 2', $page, 'also after its words were approved');
            self::assertStringContainsString('Not signed.', $page);
        }

        // Approved or not, it is neither the paper of the contract nor the contract as it was signed.
        $this->callAs($this->writer, 'PATCH', '/api/v1/legal/entities/'.$this->cedar->id.'/compliance-records/'.$entry, ['legal_document_id' => $paper->id])->assertUnprocessable();
        $this->on($draft['id'], 'ending', ['document_id' => $paper->id])->assertUnprocessable()->assertJsonPath('problems', ['unknown_paper']);

        // Nor with anybody outside.
        $keeps = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_MANAGE_ADVISORS]);
        $rooms = '/api/v1/legal/entities/'.$this->cedar->id.'/data-rooms';
        $room = $this->callAs($keeps, 'POST', $rooms, [
            'name' => 'Papers for a loan', 'recipient' => 'Cobble Bank', 'purpose' => 'To consider a loan',
            'from' => '2027-01-20', 'until' => '2027-02-10', 'documents' => [],
        ])->assertCreated()->json('data.id');
        $this->callAs($keeps, 'POST', $rooms.'/'.$room.'/documents', ['document_id' => $paper->id, 'allows' => 'view'])
            ->assertUnprocessable()->assertJsonPath('problems', ['paper_is_a_draft']);

        // What came back signed is a paper of its own, and the draft has done its work. A copy of it with passages taken out is not it.
        $signed = $this->file($this->contractPaper(), 'signed.pdf', ['classification' => 'contract'], $this->writer);
        $copy = LegalDocument::query()->withoutLegalEntityScope()->findOrFail($signed['id'])->replicate();
        $copy->forceFill(['redacted_from_id' => $signed['id'], 'redacted_from_sha256' => hash('sha256', 'signed'), 'redaction' => ['passages' => 1]])->save();
        $this->on($draft['id'], 'ending', ['document_id' => $copy->id])->assertUnprocessable()->assertJsonPath('problems', ['unknown_paper']);
        $this->on($draft['id'], 'ending', ['document_id' => $signed['id']])->assertOk()
            ->assertJsonPath('data.state', 'signed')->assertJsonPath('data.signed_paper.id', $signed['id']);
        self::assertSame(LegalDocument::RETIRED, $paper->fresh()->state);
    }

    #[Test]
    public function the_assistant_offers_a_draft_and_tells_a_model_neither_the_name_nor_the_amount(): void
    {
        $entry = $this->entry(self::PRICED);
        $template = $this->template(priced: true);
        $offered = $this->offeredTo($this->writer);
        $told = (string) json_encode($offered->payload(), JSON_UNESCAPED_UNICODE);

        self::assertStringContainsString('number '.$entry, $told);

        foreach ([self::LABEL, self::THEM, '12500', '12,500', 'Sample terms'] as $kept) {
            self::assertStringNotContainsString($kept, $told);
        }

        // The reader sees which contract it is, and it is their press that writes one.
        self::assertStringContainsString(self::LABEL, (string) $offered->offers[0]['about']);
        self::assertSame(0, LegalContractText::query()->withoutLegalEntityScope()->drafts()->count());
        self::assertSame([$template, $entry], [$offered->offers[0]['parameters']['template_id'], $offered->offers[0]['parameters']['record_id']]);
        $this->callAs($this->writer, 'POST', '/api/v1'.$offered->offers[0]['path'], $offered->offers[0]['parameters'])->assertCreated();

        $noNames = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS]);
        self::assertSame([false], array_values(array_unique(array_column($this->offeredTo($noNames)->offers, 'can_make'))));
    }

    #[Test]
    public function the_officer_begins_a_draft_only_where_exactly_one_approved_template_fits(): void
    {
        $turn = $this->officerThatDrafts();
        $drafts = static fn (): array => LegalContractText::query()->withoutLegalEntityScope()->drafts()->orderBy('id')->pluck('compliance_record_id')->all();

        $first = $this->entry();
        $waiting = $this->template(approved: false);
        $turn('asked:none');
        self::assertSame([], $drafts(), 'words nobody approved');

        $this->decide($this->on($waiting, 'approval-request')->assertCreated()->json('data.approval'))->assertOk();
        $turn('asked:one');
        $turn('asked:again');
        self::assertSame([$first], $drafts());

        // Which of two a business wants is not guessed.
        $this->template();
        $this->entry();
        $turn('asked:two');
        self::assertSame([$first], $drafts());
        self::assertSame('in_work', $this->read((int) LegalContractText::query()->withoutLegalEntityScope()->drafts()->value('id'))['state'], 'a draft waits for a person');
    }

    /** It works with the rights of whoever let it, and they wrote nothing. */
    #[Test]
    public function a_draft_the_officer_drew_up_says_so_and_names_a_person_only_for_what_they_wrote_later(): void
    {
        $template = $this->template();
        $this->entry();
        $this->officerThatDrafts()('asked:one');
        $its = $this->read((int) LegalContractText::query()->withoutLegalEntityScope()->drafts()->sole()->id);
        $theirs = $this->begin($template, $this->entry())->assertCreated()->json('data');
        $writer = static fn (array $row): array => [$row['written_by'], $row['by_the_officer']];

        self::assertSame(['made', 'draft', 'contracts'], array_map(static fn (string $of): string => $its['from_the_officer'][$of]['code'], ['part', 'stands_as', 'because']));
        self::assertSame([null, [null, true], [[null, true]]], [$its['made_by'], $writer($its), array_map($writer, $its['versions'])]);
        self::assertSame([null, $this->writer->name, [$this->writer->name, false]], [$theirs['from_the_officer'], $theirs['made_by'], $writer($theirs)]);

        $listed = fn (): array => array_map($writer, array_column($this->callAs($this->writer, 'GET', $this->texts('?kind=draft'))->assertOk()->json('data'), null, 'id'));
        self::assertEquals([$its['id'] => [null, true], $theirs['id'] => [$this->writer->name, false]], $listed());

        // The first words stay the officer's, whoever writes on.
        $clauses = $its['clauses'];
        $clauses[1]['text'] = 'Kept dry.';
        $later = $this->on($its['id'], 'versions', ['based_on_version' => 1, 'clauses' => $clauses])->assertOk()->json('data');
        self::assertSame([null, [$this->writer->name, false], [[$this->writer->name, false], [null, true]]], [$later['made_by'], $writer($later), array_map($writer, $later['versions'])]);
        self::assertSame([$this->writer->name, false], $listed()[$its['id']]);
        self::assertSame([null, true], $writer($this->callAs($this->writer, 'GET', $this->texts('/'.$its['id'].'/versions/1'))->assertOk()->json('data')));
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    /** @return Closure(string): void one turn of the legal officer, which somebody let draw up drafts by itself */
    private function officerThatDrafts(): Closure
    {
        $keeper = $this->person([...$this->writer->permissionKeys(), Permissions::LEGAL_MANAGE_SETTINGS]);
        $this->callAs($keeper, 'PUT', '/api/v1/legal/entities/'.$this->cedar->id.'/officer/leave', ['operations' => [AutonomyCatalogue::DRAFT_TEXTS], 'cadence' => 'daily', 'hour' => 6])->assertOk();

        return static function (string $slot) use ($keeper): void {
            app(OfficerCycle::class)->turn(LegalOfficerMandate::query()->withoutGlobalScopes()->sole(), $slot, LegalOfficerRun::ASKED, (int) $keeper->id);
        };
    }

    private function texts(string $rest = '', ?LegalEntity $entity = null): string
    {
        return '/api/v1/legal/entities/'.($entity ?? $this->cedar)->id.'/contract-texts'.$rest;
    }

    /** @param  array<string, mixed>  $body */
    private function on(int $text, string $act, array $body = [], ?User $by = null, ?LegalEntity $entity = null): TestResponse
    {
        return $this->callAs($by ?? $this->writer, 'POST', $this->texts('/'.$text.'/'.$act, $entity), $body);
    }

    /** @return array<string, mixed> */
    private function read(int $text): array
    {
        return $this->callAs($this->writer, 'GET', $this->texts('/'.$text))->assertOk()->json('data');
    }

    /** @param  array<string, mixed>  $asked */
    private function decide(array $asked, ?User $by = null): TestResponse
    {
        return $this->callAs($by ?? $this->approver, 'POST', '/api/v1/legal/approvals/'.$asked['id'].'/approval', ['seen_digest' => $asked['payload_digest']]);
    }

    private function template(?User $by = null, ?User $approver = null, ?LegalEntity $for = null, bool $approved = true, bool $priced = false): int
    {
        $made = (int) $this->callAs($by ?? $this->writer, 'POST', $this->texts(entity: $for), [
            'kind' => 'template', 'contract_type' => 'distribution', 'language' => 'en', 'title' => 'Sample terms', 'title_ar' => 'شروط تجريبية',
            'clauses' => [
                ['heading' => 'Parties', 'text' => 'This is between [Our name] and [The other party].'],
                ['heading' => 'Storage', 'text' => '[Storage terms]'],
                ...($priced ? [['heading' => 'Price', 'text' => 'The value is [Contract value].']] : []),
            ],
        ])->assertCreated()->json('data.id');

        if ($approved) {
            $this->decide($this->on($made, 'approval-request', by: $by, entity: $for)->assertCreated()->json('data.approval'), $approver)->assertOk();
        }

        return $made;
    }

    /**
     * A contract on the register that has no paper yet.
     *
     * @param  array<string, mixed>  $fields
     */
    private function entry(array $fields = [], ?User $by = null, ?LegalEntity $for = null): int
    {
        return (int) $this->callAs($by ?? $this->writer, 'POST', '/api/v1/legal/entities/'.($for ?? $this->cedar)->id.'/compliance-records', [
            'kind' => 'contract', 'label' => self::LABEL, 'label_ar' => 'التوزيع في الشمال', 'retain_until' => '2035-01-01',
            'fields' => $fields + ['contract_type' => 'distribution', 'parties' => [($for ?? $this->cedar)->name, self::THEM], 'starts_on' => '2027-04-01', 'open_ended' => true],
        ])->assertCreated()->json('data.id');
    }

    private function begin(int $template, ?int $entry = null): TestResponse
    {
        return $this->callAs($this->writer, 'POST', $this->texts(), ['kind' => 'draft', 'template_id' => $template, 'record_id' => $entry]);
    }

    /** @return array<string, mixed> a draft of one contract, as whoever wrote it reads it */
    private function draft(int $entry, bool $priced = false): array
    {
        return $this->begin($this->template(priced: $priced), $entry)->assertCreated()->json('data');
    }

    /**
     * Fill what is open in a draft and ask for somebody's yes.
     *
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed> the request
     */
    private function finished(array $draft): array
    {
        $this->on($draft['id'], 'places', ['based_on_version' => $draft['version'], 'places' => array_map(
            static fn (array $place): array => ['name' => $place['name'], 'value' => 'as agreed'], $draft['open']['places'],
        )])->assertOk();

        return $this->on($draft['id'], 'approval-request')->assertCreated()->json('data.approval');
    }

    /** @return list<string> the text of each page */
    private function pagesOf(string $pdf): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'draft');
        file_put_contents($path, $pdf);
        $text = (string) shell_exec('pdftotext -layout '.escapeshellarg($path).' - 2>/dev/null');
        unlink($path);

        return array_values(array_filter(array_map(trim(...), explode("\f", $text))));
    }

    private function offeredTo(User $reader): ToolResult
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($reader->fresh());
        app(CompanyContext::class)->resolve($reader->fresh(), null);
        app(LegalEntityContext::class)->resolve($reader->fresh());

        return app(LegalContractDraftTool::class)->run([], new ToolContext($reader->fresh(), app(CompanyContext::class), 'en'));
    }
}
