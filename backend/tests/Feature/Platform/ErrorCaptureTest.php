<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Platform\ErrorCapture;
use App\Models\PlatformErrorEvent;
use App\Models\PlatformErrorGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * The fault is ours before it is anybody else's — V4-OPS.
 *
 * The owner asked for a Sentry connection and an error explorer. These are captured HERE first, so
 * the explorer works when Sentry is off, when it was never configured, and for faults that happened
 * before it was turned on — and so the owner reads the whole fault inside their own system while
 * only a scrubbed summary is ever forwarded.
 */
final class ErrorCaptureTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function two_occurrences_of_one_fault_are_one_group_with_a_count(): void
    {
        /*
         * A deploy's worth of a single broken query is thousands of rows, and a list of thousands
         * of identical rows tells the owner less than one row saying "this, 4,000 times, since
         * Tuesday".
         */
        $capture = $this->capture();

        $capture->exception(new RuntimeException('No row in orders for id 4821'));
        $capture->exception(new RuntimeException('No row in orders for id 5190'));
        $capture->exception(new RuntimeException('No row in orders for id 7733'));

        self::assertSame(1, PlatformErrorGroup::query()->count(), 'three ids, one fault');

        $group = PlatformErrorGroup::query()->firstOrFail();

        self::assertSame(3, (int) $group->occurrences);
        self::assertSame(3, PlatformErrorEvent::query()->count(), 'every occurrence is kept');

        // The ids are gone from the title, which is both the privacy rule and the grouping rule.
        self::assertStringNotContainsString('4821', (string) $group->title);
        self::assertStringContainsString('No row in orders for id', (string) $group->title);
    }

    #[Test]
    public function a_different_line_is_a_different_fault(): void
    {
        // Two faults with the same message from two places are two problems, and merging them would
        // hide which one regressed.
        $capture = $this->capture();

        $capture->fromClient('web', 'TypeError', 'undefined is not a function', ['screens/Finance.vue:42']);
        $capture->fromClient('web', 'TypeError', 'undefined is not a function', ['screens/Sales.vue:18']);

        self::assertSame(2, PlatformErrorGroup::query()->count());
    }

    #[Test]
    public function one_person_hitting_a_fault_forty_times_counts_once(): void
    {
        /*
         * Forty occurrences by one person and forty by forty people are different problems with the
         * same occurrence count, and the second is the one that needs somebody tonight.
         */
        $capture = $this->capture();
        $one = $this->someone();
        $another = $this->someone();

        foreach (range(1, 5) as $ignored) {
            $capture->exception(new RuntimeException('Timed out'), user: $one);
        }

        $group = PlatformErrorGroup::query()->firstOrFail();

        self::assertSame(5, (int) $group->occurrences);
        self::assertSame(1, (int) $group->affected_users);
        self::assertFalse($group->isWidespread());

        $capture->exception(new RuntimeException('Timed out'), user: $another);

        $group->refresh();

        self::assertSame(6, (int) $group->occurrences);
        self::assertSame(2, (int) $group->affected_users);
        self::assertTrue($group->isWidespread());
    }

    #[Test]
    public function the_first_release_stays_put_and_the_last_one_moves(): void
    {
        /*
         * "Which deploy introduced this" is answered by the first release. An upsert that
         * overwrote it would answer every such question with "the one running now".
         */
        $capture = $this->capture();

        config()->set('platform.release', 'build-100');
        $capture->exception(new RuntimeException('Timed out'));

        config()->set('platform.release', 'build-137');
        $capture->exception(new RuntimeException('Timed out'));

        $group = PlatformErrorGroup::query()->firstOrFail();

        self::assertSame('build-100', $group->first_seen_release);
        self::assertSame('build-137', $group->last_seen_release);
    }

    #[Test]
    public function the_trace_is_this_applications_frames_and_nothing_from_a_vendor(): void
    {
        /*
         * Thrown and caught, not merely constructed: a constructed exception's trace is the call
         * stack of whoever built it, which in a test is PHPUnit's own vendor frames and nothing
         * else. Throwing is also what actually happens in production.
         */
        try {
            $this->throwSomething();
        } catch (RuntimeException $e) {
            $this->capture()->exception($e);
        }

        $event = PlatformErrorEvent::query()->firstOrFail();
        $trace = $event->trace();

        self::assertNotSame([], $trace);
        self::assertStringNotContainsString('/vendor/', implode("\n", $trace));

        // Relative to the application root, so a deploy path does not travel and two machines'
        // traces for one fault are the same string.
        self::assertStringNotContainsString(base_path(), implode("\n", $trace));
    }

    #[Test]
    public function a_fault_a_client_reported_is_scrubbed_here_whatever_the_client_did(): void
    {
        /*
         * A client is code this platform ships but not code it controls at runtime, and a report
         * arriving over HTTP is a payload anybody with a token can shape. Trusting it to have
         * scrubbed itself would make the privacy guarantee depend on a browser.
         */
        $this->capture()->fromClient(
            surface: 'mobile',
            kind: 'StateError',
            message: 'No element for invoice INV/2099/00017 of 12,000.00 at erp.synthetic-example.test',
            trace: ['lib/screens/finance.dart:88 FinanceScreen.build with somebody@synthetic-example.test'],
        );

        $group = PlatformErrorGroup::query()->firstOrFail();
        $event = PlatformErrorEvent::query()->firstOrFail();
        $everything = json_encode([$group->toArray(), $event->toArray()], JSON_UNESCAPED_UNICODE) ?: '';

        self::assertStringNotContainsString('INV/2099/00017', $everything);
        self::assertStringNotContainsString('12,000.00', $everything);
        self::assertStringNotContainsString('synthetic-example', $everything);
        self::assertStringNotContainsString('somebody@', $everything);

        // Still readable as a fault.
        self::assertStringContainsString('No element for invoice', (string) $group->title);
        self::assertSame('mobile', $group->surface);
        self::assertTrue($event->context['reported_by_client'] ?? false);
    }

    #[Test]
    public function a_thrown_exceptions_own_message_is_scrubbed_before_it_is_stored(): void
    {
        /*
         * The sibling above covers a message a CLIENT sent. This covers the one path that reads a
         * message nobody sanitised and nobody shaped — `$e->getMessage()`, straight off a throwable.
         *
         * It is the more dangerous of the two. A client report is a payload this platform chose to
         * accept; an exception message is whatever a library felt like writing, and the libraries
         * here talk to Odoo. A failed request can put the host, the database name, a partner, an
         * invoice reference or an amount into the message, and `ErrorCapture::exception()` passes
         * it straight to `record()`.
         *
         * `ReadOnlyGuaranteeTest` flags that call site lexically, and the exemption on it points
         * here, so this test is the whole justification for that exemption. If `record()` ever
         * stops scrubbing, the guard stays quiet and this fails.
         */
        $this->capture()->exception(
            new RuntimeException(
                'Odoo call failed for invoice INV/2099/00017 of 12,000.00 at erp.synthetic-example.test '
                .'for somebody@synthetic-example.test',
            ),
            surface: 'api',
        );

        $group = PlatformErrorGroup::query()->firstOrFail();
        $event = PlatformErrorEvent::query()->firstOrFail();
        $everything = json_encode([$group->toArray(), $event->toArray()], JSON_UNESCAPED_UNICODE) ?: '';

        self::assertStringNotContainsString('INV/2099/00017', $everything);
        self::assertStringNotContainsString('12,000.00', $everything);
        self::assertStringNotContainsString('synthetic-example', $everything);
        self::assertStringNotContainsString('somebody@', $everything);

        // And still worth reading. A scrubber that blanks the message protects nobody and costs
        // the owner the one sentence that says what broke.
        self::assertStringContainsString('Odoo call failed for invoice', (string) $group->title);
        self::assertSame('RuntimeException', $group->kind);
    }

    #[Test]
    public function a_client_naming_a_surface_nobody_has_is_filed_under_one_that_exists(): void
    {
        // The column has a CHECK, so an unknown surface would fail the write and lose the fault —
        // which is the one outcome worse than filing it imprecisely.
        $this->capture()->fromClient('whatever-i-like', 'Error', 'Something');

        self::assertSame('web', PlatformErrorGroup::query()->firstOrFail()->surface);
    }

    #[Test]
    public function a_capture_that_cannot_be_written_does_not_become_a_second_fault(): void
    {
        /*
         * A capturer that throws inside an exception handler turns one fault into two and loses the
         * first. This drops the table under it, which is as close to "the store cannot be written"
         * as a test can get.
         */
        Schema::drop('platform_error_events');

        $group = $this->capture()->exception(new RuntimeException('Something broke'));

        self::assertNull($group, 'it returns nothing rather than throwing');
    }

    #[Test]
    public function a_resolved_fault_that_happened_again_is_not_resolved(): void
    {
        /*
         * The question a plain state cannot answer. A group marked resolved on Monday and last seen
         * on Thursday is how a known fault goes quiet in the interface while it is still breaking
         * somebody's screen.
         */
        $capture = $this->capture();
        $capture->exception(new RuntimeException('Timed out'));

        // Resolved AFTER it was last seen, which is the order a person does it in.
        $this->travel(1)->minutes();

        $group = PlatformErrorGroup::query()->firstOrFail();
        $group->forceFill([
            'state' => PlatformErrorGroup::RESOLVED,
            'state_changed_by' => $this->someone()->id,
            'state_changed_at' => now(),
        ])->save();

        self::assertFalse($group->fresh()?->hasRegressed(), 'not yet');

        // And then it happens again.
        $this->travel(1)->minutes();
        $capture->exception(new RuntimeException('Timed out'));

        self::assertTrue($group->fresh()?->hasRegressed());

        $this->travelBack();
    }

    #[Test]
    public function a_fault_with_no_message_still_becomes_a_group(): void
    {
        // An empty message is common — a null dereference often has none — and a group whose title
        // is an empty string is one nobody can find in a list.
        $this->capture()->exception(new RuntimeException(''));

        self::assertSame('(no message)', PlatformErrorGroup::query()->firstOrFail()->title);
    }

    private function throwSomething(): never
    {
        throw new RuntimeException('Something broke');
    }

    private function capture(): ErrorCapture
    {
        return app(ErrorCapture::class);
    }

    private function someone(): User
    {
        $this->seedPermissions();

        return $this->userWith([]);
    }
}
