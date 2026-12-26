<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Support\ReadOnce;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * What a page is told of the law and of whose books an entity has is read once, and only for that page.
 *
 * Kept a moment longer it would be a rule nobody has, or the books of a company that was taken away.
 */
final class ReadOnceTest extends TestCase
{
    use RefreshDatabase;

    private int $read = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $asked = fn (): array => array_map(fn (): int => ReadOnce::of('the rate', fn (): int => ++$this->read), [1, 2, 3]);

        Route::middleware('api')->get('api/v1/asked-thrice', $asked);
        Route::middleware('api')->post('api/v1/asked-thrice', $asked);
    }

    #[Test]
    public function a_request_that_reads_is_told_one_answer_and_the_next_request_asks_again(): void
    {
        $this->getJson('/api/v1/asked-thrice')->assertOk()->assertExactJson([1, 1, 1]);
        $this->getJson('/api/v1/asked-thrice')->assertOk()->assertExactJson([2, 2, 2]);
    }

    #[Test]
    public function a_request_that_changes_something_asks_every_time(): void
    {
        $this->postJson('/api/v1/asked-thrice')->assertOk()->assertExactJson([1, 2, 3]);
    }

    #[Test]
    public function nothing_is_kept_where_nobody_began_or_where_the_work_broke_off(): void
    {
        $ask = fn (): int => ReadOnce::of('the rate', fn (): int => ++$this->read);

        self::assertSame([1, 2], [$ask(), $ask()]);

        try {
            ReadOnce::during(function () use ($ask): never {
                self::assertSame([3, 3], [$ask(), $ask()]);

                throw new RuntimeException('It broke off.');
            });
        } catch (RuntimeException) {
        }

        self::assertSame(4, $ask());
    }

    #[Test]
    public function one_begun_within_another_ends_with_the_outer_one(): void
    {
        $ask = fn (): int => ReadOnce::of('the rate', fn (): int => ++$this->read);

        self::assertSame([1, 1, 1], ReadOnce::during(static fn (): array => [$ask(), ReadOnce::during($ask), $ask()]));
    }

    #[Test]
    public function what_was_read_for_one_view_is_never_told_in_another(): void
    {
        $inView = app(LegalEntityContext::class);
        $companies = app(CompanyContext::class);
        $ask = fn (): int => $inView->once('the books', fn (): int => ++$this->read);

        ReadOnce::during(function () use ($inView, $companies, $ask): void {
            self::assertSame([1, 1], $inView->runOnly(1, static fn (): array => [$ask(), $ask()]));
            self::assertSame(2, $inView->runOnly(2, $ask), 'another entity is in view');
            self::assertSame(3, $inView->runUnscoped($ask), 'every entity is in view');
            self::assertSame(4, $companies->runUnscoped(static fn (): mixed => $inView->runOnly(1, $ask)), 'every company is in view');
            self::assertSame(1, $inView->runOnly(1, $ask), 'the first view again');
        });
    }

    #[Test]
    public function many_are_asked_for_in_one_question_and_only_those_that_are_not_known_yet(): void
    {
        $asked = [];
        $read = static function (array $ids) use (&$asked): array {
            $asked[] = $ids;

            return array_filter(array_combine($ids, array_map(static fn (int $id): string => 'number '.$id, $ids)), static fn (int $id): bool => $id !== 9, ARRAY_FILTER_USE_KEY);
        };
        self::assertFalse(ReadOnce::isGoingOn());
        self::assertSame([1 => 'number 1'], ReadOnce::among('person ', [1], $read));

        ReadOnce::during(static function () use ($read): void {
            self::assertTrue(ReadOnce::isGoingOn());
            self::assertSame([1 => 'number 1', 2 => 'number 2', 9 => null], ReadOnce::among('person ', [1, 2, 9, 2], $read));
            // Who was not found is not looked for again either, and one by itself is found where the many were.
            self::assertSame([9 => null, 3 => 'number 3'], ReadOnce::among('person ', [9, 3], $read));
            self::assertSame('number 2', ReadOnce::of('person 2', static fn (): string => 'asked again'));
        });

        ReadOnce::among('person ', [1], $read);
        self::assertFalse(ReadOnce::isGoingOn());
        self::assertSame([[1], [1, 2, 9], [3], [1]], $asked);
    }
}
