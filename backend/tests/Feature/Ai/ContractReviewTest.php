<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Chat\Intents;
use App\Domain\Ai\Chat\Subjects;
use App\Domain\Ai\Privacy\Minimiser;
use App\Domain\Ai\Tools\Definitions\LegalContractReviewTool;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\Reading\Clause;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClassConstant;
use Tests\Support\AsksTheAssistant;
use Tests\Support\KeepsLegalDocuments;
use Tests\TestCase;

/**
 * The review of a contract, from the button on its page to what comes back.
 *
 * The client says which contract and nothing else. What leaves for a hosted model is which clauses were
 * looked for and where they are: never who the other side is, and never a word that was agreed with them.
 */
final class ContractReviewTest extends TestCase
{
    use AsksTheAssistant;
    use KeepsLegalDocuments;
    use RefreshDatabase;

    private const OTHER_SIDE = 'Sample Distribution FZE';

    private int $contract;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepLegalDocuments();
        $this->switchTheAssistantOn();
        $this->contract = (int) $this->file($this->contractPaper(), 'contract.pdf', [
            'classification' => DocumentCategory::CONTRACT, 'title' => 'Agreement with '.self::OTHER_SIDE,
        ])['id'];
    }

    /** Left out of one of them, a kind of record is a button that is always refused, or a name that leaves. */
    #[Test]
    public function every_kind_of_record_is_known_in_each_place_it_has_to_be_known_in(): void
    {
        $specialists = (new ReflectionClassConstant(TaskClassifier::class, 'SUBJECTS'))->getValue();
        $everything = $this->userWithEverything([$this->cedarBooks->id]);
        $nothing = $this->userWith([Permissions::AI_USE], [$this->cedarBooks->id]);

        self::assertContains(AskedAbout::AGREEMENT, AskedAbout::kinds());

        foreach (AskedAbout::kinds() as $kind) {
            self::assertCount(2, array_filter(AskedAbout::nouns()[$kind] ?? []), "{$kind} has no name");
            self::assertTrue(Subjects::readableBy($everything, $kind) && ! Subjects::readableBy($nothing, $kind), "{$kind} has no permission of its own");
            self::assertNotSame([], Intents::byKind()[$kind] ?? [], "{$kind} offers no question");
            self::assertArrayHasKey($kind, $specialists, "{$kind} has no specialist");
        }

        $this->contextFor($this->reader());
        app(LegalEntityContext::class)->resolve($this->reader());
        $named = app(Subjects::class)->namedIn(AskedAbout::AGREEMENT, (string) $this->contract);

        self::assertContains(self::OTHER_SIDE, array_column($named, 'name'));
        self::assertSame([], array_diff(array_column($named, 'kind'), array_keys(Minimiser::KINDS)));
    }

    #[Test]
    public function a_number_is_sent_and_a_table_of_every_clause_looked_for_comes_back(): void
    {
        $this->theModelReviewsItAndSays('Two of its clauses deserve a second look.');

        $answer = $this->askAboutIt(['intent' => Intents::REVIEW])->assertCreated()->json('data');
        $table = collect($answer['message']['blocks'])->firstWhere('type', 'table');
        $rows = collect($table['rows']);

        self::assertSame('Clauses found in the contract', $table['title']);
        self::assertEqualsCanonicalizing(
            array_map(static fn (string $clause): string => Clause::labels()[$clause]['en'], Clause::IN_A_CONTRACT),
            $rows->pluck('clause')->unique()->values()->all(),
        );
        // What was looked for and not found is a line too, and it is not told as absent.
        self::assertSame('Looked for, not found', $rows->firstWhere('clause', 'Exclusivity')['found']);
        self::assertSame(['Found', 'Yes'], [$rows->firstWhere('clause', 'Indemnity')['found'], $rows->firstWhere('clause', 'Indemnity')['look']]);

        self::assertSame('#'.$this->contract, $answer['question']['asked_about']['label']);
        self::assertContains(['legal_document', (string) $this->contract, (int) $this->cedar->id], array_map(
            static fn (array $source): array => [$source['kind'], $source['record_id'], $source['legal_entity_id']],
            $answer['message']['sources'],
        ));
        // A clause that nobody confirmed settles nothing.
        self::assertSame('uncertain', $answer['message']['legal']['standing']);
    }

    #[Test]
    public function neither_side_to_it_nor_a_word_of_it_leaves(): void
    {
        $this->theModelReviewsItAndSays('Look at the penalty before [[K1]] renews with [[K2]].');
        $typed = 'What should I watch in the agreement between '.$this->cedar->name.' and '.self::OTHER_SIDE.'?';

        $answer = $this->askAboutIt(['question' => $typed])->assertCreated()->json('data');
        $sent = $this->wordsSentToTheModel();

        self::assertStringContainsString('worth_a_look', $sent, 'the review never reached the model, so nothing was shown to be missing from it');

        foreach ([self::OTHER_SIDE, 'Cedarline', 'سيدارلاين', 'DA-2027/014', 'hold harmless', 'Liquidated damages', 'Agreement with'] as $held) {
            self::assertStringNotContainsString($held, $sent, "{$held} left");
        }

        self::assertSame($typed, $answer['question']['content']);
        self::assertStringNotContainsString('[[', (string) json_encode($answer['message']['blocks']), 'the reader was given a reference in place of a name');
    }

    #[Test]
    public function somebody_who_may_not_open_it_asks_nothing(): void
    {
        $this->theModelReviewsItAndSays('Nothing.');

        foreach ([
            $this->userWith([Permissions::AI_USE], [$this->cedarBooks->id]),
            $this->person([Permissions::AI_USE, Permissions::LEGAL_VIEW], $this->harbour, $this->harbourBooks),
        ] as $stranger) {
            $this->askAboutIt(['intent' => Intents::REVIEW], $stranger)->assertUnprocessable()->assertJsonValidationErrors('context');
        }

        self::assertSame([], $this->sentToTheModel());
    }

    private function reader(): User
    {
        return $this->person([Permissions::AI_USE, Permissions::LEGAL_VIEW]);
    }

    private function theModelReviewsItAndSays(string $words): void
    {
        $this->instance(Answers::class, $this->answererThat(
            [['legal_contract_review' => ['document_id' => $this->contract]]], $words, [app(LegalContractReviewTool::class)],
        ));
    }

    /** @param  array<string, string>  $asked */
    private function askAboutIt(array $asked, ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->reader())->postJson('/api/v1/ai/conversations/ask', $asked + [
            'context' => ['kind' => AskedAbout::AGREEMENT, 'id' => (string) $this->contract],
        ]);
    }
}
