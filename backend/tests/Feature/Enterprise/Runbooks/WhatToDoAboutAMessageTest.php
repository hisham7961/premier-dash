<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Runbooks;

use App\Domain\Access\Permissions as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\KnocksWithMessages;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/** The part of docs/v7/RUNBOOKS.md about messages of a provider that were set aside, done as it is written there. */
final class WhatToDoAboutAMessageTest extends TestCase
{
    use KnocksWithMessages;
    use RefreshDatabase;
    use SignsInAfresh;

    public function test_messages_that_were_set_aside(): void
    {
        $this->openTheHub([P::ENTERPRISE_CONNECT, P::ENTERPRISE_REPROCESS]);
        $this->travelTo('2026-12-26 09:00:00');
        [, $door, $secret] = $this->doorOf($this->ours);
        $this->knock($door, $secret, '{"id":1001}')->assertOk();
        // Seven tries at a shop that did not answer.
        DB::table('connect_deliveries')->where('state', 'waiting')->update(['state' => 'set_aside', 'why' => 'their_fault', 'worked_at' => now(), 'tries' => 7]);
        $of = "/api/v1/enterprise/companies/{$this->ours->id}/messages";

        $one = $this->callAs($this->insider, 'GET', "{$of}?state=set_aside")->assertOk()->assertJsonPath('meta.total', 1)->json('data.0');
        self::assertSame(['The provider is at fault or does not answer.', ['again']], [$one['why']['en'], $one['may']]);
        $this->callAs($this->insider, 'POST', "{$of}/{$one['id']}/again", ['why' => 'The shop is back.'])->assertStatus(202)->assertJsonPath('data.state.code', 'waiting');
        $this->callAs($this->insider, 'GET', "{$of}?state=set_aside")->assertOk()->assertJsonPath('meta.total', 0);
        // Pressed twice it is worked off once.
        $this->callAs($this->insider, 'POST', "{$of}/{$one['id']}/again", ['why' => 'The shop is back.'])->assertUnprocessable()->assertJsonPath('problems', ['message_is_not_set_aside']);
    }
}
