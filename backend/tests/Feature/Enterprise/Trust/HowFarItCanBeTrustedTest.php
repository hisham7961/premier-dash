<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Trust;

use App\Domain\Fabric\Contracts\Agreement;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\SaysWhatAgrees;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Trust\Measure;
use App\Domain\Fabric\Trust\Trust;
use App\Domain\Fabric\Trust\TrustRead;
use App\Domain\Strategy\Center\InsideOneCompany;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\TrustWorld;
use Tests\TestCase;

/** How whole, how fresh and how well confirmed each kind of data is: with what the whole is, or without a share. */
final class HowFarItCanBeTrustedTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use RefreshDatabase;
    use TrustWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-05-21 09:00', 'UTC'));
        $this->openTheTrust();
        $this->sold('store', ['1' => ['2026-05-04', '10'], '2' => ['2026-05-06', '20'], '3' => ['2026-05-08', '30']]);
    }

    /** What nobody agreed on is no hundred and no nought. */
    #[Test]
    public function without_a_whole_no_share_is_told(): void
    {
        $this->readings($this->read('store'));
        $read = $this->trust('orders');
        $this->assertNull($read->completeness->percent());
        $this->assertSame('no_agreed_whole', $read->completeness->of);
        $this->assertNull($read->consistency->percent());
        $this->assertNull($read->uniqueness->percent());
        $this->assertSame('100', $read->validity->percent());
        $matrix = $this->shown()['matrix'];
        $this->assertSame(['No share', 'بلا نسبة'], [$matrix['rows'][0]['cells']['completeness']['text'], $matrix['rows'][0]['cells']['completeness']['text_ar']]);
        $why = $this->shown()['wholes']['sentences'][0]['said'];
        $this->assertStringContainsString('Complete: not known where nobody agreed', $why['text']);
        $this->assertStringContainsString('غير معروف حيث لم يُتفق', $why['text_ar']);
        $this->assertStringNotContainsString('%', $matrix['rows'][0]['cells']['completeness']['text']);
    }

    /** From 1 May on, twenty days; read since the 11th: ten of twenty. */
    #[Test]
    public function completeness_is_days_read_of_the_days_that_were_agreed(): void
    {
        $this->expected(['whole_from' => '2026-05-01', 'whole_percent' => '95']);
        $this->readings($this->read('store', from: '2026-05-11 00:00'));
        $read = $this->trust('orders');
        $this->assertSame([10, 20, '50', 'days_agreed'], [$read->completeness->part, $read->completeness->whole, $read->completeness->percent(), $read->completeness->of]);
        $this->assertSame(TrustRead::INCOMPLETE, $read->state);
        $this->assertArrayHasKey('short_of_the_agreed', $read->limits);
    }

    /** No more digits than the count carries, and what is not whole never reads as whole, nor what is there as nothing. */
    #[Test]
    public function a_share_is_no_surer_than_its_count(): void
    {
        $said = array_map(static fn (array $one): ?string => Measure::of($one[0], $one[1], 'rows_told')->percent(), [[2, 3], [299, 300], [999, 1000], [9999, 10000], [99999, 100000], [1, 100000], [0, 7], [7, 7], [0, 0]]);
        $this->assertSame(['66', '99', '99.9', '99.99', '99.99', '0.01', '0', '100', null], $said);
    }

    /** Every word for it is reached by what stands in its way, and is told in both languages. */
    #[Test]
    public function every_state_is_reached_and_told(): void
    {
        $this->readings($this->read('gateway', 'charges', Covered::NEVER, null));
        $this->assertSame(TrustRead::UNAVAILABLE, $this->trust('charges')->state);

        $this->readings($this->read('store'));
        $reached = [TrustRead::UNAVAILABLE, $this->trust('orders')->state];
        $this->assertSame(TrustRead::ESTIMATED, $reached[1]);

        $this->believed('order_amount', 'store');
        $this->expected(['whole_from' => '2026-05-01', 'fresh_minutes' => 120]);
        $this->agreesOn(3, 3);
        $this->readings($this->read('store', from: '2026-04-01 00:00'));
        $reached[] = $this->trust('orders')->state;
        $this->assertSame(TrustRead::VERIFIED, $reached[2]);

        $this->agreesOn(2, 3);
        $this->assertSame(TrustRead::ESTIMATED, $this->trust('orders')->state);
        $this->agreesOn(3, 3);

        // An hour is in time, three are not: what was agreed counts, not the rhythm.
        $this->readings($this->read('store', from: '2026-04-01 00:00', lag: 3 * 3600));
        $reached[] = $this->trust('orders')->state;

        $this->readings($this->read('store', state: Covered::HOLES, from: '2026-04-01 00:00', aside: 2));
        $holes = $this->trust('orders');
        $reached[] = $holes->state;
        $this->assertSame(['60', 2], [$holes->validity->percent(), $holes->limits['refused_rows']]);

        $this->takeIn($this->at['ads'], 'ad_days', [['key' => 'd1', 'seen_at' => '2026-05-05T10:00:00Z', 'on_day' => '2026-05-04', 'currency' => 'KWD', 'spend' => '5']]);
        $this->readings($this->read('ads', 'ad_days'));
        $reached[] = $this->trust('ad_days')->state;

        $this->sold('store', ['1' => ['2026-05-04', '99']]);
        $this->readings($this->read('store', from: '2026-04-01 00:00'));
        $reached[] = $this->trust('orders')->state;

        sort($reached);
        $all = TrustRead::STATES;
        sort($all);
        $this->assertSame($all, array_values(array_unique($reached)));

        foreach (['en', 'ar'] as $locale) {
            foreach (TrustRead::STATES as $state) {
                $this->assertTrue(trans()->has('enterprise_trust.states.'.$state, $locale, false) && trans()->has('enterprise_trust.states_say.'.$state, $locale, false), $state);
            }
        }
    }

    /** A source nobody could reach today, read whole yesterday: when it was tried, when it was whole and how new it was are three things. */
    #[Test]
    public function the_last_attempt_the_last_success_and_the_newest_at_the_source_stand_apart(): void
    {
        $this->readings(new Covered((int) $this->at['store']->id, 'orders', Covered::PARTIAL, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-05-20 08:00'), [], CarbonImmutable::parse('2026-05-21 08:00'), CarbonImmutable::parse('2026-05-20 08:05'), CarbonImmutable::parse('2026-05-19 22:00'), 90000, 0, 60));
        $cells = $this->shown()['matrix']['rows'][0]['cells'];
        // A count is said as each language counts, and never as the forms it was chosen from.
        $this->assertSame('One source was not read to its end.', $this->shown()['matrix']['rows'][0]['cells']['why']['text']);
        $this->assertStringNotContainsString('{1}', (string) json_encode($this->shown(), JSON_UNESCAPED_UNICODE));
        $this->assertSame(['2026-05-21T08:00:00+00:00', '2026-05-20T08:05:00+00:00', '2026-05-19T22:00:00+00:00'], [$cells['asked'], $cells['whole'], $cells['told']]);
    }

    #[Test]
    public function the_page_says_what_waits_and_can_be_narrowed_and_a_reader_without_the_right_gets_none(): void
    {
        $this->sold('store', ['1' => ['2026-05-04', '99']]);
        $this->readings($this->read('store'), $this->read('gateway', 'charges', Covered::NEVER, null));
        $all = $this->shown();
        $this->assertSame(['orders', 'charges'], array_map(static fn (array $one): string => explode('-', $one['key'])[1], array_reverse($all['matrix']['rows'])));
        $this->assertSame('/enterprise/questions?entity='.$this->ours->id, $all['open']['sentences'][0]['link']);
        $this->assertCount(1, $this->shown('&state=conflicting')['matrix']['rows']);
        $this->app->forgetScopedInstances();
        $without = $this->userWith(['enterprise.view', 'strategy.view', 'enterprise.view_commerce'], [$this->books['ours']->id]);
        $this->actingAs($without)->getJson('/api/v1/enterprise/views/data.trust?companies[]='.$this->ours->id)->assertForbidden();
        $this->getJson($this->address('conflicts'))->assertForbidden();
    }

    /** Of two orders that two shops tell one is told the same. What one shop says twice of others is not in the whole. */
    #[Test]
    public function agreement_is_measured_among_what_two_tell_and_nothing_else(): void
    {
        $this->sold('store', ['1' => ['2026-05-04', '12'], '2' => ['2026-05-06', '21'], '77' => ['2026-05-10', '10'], '78' => ['2026-05-10', '10']]);
        $this->sold('storeTwo', ['A77' => ['2026-05-10', '10'], 'A78' => ['2026-05-10', '10']]);
        $this->tied('77', 'A77');
        $this->tied('78', 'A78');
        $this->assertSame([2, 2], [DB::table('fabric_conflicts')->where('kind', 'itself')->count(), $this->trust('orders')->limits['conflicts']]);
        $this->assertSame([2, 2], [$this->trust('orders')->consistency->part, $this->trust('orders')->consistency->whole]);

        $this->sold('storeTwo', ['A78' => ['2026-05-10', '15', ['seen_at' => '2026-05-11T10:00:00Z']]]);
        $this->lookAround();
        $this->assertSame([1, 2], [$this->trust('orders')->consistency->part, $this->trust('orders')->consistency->whole]);
    }

    #[Test]
    public function what_tells_two_facts_waits_until_somebody_is_approved_for_both(): void
    {
        $this->takeIn($this->at['gateway'], 'payouts', [['key' => 'p1', 'state' => 'paid', 'made_on' => '2026-05-10', 'amount' => '194', 'currency' => 'KWD']]);
        $this->assertSame(2, $this->trust('payouts')->limits['usual_not_approved']);
        $this->believed('processor_fee', 'gateway');
        $this->assertSame(1, $this->trust('payouts')->limits['usual_not_approved']);
        $this->believed('settlement', 'gateway');
        $this->assertArrayNotHasKey('usual_not_approved', $this->trust('payouts')->limits);
    }

    /** What is expected is asked for by one and approved by another, like everything else that changes a figure. */
    #[Test]
    public function what_is_expected_is_proposed_and_approved(): void
    {
        $asked = ['dataset' => 'orders', 'whole_from' => '2026-05-01', 'whole_percent' => '95', 'because' => 'The shop opened on that day.'];
        $this->actingAs($this->insider)->postJson($this->address('targets'), $asked)->assertCreated()->assertJsonPath('data.whole_percent', '95.00');
        $waiting = DB::table('approvals')->where('operation', 'enterprise.authority.approve')->first();
        $yes = ['note' => 'So it was agreed.', 'seen_digest' => $waiting->payload_digest];
        $this->app->forgetScopedInstances();
        $this->actingAs($this->owner)->postJson("/api/v1/legal/approvals/{$waiting->id}/approval", $yes)->assertOk();
        $this->assertSame(['stands', '2026-05-01'], [$this->got('targets')[0]['state'], $this->got('targets')[0]['whole_from']]);
        $this->app->forgetScopedInstances();
        $this->actingAs($this->insider)->postJson($this->address('targets'), $asked)->assertUnprocessable()->assertJsonPath('problems.0', 'nothing_changes');
    }

    private function read(string $source, string $dataset = 'orders', string $state = Covered::WHOLE, ?string $from = '2026-01-01', int $lag = 3600, int $aside = 0): Covered
    {
        $to = $from === null ? null : CarbonImmutable::now()->subSeconds($lag);

        return new Covered((int) $this->at[$source]->id, $dataset, $state, $from === null ? null : CarbonImmutable::parse($from, 'Asia/Kuwait'), $to, [], CarbonImmutable::now(), $to, $to, $from === null ? null : $lag, $aside, 60);
    }

    private function trust(string $dataset): TrustRead
    {
        $this->app->forgetScopedInstances();
        $id = (int) $this->ours->id;

        return app(InsideOneCompany::class)->run($id, static fn (): TrustRead => app(Trust::class)->of($id, $dataset)[$dataset]);
    }

    /** @param  array<string, mixed>  $what */
    private function expected(array $what): void
    {
        DB::table('fabric_trust_targets')->insert($what + ['legal_entity_id' => $this->ours->id, 'dataset' => 'orders', 'version' => 1, 'state' => 'stands', 'because' => 'Agreed by two people', 'proposed_by' => $this->insider->id, 'decided_by' => $this->owner->id, 'decided_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function agreesOn(int $tied, int $of): void
    {
        $this->app->instance(SaysWhatAgrees::class, new readonly class($tied, $of) implements SaysWhatAgrees
        {
            public function __construct(private int $tied, private int $of) {}

            public function of(int $company, string $dataset, ?Span $days = null): ?Agreement
            {
                return $dataset === 'orders' ? new Agreement($this->tied, $this->of) : null;
            }

            public function withoutEvidence(int $company): ?int
            {
                return 0;
            }
        });
    }

    /** @return array<string, mixed> the blocks by their key */
    private function shown(string $more = ''): array
    {
        $this->app->forgetScopedInstances();

        return array_column($this->actingAs($this->insider)->getJson('/api/v1/enterprise/views/data.trust?companies[]='.$this->ours->id.$more)->assertOk()->json('data.blocks'), null, 'key');
    }
}
