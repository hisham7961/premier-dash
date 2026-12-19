<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Models\User;
use App\Models\UserPreference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a request naming a company writes, and what it must not write twice.
 *
 * `ResolveCompanyContext` remembers an explicit selection so the next silent request lands on
 * the same company rather than resetting to the first one — §7's rule, and the reason it is
 * stored at all. It remembered it on EVERY request that named a company, with no comparison
 * against what was already there, and the clients attach `companies` to every scoped read once
 * the reader has any selection (`resources/js/stores/filters.js`). So an ordinary read — a
 * poll, a second tab, a deep link — cost an extra SELECT and an upsert on one contended row,
 * and the order in which requests interleaved decided what was in it.
 *
 * These cases pin what the middleware actually does with the row, which nothing did before.
 *
 * Two things they settle. The first is that the write limb is already idempotent at the SQL
 * level and the review's "a GET costs an extra SELECT plus an upsert" is half wrong:
 * `updateOrCreate` reads the row and then saves a model with no dirty attributes, so five
 * repeated reads naming the same company produce five SELECTs and NO writes. Guarding the call
 * with a comparison against the stored value would replace one SELECT with another and buy
 * nothing, which is why it is not guarded — and this test is what says so, so the next reader
 * of the finding does not add the guard on the strength of the sentence.
 *
 * The second is the behaviour itself, pinned as it stands: an explicit choice is stored, a
 * silent request stores nothing, and `all` is a report shape rather than a place to be. What
 * these cases do NOT settle is the policy question beside them — whether a read naming a
 * *different* company should relocate the reader's other surfaces at all. The pre-V4 review
 * records that as awaiting the owner's decision; it is a decision about the product rather
 * than something to settle inside a middleware, and when it is made these cases are what will
 * show exactly what changed.
 */
final class ScopeStickinessTest extends TestCase
{
    use RefreshDatabase;

    private int $first;

    private int $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $this->first = $first->id;
        $this->second = $second->id;
    }

    private function reader(): User
    {
        return $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$this->first, $this->second],
        );
    }

    private function storedRow(int $userId): ?UserPreference
    {
        return UserPreference::query()
            ->where('user_id', $userId)
            ->where('key', ScopeSelection::PREFERENCE_KEY)
            ->first();
    }

    /** The first explicit choice is remembered. That part was never in doubt. */
    #[Test]
    public function an_explicit_choice_is_remembered(): void
    {
        $user = $this->reader();

        self::assertNull($this->storedRow($user->id));

        $this->actingAs($user)->getJson('/api/v1/analytics/metrics?companies='.$this->second)->assertOk();

        self::assertSame(
            ['company_ids' => [$this->second]],
            $this->storedRow($user->id)?->value,
        );
    }

    /**
     * And re-asserting the same choice writes nothing at all.
     *
     * Measured on the row's own `updated_at` and on the write count, because the stored value
     * being right afterwards is true either way and says nothing about whether a write
     * happened.
     */
    #[Test]
    public function re_asserting_the_same_choice_does_not_write_again(): void
    {
        $user = $this->reader();

        $this->actingAs($user)->getJson('/api/v1/analytics/metrics?companies='.$this->second)->assertOk();

        $before = $this->storedRow($user->id);
        self::assertNotNull($before);

        $writes = 0;
        DB::listen(static function ($query) use (&$writes): void {
            $sql = strtolower($query->sql);

            if (str_contains($sql, 'user_preferences')
                && (str_starts_with($sql, 'insert') || str_starts_with($sql, 'update'))) {
                $writes++;
            }
        });

        // Five more reads naming the same company, as a polling client makes.
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->getJson('/api/v1/analytics/metrics?companies='.$this->second)->assertOk();
        }

        self::assertSame(0, $writes, 'a read that re-asserts the stored scope wrote to user_preferences');
        self::assertEquals(
            $before->updated_at?->toIso8601String(),
            $this->storedRow($user->id)?->updated_at?->toIso8601String(),
        );
    }

    /** A genuine change is still written, which is what proves the comparison narrowed nothing. */
    #[Test]
    public function changing_the_choice_is_still_written(): void
    {
        $user = $this->reader();

        $this->actingAs($user)->getJson('/api/v1/analytics/metrics?companies='.$this->second)->assertOk();
        $this->actingAs($user)->getJson('/api/v1/analytics/metrics?companies='.$this->first)->assertOk();

        self::assertSame(['company_ids' => [$this->first]], $this->storedRow($user->id)?->value);
    }

    /** A silent request writes nothing, before or after a choice has been made. */
    #[Test]
    public function a_silent_request_never_writes_the_selection(): void
    {
        $user = $this->reader();

        $this->actingAs($user)->getJson('/api/v1/analytics/metrics')->assertOk();
        self::assertNull($this->storedRow($user->id), 'a request that chose nothing stored a choice');

        $this->actingAs($user)->getJson('/api/v1/analytics/metrics?companies='.$this->second)->assertOk();
        $after = $this->storedRow($user->id)?->updated_at?->toIso8601String();

        $this->actingAs($user)->getJson('/api/v1/analytics/metrics')->assertOk();

        self::assertSame(['company_ids' => [$this->second]], $this->storedRow($user->id)?->value);
        self::assertSame($after, $this->storedRow($user->id)?->updated_at?->toIso8601String());
    }

    /** `all` is a report shape rather than a place to be, and is never stored. */
    #[Test]
    public function asking_for_everything_is_not_remembered_as_a_choice(): void
    {
        $user = $this->reader();

        $this->actingAs($user)->getJson('/api/v1/analytics/metrics?companies=all')->assertOk();

        self::assertNull($this->storedRow($user->id));
    }
}
