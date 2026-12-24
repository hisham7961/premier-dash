<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Board;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Ports\NumbersInWords;
use App\Domain\Strategy\Ports\PutsIntoWords;
use App\Domain\Strategy\Ports\Words;
use App\Models\StrategyBoardWords;
use App\Models\StrategyFind;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SitsWithTheBoard;
use Tests\Support\StrategyRecords\Look;
use Tests\TestCase;

/** What leaves the board as words of a model or as a file, and what is kept back. */
final class WordsAndReportsTest extends TestCase
{
    use RefreshDatabase;
    use SitsWithTheBoard;

    private const EXPORTS = [P::STRATEGY_EXPORT, P::REPORTS_EXPORT];

    #[Test]
    public function the_words_of_a_model_are_kept_only_where_each_number_in_them_was_given_to_it(): void
    {
        $this->theBoardIsReady(writer: [...self::WRITES, P::STRATEGY_USE_AI]);
        $session = $this->heard($this->opened());
        $says = function (string $text): void {
            $this->app->bind(PutsIntoWords::class, static fn (): PutsIntoWords => new readonly class($text) implements PutsIntoWords
            {
                public function __construct(private string $text) {}

                public function about(object $finished, User $reader, string $language): ?Words
                {
                    return $this->text === '' ? null : new Words($this->text, $language, 'invented', 'invented', now()->toDateTimeImmutable());
                }
            });
        };
        $ask = fn (): TestResponse => $this->callAs($this->insider, 'POST', $this->at("board-sessions/{$session->id}/words"), ['language' => 'en']);

        $says('');
        $ask()->assertUnprocessable()->assertJsonPath('problems', ['no_words_now']);
        $says('The north leads with 71 points.');
        $ask()->assertUnprocessable()->assertJsonPath('problems', ['words_hold_other_numbers']);
        $this->assertSame(0, StrategyBoardWords::query()->withoutGlobalScopes()->count());
        $says('The north leads with 68.5 points.');
        $ask()->assertCreated()->assertJsonPath('data.text', 'The north leads with 68.5 points.');
        $says('Something else.');
        $ask()->assertOk()->assertJsonPath('data.text', 'The north leads with 68.5 points.');
        $this->callAs($this->approver, 'POST', $this->at("board-sessions/{$session->id}/words"), ['language' => 'en'])->assertOk();
        $this->callAs($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]), 'POST', $this->at("board-sessions/{$session->id}/words"), ['language' => 'en'])->assertForbidden();
    }

    #[Test]
    public function a_number_is_found_wherever_it_stands_and_however_it_is_written(): void
    {
        $given = ['key' => 'o4xk2', 'score' => '68.5', 'loss' => '-1250.75', 'most' => 5000000, 'on' => '2027-03-01', 'said' => 'At least half of the cash is left'];

        foreach (['و5000 دينار', 'بـ9000 دينار', '٩٠٠٠ دينار', 'KWD9999 of profit', 'KD7000', 'six million dinars', 'ستة ملايين دينار', 'خمسين بالمئة', 'fifty percent', '68.5 million', '68.5M', 'a loss of -68.5', '½ of it', 'o4xk3 leads'] as $text) {
            $this->assertNotSame([], NumbersInWords::strange($text, $given), $text);
        }

        foreach (['و68.5 نقطة', '٦٨٫٥', 'five million dinars', 'خمسة ملايين دينار', 'KWD5,000,000', '5M', '-1,250.75', 'a loss of 1,251', 'half of the cash', 'o4xk2 leads', 'one of them, from March 2027'] as $text) {
            $this->assertSame([], NumbersInWords::strange($text, $given), $text);
        }
    }

    #[Test]
    public function what_research_found_leaves_as_a_file_with_what_it_does_not_say_and_asks_for_its_rights_again(): void
    {
        $this->theBoardIsReady(writer: [...self::WRITES, ...self::EXPORTS, P::STRATEGY_VIEW_SOURCES]);
        (new Look)->makeFor($this->ours, $this->owner);
        $this->travelTo('2027-06-02 09:00:00');
        $report = $this->report()->assertCreated()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.some_are_withheld', false);
        $address = (string) $report->json('data.download_url');
        $file = $this->callAs($this->insider, 'GET', $address)->assertOk();
        $text = (string) ($file->streamedContent() ?: $file->getContent());
        $this->assertStringContainsString('A report', $text);
        $this->assertStringContainsString('news.example.test', $text);

        // The right that was taken away counts for the file that is there already.
        $this->turnFor($this->ours, false);
        $this->assertNotSame(200, $this->callAs($this->insider, 'GET', $address)->getStatusCode());
    }

    #[Test]
    public function rows_a_reader_may_not_see_are_left_out_and_said_to_be(): void
    {
        $this->theBoardIsReady(writer: [...self::WRITES, ...self::EXPORTS]);
        (new Look)->makeFor($this->ours, $this->owner);
        $this->unattended($this->ours, fn () => StrategyFind::query()->whateverItNeeds()->update(['needs' => json_encode([P::STRATEGY_ADMINISTER])]));
        $this->travelTo('2027-06-02 09:00:00');
        $address = (string) $this->report()->assertCreated()->assertJsonPath('data.some_are_withheld', true)->json('data.download_url');
        $file = $this->callAs($this->insider, 'GET', $address)->assertOk();
        $text = (string) ($file->streamedContent() ?: $file->getContent());
        $this->assertStringNotContainsString('A report', $text);
        $this->assertStringContainsString('Rows were left out', $text);
        $this->report(['from' => '2025-01-01'])->assertUnprocessable();
        $this->callAs($this->approver, 'POST', $this->at('research-report', $this->ownBooks), ['from' => '2027-06-01', 'to' => '2027-06-02', 'format' => 'csv'])->assertCreated();
    }

    /** @param  array<string, string>  $with */
    private function report(array $with = []): TestResponse
    {
        return $this->callAs($this->insider, 'POST', $this->at('research-report'), ['from' => '2027-06-01', 'to' => '2027-06-02', 'format' => 'csv', ...$with]);
    }
}
