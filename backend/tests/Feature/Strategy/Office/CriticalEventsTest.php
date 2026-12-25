<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Office;

use App\Domain\Access\Permissions as P;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Guard\WhatTheGuardiansTell;
use App\Domain\Strategy\Office\TellsWhatIsGrave;
use App\Domain\Strategy\Presence\PresenceTold;
use App\Models\Notification;
use App\Models\StrategyBrief;
use App\Models\StrategyIncident;
use App\Models\StrategyPresenceFinding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BreaksWhenAsked;
use Tests\Support\OfficeWorld;
use Tests\Support\SpeaksAsTold;
use Tests\Support\StrategyRecords\Guard;
use Tests\Support\StrategyRecords\Presence;
use Tests\TestCase;

/** Which critical things are news, whom they reach, and what is said where it is not known whether there are any. */
final class CriticalEventsTest extends TestCase
{
    use OfficeWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardFrom('2026-07-05 08:00:00');
    }

    #[Test]
    public function something_that_was_over_and_came_back_is_told_again_and_what_goes_on_is_not(): void
    {
        $this->speaking([PresenceTold::class, WhatTheGuardiansTell::class]);
        $this->unattended($this->ours, function (): void {
            (new Presence)->makeFor($this->ours, $this->owner);
            (new Guard)->makeFor($this->ours, $this->owner);
            StrategyPresenceFinding::query()->update(['severity' => Severity::CRITICAL, 'first_seen_on' => '2026-07-05', 'last_seen_on' => '2026-07-05']);
            StrategyIncident::query()->update(['severity' => Severity::CRITICAL]);
        });
        $this->lookAgain();
        $this->assertCount(2, $this->events());

        // It goes on, and the incident is touched while it stands.
        $this->travelTo(now()->addDay());
        $this->unattended($this->ours, static fn (): int => StrategyIncident::query()->update(['last_changed_at' => now()]));
        $this->lookAgain();
        $this->assertCount(2, $this->events());

        // Five days later both were over and are back: the same records, seen from this day on and opened once more.
        $this->travelTo(now()->addDays(4));
        $this->unattended($this->ours, static function (): void {
            StrategyPresenceFinding::query()->update(['first_seen_on' => '2026-07-10', 'last_seen_on' => '2026-07-10']);
            StrategyIncident::query()->update(['reopened_times' => 1, 'last_changed_at' => now()]);
        });
        $this->lookAgain();
        $this->assertCount(4, $this->events());
        $this->assertCount(4, $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL, $this->insider));
    }

    #[Test]
    public function two_things_on_one_page_are_two_and_a_figure_that_moves_is_the_same(): void
    {
        $page = '/strategy/watched/5';
        $critical = static fn (string $words): \Closure => static fn (): BriefPart => self::section(self::fact($words, Severity::CRITICAL, link: $page));
        $this->speaking([SpeaksAsTold::class], static fn (): BriefPart => self::section(self::fact('The supplier raised its price by 40%', Severity::CRITICAL, link: $page), self::fact('The supplier closed its shop', Severity::CRITICAL, link: $page)));
        $this->lookAgain();
        $this->assertCount(2, $this->events());

        $this->travelTo(now()->addDay());
        SpeaksAsTold::$says = $critical('The supplier raised its price by 55%');
        $this->lookAgain();
        $this->assertCount(2, $this->events());

        $this->travelTo(now()->addHour());
        SpeaksAsTold::$says = $critical('The supplier is bankrupt');
        $this->lookAgain();
        $this->assertCount(3, $this->events());
    }

    #[Test]
    public function the_look_leaves_nothing_critical_out_however_much_there_is(): void
    {
        $this->incidents(15);
        $this->speaking([WhatTheGuardiansTell::class]);
        $this->lookAgain();
        $this->assertCount(15, $this->events());
    }

    #[Test]
    public function an_empty_list_says_how_the_last_look_ended(): void
    {
        $looked = fn (): array => $this->callAs($this->insider, 'GET', $this->officeAt('/today'))->assertOk()->assertJsonPath('data.grave', [])->json('data.looked');
        $card = fn (): string => array_column(array_merge(...array_column($this->callAs($this->insider, 'GET', $this->officeAt('/tower?again=1'))->assertOk()->json('data.questions'), 'cards')), 'state', 'key')['office.critical'];
        $this->speaking([SpeaksAsTold::class], static fn (): BriefPart => self::section());
        $this->briefOf('2026-07-04');
        $priorities = fn (): string => array_column($this->callAs($this->insider, 'POST', $this->officeAt('/meetings'))->json('data.answers'), 'said', 'key')['today']['key'];
        $this->assertSame('strategy_office.questions.today.not_known', $priorities());
        $this->assertSame(['never', null, 'unknown'], [$looked()['state'], $looked()['at'], $card()]);

        $this->lookAgain();
        $this->travelTo(now()->addMinute());
        $this->assertSame(['whole', now()->subMinute()->toIso8601String(), 'good'], [$looked()['state'], $looked()['at'], $card()]);
        $this->assertSame('strategy_office.questions.today.none', $priorities());

        $this->travelTo(now()->addHours(4));
        $this->assertSame(['late', 'unknown'], [$looked()['state'], $card()]);

        SpeaksAsTold::$says = null;
        $this->lookAgain();
        $this->travelTo(now()->addMinute());
        $this->assertSame(['silent', 1, 'plain'], [$looked()['state'], $looked()['silent'], $card()]);

        $this->speaking([BreaksWhenAsked::class, SpeaksAsTold::class], static fn (): BriefPart => self::section());
        $this->travelTo(now()->addHour());
        $this->lookAgain();
        $this->travelTo(now()->addMinute());
        $this->assertSame(['failed', 1, 'unknown'], [$looked()['state'], $looked()['failed'], $card()]);
        $this->assertStringContainsString('1 of 2', $looked()['said']['text']);

        $this->speaking([SpeaksAsTold::class], static fn (): BriefPart => self::section(self::fact(severity: Severity::CRITICAL)));
        $this->travelTo(now()->addHour());
        $this->lookAgain();
        $this->travelTo(now()->addMinute());
        $this->assertSame(['act', 'strategy_office.questions.today.grave'], [$card(), $priorities()]);
        $this->callAs($this->insider, 'GET', $this->officeAt('/today'))->assertJsonCount(1, 'data.grave')->assertJsonPath('data.looked.state', 'whole')->assertJsonPath('data.looked.said.key', 'strategy_office.looked.whole_beside');
    }

    #[Test]
    public function the_stand_in_is_asked_where_a_guardian_told_of_it_first_and_an_answer_there_ends_it(): void
    {
        $standIn = $this->letInto($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]));
        $this->callAs($this->insider, 'PUT', $this->officeAt('/settings'), ['answer_within_hours' => 2, 'stand_in_id' => $standIn->id])->assertOk();
        $this->callAs($standIn, 'PUT', $this->officeAt('/settings'), ['tells_from' => 'none'])->assertOk();
        $this->speaking([SpeaksAsTold::class], static fn (): BriefPart => self::section(self::fact('One', Severity::CRITICAL, link: '/strategy/incidents/8'), self::fact('Another', Severity::CRITICAL, link: '/strategy/incidents/9')));

        foreach ([8, 9] as $incident) {
            foreach ([$this->insider, $this->owner] as $person) {
                $this->toldByAGuardian($person, $incident, isAnswered: $incident === 9 && $person === $this->insider);
            }
        }

        $this->lookAgain();
        $this->assertCount(0, $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL), 'They know.');

        $this->travelTo(now()->addHours(3));
        $this->lookAgain();
        $this->assertSame([[(int) $standIn->id, 'One']], $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL)->map(static fn (Notification $one): array => [(int) $one->user_id, $one->body])->all());

        // The last one that is asked is whoever runs the center, unless the guardian asked them as well.
        $this->toldByAGuardian($this->owner, 8, level: 2);
        $this->travelTo(now()->addHours(24));
        $this->lookAgain();
        $this->assertCount(0, $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL, $this->owner));
    }

    #[Test]
    public function a_stand_in_who_may_not_read_it_is_passed_over_at_once_and_whoever_named_them_hears_it(): void
    {
        $standIn = $this->letInto($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]));
        $this->callAs($this->insider, 'PUT', $this->officeAt('/settings'), ['answer_within_hours' => 2, 'stand_in_id' => $standIn->id])->assertOk();
        $this->speaking([SpeaksAsTold::class], static fn (): BriefPart => self::section(self::fact('Margin fell', Severity::CRITICAL, [P::FINANCE_VIEW_PROFIT])));
        $this->lookAgain();

        foreach ([3, 1] as $hours) {
            $this->travelTo(now()->addHours($hours));
            $this->lookAgain();
        }

        $this->assertCount(0, $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL, $standIn));
        $this->assertSame(1, $this->toldOf(NotificationTypes::STRATEGY_BRIEF_CRITICAL, $this->owner)->where('level', 2)->count());
        $heard = $this->toldOf(NotificationTypes::STRATEGY_BRIEF);
        $this->assertSame([(int) $this->insider->id], $heard->pluck('user_id')->map(intval(...))->all());
        $this->assertStringNotContainsString('Margin', $heard[0]->title.$heard[0]->body);
    }

    #[Test]
    public function each_of_several_on_one_day_says_in_the_archive_what_it_is_about_and_to_nobody_who_may_not_read_it(): void
    {
        $this->speaking([SpeaksAsTold::class], static fn (): BriefPart => self::section(
            self::fact('The supplier raised its price', Severity::CRITICAL),
            self::fact('The supplier closed its shop', Severity::CRITICAL),
            self::fact('The margin is gone', Severity::CRITICAL, [P::FINANCE_VIEW_PROFIT]),
        ));
        $this->lookAgain();
        $this->briefOf('2026-07-04');
        $without = $this->letInto($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]));
        $archive = fn (User $reader): array => array_map(
            static fn (array $one): ?string => $one['about']['text'] ?? null,
            $this->callAs($reader, 'GET', $this->officeAt('/briefs'))->assertOk()->assertJsonMissingPath('data.0.sections')->json('data'),
        );

        // The brief of a day holds many things and is known by its day.
        $this->assertEqualsCanonicalizing(['The supplier raised its price', 'The supplier closed its shop', 'The margin is gone', null], $archive($this->owner));
        $this->assertNotContains('The margin is gone', $archive($without));
        $this->assertContains('The supplier closed its shop', $archive($without));
    }

    private function lookAgain(): void
    {
        $turn = $this->turn(TellsWhatIsGrave::NAME);
        $this->assertSame(['finished', 0], [$turn?->state, $turn?->came_to['counts']['not_told']]);
    }

    /** @return list<StrategyBrief> */
    private function events(): array
    {
        return $this->unattended($this->ours, static fn (): array => StrategyBrief::query()->whateverItNeeds()->where('kind', 'event')->orderBy('id')->get()->all());
    }

    private function incidents(int $many): void
    {
        $this->unattended($this->ours, function () use ($many): void {
            (new Guard)->makeFor($this->ours, $this->owner);
            $one = StrategyIncident::query()->firstOrFail();
            $one->forceFill(['severity' => Severity::CRITICAL])->save();

            foreach (range(2, $many) as $at) {
                $one->replicate()->forceFill(['key' => hash('sha256', 'key'.$at), 'digest' => hash('sha256', 'digest'.$at)])->save();
            }
        });
    }

    private function toldByAGuardian(User $person, int $incident, bool $isAnswered = false, int $level = 1): void
    {
        Notification::query()->create([
            'user_id' => $person->id, 'legal_entity_id' => $this->ours->id, 'type' => NotificationTypes::STRATEGY_INCIDENT, 'severity' => 'danger', 'title' => 'Told', 'title_ar' => 'Told', 'body' => 'Told',
            'dedupe_key' => "strategy_incident:{$incident}:0:critical:{$level}", 'deep_link' => "/strategy/incidents/{$incident}?entity={$this->ours->id}", 'level' => $level, 'acknowledged_at' => $isAnswered ? now() : null,
        ]);
    }
}
