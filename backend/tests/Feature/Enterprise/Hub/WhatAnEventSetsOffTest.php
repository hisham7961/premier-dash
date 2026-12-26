<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Hub;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Fabric\Events\EventDraft;
use App\Domain\Fabric\Events\EventType;
use App\Domain\Fabric\Events\Hub;
use App\Domain\Fabric\Events\Turns;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Workforce\Rhythm\TriggerCatalogue;
use App\Models\FabricEvent;
use App\Models\FabricEventTurn;
use App\Models\WorkforceHeard;
use App\Providers\Enterprise\Hub\StandsInTheBrief;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RhythmOfAnOffice;
use Tests\TestCase;

/** What an event sets off beside the guardians: work in an office that is set to it, and a line in the brief of its day. */
final class WhatAnEventSetsOffTest extends TestCase
{
    use RefreshDatabase;
    use RhythmOfAnOffice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheRhythm();
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2027-07-14 09:00', 'Asia/Kuwait'));
        $this->app->instance(SaysWhetherToRead::class, new class implements SaysWhetherToRead
        {
            public function whyNot(int $company): ?string
            {
                return null;
            }
        });
    }

    #[Test]
    public function an_office_that_listens_learns_the_type_and_how_grave_it_is_and_nothing_a_provider_wrote(): void
    {
        $this->worker($this->oursOffice, ['triggers' => [TriggerCatalogue::SOURCE_TOLD]], 2);
        $event = $this->happens(EventType::PAYOUT_SHORT, 'x', ['amount' => '90.000', 'currency' => 'KWD']);
        $this->happens(EventType::ORDER_PLACED, 'y');
        $this->happens(EventType::PAYOUT_SHORT, 'x');
        $this->letThemHear();

        $heard = $this->pastTheDoors(static fn () => WorkforceHeard::query()->where('trigger', TriggerCatalogue::SOURCE_TOLD)->get());
        self::assertSame([['type' => EventType::PAYOUT_SHORT, 'severity' => 'warning']], $heard->map(static fn (WorkforceHeard $one): array => array_filter((array) $one->facts))->map(static fn (array $facts): array => ['type' => $facts['type'], 'severity' => $facts['severity']])->all());
        self::assertSame(['fabric_event', (int) $event->id], [$heard->sole()->subject_type, (int) $heard->sole()->subject_id]);
        self::assertStringNotContainsString('90.000', (string) json_encode($heard));

        $turns = FabricEventTurn::query()->withoutLegalEntityScope()->where('hearer', 'employees')->orderBy('fabric_event_id')->pluck('came')->all();
        self::assertSame('offices_heard', $turns[0]['came']);
        self::assertCount(1, $turns, 'Nobody is asked about a kind of which no work follows.');
    }

    #[Test]
    public function the_brief_says_how_often_each_kind_happened_the_gravest_first_and_who_may_read_it(): void
    {
        $this->happens(EventType::PAYOUT_SHORT, 'a');
        $this->happens(EventType::PAYOUT_SHORT, 'b');
        $this->happens(EventType::AUTHORITY_ENDED, 'c', ['account' => 1]);
        $this->happens(EventType::ORDER_PLACED, 'd');
        $part = $this->brief('2027-07-14');

        self::assertSame(['Access to an account ended: 1', 'Payout smaller than expected: 2'], array_map(static fn ($fact): string => $fact->said->in('en'), $part->facts));
        self::assertSame('تحويل أقل من المتوقع: 2', $part->facts[1]->said->in('ar'));
        self::assertSame([Severity::HIGH, Severity::MEDIUM], array_column($part->facts, 'severity'));
        self::assertSame([[P::ENTERPRISE_VIEW], [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TREASURY]], array_column($part->facts, 'needs'));
        self::assertNull($this->brief('2027-07-13'));
    }

    private function brief(string $day): ?BriefPart
    {
        return $this->pastTheDoors(fn () => app(LegalEntityContext::class)->runOnly((int) $this->ours->id, fn (): ?BriefPart => app(StandsInTheBrief::class)->part(new BriefAsk(app(CompanyKnowledge::class)->of($this->ours), DateRange::of($day, $day)))));
    }

    /** @param  array<string, scalar>  $facts */
    private function happens(string $type, string $key, array $facts = []): FabricEvent
    {
        return app(Hub::class)->tell(new EventDraft((int) $this->ours->id, $type, $key, CarbonImmutable::now(), $facts));
    }

    private function letThemHear(): void
    {
        for ($nth = 0; $nth < 20 && app(Turns::class)->slice((int) $this->ours->id); $nth++);
    }
}
