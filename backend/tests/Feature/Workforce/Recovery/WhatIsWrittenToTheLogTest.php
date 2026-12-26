<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Recovery;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Skills\SkillResult;
use App\Jobs\Workforce\CarryARun;
use App\Jobs\Workforce\LookAsAReviewer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;
use Throwable;

/** The log of the server says that work failed and how; what the work was about stands with the work, behind its rights. */
final class WhatIsWrittenToTheLogTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    private const PRIVATE = ['Nadia Alharbour', '4815.250', 'loan of the harbour shop', 'fishnet-7731'];

    private string $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices([P::WORKFORCE_ASSIGN]);
        $this->checksSay(true);
        $this->reviewsAreKept();
        Queue::fake([CarryARun::class]);

        $this->log = (string) tempnam(sys_get_temp_dir(), 'log');
        config(['logging.default' => 'single', 'logging.channels.single.path' => $this->log, 'logging.channels.single.level' => 'debug']);
        Log::forgetChannel('single');
    }

    protected function tearDown(): void
    {
        @unlink($this->log);
        parent::tearDown();
    }

    #[Test]
    public function what_fails_while_an_employee_works_is_logged_without_the_words_of_the_work(): void
    {
        // The database turns a row down, first for its value and then for its shape. What was to be kept is private.
        foreach ([
            static fn () => DB::table('workforce_knowledge')->insert(['about' => self::PRIVATE[0], 'text' => self::PRIVATE[2]]),
            static fn () => DB::select('select ?::numeric + ?::integer', [self::PRIVATE[1], self::PRIVATE[3]]),
        ] as $does) {
            $this->skillsDo(['sales' => static function () use ($does): SkillResult {
                DB::transaction($does);

                return self::found();
            }]);
            $order = $this->queued($this->oursOffice, order: ['purpose' => 'Settle the '.self::PRIVATE[2]]);
            $this->pastTheDoors(static fn (): int => $order->task()->withoutGlobalScopes()->update(['title' => self::PRIVATE[0].' owes '.self::PRIVATE[1]]));
            $this->artisan('premier:workforce-turns');
            $this->aWorkerComes();
            self::assertNotSame(Stage::Completed, $this->stageOf($order));
        }

        $this->saysThatItFailedAndNothingElse('QueryException');
    }

    #[Test]
    public function a_worker_and_a_reviewer_that_were_lost_are_logged_by_their_number_and_the_kind_of_the_fault(): void
    {
        $lost = $this->thrownBy(static fn () => DB::transaction(static fn () => DB::table('workforce_knowledge')->insert(['about' => self::PRIVATE[0]])));
        (new CarryARun)->failed($lost);
        (new LookAsAReviewer(41))->failed($lost);

        $said = $this->saysThatItFailedAndNothingElse('QueryException');
        self::assertStringContainsString('workforce.run.worker_lost', $said);
        self::assertMatchesRegularExpression('/workforce\.review\.look_failed .*"review":41/', $said);
    }

    private function thrownBy(callable $does): Throwable
    {
        try {
            $does();
        } catch (Throwable $thrown) {
            return $thrown;
        }

        self::fail('Nothing was thrown.');
    }

    private function saysThatItFailedAndNothingElse(string $kind): string
    {
        $said = (string) file_get_contents($this->log);
        self::assertStringContainsString($kind, $said);

        foreach (self::PRIVATE as $word) {
            self::assertStringNotContainsString($word, $said);
        }

        return $said;
    }
}
