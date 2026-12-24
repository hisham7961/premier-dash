<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Presence;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Presence\Reputation\Mentions;
use App\Models\StrategyMention;
use App\Models\StrategyPresenceFinding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\PresenceWorld;
use Tests\Support\StrategyRecords\Presence;
use Tests\TestCase;

/** A question that is asked again was decided by nobody. Who answered it last stands in its history, and covers it no more. */
final class WhatWasAnsweredBeforeTest extends TestCase
{
    use InventedWeb;
    use PresenceWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE]);
        $this->travelTo('2027-06-14 06:00:00');
        $this->web($this->shop(['rosalie.example.test/products/rose' => ['body' => $this->article('Rose shampoo 250 ml', '6291041500213', '2.900')]]));
    }

    #[Test]
    public function advice_that_comes_back_is_proposed_by_nobody_and_says_who_had_done_it(): void
    {
        $this->present($this->ours);
        $this->lookAround();
        $id = $this->say('GET', 'advice')->assertOk()->json('data.0.id');
        $this->say('POST', "advice/{$id}/state", ['state' => 'taken'])->assertOk()->assertJsonPath('data.answered_before', []);
        $this->say('POST', "advice/{$id}/state", ['state' => 'done', 'because' => 'All of it was written.'])->assertOk()->assertJsonPath('data.decided_by', $this->insider->name);

        $this->travelTo('2027-07-05 06:00:00');
        $this->lookAround();
        $told = $this->say('GET', "advice/{$id}")->assertOk()->assertJsonPath('data.state.value', 'proposed')->json('data');
        $this->assertSame([null, null, null], [$told['decided_by'], $told['decided_at'], $told['because']]);
        $this->assertCount(1, $told['answered_before']);
        $this->assertSame(['done', $this->insider->name, 'All of it was written.'], [$told['answered_before'][0]['state']['value'], $told['answered_before'][0]['by'], $told['answered_before'][0]['because']]);
        $this->assertStringStartsWith('2027-06-14', $told['answered_before'][0]['at']);

        // Taken up again it is the decision of whoever does that, and the one before stays where it is.
        $this->say('POST', "advice/{$id}/state", ['state' => 'taken'])->assertOk()->assertJsonCount(1, 'data.answered_before')->assertJsonPath('data.decided_by', $this->insider->name);
    }

    #[Test]
    public function a_finding_and_a_mention_that_are_open_again_keep_the_last_answer_in_their_history(): void
    {
        $this->present($this->ours);
        $this->lookAround();
        $id = $this->say('GET', 'findings')->assertOk()->json('data.0.id');
        $this->say('POST', "findings/{$id}/decision", ['decision' => 'set_aside', 'because' => 'We know it.'])->assertOk()->assertJsonPath('data.answered_before', []);
        $this->say('POST', "findings/{$id}/decision", ['decision' => 'open'])->assertOk()->assertJsonPath('data.decided_by', null)->assertJsonPath('data.because', null)
            ->assertJsonPath('data.answered_before.0.state.value', 'set_aside')->assertJsonPath('data.answered_before.0.because', 'We know it.');

        $mention = $this->unattended($this->ours, function (): int {
            (new Presence)->makeFor($this->ours, $this->owner);

            return (int) StrategyMention::query()->whateverItNeeds()->latest('id')->value('id');
        });
        $this->unattended($this->ours, fn () => app(Mentions::class)->decide(StrategyMention::query()->findOrFail($mention), 'set_aside', 'Another house', $this->owner));
        $this->say('POST', "mentions/{$mention}/decision", ['state' => 'open'])->assertOk()->assertJsonPath('data.decided_by', null)
            ->assertJsonPath('data.answered_before.0.by', $this->owner->name)->assertJsonPath('data.answered_before.0.because', 'Another house');
        $this->say('POST', "mentions/{$mention}/decision", ['state' => 'looked_at'])->assertOk()->assertJsonPath('data.decided_by', $this->insider->name)->assertJsonCount(1, 'data.answered_before');
    }

    #[Test]
    public function what_was_opened_again_by_an_older_release_names_nobody_who_decided(): void
    {
        $this->unattended($this->ours, function (): void {
            (new Presence)->makeFor($this->ours, $this->owner);
            $by = ['decided_by' => $this->owner->id, 'decided_at' => now()];
            StrategyMention::query()->update(['state' => 'open', ...$by]);
            StrategyPresenceFinding::query()->update(['state' => 'set_aside', 'because' => 'We know it.', ...$by]);
        });
        $day = require database_path('migrations/2027_06_22_091000_an_incident_knows_what_happened_in_it.php');
        $day->down();
        $day->up();
        $this->unattended($this->ours, function (): void {
            $this->assertNull(StrategyMention::query()->firstOrFail()->decided_by);
            // Who really answered stays where it is.
            $this->assertSame((int) $this->owner->id, (int) StrategyPresenceFinding::query()->firstOrFail()->decided_by);
        });
    }
}
