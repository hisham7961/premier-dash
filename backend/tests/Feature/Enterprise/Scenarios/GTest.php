<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Scenarios;

use App\Domain\Access\Permissions as P;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PlaysAScene;
use Tests\TestCase;

/**
 * Scenario G: a tool with 25 seats of which 9 are used, at 300 dinars a month. Marketing sees it and so does operations.
 * Worked out by hand:
 *
 *   empty seats                         300 x 16 / 25 = 192 a month
 *   recommended: 10 seats stay          300 x 10 / 25 = 120, so 180 are saved in the first month
 *   what the provider billed in June    120 for the seats and 240 for ending 15 of them early
 *   what it came to                     180 less 240 = -60
 *
 *   two companies, what was thought     180 of ours and 50 of the other = 230, whoever saw it first or second
 *   two companies, what was confirmed   180 saved, 240 spent for it, -60
 */
final class GTest extends TestCase
{
    use PlaysAScene;
    use RefreshDatabase;

    private const array SEES = [P::LEGAL_VIEW, P::ENTERPRISE_VIEW_OPERATIONS, P::ENTERPRISE_VIEW_TECHNOLOGY, P::ENTERPRISE_IMPROVE, P::FINANCE_VIEW, P::STRATEGY_VIEW_FINANCE];

    private User $advertises;

    private User $answers;

    private User $checks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheScene('2026-05-16 09:00:00', [...self::SEES, P::ENTERPRISE_CONNECT, P::ENTERPRISE_ASSIGN_SOURCES]);
        [$this->advertises, $this->answers, $this->checks] = [$this->somebody(P::ENTERPRISE_VIEW_MARKETING), $this->somebody(), $this->somebody(P::ENTERPRISE_VERIFY_VALUE)];
    }

    #[Test]
    public function one_saving_that_two_saw_is_approved_once_and_what_it_really_came_to_stays(): void
    {
        foreach ([$this->ours, $this->ownBooks] as $company) {
            $this->seats($company, 25, 9, '300', '2026-05-15');
            $this->connects($this->insider, $company, 'invented_cloud', isAnother: $company->is($this->ownBooks));
        }

        $this->anHourGoesBy();
        self::assertSame([['name' => 'Invented mail tool', 'seats' => '25', 'seats_used' => '9', 'a_month' => '300.000 KWD', 'for_empty' => '192.000 KWD']], $this->licences());

        // The center asks whether it is worth something, and begins nothing by itself.
        $idea = $this->idea($this->insider, $this->ours);
        self::assertSame([(string) $this->ours->id, 'paid_without_use'], [$idea['entity'], $idea['cause']]);
        $id = $this->begins($this->insider, $this->ours, $idea, 'excellence')['id'];
        $again = $this->begins($this->advertises, $this->ours, $idea, 'marketing');
        self::assertSame([$id, ['excellence', 'marketing'], ['seen_again', 'opened']], [$again['id'], $again['areas'], array_column($again['steps'], 'what')]);
        $this->moves($this->insider, $this->begins($this->insider, $this->ownBooks, $this->idea($this->insider, $this->ownBooks), 'excellence')['id'], 'recommend', self::recommends('50', 'Fewer seats'), $this->ownBooks);

        // One recommends, another asks, a third says yes to exactly that, and nobody else is asked again.
        $this->moves($this->insider, $id, 'recommend', self::recommends('180', '10 seats stay'))->assertJsonPath('data.stage', 'recommended');
        $this->moves($this->insider, $id, 'ask', ['where' => 'approvals']);
        $asked = Approval::query()->withoutGlobalScopes()->where('operation', 'enterprise.improvement.approve')->sole();
        $yes = ['note' => 'As it should be.', 'seen_digest' => $asked->payload_digest];
        $this->callAs($this->insider, 'POST', "/api/v1/legal/approvals/{$asked->id}/approval", $yes)->assertUnprocessable();
        $this->callAs($this->answers, 'POST', "/api/v1/legal/approvals/{$asked->id}/approval", $yes)->assertOk();
        self::assertSame(1, Approval::query()->withoutGlobalScopes()->where('operation', 'enterprise.improvement.approve')->count());

        // A person does it at the provider. The next reading tells the seats that are left, and the bill of June what it cost.
        $this->moves($this->insider, $id, 'hand', ['person' => $this->advertises->id, 'as' => 'does']);
        $this->travelTo('2026-05-20 09:00:00');
        $this->seats($this->ours, 10, 9, '120', '2026-05-20');
        $this->moves($this->advertises, $id, 'carried-out', ['on' => '2026-05-20', 'look_on' => '2026-06-02', 'says' => 'Ended 15 seats at the provider', 'worth' => self::worth('180')])->assertJsonPath('data.stage', 'carried_out');
        $this->travelTo('2026-06-03 09:00:00');
        $this->at($this->ours, 'invented_cloud', 'house', ['cost_lines' => [self::cost('seats', '120', 'fixed'), self::cost('ended', '240', 'fixed')]]);
        $this->anHourGoesBy();
        self::assertSame([['name' => 'Invented mail tool', 'seats' => '10', 'seats_used' => '9', 'a_month' => '120.000 KWD', 'for_empty' => '12.000 KWD']], $this->licences());
        self::assertSame('360.000 KWD', self::tilesOf($this->sees($this->insider, 'technology.clouds', ['companies' => (string) $this->ours->id, 'start' => '2026-06-01', 'end' => '2026-06-03', 'currency' => 'KWD']), 'at_a_glance')['cost'] ?? null);

        // It is measured by one and looked at by another who had no part in it. A loss is told as one.
        $came = ['worth' => self::worth('180', '240', ['note' => 'Read from the bill of June', 'beside' => 'The price of a seat stayed as it was'])];
        $this->moves($this->insider, $id, 'measure', ['by' => 'person', 'from_day' => '2026-06-01', 'until_day' => '2026-06-02'] + $came);
        $this->says($this->insider, $this->ours, 'POST', "improvements/{$id}/verify", ['lock_version' => $this->lock($id)] + $came)->assertForbidden();
        $this->moves($this->checks, $id, 'verify', $came)->assertJsonPath('data.outcome', 'lost');

        $told = $this->sees($this->insider, 'excellence.value', ['companies' => $this->ours->id.','.$this->ownBooks->id, 'start' => '2026-05-01', 'end' => '2026-06-03', 'currency' => 'KWD']);
        $words = self::tilesOf($told, 'words');
        self::assertSame(['~230.000 KWD', '~180.000 KWD', '180.000 KWD'], [$words['estimated'], $words['approved'], $words['verified']], 'what was thought stays as it was thought, and each is counted once');
        $rows = static fn (string $block): array => array_map(static fn (array $one): array => array_map(self::plain(...), $one['cells']), array_column($told['blocks'][$block]['rows'], null, 'key'));
        self::assertSame(['180.000 KWD', '240.000 KWD', '-60.000 KWD'], array_values(array_intersect_key($rows('costs')['word-verified'], ['amount' => 1, 'cost' => 1, 'net' => 1])));
        self::assertSame(['180.000 KWD', 'none: nobody_recorded_it'], [$rows('companies')['company-'.$this->ours->id]['verified'], $rows('companies')['company-'.$this->ownBooks->id]['verified']]);
        self::assertSame(['GET'], array_values(array_unique(array_map(static fn (Request $one): string => $one->method(), $this->sent))));
    }

    private function somebody(string ...$also): User
    {
        $one = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::REPORTS_VIEW_COMBINED, ...self::SEES, ...$also], [$this->books['ours']->id]);
        UserLegalEntityAccess::query()->firstOrCreate(['user_id' => $one->id, 'legal_entity_id' => $this->ours->id]);

        return $one;
    }

    private function seats(LegalEntity $company, int $all, int $used, string $price, string $day): void
    {
        $this->at($company, 'invented_cloud', 'house', ['resources' => [['key' => 'seats-1', 'kind' => 'seat_plan', 'name' => 'Invented mail tool', 'state' => 'on', 'seats' => $all, 'seats_used' => $used, 'price_month' => $price, 'currency' => 'KWD', 'changed_at' => $day.'T08:00:00Z']]]);
    }

    /** @return array<string, string> */
    private static function cost(string $key, string $amount, string $kind): array
    {
        return ['key' => '2026-06/'.$key, 'on_day' => '2026-06-01', 'service' => 'Invented mail tool', 'category' => 'tool', 'kind' => $kind, 'amount' => $amount, 'currency' => 'KWD', 'changed_at' => '2026-06-01T09:00:00Z'];
    }

    /** @return list<array<string, ?string>> */
    private function licences(): array
    {
        return array_map(static fn (array $one): array => array_intersect_key($one, ['name' => 1, 'seats' => 1, 'seats_used' => 1, 'a_month' => 1, 'for_empty' => 1]), self::rowsOf($this->sees($this->insider, 'technology.licences', ['companies' => (string) $this->ours->id, 'currency' => 'KWD']), 'licences'));
    }

    /** @return array<string, string> what the way from the idea to an improvement brings along */
    private function idea(User $who, LegalEntity $company): array
    {
        parse_str((string) parse_url($this->sees($who, 'excellence.improvements', ['companies' => (string) $company->id])['blocks']['ideas']['rows'][0]['link'], PHP_URL_QUERY), $with);

        return $with;
    }

    /** @param  array<string, string>  $idea  @return array<string, mixed> */
    private function begins(User $who, LegalEntity $company, array $idea, string $area): array
    {
        return $this->says($who, $company, 'POST', 'improvements', ['kind' => 'saving', 'cause' => $idea['cause'], 'about' => $idea['about'], 'area' => $area, 'title' => $idea['title'], 'from_day' => '2026-06-01', 'until_day' => '2026-06-30'])->assertSuccessful()->json('data');
    }

    /** @param  array<string, mixed>  $with */
    private function moves(User $who, int $id, string $what, array $with, ?LegalEntity $company = null): TestResponse
    {
        $company ??= $this->ours;
        $said = $this->says($who, $company, 'POST', "improvements/{$id}/{$what}", ['lock_version' => $this->lock($id, $company)] + $with);
        self::assertTrue($said->isSuccessful(), $what.' '.$said->getContent());

        return $said;
    }

    private function lock(int $id, ?LegalEntity $company = null): int
    {
        return $this->says($this->insider, $company ?? $this->ours, 'GET', "improvements/{$id}")->assertOk()->json('data.lock_version');
    }

    /** @return array<string, mixed> */
    private static function recommends(string $worth, string $way): array
    {
        return ['options' => [['name' => $way, 'says' => 'End the others'], ['name' => 'End all', 'says' => 'Do without']], 'recommended' => 0, 'worth' => self::worth($worth)];
    }

    /** @param  array<string, mixed>  $as  @return array<string, mixed> */
    private static function worth(string $amount, string $cost = '0', array $as = []): array
    {
        return $as + ['from' => $amount, 'to' => $amount, 'currency' => 'KWD', 'cost' => $cost];
    }
}
