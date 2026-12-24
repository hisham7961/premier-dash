<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Chances;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ChancesInACompany;
use Tests\TestCase;

/** An opportunity goes its way step by step, and money begins with a yes to the paper somebody read. */
final class StagesAndPapersTest extends TestCase
{
    use ChancesInACompany;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $this->theLawIs();
    }

    public function test_from_the_first_thought_to_what_was_learned(): void
    {
        $one = $this->begun();
        self::assertSame('discover', $one['stage']['value']);
        self::assertNull($one['score']['value'], 'Nobody said enough yet.');
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/moves'), ['revision' => $one['revision'], 'to' => 'evaluate'])->assertUnprocessable()->assertJsonPath('problems', ['no_such_step']);

        $one = $this->toPlan($one);
        self::assertSame('simulate', $one['stage']['value']);
        self::assertNotNull($one['score']['value']);
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/moves'), ['revision' => $one['revision'], 'to' => 'plan'])->assertUnprocessable()->assertJsonPath('problems', ['lacks_paper']);

        $paper = $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/papers'), $this->paperOf($one))->assertCreated()->json('data');
        self::assertSame([], $paper['shown']['gaps']['rows'], json_encode($paper['shown']['gaps']));
        self::assertSame('go', $paper['shown']['verdict']['value'], json_encode($paper['shown']['verdict']));

        $one = $this->callAs($this->insider, 'GET', $this->chancesAt('/'.$one['id']))->json('data');
        $one = $this->act($one, 'POST', '/moves', ['to' => 'plan']);
        $one = $this->act($one, 'POST', '/moves', ['to' => 'awaiting_approval']);
        self::assertSame('awaiting_approval', $one['stage']['value']);
        self::assertSame($paper['shown']['digest'], $one['waits_for']['paper']['digest']);

        $move = '/'.$one['id'].'/moves/'.$one['waits_for']['id'];
        $answers = $this->another();
        $this->callAs($answers, 'POST', $this->chancesAt($move.'/approve'), ['digest' => str_repeat('a', 64)])->assertUnprocessable();
        $this->callAs($answers, 'POST', $this->chancesAt($move.'/approve'), ['digest' => $one['waits_for']['digest']], freshPassword: false)->assertForbidden();
        $one = $this->callAs($answers, 'POST', $this->chancesAt($move.'/approve'), ['digest' => $one['waits_for']['digest']])->assertOk()->json('data');
        self::assertSame('approved', $one['stage']['value']);
        self::assertNull($one['waits_for']);

        $one = $this->act($one, 'POST', '/moves', ['to' => 'in_progress']);
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/moves'), ['revision' => $one['revision'], 'to' => 'completed'])->assertUnprocessable()->assertJsonPath('problems', ['evidence_missing']);
        $counted = ['measure' => 'visitors', 'on' => '2026-08-31', 'value' => '300', 'how' => 'Counted at the door.'];
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/readings'), $counted)->assertUnprocessable()->assertJsonPath('problems', ['day_not_over']);

        $this->travel(60)->days();
        $one = $this->act($one, 'POST', '/moves', ['to' => 'completed', 'evidence' => 'The shop opened on 1 September, photos are in the folder.']);
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/readings'), $counted)->assertCreated()->assertJsonPath('data.measures.0.checkpoints.0.reading.state.value', 'worse')->assertJsonPath('data.measures.0.checkpoints.0.reading.variance.value', '-200.000');
        $one = $this->act($one, 'POST', '/moves', ['to' => 'outcome_review']);
        $end = ['revision' => $one['revision'], 'kind' => 'outcome', 'reasons' => ['Too few people pass by.'], 'chosen' => 'repair', 'outcome' => 'partly'];
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/reviews'), $end)->assertUnprocessable()->assertJsonPath('problems', ['lesson_missing']);
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/reviews'), [...$end, 'lesson' => 'Count the people who pass before a lease is signed.'])->assertCreated();
        $one = $this->callAs($this->insider, 'GET', $this->chancesAt('/'.$one['id']))->json('data');
        $one = $this->act($one, 'POST', '/moves', ['to' => 'learned']);
        self::assertSame('learned', $one['stage']['value']);
        $this->callAs($this->insider, 'GET', $this->chancesAt('/lessons'))->assertOk()->assertJsonPath('data.0.lesson', 'Count the people who pass before a lease is signed.')->assertJsonPath('data.0.opportunity.id', $one['id']);
    }
}
