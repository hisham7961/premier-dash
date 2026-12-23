<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Domain\Platform\ErrorCapture;
use App\Domain\Support\Faults\CleanLog;
use App\Domain\Support\Redactor;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * A fault says which rule was broken, and nothing of the row it was about.
 *
 * PostgreSQL quotes the row it turns away, and the framework writes the query out with what it was asked
 * with. An owner's name, a share or a number of a passport would stand in the log, beside a failed job
 * and in the list of faults, whose readers are not the register's.
 */
final class FaultsQuoteNoRowTest extends TestCase
{
    use RefreshDatabase;

    private const NAME = 'Fatima Example';

    private const ADD = 'insert into invented_owners (name, share, held_since) values (?, ?, ?)';

    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('create temporary table invented_owners (name varchar(80) unique, share numeric check (share <= 100), held_since date not null)');
        DB::insert(self::ADD, [self::NAME, 40, '2026-01-01']);
    }

    /** @return iterable<string, array{string, list<mixed>, string, string}> what is asked, with what, the state it ends in and what the message still says */
    public static function refusals(): iterable
    {
        yield 'a name that is there already' => [self::ADD, [self::NAME, 10, '2026-01-01'], '23505', 'invented_owners_name_key'];
        yield 'a share above the whole' => [self::ADD, [self::NAME.' again', 140, '2026-01-01'], '23514', 'invented_owners_share_check'];
        yield 'a day that was left out' => [self::ADD, [self::NAME.' again', 10, null], '23502', 'held_since'];
        yield 'a share that is no number' => [self::ADD, ['somebody', self::NAME, '2026-01-01'], '22P02', 'type numeric'];
        yield 'a day that is no day' => [self::ADD, ['somebody', 10, self::NAME], '22007', 'type date'];
        yield 'words that are no document' => ['select ?::jsonb', ['{"name": '.self::NAME.'}'], '22P02', 'type json'];
    }

    /** @param  list<mixed>  $with */
    #[Test]
    #[DataProvider('refusals')]
    public function a_refused_row_is_known_by_the_rule_it_broke_and_not_by_what_was_in_it(string $sql, array $with, string $state, string $says): void
    {
        $fault = $this->refused($sql, $with);

        self::assertSame($state, $fault->getCode());
        self::assertSame($state, $fault->errorInfo[0] ?? null);
        self::assertStringContainsString($says, $fault->getMessage());

        // In no fault behind it either: whatever prints one prints them all.
        self::assertStringNotContainsString('Fatima', (string) $fault);
        self::assertStringNotContainsString('Fatima', json_encode($fault->errorInfo, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function the_columns_of_a_name_that_is_taken_can_still_be_read_from_it(): void
    {
        $fault = $this->refused(self::ADD, [self::NAME, 10, '2026-01-01']);

        self::assertInstanceOf(UniqueConstraintViolationException::class, $fault);
        self::assertSame(['invented_owners_name_key', ['name']], [$fault->index, $fault->columns]);
    }

    #[Test]
    public function the_log_a_failed_job_and_the_list_of_faults_keep_it_clean(): void
    {
        $fault = $this->refused(self::ADD, [self::NAME, 10, '2026-01-01']);

        // As the database words a rule it only looks at in the end, when no query of ours is running.
        $late = new RuntimeException('The books could not be written.', 0, new PDOException("ERROR:  duplicate key value violates unique constraint \"late\"\nDETAIL:  Key (name)=(".self::NAME.') already exists.'));
        $door = new RuntimeException('GET https://somebody:hunter2hunter@erp.example.test was refused with Bearer abcdefghijklmnop');

        foreach ([$fault, $late, $door] as $one) {
            $uuid = (string) Str::uuid();
            $this->app->make('queue.failer')->log('redis', 'default', json_encode(['uuid' => $uuid], JSON_THROW_ON_ERROR), $one);

            foreach ([
                'the log' => $this->logged($one),
                'the failed job' => (string) DB::table('failed_jobs')->where('uuid', $uuid)->value('exception'),
                'the list of faults' => (string) $this->app->make(ErrorCapture::class)->exception($one)?->title,
            ] as $where => $kept) {
                self::assertNotSame('', $kept, $where);
                self::assertStringNotContainsString('Fatima', $kept, $where);
                self::assertStringNotContainsString('hunter2', $kept, $where);
                self::assertStringNotContainsString('abcdefghijklmnop', $kept, $where);
            }
        }
    }

    #[Test]
    public function what_is_written_beside_a_fault_is_kept_as_it_was_given(): void
    {
        // The seal of the audit trail is compared with what the log holds of it.
        $seal = '4='.str_repeat('ab', 32);

        self::assertStringContainsString($seal, $this->logged(new RuntimeException('The check stopped.'), ['last_seal' => $seal]));
        self::assertSame("DETAIL:  Process 12 waits for ShareLock on transaction 5; blocked by process 11.\nHINT:  See server log.", Redactor::string("DETAIL:  Process 12 waits for ShareLock on transaction 5; blocked by process 11.\nHINT:  See server log."));
    }

    #[Test]
    public function a_trace_says_which_calls_led_there_and_not_what_they_were_called_with(): void
    {
        $thrown = static fn (string $name): RuntimeException => new RuntimeException('Refused.');

        self::assertArrayNotHasKey('args', $thrown(self::NAME)->getTrace()[0]);

        // Before the application has begun, the settings of the image are all there is.
        self::assertMatchesRegularExpression('/^zend\.exception_ignore_args\s*=\s*On$/m', (string) file_get_contents(base_path('../infrastructure/php/php.ini')));
    }

    #[Test]
    public function every_log_that_writes_somewhere_is_cleaned(): void
    {
        $open = array_keys(array_filter(
            array_diff_key(config('logging.channels'), array_flip(['stack', 'null', 'emergency'])),
            static fn (array $channel): bool => ! in_array(CleanLog::class, $channel['tap'] ?? [], true),
        ));

        self::assertSame([], $open, 'Tap these with CleanLog in config/logging.php.');
    }

    /** @param  list<mixed>  $with */
    private function refused(string $sql, array $with): QueryException
    {
        try {
            // To a savepoint, so that the refusal leaves the test its transaction.
            DB::transaction(static fn (): array => DB::select($sql.(str_starts_with($sql, 'insert') ? ' returning name' : ''), $with));
        } catch (QueryException $fault) {
            return $fault;
        }

        self::fail('The database took it.');
    }

    /** @param  array<string, mixed>  $beside */
    private function logged(\Throwable $fault, array $beside = []): string
    {
        $path = storage_path('logs/testing-fault-'.bin2hex(random_bytes(6)).'.log');
        config(['logging.channels.of_a_test' => ['path' => $path] + config('logging.channels.single')]);

        try {
            Log::channel('of_a_test')->error($fault->getMessage(), ['exception' => $fault, ...$beside]);

            return (string) file_get_contents($path);
        } finally {
            Log::forgetChannel('of_a_test');
            @unlink($path);
        }
    }
}
