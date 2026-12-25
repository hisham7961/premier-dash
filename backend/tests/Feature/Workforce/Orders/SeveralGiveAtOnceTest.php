<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Orders;

use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Domain\Workforce\Orders\Stage;
use App\Models\AppSetting;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOfficeMember;
use App\Models\WorkforceOrder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkersOfTheirOwn;
use Tests\TestCase;

/** The same given by several processes at once, and one piece of work changed by several who saw the same of it. */
final class SeveralGiveAtOnceTest extends TestCase
{
    use WorkersOfTheirOwn;

    #[Test]
    public function one_piece_of_work_comes_of_it_and_one_of_the_changes_stands(): void
    {
        $owner = User::factory()->create(['is_owner' => true]);
        AppSetting::set('workforce.center', ['on' => true, 'since' => now()->toIso8601String(), 'by' => (int) $owner->id, 'reason' => null], 'workforce');
        $company = LegalEntity::query()->withoutGlobalScopes()->create(['name' => 'Rosalie Trading', 'country_code' => 'KW', 'kind' => LegalEntity::KIND_PLANNED, 'status' => 'draft', 'created_by' => $owner->id]);
        $office = app(OfficeContext::class)->upkeep(static function () use ($company): WorkforceOffice {
            $office = WorkforceOffice::query()->create(['kind' => 'company', 'legal_entity_id' => $company->id, 'companies_count' => 1, 'state' => WorkforceOffice::ON]);
            WorkforceOfficeMember::query()->create(['office_id' => $office->id, 'legal_entity_id' => $company->id]);

            return $office;
        });

        $said = $this->atOnce(self::class, array_fill(0, 5, [(string) $office->id, (string) $owner->id]));

        $this->assertSame(array_fill(0, 5, []), array_column($said, 'problems'));
        $this->assertSame(1, count(array_unique(array_column($said, 'order'))));
        $this->assertSame(1, array_sum(array_column($said, 'created')));
        $this->assertSame([1, 1], [DB::table('workforce_orders')->where('office_id', $office->id)->count(), DB::table('tasks')->where('workforce_office_id', $office->id)->count()]);
        // Five paused what they all saw in the queue. One did, and four are told that it changed.
        $this->assertEqualsCanonicalizing([[], ...array_fill(0, 4, [OrderBoard::CHANGED])], array_column($said, 'paused'));
        $this->assertSame([Stage::Paused->value, 2], array_values((array) DB::table('workforce_orders')->where('office_id', $office->id)->first(['stage', 'lock_version'])));
        $this->assertSame(range(1, 2), DB::table('workforce_events')->where('office_id', $office->id)->where('type', 'like', 'order.%')->pluck('seq')->map(intval(...))->sort()->values()->all());
    }

    /** @return array{problems: list<string>, order: int, created: int, paused: list<string>} */
    public static function work(string ...$with): array
    {
        $office = app(OfficeContext::class)->upkeep(static fn (): WorkforceOffice => WorkforceOffice::query()->findOrFail((int) $with[0]));
        $owner = User::query()->findOrFail((int) $with[1]);

        return app(OfficeContext::class)->within($office, $owner, static function () use ($office, $owner): array {
            $by = ActingFor::person($owner, $office);
            $given = app(OrderBoard::class)->give(new OrderDraft('Look at the margin', 'To know what is earned', Assignee::person($owner), expects: ['result' => 'One page']), $by);
            $order = $given->order === null ? null : WorkforceOrder::query()->find($given->order->id);

            return ['problems' => $given->problems, 'order' => (int) $order?->id, 'created' => (int) $given->created, 'paused' => app(OrderBoard::class)->pause($order, $by, 'Not today', 1)];
        });
    }
}
