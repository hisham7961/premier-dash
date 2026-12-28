<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Hub;

use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Events\EventType;
use App\Models\FabricCase;
use App\Models\FabricEvent;
use App\Models\FabricEventTurn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/** Whoever chooses what follows from an event may rely on it: each that is offered is told when it happens, once. */
final class WhatIsOfferedIsToldTest extends TestCase
{
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use RefreshDatabase;
    use SignsInAfresh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-25 09:00:00');
        $this->openTheEnterprise([P::ENTERPRISE_ADMINISTER, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_RECONCILE]);
        $this->allWasRead();
    }

    #[Test]
    public function every_type_that_is_offered_is_told_by_somebody(): void
    {
        $tellers = '';

        foreach (Finder::create()->files()->name('*.php')->notName(['EventType.php', 'WhatFollows.php'])->in(app_path()) as $file) {
            $tellers .= $file->getContents();
        }

        $names = array_flip(array_filter((new \ReflectionClass(EventType::class))->getConstants(), static fn (mixed $one): bool => is_string($one) && in_array($one, EventType::all(), true)));
        self::assertCount(count(EventType::all()), $names);
        self::assertSame([], array_keys(array_filter($names, static fn (string $name): bool => preg_match("/EventType::{$name}\\b/", $tellers) !== 1)));
    }

    #[Test]
    public function a_payout_that_came_with_less_is_told_once_with_its_case_and_sets_off_what_was_chosen(): void
    {
        $at = $this->sources($this->ours);
        $this->paidOut($at['gateway'], 'po-1', '294', '2026-05-14', [], ['reference' => 'PAY2026']);
        $this->moved($at['bank'], 'm-1', '200', '2026-05-18', 'PAY2026');
        $this->goneOver();

        $case = $this->caseOf($this->ours, FabricCase::PAYOUT_BANK, 'po-1');
        self::assertSame([
            [EventType::CASE_OPENED, 'case', (string) $case->id, ['kind' => 'payout_bank', 'amount' => '94', 'reason' => 'not_enough_evidence', 'currency' => 'KWD']],
            [EventType::PAYOUT_SHORT, 'payouts', 'po-1', ['amount' => '200', 'currency' => 'KWD', 'expected' => '294', 'difference' => '94']],
        ], $this->told());
        // Of the short payout the guardians hear and an office that is set to it, and of the case the guardians alone.
        $hear = static fn (string $type): array => FabricEventTurn::query()->withoutLegalEntityScope()->whereIn('fabric_event_id', FabricEvent::query()->withoutLegalEntityScope()->where('type', $type)->pluck('id'))->orderBy('hearer')->pluck('hearer')->all();
        self::assertSame([['guardians'], ['employees', 'guardians']], [$hear(EventType::CASE_OPENED), $hear(EventType::PAYOUT_SHORT)]);

        // Looked at every hour it is the same. The page says of the case what it says of a payout: by its name, and with its reason in words.
        $this->travel(1)->hours();
        $this->goneOver();
        self::assertCount(2, $this->told());
        $page = collect($this->callAs($this->insider, 'GET', "/api/v1/enterprise/companies/{$this->ours->id}/events")->assertOk()->json('data'))->keyBy('type.code');
        self::assertSame(['case', 'Case'], [$page[EventType::CASE_OPENED]['about']['code'], $page[EventType::CASE_OPENED]['about']['en']]);
        self::assertStringContainsString('It cannot be told yet', json_encode($page[EventType::CASE_OPENED]['facts']));
        self::assertStringContainsString('Payout and bank', json_encode($page[EventType::CASE_OPENED]['facts']));

        // The rest came, and then a part went back again: that happened a second time.
        $this->moved($at['bank'], 'm-1', '294', '2026-05-18', 'PAY2026', ['seen_at' => '2026-05-25T10:00:00Z']);
        $this->goneOver();
        self::assertSame(FabricCase::SETTLED, $case->refresh()->state);
        $this->moved($at['bank'], 'm-1', '200', '2026-05-18', 'PAY2026', ['seen_at' => '2026-05-25T11:00:00Z']);
        $this->goneOver();
        self::assertSame([EventType::CASE_OPENED => 2, EventType::PAYOUT_SHORT => 2], array_count_values(array_column($this->told(), 0)));
    }

    #[Test]
    public function money_that_did_not_come_in_time_is_told_as_late_and_what_is_only_on_its_way_is_not(): void
    {
        $at = $this->sources($this->ours);

        // What usually takes two days.
        foreach (['2026-04-05', '2026-04-08', '2026-04-12', '2026-04-15', '2026-04-19', '2026-04-22'] as $n => $day) {
            $this->paidOut($at['gateway'], "old-{$n}", (string) (100 + $n), $day, [], ['reference' => "REF{$n}2026"]);
            $this->moved($at['bank'], "in-{$n}", (string) (100 + $n), date('Y-m-d', strtotime($day.' +2 days')), "REF{$n}2026");
        }

        $this->paidOut($at['gateway'], 'po-9', '294', '2026-05-24', [], ['reference' => 'PAY9026']);
        $this->goneOver();
        self::assertSame([], $this->told());

        $this->travelTo('2026-06-20 09:00:00');
        $this->allWasRead();
        $this->goneOver('2026-06-20');
        [$opened, $late] = $this->told();
        self::assertSame([EventType::CASE_OPENED, EventType::PAYOUT_LATE, 'payouts', 'po-9', '294'], [$opened[0], $late[0], $late[1], $late[2], $late[3]['amount']]);
        self::assertSame($this->caseOf($this->ours, FabricCase::PAYOUT_BANK, 'po-9')->due_on->toDateString(), $late[3]['expected_on']);

        $this->travel(3)->days();
        $this->allWasRead();
        $this->goneOver('2026-06-23');
        self::assertCount(2, $this->told());
    }

    private function goneOver(string $upTo = '2026-05-25'): void
    {
        $this->reconciled($this->ours, '2026-04-01', $upTo);
    }

    /** @return list<array{0: string, 1: ?string, 2: ?string, 3: array<string, mixed>}> */
    private function told(): array
    {
        return FabricEvent::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->ours->id)->orderBy('id')->get()->map(static fn (FabricEvent $one): array => [$one->type, $one->about, $one->about_key, $one->facts])->all();
    }
}
