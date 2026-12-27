<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What our connection says for itself as it is opened, whatever the server was set to. */
final class WhatIsSaidToTheDatabaseTest extends TestCase
{
    #[Test]
    public function a_question_is_answered_and_not_made_into_a_program_first(): void
    {
        $said = DB::selectOne("select setting, source from pg_settings where name = 'jit'");

        $this->assertSame(['off', 'client'], [$said->setting, $said->source], 'A server that does it is not asked to leave it.');
    }
}
