<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Center;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Ports\PutsIntoWords;
use App\Domain\Strategy\Ports\Words;
use App\Models\AuditLog;
use App\Models\StrategyBrief;
use App\Models\StrategyPlanVersion;
use App\Models\StrategyPresenceAdvice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LooksForAFigure;
use Tests\Support\SitsWithTheBoard;
use Tests\Support\StrategyRecords\Office;
use Tests\Support\StrategyRecords\Plans;
use Tests\Support\StrategyRecords\Presence;
use Tests\TestCase;

/** Whatever a model writes about a record of the center tells the numbers of that record, or nobody gets to see it. */
final class NoNumberIsMadeUpTest extends TestCase
{
    use LooksForAFigure;
    use RefreshDatabase;
    use SitsWithTheBoard;

    #[Test]
    public function a_text_with_a_number_the_record_does_not_hold_comes_through_none_of_the_four_doors(): void
    {
        $this->theBoardIsReady(writer: [...self::WRITES, P::STRATEGY_USE_AI]);
        $model = (object) ['says' => ''];
        // Whoever answers the port, now or later: what holds stands before all of them.
        $this->app->bind(PutsIntoWords::class, static fn (): PutsIntoWords => new readonly class($model) implements PutsIntoWords
        {
            public function __construct(private object $model) {}

            public function about(object $finished, User $reader, string $language): Words
            {
                return new Words($this->model->says, $language, 'invented', 'nobody', now()->toDateTimeImmutable());
            }
        });
        $session = $this->heard($this->opened());
        $this->unattended($this->ours, function (): void {
            foreach ([new Plans, new Presence, new Office] as $part) {
                $part->makeFor($this->ours, $this->owner);
            }
        });
        $one = fn (string $record): object => $record::query()->withoutGlobalScopes()->where('legal_entity_id', $this->ours->id)->orderBy('id')->firstOrFail();
        $plan = $one(StrategyPlanVersion::class);
        $doors = [
            'plan' => ["plans/{$plan->strategy_plan_id}/words", 'data.words.text'],
            'advice' => ['presence/advice/'.$one(StrategyPresenceAdvice::class)->id.'/draft/wording', 'data.draft.text'],
            'brief' => ['office/briefs/'.$one(StrategyBrief::class)->id.'/words', 'data.text'],
            'meeting' => ["board-sessions/{$session->id}/words", 'data.text'],
        ];
        $ask = fn (string $path): TestResponse => $this->callAs($this->owner, 'POST', $this->at($path), ['language' => 'en']);

        foreach ($doors as $door => [$path, $text]) {
            foreach (['It will bring 987,654 dinars.', 'It will bring nine hundred million dinars.', 'It will bring ٩٨٧٦٥٤ dinars.'] as $madeUp) {
                $model->says = $madeUp;
                $answer = $ask($path);
                $this->assertSame([422, ['words_hold_other_numbers']], [$answer->status(), $answer->json('problems')], "{$door}: {$madeUp} ".mb_substr((string) $answer->getContent(), 0, 200));
                $this->assertStringNotContainsString('dinars', (string) $answer->getContent());
            }

            $model->says = 'It stands as it is written.';
            $told = $ask($path);
            $this->assertSame($model->says, $told->json($text), $door.': '.mb_substr((string) $told->getContent(), 0, 200));
        }

        $refused = AuditLog::query()->where('action', 'strategy.words.refused')->get();
        $this->assertCount(12, $refused);
        self::assertFigureNowhere('987', $refused->pluck('context')->all(), 'the trail repeats what the model made up');
    }
}
