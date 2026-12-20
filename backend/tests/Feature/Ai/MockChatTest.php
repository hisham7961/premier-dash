<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Ai\Gateway\MockChat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The demo answer set, which production reaches and nothing tested.
 *
 * `MockChat::businessFixtures()` is wired into `Answerer::answer()`, so these twenty-three
 * sentences are what a reader sees whenever a `mock` provider is the one routed to. The class
 * carries a careful argument in its own doc comment — every answer is labelled, none invents a
 * figure, there is no silent fallback from a failed real model — and until now not one line of
 * that argument was asserted anywhere. A promise a test does not hold is a promise until the
 * first hurry.
 *
 * The content rule is the one worth guarding hardest. The brief's "never silently replace real
 * data with demo data" is not satisfied by a label: a labelled sentence reading "revenue was
 * 412,556.230 KWD" becomes indistinguishable from a real answer the moment someone copies it out
 * of the screen it was labelled on. So these fixtures must carry no figures at all, and that is
 * checked here digit by digit.
 */
final class MockChatTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function everyFixture(): array
    {
        $cases = [];

        foreach (MockChat::businessFixtures() as $phrase => $answer) {
            $cases[$phrase] = [$phrase, $answer];
        }

        return $cases;
    }

    #[Test]
    public function the_set_is_the_size_the_product_documents(): void
    {
        $fixtures = MockChat::businessFixtures();

        self::assertCount(23, $fixtures, 'the demo answer set changed size; update the docs with it');

        // Ten English phrases and thirteen Arabic ones: a reader asking in Arabic must not fall
        // through to the English fixtures, and the only thing that prevents it is Arabic keys
        // actually being present.
        $arabic = array_filter(array_keys($fixtures), static fn (string $p): bool => preg_match('/\p{Arabic}/u', $p) === 1);

        self::assertCount(13, $arabic);
        self::assertCount(10, array_diff(array_keys($fixtures), $arabic));
    }

    #[Test]
    #[DataProvider('everyFixture')]
    public function a_fixture_is_selected_by_its_own_phrase(string $phrase, string $answer): void
    {
        $said = (new MockChat(MockChat::businessFixtures()))
            ->complete('mock-1', [['role' => 'user', 'content' => $phrase]]);

        self::assertStringContainsString($answer, $said->content, "asking \"{$phrase}\" did not reach its own fixture");
    }

    #[Test]
    #[DataProvider('everyFixture')]
    public function a_fixture_carries_no_figure(string $phrase, string $answer): void
    {
        // Latin digits and Arabic-Indic digits alike: a demo answer that names a quantity is the
        // failure this whole class exists to avoid.
        self::assertDoesNotMatchRegularExpression(
            '/[0-9\x{0660}-\x{0669}\x{06F0}-\x{06F9}]/u',
            $answer,
            "the demo answer for \"{$phrase}\" contains a digit",
        );
    }

    #[Test]
    #[DataProvider('everyFixture')]
    public function every_answer_is_labelled_as_a_mock_in_the_reader_s_own_language(string $phrase, string $answer): void
    {
        $said = (new MockChat(MockChat::businessFixtures()))
            ->complete('mock-1', [['role' => 'user', 'content' => $phrase]]);

        $arabic = preg_match('/\p{Arabic}/u', $phrase) === 1;

        self::assertStringStartsWith($arabic ? MockChat::LABEL_AR : MockChat::LABEL_EN, $said->content);
    }

    #[Test]
    public function a_question_with_no_fixture_says_so_rather_than_inventing_one(): void
    {
        $mock = new MockChat(MockChat::businessFixtures());

        $english = $mock->complete('mock-1', [['role' => 'user', 'content' => 'What is the airspeed of a swallow?']]);
        self::assertStringStartsWith(MockChat::LABEL_EN, $english->content);
        self::assertStringContainsString('no prepared answer', $english->content);

        $arabic = $mock->complete('mock-1', [['role' => 'user', 'content' => 'ما سرعة طيران السنونو؟']]);
        self::assertStringStartsWith(MockChat::LABEL_AR, $arabic->content);
        self::assertStringContainsString('لا جواب مُهيّأ', $arabic->content);
    }

    #[Test]
    public function the_label_is_in_the_text_and_not_a_flag_a_screen_can_forget(): void
    {
        $said = (new MockChat(MockChat::businessFixtures()))
            ->complete('mock-1', [['role' => 'user', 'content' => 'revenue']]);

        // The point of putting it in the content: whatever a caller does with the object, the
        // sentence itself still says it was not produced by a model.
        self::assertStringContainsString('no model was called', $said->content);
        self::assertStringNotContainsString(MockChat::LABEL_AR, $said->content);
    }

    #[Test]
    public function a_phrase_is_matched_anywhere_in_the_question_and_case_is_ignored(): void
    {
        $mock = new MockChat(MockChat::businessFixtures());

        foreach (['Tell me about REVENUE this year', 'and the revenue?', 'Revenue'] as $asked) {
            $said = $mock->complete('mock-1', [['role' => 'user', 'content' => $asked]]);

            self::assertStringContainsString('Revenue comes from the metric catalogue', $said->content, $asked);
        }
    }

    #[Test]
    public function nothing_is_spent_and_the_nought_is_a_measurement_rather_than_a_blank(): void
    {
        $said = (new MockChat(MockChat::businessFixtures()))
            ->complete('mock-1', [['role' => 'user', 'content' => 'revenue']]);

        self::assertSame('0', $said->cost);
        self::assertSame(0, $said->promptTokens);
        self::assertGreaterThan(0, $said->completionTokens);
        self::assertSame('stop', $said->finishReason);
        self::assertStringStartsWith('mock-', (string) $said->callId);
    }

    #[Test]
    public function an_empty_fixture_set_still_answers_rather_than_failing(): void
    {
        $said = (new MockChat)->complete('mock-1', [['role' => 'user', 'content' => 'revenue']]);

        self::assertStringStartsWith(MockChat::LABEL_EN, $said->content);
        self::assertStringContainsString('no prepared answer', $said->content);
    }
}
