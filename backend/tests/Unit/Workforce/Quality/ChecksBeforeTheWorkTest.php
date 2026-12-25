<?php

declare(strict_types=1);

namespace Tests\Unit\Workforce\Quality;

use App\Domain\Workforce\Quality\Before\BeforeCheck;
use App\Domain\Workforce\Quality\Beforehand;
use App\Domain\Workforce\Quality\CheckList;
use App\Domain\Workforce\Quality\Rule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What is asked before an employee begins, so that nothing is spent on work that could not count. */
final class ChecksBeforeTheWorkTest extends TestCase
{
    /** @return iterable<string, array{string, array<string, mixed>, string, string|null}> */
    public static function work(): iterable
    {
        yield 'it may' => ['may_be_worked_on', [], 'passed', null];
        yield 'on hold' => ['may_be_worked_on', ['hold' => 'office'], 'failed', 'held'];
        yield 'the person may not' => ['may_be_worked_on', ['lacks' => ['legal.view']], 'failed', 'the_person_may_not_see_it'];
        yield 'the office rests' => ['may_be_worked_on', ['whyNot' => 'the_office_rests'], 'failed', 'the_office_rests'];
        yield 'its own companies' => ['stays_in_its_office', [], 'passed', null];
        yield 'another company' => ['stays_in_its_office', ['strangeCompanies' => 1], 'failed', 'names_another_company'];
        yield 'an aim' => ['says_what_it_is_for', [], 'passed', null];
        yield 'no result asked for' => ['says_what_it_is_for', ['aimIsSaid' => false], 'failed', 'say_what_is_to_come_out'];
        yield 'another aim' => ['says_what_it_is_for', ['aimIsTheSame' => false], 'failed', 'the_aim_is_another_by_now'];
        yield 'skills that are there' => ['can_be_done', ['skills' => [self::skill()]], 'passed', null];
        yield 'one it does not hold' => ['can_be_done', ['skills' => [self::skill(['held' => false])]], 'failed', 'the_version_does_not_hold_it'];
        yield 'one that is not ready' => ['can_be_done', ['skills' => [self::skill(['ready' => false])]], 'failed', 'something_it_needs_is_missing'];
        yield 'one that may be left out' => ['can_be_done', ['skills' => [self::skill(), self::skill(['ready' => false, 'required' => false])]], 'noted', 'a_part_will_be_missing'];
        yield 'paid for' => ['is_paid_for', ['skills' => [self::skill(['cost' => 'model', 'paid_for' => true])]], 'passed', null];
        yield 'no budget' => ['is_paid_for', ['skills' => [self::skill(['cost' => 'model'])]], 'failed', 'no_budget_covers_it'];
        yield 'without cost' => ['is_paid_for', ['skills' => [self::skill()]], 'not_applicable', 'it_costs_nothing'];
        yield 'books of today' => ['reads_fresh_books', ['skills' => [self::skill()], 'booksAge' => 3], 'passed', null];
        yield 'old books' => ['reads_fresh_books', ['skills' => [self::skill()], 'booksAge' => 4], 'noted', 'the_books_are_old'];
        yield 'no books' => ['reads_fresh_books', ['skills' => [self::skill()], 'booksWereRead' => false], 'failed', 'the_books_were_never_read'];
        yield 'two could look' => ['somebody_can_look', ['look' => 'person', 'whoCouldLook' => 2], 'passed', null];
        yield 'nobody could' => ['somebody_can_look', ['look' => 'person', 'whoCouldLook' => 0], 'noted', 'nobody_can_look_at_it'];
    }

    /** @param  array<string, mixed>  $work */
    #[Test]
    #[DataProvider('work')]
    public function a_check_lets_it_begin_or_says_why_not(string $check, array $work, string $state, ?string $why): void
    {
        $found = collect(CheckList::before())->first(static fn (BeforeCheck $one): bool => $one->key() === $check)->look(new Beforehand(new Rule([], [], 20, 3, 180), ...$work));

        self::assertSame([$state, $why], [$found->state, $found->why]);
    }

    /** @param  array<string, mixed>  $as */
    private static function skill(array $as = []): array
    {
        return $as + ['key' => 'sales', 'known' => true, 'held' => true, 'ready' => true, 'required' => true, 'cost' => 'none', 'paid_for' => false, 'books' => true];
    }
}
