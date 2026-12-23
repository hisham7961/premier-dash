<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\WorkFailures;
use App\Domain\Notifications\NotificationTypes;
use App\Jobs\CarryOutwardAct;
use App\Jobs\Contracts\LegalWork;
use App\Models\LegalWorkFailure;
use App\Models\Notification;
use App\Providers\Legal\WatchedSubject;
use App\Providers\Legal\WorkWatch;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\Finder\Finder;
use Tests\Support\SignsInAfresh;
use Tests\Support\WorkThatBreaks;
use Tests\TestCase;

/**
 * Whether anybody hears of it when the work behind the legal centre goes wrong.
 *
 * A piece of work that gave up closes its own record, is counted, and whoever keeps the platform running
 * is told which kind of work it was and never whose.
 */
final class LegalWorkHealthTest extends TestCase
{
    use RefreshDatabase, SignsInAfresh;

    /** Something a fault may carry that nobody reading about faults should meet. */
    private const WHOSE = 'Cedarline Trading invoice INV/2026/0042';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        $this->seedCompanies();
    }

    #[Test]
    public function every_piece_of_legal_work_says_how_often_it_tries_and_what_it_does_once_it_gave_up(): void
    {
        $work = self::legalWork();
        self::assertNotEmpty($work);

        foreach ($work as $class) {
            $says = $class->getDefaultProperties();
            $name = $class->getShortName();

            self::assertGreaterThanOrEqual(1, $says['tries'] ?? 0, "{$name} does not say how often it tries");
            self::assertGreaterThan(0, $says['timeout'] ?? 0, "{$name} does not say how long it may take");
            self::assertArrayHasKey('backoff', $says, "{$name} does not say how long it waits before it tries again");
            self::assertTrue($says['tries'] === 1 || $says['backoff'] !== [], "{$name} tries again at once");
            self::assertTrue($class->hasMethod('failed'), "{$name} leaves its record open when it gives up");
        }

        // What may have left the building is not tried a second time by itself.
        $outward = (new \ReflectionClass(CarryOutwardAct::class))->getDefaultProperties();
        self::assertSame([1, []], [$outward['tries'], $outward['backoff']]);
    }

    /** What did not answer a moment ago does not answer now either, and work that tries at once wears out its tries. */
    #[Test]
    public function no_work_of_the_platform_tries_again_at_once(): void
    {
        $atOnce = [];

        foreach (Finder::create()->files()->in(app_path('Jobs'))->name('*.php')->depth(0) as $file) {
            $says = (new \ReflectionClass('App\\Jobs\\'.$file->getBasename('.php')))->getDefaultProperties();

            if (($says['tries'] ?? 0) !== 1 && in_array($says['backoff'] ?? null, [null, 0, []], true)) {
                $atOnce[] = $file->getBasename('.php');
            }
        }

        self::assertSame([], $atOnce, 'Say in `$backoff` how long it waits.');
    }

    #[Test]
    public function work_that_gave_up_is_counted_and_told_once_a_day_without_a_word_of_what_it_was_about(): void
    {
        $lines = $this->listen();
        $this->breaksDown();
        $this->breaksDown();

        $row = LegalWorkFailure::query()->sole();
        self::assertSame(['WorkThatBreaks', 2, 'RuntimeException'], [$row->work, (int) $row->times, $row->because]);
        self::assertCount(2, array_filter($lines->getArrayCopy(), static fn (MessageLogged $line): bool => $line->message === WorkFailures::EVENT));

        // Told to whoever keeps the platform running, who may have no company at all, and to nobody else.
        $operator = $this->userWith([Permissions::ADMIN_VIEW_ERRORS]);
        $this->userWith([Permissions::LEGAL_VIEW]);
        $this->evaluate();
        $this->evaluate();

        $notice = Notification::query()->where('type', NotificationTypes::LEGAL_WORK_HEALTH)->sole();
        self::assertSame((int) $operator->id, (int) $notice->user_id);

        foreach ([$row->toArray(), $notice->toArray(), array_map(static fn (MessageLogged $line): array => [$line->message, $line->context], $lines->getArrayCopy())] as $written) {
            self::assertStringNotContainsString('Cedarline', json_encode($written, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        }
    }

    #[Test]
    public function each_of_the_eleven_subjects_has_a_count_a_limit_a_notice_and_somebody_who_is_told(): void
    {
        $watch = $this->app->make(WorkWatch::class);
        $subjects = $watch->subjects();

        // The owner's list, in the owner's order.
        self::assertSame(
            ['jobs', 'sources', 'evidence', 'rules', 'approvals', 'deadlines', 'sync', 'extraction', 'model_usage', 'connectors', 'failures'],
            array_map(static fn (WatchedSubject $subject): string => $subject->key, $subjects),
        );

        foreach ($subjects as $subject) {
            self::assertGreaterThanOrEqual(1, $subject->limit, $subject->key);
            self::assertArrayHasKey($subject->alert, NotificationTypes::catalogue(), $subject->key);
            self::assertArrayHasKey($subject->permission(), Permissions::catalogue(), $subject->key);

            foreach (['name', 'counts'] as $word) {
                self::assertStringStartsNotWith('officer.', $subject->said($word)['en'], $subject->key);
                self::assertStringStartsNotWith('officer.', $subject->said($word)['ar'], $subject->key);
            }
        }

        $lines = $this->listen();
        $this->artisan('premier:watch-legal-work')->assertSuccessful();
        $written = array_values(array_filter($lines->getArrayCopy(), static fn (MessageLogged $line): bool => str_starts_with($line->message, 'legal.watch.')));

        self::assertSame(
            array_map(static fn (WatchedSubject $subject): string => $subject->event(), $subjects),
            array_map(static fn (MessageLogged $line): string => $line->message, $written),
        );
        self::assertSame(['count', 'limit', 'notice', 'over', 'subject'], collect($written)->flatMap(static fn (MessageLogged $line): array => array_keys($line->context))->unique()->sort()->values()->all());
    }

    #[Test]
    public function the_page_of_it_is_for_whoever_keeps_the_platform_running_and_counts_nobodys_records_for_them(): void
    {
        $this->callAs($this->userWith([Permissions::LEGAL_VIEW]), 'GET', '/api/v1/admin/legal-work')->assertForbidden();

        $seen = $this->callAs($this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_ERRORS]), 'GET', '/api/v1/admin/legal-work')->assertOk()->assertJsonCount(11, 'data');

        // What belongs to legal entities is not counted for somebody who may not open the legal centre.
        foreach ($seen->json('data') as $subject) {
            self::assertSame($subject['of_your_entities'] ? 'withheld' : ($subject['count'] === null ? 'cannot_be_counted' : null), $subject['none_because'], $subject['key']);
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    /** @return list<\ReflectionClass<object>> */
    private static function legalWork(): array
    {
        $found = [];

        foreach (Finder::create()->files()->in(app_path('Jobs'))->depth(0)->name('*.php') as $file) {
            $class = 'App\\Jobs\\'.$file->getBasename('.php');

            if (is_subclass_of($class, LegalWork::class)) {
                $found[] = new \ReflectionClass($class);
            }
        }

        return $found;
    }

    private function breaksDown(): void
    {
        try {
            dispatch(new WorkThatBreaks(self::WHOSE));
            self::fail('It did not break.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Cedarline', $e->getMessage());
        }
    }

    private function evaluate(): void
    {
        $this->artisan('notifications:evaluate --type='.NotificationTypes::LEGAL_WORK_HEALTH)->assertSuccessful();
    }

    /** @return \ArrayObject<int, MessageLogged> every line that is written from here on */
    private function listen(): \ArrayObject
    {
        $lines = new \ArrayObject;
        Event::listen(MessageLogged::class, static function (MessageLogged $line) use ($lines): void {
            $lines->append($line);
        });

        return $lines;
    }
}
