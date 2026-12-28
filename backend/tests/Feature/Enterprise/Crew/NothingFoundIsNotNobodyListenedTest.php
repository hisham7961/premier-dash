<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Crew;

use App\Domain\Access\LegalEntityContext;
use App\Models\ConnectSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CrewWorld;
use Tests\TestCase;

/** An empty list says whether anybody would have told of something. */
final class NothingFoundIsNotNobodyListenedTest extends TestCase
{
    use CrewWorld;
    use RefreshDatabase;

    private const array ASKED = ['enterprise_events' => [], 'enterprise_cases' => [], 'enterprise_things' => ['kind' => 'campaign']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheCrew();
    }

    #[Test]
    public function a_company_with_nothing_connected_and_one_never_read_say_that_nobody_told_them(): void
    {
        ConnectSource::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->ownBooks->id)->delete();

        foreach (self::ASKED as $tool => $with) {
            $nothing = $this->asks($tool, $with, of: $this->ownBooks)->data;
            $silent = $this->asks($tool, $with)->data;

            foreach ([$nothing, $silent] as $one) {
                $this->assertSame(['unavailable', []], [$one['state'], $one['tables']], $tool);
                $this->assertContains('nobody_tells', array_column($one['findings'], 'key'), $tool);
            }

            // One of them has systems, and the other has none.
            $this->assertContains('nothing_connected', array_column($nothing['findings'], 'key'), $tool);
            $this->assertNotContains('nothing_connected', array_column($silent['findings'], 'key'), $tool);
        }
    }

    #[Test]
    public function what_was_heard_is_named_with_its_days_and_the_silent_side_beside_it(): void
    {
        $this->takeIn($this->of['gateway'], 'payouts', [['key' => 'P-1', 'state' => 'paid', 'currency' => 'KWD', 'amount' => '50.000', 'gross' => '50.000', 'fees' => '0', 'made_on' => '2026-05-10', 'expected_on' => '2026-05-12']]);
        app(LegalEntityContext::class)->runOnly((int) $this->ours->id, static fn () => DB::table('fabric_cases')->delete());

        // Of the bank nobody tells, so a payout that is not there is no question that was answered.
        $told = $this->asks('enterprise_cases', ['kind' => 'payout_bank'])->data;
        $this->assertSame(['partial', 'payout_bank', []], [$told['state'], $told['about'], $told['tables']]);
        $this->assertSame([$this->of['gateway']->id], array_column($told['rests_on'], 'id'));
        $says = array_column($told['findings'], 'says', 'key');
        $this->assertStringContainsString(__('enterprise_facts.datasets.movements', [], 'en'), $says['nobody_tells']['en']);
        $this->assertStringNotContainsString(__('enterprise_facts.datasets.payouts', [], 'en'), $says['nobody_tells']['en']);

        // Of a payment that failed nobody would have told either.
        $this->assertSame('unavailable', $this->asks('enterprise_events', ['type' => 'payment.failed'])->data['state']);
        $this->assertNotSame('unavailable', $this->asks('enterprise_events', ['type' => 'payout.late'])->data['state']);
    }
}
