<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Tower;

use App\Domain\Access\Permissions as P;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Notifications\NotificationTypes as T;
use App\Domain\Strategy\Office\Tower;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\EnterpriseLeak;
use App\Models\LegalDocument;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TowerOfTheWorld;
use Tests\TestCase;

/** What was put off, taken or told again each morning, and where it leads: what one act says of a matter it says of no other. */
final class WhatIsPutOffIsNotForgottenTest extends TestCase
{
    use RefreshDatabase;
    use TowerOfTheWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheTower();
    }

    public function test_a_critical_matter_that_is_put_off_stays_in_sight_with_its_day(): void
    {
        $key = 'guard.incident:'.$this->found($this->ownBooks, 'critical')->id;
        $this->alertsAt($key, $this->ownBooks, 'put-off', ['until' => '2026-08-01', 'why' => 'Later please'])->assertOk();
        $second = 'guard.incident:'.$this->found($this->ownBooks, 'high', ['subject' => 'payout:9:po-9'], 'treasury')->id;

        foreach (['today' => 'now', 'alerts' => 'alerts', 'risks' => 'grave'] as $page => $block) {
            $rows = $this->byKey($this->page($page, $this->ownBooks)['blocks'][$block]['rows']);
            self::assertEqualsCanonicalizing([$key, $second], array_keys($rows), $page);
            self::assertStringContainsString('Put off until 1 August 2026', json_encode($rows[$key]['state']), $page);
        }

        self::assertSame([$key, $second], array_keys($this->byKey($this->page('today', $this->ownBooks)['blocks']['now']['rows'])), 'Critical comes before what is less, put off or not.');
        $tiles = self::tiles($this->page('alerts', $this->ownBooks), 'counts');
        self::assertSame(['1', '1', '1'], [self::cell($tiles['open']), self::cell($tiles['critical']), self::cell($tiles['put_off'])]);
        $risks = array_column($this->page('risks', $this->ownBooks)['blocks']['by_area']['rows'], 'cells');
        self::assertContains('1', array_map(static fn (array $one): ?string => self::cell($one['critical']), $risks));
    }

    public function test_a_day_on_which_all_is_put_off_says_so_and_is_no_good_news(): void
    {
        $key = 'guard.incident:'.$this->found($this->ownBooks)->id;
        $this->alertsAt($key, $this->ownBooks, 'put-off', ['until' => '2026-08-01', 'why' => 'Later please'])->assertOk();

        foreach (['today' => 'now', 'alerts' => 'none'] as $page => $block) {
            $said = $this->page($page, $this->ownBooks)['blocks'];
            $said = ($said[$block] ?? $said['alerts'])['sentences'][0];
            self::assertSame('Nothing else wants a hand today. Put off: 1', $said['said']['text'], $page);
            self::assertSame('unknown', $said['tone'], $page);
        }
    }

    public function test_a_line_of_the_law_that_is_put_off_is_back_when_another_joins_it(): void
    {
        $this->isLate('2026-05-01', '2026-01');
        $key = 'legal.duties_late:'.$this->ownBooks->id;
        self::assertSame('2026-05-01', $this->lines()[$key]['since']);
        $this->alertsAt($key, $this->ownBooks, 'put-off', ['until' => '2026-08-10', 'why' => 'The accountant files it'])->assertOk();
        self::assertArrayNotHasKey($key, $this->lines());

        $second = $this->isLate('2026-05-11', '2026-02');
        self::assertSame('2026-05-01', $this->lines()[$key]['since'], 'Since the oldest of them, which is not the day of the page.');

        // Two were put off. One of them gets another day and a third is late instead: there are still two, and it is not the same line.
        $this->alertsAt($key, $this->ownBooks, 'put-off', ['until' => '2026-08-10', 'why' => 'Both are with the accountant'])->assertOk();
        self::assertArrayNotHasKey($key, $this->lines());
        $second->forceFill(['due_on' => '2026-12-01'])->saveQuietly();
        self::assertArrayNotHasKey($key, $this->lines(), 'Fewer than before are no reason to be told again.');
        $this->isLate('2026-05-12', '2026-03');
        self::assertArrayHasKey($key, $this->lines());
    }

    public function test_a_suspected_risk_stands_since_it_was_found_and_a_second_one_brings_the_line_back(): void
    {
        $suspect = fn (string $on) => LegalRisk::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->ownBooks->id, 'title' => 'An invented suspicion', 'title_ar' => 'شبهة', 'description' => 'Invented.', 'description_ar' => 'مختلق.', 'severity' => 'critical', 'likelihood' => 'likely',
            'provenance' => 'observed', 'determination' => 'possible', 'remediation_state' => 'open', 'detected_on' => $on, 'recorded_at' => now(),
        ]);
        $suspect('2026-04-02');
        $key = 'legal.risks_suspected:'.$this->ownBooks->id;
        self::assertSame('2026-04-02', $this->lines()[$key]['since']);
        $this->alertsAt($key, $this->ownBooks, 'put-off', ['until' => '2026-08-10', 'why' => 'The adviser looks at it'])->assertOk();
        self::assertArrayNotHasKey($key, array_filter($this->lines(), static fn (array $one): bool => ! str_contains(json_encode($one['state']), 'Put off')));
        $suspect('2026-05-14');
        self::assertStringNotContainsString('Put off', json_encode($this->lines()[$key]['state']));
    }

    public function test_a_notice_of_each_morning_is_one_matter_with_one_mark_and_ends_when_it_is_told_no_more(): void
    {
        $say = fn (string $day, string $severity = 'warning'): Notification => $this->notified($this->owner, $this->ours, 'Stock low: Invented soap', ['company_id' => $this->books['ours']->id, 'type' => T::LOW_STOCK, 'severity' => $severity, 'dedupe_key' => "low_stock:1:5:{$day}"]);
        $say('2026-05-15');
        $last = $say('2026-05-16');
        $its = fn (): array => array_filter($this->lines(by: $this->owner, of: $this->ours), static fn (string $key): bool => str_starts_with($key, 'notices'), ARRAY_FILTER_USE_KEY);
        self::assertSame(['notices.notice:'.$last->id => '2026-05-15'], array_map(static fn (array $one): string => $one['since'], $its()), 'Since the first morning.');
        $this->alertsAt('notices.notice:'.$last->id, $this->ours, 'put-off', ['until' => '2026-06-10', 'why' => 'Ordered already'], $this->owner)->assertOk();

        $this->travelTo('2026-05-17 09:00:00');
        $next = $say('2026-05-17');
        self::assertSame([], $its(), 'The next morning tells of the same soap.');
        $this->alertsAt('notices.notice:'.$next->id, $this->ours, 'wake', [], $this->owner)->assertOk();
        self::assertSame(['notices.notice:'.$next->id], array_keys($its()));

        // Put off again, it is back when it has become graver.
        $this->alertsAt('notices.notice:'.$next->id, $this->ours, 'put-off', ['until' => '2026-06-10', 'why' => 'Ordered already'], $this->owner)->assertOk();
        $this->travelTo('2026-05-18 09:00:00');
        $worse = $say('2026-05-18', 'danger');
        self::assertSame(['notices.notice:'.$worse->id], array_keys($its()));

        $this->travelTo('2026-05-19 09:00:00');
        self::assertCount(1, $its(), 'What was told yesterday may not have been looked at yet today.');
        $this->travelTo('2026-05-20 09:00:00');
        self::assertSame([], $its(), 'Nobody has said it for two mornings.');
    }

    public function test_an_alert_stands_as_the_gravest_part_of_it_does(): void
    {
        $about = ['subject' => 'payout:9:po-9'];
        $less = 'guard.incident:'.$this->found($this->ownBooks, 'medium', $about)->id;
        $this->alertsAt($less, $this->ownBooks, 'take')->assertOk();
        self::assertSame('taken', $this->alertsAt($less, $this->ownBooks)->json('data.state'));

        $graver = 'guard.incident:'.$this->found($this->ownBooks, 'critical', $about, 'treasury')->id;
        $one = $this->alertsAt($graver, $this->ownBooks)->json('data');
        self::assertSame(['critical', 'open', null], [$one['severity'], $one['state'], $one['who']]);
        self::assertSame([$graver], array_keys($this->lines(['state' => 'open'])));

        $this->alertsAt($graver, $this->ownBooks, 'take')->assertOk();
        self::assertSame('taken', $this->alertsAt($graver, $this->ownBooks)->json('data.state'));
    }

    public function test_the_card_of_the_older_page_counts_a_cause_once(): void
    {
        $case = $this->shortPayout();
        $case->forceFill(['kind' => 'order_invoice', 'about_kind' => 'order', 'about_key' => '1001'])->saveQuietly();
        EnterpriseLeak::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $this->ownBooks->id, 'kind' => 'order_unpaid', 'about_kind' => 'order', 'about_origin' => $case->about_origin, 'about_key' => '1001', 'currency' => 'KWD', 'expected' => '97', 'observed' => '90', 'exposure' => '7', 'reason' => 'suspected',
            'connect_source_id' => (int) substr($case->about_origin, 7), 'on_day' => '2026-05-13', 'state' => 'open', 'suspected' => '7', 'suspected_at' => now(), 'opened_at' => now(), 'moved_at' => now(),
        ]);
        self::assertCount(1, array_filter(array_keys($this->lines()), static fn (string $key): bool => preg_match('/^enterprise\.(case|leak)/', $key) === 1));
        $this->app->forgetScopedInstances();
        $told = $this->inCompany($this->ownBooks, $this->insider, fn (): array => app(Tower::class)->of(app(CompanyKnowledge::class)->of($this->ownBooks), $this->insider, 30, true));
        $card = array_column(json_decode(json_encode($told['cards']), true), null, 'key')['enterprise.money'];
        self::assertSame([1, 'watch'], [$card['count'], $card['state']]);
    }

    public function test_whoever_is_asked_reads_and_answers_a_request_without_the_legal_center(): void
    {
        $id = $this->begin('Help desk seats', worth: '90')['id'];
        $this->on($id, 'recommend', ['options' => [['name' => 'End it', 'says' => 'Do without']], 'recommended' => 0, 'worth' => $this->worth('90')])->assertOk();
        $this->on($id, 'ask', ['where' => 'approvals'])->assertOk();
        $asked = $this->lastAsked();
        $rights = array_values(array_diff([P::ENTERPRISE_VIEW, ...self::SEES_THE_TOWER], [P::LEGAL_VIEW, P::STRATEGY_VIEW]));
        $who = $this->letInto($this->userWith($rights, []), $this->ownBooks);
        $row = $this->page('decisions', $this->ownBooks, by: $who)['blocks']['waits']['rows'][0];
        self::assertSame("/enterprise/tower/requests/{$asked}?entity={$this->ownBooks->id}", $row['link']);

        $at = "/api/v1/enterprise/companies/{$this->ownBooks->id}/tower/requests/{$asked}";
        $read = $this->actingAs($who)->getJson($at)->assertOk()->assertJsonPath('waiting.0.may_decide', true)->json('data');
        self::assertTrue($read['may_decide']);
        self::assertNotEmpty($read['summary']);
        // Of another company it is not here, nor for somebody it does not wait for.
        $this->actingAs($this->other)->getJson(str_replace("companies/{$this->ownBooks->id}", "companies/{$this->ours->id}", $at))->assertNotFound();
        $this->actingAs($this->letInto($this->userWith([P::ENTERPRISE_VIEW], []), $this->ownBooks))->getJson($at)->assertNotFound();
        $this->actingAs($who)->withSession(['auth.password_confirmed_at' => time()])->postJson($at.'/refusal', ['seen_digest' => $read['payload_digest'], 'note' => 'Not this year'])->assertOk();
        self::assertSame('rejected', $this->actingAs($who)->getJson($at)->assertOk()->assertJsonPath('waiting', [])->json('data.status'));
    }

    /**
     * Saying yes is the one answer the gate stands in front of, and it was the one answer nothing tried: the gate
     * looked for the office whose number the address of this center does not carry, found none, and answered "no
     * such request" to everybody, for ever. Refusing it never went that way, which is why the page looked whole.
     */
    public function test_whoever_is_asked_can_say_yes_and_not_only_no(): void
    {
        $id = $this->begin('Help desk seats', worth: '90')['id'];
        $this->on($id, 'recommend', ['options' => [['name' => 'End it', 'says' => 'Do without']], 'recommended' => 0, 'worth' => $this->worth('90')])->assertOk();
        $this->on($id, 'ask', ['where' => 'approvals'])->assertOk();
        $asked = $this->lastAsked();
        $rights = array_values(array_diff([P::ENTERPRISE_VIEW, ...self::SEES_THE_TOWER], [P::LEGAL_VIEW, P::STRATEGY_VIEW]));
        $who = $this->letInto($this->userWith($rights, []), $this->ownBooks);

        $at = "/api/v1/enterprise/companies/{$this->ownBooks->id}/tower/requests/{$asked}";
        $read = $this->actingAs($who)->getJson($at)->assertOk()->json('data');

        $this->actingAs($who)->withSession(['auth.password_confirmed_at' => time()])
            ->postJson($at.'/approval', ['seen_digest' => $read['payload_digest'], 'note' => 'Go ahead'])->assertOk();

        self::assertSame('approved', $this->actingAs($who)->getJson($at)->assertOk()->json('data.status'));
    }

    private function isLate(string $day, string $period): LegalObligation
    {
        $paper = LegalDocument::query()->withoutLegalEntityScope()->create(['legal_entity_id' => $this->ownBooks->id, 'classification' => DocumentCategory::COMMERCIAL_LICENCE, 'title' => 'Fixture', 'title_ar' => 'رخصة', 'reference' => 'DOC-'.uniqid(), 'issued_on' => '2026-01-04', 'state' => 'active']);

        return $this->dutyOf($this->ownBooks, ['due_document_id' => $paper->id, 'due_on' => $day, 'due_timezone' => 'Asia/Kuwait', 'compliance_status' => LegalObligation::PENDING, 'period_key' => $period]);
    }

    /** @return array<string, array<string, mixed>> the cells of the page of alerts, by the key of each */
    private function lines(array $with = [], mixed $of = null, mixed $by = null): array
    {
        $this->app->forgetScopedInstances();

        return $this->byKey($this->page('alerts', $of ?? $this->ownBooks, $with, $by)['blocks']['alerts']['rows'] ?? []);
    }

    /** A row is named by its alert and the company. @return array<string, array<string, mixed>> */
    private function byKey(array $rows): array
    {
        return array_combine(array_map(static fn (array $one): string => (string) preg_replace('/-\d+$/', '', $one['key']), $rows), array_column($rows, 'cells'));
    }
}
