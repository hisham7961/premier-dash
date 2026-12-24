<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Law;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ChangesTheLaw;
use Tests\Support\SitsWithTheBoard;
use Tests\TestCase;

/** A decision rests on the law it was taken under, in the countries of its options and nowhere else. */
final class TheLawReachesTheBoardTest extends TestCase
{
    use ChangesTheLaw;
    use RefreshDatabase;
    use SitsWithTheBoard;

    #[Test]
    public function an_approval_goes_when_the_law_of_its_country_moves_and_stays_when_another_law_does(): void
    {
        $this->theBoardIsReady(writer: [...self::WRITES]);
        $this->theLawIsRead();
        $this->country('KW');
        $this->country('OM');
        $decision = $this->opened();
        $this->answers($this->asked($decision))->assertOk();
        $this->aRuleComes('OM');
        $this->assertSame(['approved', []], [$this->decision($decision->id)->state, $this->decision($decision->id)->look_again]);

        $rule = $this->aRuleComes('KW');
        $this->assertNotSame('approved', $this->decision($decision->id)->state, 'Nobody has to wait for the morning.');
        $this->assertStringContainsString('law', json_encode($this->decision($decision->id)->look_again));

        // Another one is approved under the new law and carried out: it is told that the law was replaced, and goes on.
        $other = $this->opened(['question' => 'Do we open a second shop?']);
        $this->answers($this->asked($other))->assertOk();
        $this->act($other, 'begin')->assertOk();
        $this->assertSame([], $this->decision($other->id)->look_again);
        $this->itIsTakenBack($rule);
        $this->assertSame('in_progress', $this->decision($other->id)->state);
        $this->assertNotSame([], $this->decision($other->id)->look_again);
    }
}
