<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Keep;

use App\Domain\Enterprise\Continuity\Proposals;
use App\Models\ConnectSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\KeepWorld;
use Tests\TestCase;

/** What a company hangs on is put together from what its sources and figures show, counted once a person said yes, and never made up. */
final class WhatACompanyHangsOnTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use KeepWorld;
    use RefreshDatabase;

    private ConnectSource $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheKeep();
        $this->second = $this->giveSource($this->accountOf($this->ours, 'invented_wallet'), $this->ours, 'payment_account', 'wallet-1');
    }

    /** 80 of 100 went through the first and nobody named another way. */
    #[Test]
    public function a_payer_that_carries_most_and_has_no_other_is_shown_as_both(): void
    {
        $this->charged($this->at['gateway'], '80');
        $this->charged($this->second, '20');
        $this->confirmAll();
        $gateway = $this->known('source:'.$this->at['gateway']->id);

        $told = $this->seen('hangs_on');
        $rows = array_values(array_filter(self::block($told, 'weak')['rows'], static fn (array $one): bool => str_contains($one['link'], 'thing='.$gateway.'&')));
        $this->assertEqualsCanonicalizing(['Nothing else could take over', 'Most of it goes through one'], array_map(static fn (array $one): ?string => self::words($one['cells']['why']), $rows));
        $this->assertSame('80', self::words($rows[0]['cells']['share']));
        $this->assertStringContainsString('Being paid', (string) self::words($rows[0]['cells']['hangs']));
        $this->assertSame('1', self::tiles($told)['most_by_one']);

        // The other is named as the way out: named alone it is told as only named.
        $this->tie($gateway, $this->known('source:'.$this->second->id), 'instead', 'named')->assertCreated();
        $kinds = $this->weakOf($gateway);
        $this->assertContains('Most of it goes through one', $kinds);
        $this->assertContains('The other way was never set up', $kinds);
        $this->assertNotContains('Nothing else could take over', $kinds);
    }

    #[Test]
    public function what_the_center_found_is_a_question_and_counts_once_a_person_said_yes(): void
    {
        $this->charged($this->at['gateway'], '80');
        $look = fn (): int => $this->inCompany($this->ours, $this->owner, fn () => app(Proposals::class)->look($this->ours));
        $this->assertGreaterThan(3, $look());
        $this->app->forgetScopedInstances();
        $this->assertSame(0, $look());
        $told = $this->seen('hangs_on');
        $this->assertNull(self::block($told, 'weak'));
        $this->assertStringContainsString('not confirmed by anybody', json_encode($told['gaps']));

        // What was dropped is not asked about again.
        $gateway = $this->known('source:'.$this->at['gateway']->id);
        $this->on('POST', 'continuity/decide', ['is_yes' => false, 'things' => [['id' => $gateway, 'lock_version' => 1]], 'ties' => []])->assertOk();
        $this->app->forgetScopedInstances();
        $this->assertSame(0, $look());
        $this->assertSame('dropped', DB::table('enterprise_essentials')->where('id', $gateway)->value('state'));
    }

    #[Test]
    public function a_share_nobody_knows_is_not_known_and_one_a_person_said_is_an_estimate(): void
    {
        $id = $this->thing('Head of the warehouse', 'role', ['weight' => 'critical']);
        $row = self::cells($this->seen('hangs_on'), 'things')['Head of the warehouse'];
        $this->assertSame([null, 'Nobody has said', 'Nothing named'], [$row['share'], $row['bears'], $row['instead']]);

        $this->on('PUT', 'continuity/things/'.$id, ['lock_version' => 1, 'share' => '35', 'share_of' => 'work', 'bears_minutes' => 2880])->assertOk();
        $told = $this->seen('hangs_on');
        $this->assertSame('2 days', self::cells($told, 'things')['Head of the warehouse']['bears']);
        $share = self::block($told, 'things')['rows'][0]['cells']['share'];
        $this->assertSame(['35', true], [$share['value'], $share['is_estimated'] ?? $share['state'] === 'estimated']);

        $this->on('PUT', 'continuity/things/'.$id, ['lock_version' => 1, 'note' => 'Somebody was faster.'])->assertStatus(409)->assertJsonPath('problems.0', 'changed_meanwhile');
    }

    #[Test]
    public function a_circle_is_told_as_one_and_does_not_run_for_ever(): void
    {
        [$a, $b, $c] = [$this->thing('Shop server'), $this->thing('Sign-in'), $this->thing('Name service')];
        $this->tie($a, $b)->assertCreated();
        $this->tie($b, $c)->assertCreated();
        $this->tie($c, $a)->assertCreated();
        $this->tie($a, $a)->assertUnprocessable()->assertJsonPath('problems.0', 'of_two_things');
        $its = $this->on('GET', 'continuity/things')->assertOk()->json('data.things');
        $weak = array_merge(...array_column($its, 'weak'));
        $this->assertCount(1, array_filter($weak, static fn (array $one): bool => $one['kind'] === 'circle'));
        $this->assertCount(2, array_column($its, 'hangs', 'id')[$a]);
    }

    #[Test]
    public function a_risk_goes_to_the_register_that_is_there_once_and_only_by_a_person(): void
    {
        $id = $this->thing('Sign-in');
        $this->tie($this->thing('Shop server'), $id);
        $this->assertSame(0, DB::table('legal_risks')->count());
        $this->on('POST', "continuity/things/{$id}/risk", ['severity' => 'high', 'likelihood' => 'possible'])->assertCreated()->assertJsonPath('data.has_risk', true);
        $risk = DB::table('legal_risks')->first();
        $this->assertSame('The company hangs on Sign-in', $risk->title);
        $this->assertStringContainsString('Shop server', $risk->description);
        $this->assertStringContainsString('لم يُذكر شيء', $risk->description_ar);
        $this->on('POST', "continuity/things/{$id}/risk", ['severity' => 'high', 'likelihood' => 'possible'])->assertStatus(409);
    }

    #[Test]
    public function another_company_is_not_found_and_whoever_only_reads_writes_nothing(): void
    {
        $theirs = $this->on('POST', 'continuity/things', ['kind' => 'service', 'name' => 'Their secret service'], $this->owner, $this->theirs)->assertCreated()->json('data.id');
        $this->on('PUT', 'continuity/things/'.$theirs, ['lock_version' => 1, 'note' => 'x'])->assertNotFound();
        $this->tie($this->thing('Ours'), $theirs)->assertNotFound();
        $this->on('GET', 'continuity/things', company: $this->theirs)->assertNotFound();
        $this->assertStringNotContainsString('Their secret service', json_encode([$this->seen('hangs_on'), $this->on('GET', 'continuity/things')->json()]));

        $reader = $this->userWith(['strategy.view', 'enterprise.view', 'enterprise.view_operations'], [$this->books['ours']->id]);
        $this->on('GET', 'continuity/things', by: $reader)->assertOk()->assertJsonPath('meta.may_keep', false);
        $this->on('POST', 'continuity/things', ['kind' => 'service', 'name' => 'x'], $reader)->assertForbidden();
        $this->on('GET', 'continuity/choices', by: $reader)->assertForbidden();
    }

    /** The share of a payer is read from money, and money has rights of its own. */
    #[Test]
    public function a_share_from_figures_is_held_back_from_whoever_may_not_see_them(): void
    {
        $this->charged($this->at['gateway'], '80');
        $this->charged($this->second, '20');
        $this->confirmAll();
        $reader = $this->userWith(['strategy.view', 'enterprise.view', 'enterprise.view_operations'], [$this->books['ours']->id]);
        $gateway = $this->known('source:'.$this->at['gateway']->id);
        $share = array_column($this->on('GET', 'continuity/things', by: $reader)->json('data.things'), 'share', 'id')[$gateway];
        $this->assertNull($share['value']);
        $told = $this->seen('hangs_on', $reader);
        $this->assertStringNotContainsString('"80"', json_encode($told));

        // Nor is it told by what is concluded from it: that more than half goes through one is the share in other words.
        $this->assertNull(self::tiles($told)['most_by_one']);
        $this->assertStringNotContainsString('Most of it goes through one', json_encode(self::block($told, 'weak')));
        $weak = static fn (array $things): array => array_column(array_merge(...array_column($things, 'weak')), 'kind');
        $this->assertNotContains('most_by_one', $weak($this->on('GET', 'continuity/things', by: $reader)->json('data.things')));
        $this->assertContains('most_by_one', $weak($this->on('GET', 'continuity/things')->json('data.things')));
    }

    /** The gateway carried 80 of 100. Four months later everything goes through the wallet, and then nobody tells of payments at all. */
    #[Test]
    public function a_payer_nothing_goes_through_any_more_carries_nothing_of_today(): void
    {
        $this->charged($this->at['gateway'], '80');
        $this->charged($this->second, '20');
        $this->confirmAll();
        $shares = fn (): array => array_map(static fn (int $id): array => (array) DB::table('enterprise_essentials')->where('id', $id)->first(['share', 'share_to']), [$this->known('source:'.$this->at['gateway']->id), $this->known('source:'.$this->second->id)]);
        $look = function (): void {
            $this->app->forgetScopedInstances();
            $this->inCompany($this->ours, $this->owner, fn () => app(Proposals::class)->look($this->ours));
        };
        $this->travel(120)->days();
        $this->charged($this->second, '50', 'c-2');
        $look();
        $this->assertSame([['share' => '0.000', 'share_to' => self::day()], ['share' => '100.000', 'share_to' => self::day()]], $shares());
        $told = $this->seen('hangs_on');
        $this->assertSame('1', self::tiles($told)['most_by_one']);
        $this->assertSame([self::day()], array_values(array_unique(array_filter(array_column(self::cells($told, 'weak'), 'as_of')))));

        $this->travel(120)->days();
        $look();
        $this->assertSame([['share' => null, 'share_to' => null], ['share' => null, 'share_to' => null]], $shares());
    }

    private function charged(ConnectSource $by, string $amount, string $key = 'c-1'): void
    {
        $at = now()->subDays(3)->toIso8601String();
        $this->takeIn($by, 'charges', [['key' => $key, 'made_at' => $at, 'seen_at' => $at, 'state' => 'captured', 'amount' => $amount, 'captured' => $amount, 'currency' => 'KWD']]);
        $this->app->forgetScopedInstances();
    }

    /** @return list<string> */
    private function weakOf(int $thing): array
    {
        return array_values(array_map(static fn (array $one): ?string => self::words($one['cells']['why']), array_filter(self::block($this->seen('hangs_on'), 'weak')['rows'], static fn (array $one): bool => str_contains($one['link'], 'thing='.$thing.'&'))));
    }
}
