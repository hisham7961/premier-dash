<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Isolation;

use App\Domain\Access\Permissions;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NoticeAccess;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsTheCenter;
use Tests\TestCase;

/**
 * Notices of the center go to whoever the center is open to for that company, and stay with them for as long.
 *
 * The kinds are read from the catalogue of notices, so one added tomorrow is tried tomorrow.
 */
final class WhatIsToldOfACompanyTest extends TestCase
{
    use FillsTheCenter;
    use RefreshDatabase;

    private User $whole;

    private User $half;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheStrategy();
        $everything = array_keys(Permissions::catalogue());
        $this->whole = $this->userWith($everything, [$this->books['gulf']->id, $this->books['riyadh']->id]);
        $this->half = $this->userWith($everything, [$this->books['gulf']->id]);
        $this->stranger = $this->letInto($this->userWith($everything, []), $this->ownBooks);
    }

    /** @return iterable<string, array{0: string, 1: list<string>}> type, and what the notice asks for beside it */
    public static function notices(): iterable
    {
        foreach (NotificationTypes::catalogue() as $type => $its) {
            if (str_starts_with((string) $its['permission'], 'strategy.')) {
                yield $type => [$type, []];
            }
        }

        yield 'a decision that waits' => [NotificationTypes::DECISION_WAITING, [Permissions::STRATEGY_APPROVE]];
    }

    /** @param  list<string>  $asks */
    #[Test]
    #[DataProvider('notices')]
    public function a_notice_goes_to_whoever_holds_every_set_of_books_of_the_company_and_to_nobody_else(string $type, array $asks): void
    {
        $this->tell($type, $asks, $this->twoBooks);

        $this->assertSame([1, 0, 0], [$this->readable($this->whole), $this->readable($this->half), $this->readable($this->stranger)]);
        $this->assertSame([1, 0, 0], array_map(static fn (User $one): int => Notification::query()->where('user_id', $one->id)->count(), [$this->whole, $this->half, $this->stranger]));
    }

    /** @param  list<string>  $asks */
    #[Test]
    #[DataProvider('notices')]
    public function a_notice_is_gone_with_one_set_of_books_or_with_the_right_and_is_there_again_with_it(string $type, array $asks): void
    {
        $this->tell($type, $asks, $this->twoBooks);
        $right = $asks[0] ?? (string) NotificationTypes::permissionFor($type);
        $number = DB::table('permissions')->where('key', $right)->value('id');

        $this->whole->companies()->detach($this->books['riyadh']->id);
        $this->assertSame(0, $this->readable($this->whole));
        $this->whole->companies()->attach($this->books['riyadh']->id);
        $this->assertSame(1, $this->readable($this->whole));
        $this->whole->permissionOverrides()->detach($number);
        $this->assertSame(0, $this->readable($this->whole));
    }

    #[Test]
    public function a_company_without_books_tells_whoever_was_let_into_it(): void
    {
        $this->tell(NotificationTypes::STRATEGY_INCIDENT, [], $this->ownBooks);

        $this->assertSame([0, 0, 1], [$this->readable($this->whole), $this->readable($this->half), $this->readable($this->stranger)]);
    }

    /** @param  list<string>  $asks */
    private function tell(string $type, array $asks, LegalEntity $company): void
    {
        app(NotificationDispatcher::class)->dispatch(new Candidate(
            type: $type, companyId: null, dedupeKey: 'invented:'.$type, severity: 'warning', title: 'Invented', titleAr: 'Invented',
            ageExempt: true, announceOnFirstRun: true, legalEntityId: (int) $company->id, alsoRequires: $asks,
        ), new DetectionWindow(null, now()->toImmutable()));
    }

    private function readable(User $person): int
    {
        $person = User::query()->findOrFail($person->id);

        return $this->readingAs($person, static fn (): int => NoticeAccess::readableBy($person, $person->companies()->pluck('companies.id')->map(intval(...))->all())->count());
    }
}
