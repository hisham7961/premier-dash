<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Crew;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Fabric\Events\EventDraft;
use App\Domain\Fabric\Events\EventType;
use App\Domain\Fabric\Events\Hub;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CrewWorld;
use Tests\TestCase;

/** An answer is bounded, and what is left out of it is said, is never the gravest, and is never told as nothing. */
final class WhatIsGraveIsToldFirstTest extends TestCase
{
    use CrewWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheCrew();
    }

    #[Test]
    public function a_service_that_was_down_is_told_however_many_warnings_came_after_it(): void
    {
        app(LegalEntityContext::class)->runOnly((int) $this->ours->id, function (): void {
            $source = (int) $this->of['project']->id;
            app(Hub::class)->tell(new EventDraft((int) $this->ours->id, EventType::SERVICE_DOWN, 'down-1', CarbonImmutable::now()->subHours(20), ['kind' => 'outage', 'down_seconds' => 9000], source: $source));

            for ($i = 1; $i <= 45; $i++) {
                app(Hub::class)->tell(new EventDraft((int) $this->ours->id, EventType::ALERT_OPENED, 'a-'.$i, CarbonImmutable::now()->subHours(10), ['kind' => 'dependency', 'count' => 1], source: $source));
            }
        });

        $told = $this->asks('enterprise_events', ['severity' => 'warning'])->data;
        $down = EventType::names(EventType::SERVICE_DOWN);
        $this->assertSame(['events' => '46', 'events.critical' => '1', 'events.warning' => '45'], array_map(static fn (array $one): string => $one['value'], array_column($told['figures'], 'value', 'key')));
        $this->assertSame([$down], array_column(array_filter($told['findings'], static fn (array $one): bool => $one['severity'] === 'urgent'), 'says'));
        $this->assertCount(40, $told['tables'][0]['rows']);
        $this->assertContains($down, array_column($told['tables'][0]['rows'], 'what'));
        $this->assertTrue($told['there_is_more']);

        foreach (['service_looked_at', 'source_checked'] as $skill) {
            $made = $this->use($this->oursOffice, $skill, ['from' => '2026-06-10', 'to' => '2026-06-15']);
            $this->assertCount(1, array_filter($made->findings, static fn (array $one): bool => $one['severity'] === 'urgent' && str_contains((string) json_encode($one), $down['en'])), $skill);
        }
    }

    #[Test]
    public function a_case_that_asks_for_somebody_is_told_however_many_are_larger(): void
    {
        for ($i = 1; $i <= 45; $i++) {
            $this->aCase('payout_bank', 'waits-'.$i, ['difference' => '900', 'reason' => 'timing', 'due_on' => '2026-07-01']);
        }

        $this->aCase('payout_bank', 'small-and-late', ['difference' => '3', 'reason' => 'timing', 'due_on' => '2026-05-20']);
        $this->aCase('payout_bank', 'small-and-unexplained', ['difference' => '2', 'reason' => 'discrepancy', 'due_on' => null]);
        // Two of a dearer currency are not hidden by the larger numbers of another.
        $this->aCase('payout_bank', 'other-currency', ['difference' => '5', 'reason' => 'timing', 'due_on' => '2026-07-01', 'currency' => 'USD']);

        $told = $this->asks('enterprise_cases')->data;
        $figures = array_map(static fn (array $one): string => $one['value'], array_column($told['figures'], 'value', 'key'));
        $this->assertSame(['48', '2'], [$figures['cases'], $figures['asking']]);
        $this->assertSame(['3', '2'], array_map(static fn (array $one): string => (string) (float) $one['value']['value'], array_values(array_filter($told['findings'], static fn (array $one): bool => str_starts_with($one['key'], 'case.')))));
        $this->assertCount(40, $told['tables'][0]['rows']);
        $this->assertStringContainsString('USD', (string) json_encode($told['tables'][0]['rows']));
        $this->assertTrue($told['there_is_more']);
    }

    #[Test]
    public function each_kind_of_case_is_counted_under_its_own_name(): void
    {
        foreach (['payment_payout' => 1, 'payout_bank' => 4, 'fee' => 2] as $kind => $number) {
            for ($i = 1; $i <= $number; $i++) {
                $this->aCase($kind, $kind.'-'.$i);
            }
        }

        $made = $this->use($this->oursOffice, 'settlement_check', ['from' => '2026-05-01', 'to' => '2026-05-31']);
        $figures = array_filter($made->figures, static fn (object $one): bool => str_contains($one->key, 'cases.'));
        $this->assertEqualsCanonicalizing(['cases.payment_payout=1', 'cases.payout_bank=4', 'cases.fee=2'], array_map(static fn (object $one): string => $one->key.'='.$one->value, array_values($figures)));
        $this->assertCount(3, array_unique(array_map(static fn (object $one): string => (string) json_encode($one->label), $figures)));

        foreach (['payment_payout' => 1, 'payout_bank' => 4, 'fee' => 2] as $kind => $number) {
            $this->assertCount($number, array_find($made->tables, static fn (array $one): bool => $one['key'] === 'cases.'.$kind)['rows'], $kind);
        }
    }

    #[Test]
    public function a_long_course_says_from_where_on_it_is_told(): void
    {
        $lines = [];

        for ($i = 0; $i < 90; $i++) {
            $lines[] = ['key' => 'l'.$i, 'on_day' => CarbonImmutable::parse('2026-03-17')->addDays($i)->toDateString(), 'seen_at' => '2026-06-15T01:00:00Z', 'service' => 'invented-compute', 'category' => 'compute', 'kind' => 'usage', 'currency' => 'KWD', 'amount' => $i < 45 ? '100.000' : '10.000'];
        }

        $this->takeIn($this->of['project'], 'cost_lines', $lines);
        $told = $this->asks('enterprise_views', ['view' => 'technology.clouds', 'range' => 'last_90_days'])->data;
        $course = array_find($told['tables'], static fn (array $one): bool => $one['key'] === 'course');
        $this->assertSame([40, '2026-05-06', true], [count($course['rows']), $course['rows'][0]['step'], $told['there_is_more']]);
        $says = array_column($told['findings'], 'says', 'key')['course.end'];
        $this->assertStringContainsString('6 May 2026', $says['en']);
        $this->assertStringContainsString('18', $says['ar']);
        $this->assertContains('more_than_shown', $this->use($this->oursOffice, 'service_looked_at', ['from' => '2026-03-17', 'to' => '2026-06-14'])->unknown);

        // One that is told whole says nothing of an end.
        $short = $this->asks('enterprise_views', ['view' => 'technology.clouds', 'range' => 'last_30_days'])->data;
        $this->assertSame([false, false], [$short['there_is_more'], in_array('course.end', array_column($short['findings'], 'key'), true)]);
    }

    #[Test]
    public function a_part_a_page_does_not_have_is_refused_and_those_it_has_are_named(): void
    {
        $this->shopSold('S-1', '10.000');
        $asked = ['view' => 'commerce.selling', 'range' => 'custom', 'start' => '2026-05-01', 'end' => '2026-05-31'];

        try {
            $this->asks('enterprise_views', $asked + ['blocks' => ['takings']]);
            $this->fail('It was answered.');
        } catch (ToolRefused $refused) {
            $this->assertSame(ToolRefused::BAD_ARGUMENTS, $refused->reason);
            $this->assertStringContainsString('at_a_glance', $refused->getMessage());
        }

        $this->assertNotSame([], $this->asks('enterprise_views', $asked + ['blocks' => ['at_a_glance']])->data['figures']);
    }

    /** @param  array<string, mixed>  $as */
    private function aCase(string $kind, string $key, array $as = []): void
    {
        $source = (int) $this->of['gateway']->id;
        app(LegalEntityContext::class)->runOnly((int) $this->ours->id, fn () => DB::table('fabric_cases')->insert($as + [
            'legal_entity_id' => $this->ours->id, 'connect_source_id' => $source, 'kind' => $kind, 'about_kind' => $kind === 'payment_payout' ? 'charge' : 'payout', 'about_origin' => 'source:'.$source, 'about_key' => $key,
            'currency' => 'KWD', 'on_day' => '2026-05-10', 'expected' => '1000', 'observed' => (string) (1000 - (int) ($as['difference'] ?? 10)), 'difference' => '10', 'tolerance' => '0', 'state' => 'open', 'reason' => 'discrepancy', 'counted' => 1, 'opened_at' => now(), 'moved_at' => now(), 'mark' => md5($key),
        ]));
    }
}
