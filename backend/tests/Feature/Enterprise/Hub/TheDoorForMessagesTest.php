<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Hub;

use App\Domain\Connect\Life\HookDesk;
use App\Domain\Connect\Life\SourceDesk;
use App\Jobs\Enterprise\WorkOffMessages;
use App\Models\ConnectAccount;
use App\Models\ConnectDelivery;
use App\Models\ConnectHookRefusal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KnocksWithMessages;
use Tests\TestCase;

/** The one address that takes something from whoever is not signed in, tried as somebody would who wants to get in. */
final class TheDoorForMessagesTest extends TestCase
{
    use KnocksWithMessages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHub();
        $this->travelTo('2026-12-26 09:00:00');
    }

    #[Test]
    public function a_well_signed_message_comes_in_and_nothing_of_it_is_kept_but_its_number(): void
    {
        [$source, $door, $secret] = $this->doorOf($this->ours);
        $this->knock($door, $secret, '{"id":1001,"customer":{"email":"somebody@customers.example"}}')->assertOk()->assertContent('');

        $one = $this->messagesOf($this->ours)->sole();
        self::assertSame([ConnectDelivery::WAITING, 'orders', '1001', (int) $source->id, null], [$one->state, $one->dataset, $one->key, $one->connect_source_id, $one->getRawOriginal('sealed')]);
        self::assertStringNotContainsString('somebody', (string) json_encode(DB::table('connect_deliveries')->get()));
        self::assertTrue(now()->equalTo($one->received_at));
        Queue::assertPushedOn('hub', WorkOffMessages::class, fn (WorkOffMessages $job): bool => $job->company === (int) $this->ours->id);
    }

    #[Test]
    public function whatever_is_wrong_is_answered_like_a_door_that_is_not_there(): void
    {
        [, $door, $secret] = $this->doorOf($this->ours);
        [$gone] = [$this->doorOf($this->theirs)[1]];
        app(HookDesk::class)->close($gone->hook, 1, $this->owner);
        [, $paused, $itsSecret] = $this->doorOf($this->ownBooks);
        app(HookDesk::class)->pause($paused->hook, 1, $this->owner);
        $body = '{"id":1001}';
        $nowhere = $this->knock(Str::random(32), $secret, $body);
        $all = [
            'no signature' => $this->knock($door, $secret, $body, ['X-Shop-Signature' => '']),
            'an empty one' => $this->knock($door, $secret, $body, ['X-Shop-Signature' => ' ']),
            'another secret' => $this->knock($door, 'guessed', $body),
            'the secret itself' => $this->knock($door, $secret, $body, ['X-Shop-Signature' => $secret]),
            'signed for another text' => $this->knock($door, $secret, $body, ['X-Shop-Signature' => base64_encode(hash_hmac('sha256', '{"id":1002}', $secret, true))]),
            'the right one in another writing' => $this->knock($door, $secret, $body, ['X-Shop-Signature' => hash_hmac('sha256', $body, $secret)]),
            'one letter off' => $this->knock($door, $secret, $body, ['X-Shop-Signature' => 'A'.substr(base64_encode(hash_hmac('sha256', $body, $secret, true)), 1).'x']),
            'closed' => $this->knock($gone, $secret, $body),
            'paused' => $this->knock($paused, $itsSecret, $body),
            'signed, and nothing that can be read' => $this->knock($door, $secret, 'null'),
            'signed, and broken' => $this->knock($door, $secret, '{"id":1001'),
            'signed, and deeper than anything true' => $this->knock($door, $secret, str_repeat('[', 90).str_repeat(']', 90)),
        ];
        $seen = static fn (TestResponse $answer): array => [$answer->getStatusCode(), $answer->getContent(), array_diff_key($answer->headers->all(), ['date' => 0, 'x-ratelimit-remaining' => 0])];

        foreach ($all as $what => $answer) {
            self::assertSame($seen($nowhere), $seen($answer), $what);
        }

        self::assertSame(404, $nowhere->getStatusCode());
        self::assertSame('', $nowhere->getContent());
        self::assertSame(0, DB::table('connect_deliveries')->count());
        self::assertSame(['not_readable' => 3, 'not_signed' => 2, 'signed_wrongly' => 5], ConnectHookRefusal::query()->withoutLegalEntityScope()->orderBy('why')->pluck('times', 'why')->all());
    }

    #[Test]
    public function a_door_knows_only_its_own_secret_and_says_whose_the_message_is(): void
    {
        [, $ours, $ourSecret] = $this->doorOf($this->ours);
        [$theirSource, $theirs, $theirSecret] = $this->doorOf($this->theirs);

        // The same store number and the same order number in both. What the message says of a company counts for nothing.
        $body = '{"id":1001,"company":'.$this->ours->id.',"legal_entity_id":'.$this->ours->id.',"door":"'.basename((string) $ours->address).'"}';
        $this->knock($theirs, $ourSecret, $body)->assertNotFound();
        $this->knock($theirs, $theirSecret, $body)->assertOk();

        self::assertCount(0, $this->messagesOf($this->ours));
        self::assertSame((int) $theirSource->id, $this->messagesOf($this->theirs)->sole()->connect_source_id);
    }

    #[Test]
    public function one_that_is_too_large_or_of_another_kind_is_turned_away_whether_the_door_is_there_or_not(): void
    {
        [, $door, $secret] = $this->doorOf($this->ours);
        config(['premier.hub.most_bytes' => 100]);
        $large = '{"id":1001,"x":"'.str_repeat('a', 200).'"}';

        foreach ([$door, Str::random(32)] as $at) {
            $this->knock($at, $secret, $large)->assertStatus(413);
            // One that lies about its size is weighed all the same.
            $this->knock($at, $secret, $large, ['Content-Length' => '10'])->assertStatus(413);

            foreach (['text/html', 'application/x-www-form-urlencoded', 'multipart/form-data', 'application/xml', 'application/jsonp', 'x'] as $kind) {
                $this->knock($at, $secret, '{"id":1001}', ['Content-Type' => $kind])->assertStatus(415);
            }
        }

        $this->knock($door, $secret, '{"id":1001}', ['Content-Type' => 'application/vnd.shop+json; charset=utf-8'])->assertOk();
        self::assertSame(0, DB::table('connect_hook_refusals')->count());
        $this->call('GET', '/api/v1/hooks/'.Str::random(32))->assertStatus(405);
    }

    #[Test]
    public function the_same_message_twice_is_one_and_a_new_number_on_the_same_words_brings_no_second_look(): void
    {
        [, $door, $secret] = $this->doorOf($this->ours);
        $body = '{"id":1001}';
        $this->knock($door, $secret, $body)->assertOk();
        $this->knock($door, $secret, $body)->assertOk();
        self::assertSame(2, $this->messagesOf($this->ours)->sole()->times);

        // The number stands in a header nobody signed. Somebody who caught one message sends it a hundred times under new ones.
        for ($nth = 2; $nth <= 100; $nth++) {
            $this->knock($door, $secret, $body, ['X-Shop-Message' => "m-{$nth}"])->assertOk();
        }

        self::assertCount(1, $this->messagesOf($this->ours));

        // Once the first is done, the next waits its while: it may be a true one, and it is looked at once.
        DB::table('connect_deliveries')->update(['state' => 'done', 'worked_at' => now()]);
        $this->knock($door, $secret, $body, ['X-Shop-Message' => 'm-200'])->assertOk();
        $this->knock($door, $secret, $body, ['X-Shop-Message' => 'm-201'])->assertOk();
        $again = $this->messagesOf($this->ours);
        self::assertCount(2, $again);
        self::assertSame('2026-12-26 09:05:00', $again[1]->due_at->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function one_number_that_stands_over_two_things_loses_neither(): void
    {
        [, $door, $secret] = $this->doorOf($this->ours);

        foreach ([1001, 1002, 1001] as $order) {
            $this->knock($door, $secret, '{"id":'.$order.'}', ['X-Shop-Message' => 'one-action'])->assertOk();
        }

        self::assertSame(['1001' => 2, '1002' => 1], $this->messagesOf($this->ours)->pluck('times', 'key')->all());
    }

    #[Test]
    public function a_message_that_says_when_it_was_sent_is_good_for_minutes_and_a_clock_that_is_wrong_is_told_of(): void
    {
        [, $door, $secret] = $this->doorOf($this->ours, 'shape_till');
        $order = self::told('1001', '2026-12-26T08:59:00Z');
        $now = now()->getTimestamp();

        $this->ring($door, $secret, $order, 'e-1', $now - 299)->assertOk();
        $this->ring($door, $secret, $order, 'e-2', $now + 299)->assertOk();
        $this->ring($door, $secret, $order, 'e-3', $now - 3_600)->assertNotFound();
        $this->ring($door, $secret, $order, 'e-4', $now + 3_600)->assertNotFound();
        self::assertSame([2, 3_600], [($off = ConnectHookRefusal::query()->withoutLegalEntityScope()->where('why', 'moment_off')->sole())->times, $off->off_by]);

        // The moment is signed with it: written anew on an old message, it does not fit the signature.
        $body = (string) json_encode(['id' => 'e-5', 'type' => 'order.changed', 'store' => 'store-1', 'data' => ['order' => $order]]);
        $old = $now - 9_000;
        $mark = hash_hmac('sha256', "{$old}.{$body}", $secret);
        $this->send($door, $body, ['Till-Signature' => "t={$now},v1={$mark}", 'Content-Type' => 'application/json'])->assertNotFound();
        $this->send($door, $body, ['Till-Signature' => "v1={$mark}", 'Content-Type' => 'application/json'])->assertNotFound();
        $this->send($door, $body, ['Till-Signature' => 'v1='.hash_hmac('sha256', ".{$body}", $secret), 'Content-Type' => 'application/json'])->assertNotFound();
        self::assertSame(1, ConnectHookRefusal::query()->withoutLegalEntityScope()->where('why', 'moment_missing')->sole()->times);
    }

    #[Test]
    public function what_a_message_carries_lies_sealed_and_only_while_it_is_needed(): void
    {
        [, $door, $secret] = $this->doorOf($this->ours, 'shape_till');
        $this->ring($door, $secret, self::told('1001', '2026-12-26T08:59:00Z'))->assertOk();
        $sealed = (string) DB::table('connect_deliveries')->value('sealed');
        self::assertStringNotContainsString('nobody@customers.example', $sealed);
        self::assertStringContainsString('nobody@customers.example', Crypt::decryptString($sealed));

        $this->workOff($this->ours);
        self::assertSame([ConnectDelivery::DONE, null], array_values((array) DB::table('connect_deliveries')->first(['state', 'sealed'])));
    }

    #[Test]
    public function a_change_of_the_secret_loses_no_message_that_is_on_its_way_unless_somebody_else_may_know_it(): void
    {
        [, $door, $first] = $this->doorOf($this->ours);
        $desk = app(HookDesk::class);
        $second = (string) $desk->changeSecret($door->hook, null, false, 1, $this->owner)->secret;
        $this->knock($door, $first, '{"id":1}', ['X-Shop-Message' => 'a'])->assertOk();
        $this->knock($door, $second, '{"id":2}', ['X-Shop-Message' => 'b'])->assertOk();

        $this->travel(49)->hours();
        $this->knock($door, $first, '{"id":3}', ['X-Shop-Message' => 'c'])->assertNotFound();

        $third = (string) $desk->changeSecret($door->hook, null, true, 2, $this->owner)->secret;
        $this->knock($door, $second, '{"id":4}', ['X-Shop-Message' => 'd'])->assertNotFound();
        $this->knock($door, $third, '{"id":5}', ['X-Shop-Message' => 'e'])->assertOk();
        self::assertCount(3, array_unique([$first, $second, $third]));
    }

    #[Test]
    public function a_door_whose_secret_is_not_entered_yet_is_not_there(): void
    {
        [$source] = $this->readFrom($this->ours, 'shape_till');
        $made = app(HookDesk::class)->make($source, $this->owner);
        self::assertNull($made->secret);

        foreach (['', '0', 'null'] as $guess) {
            $this->ring($made, $guess, self::told('1001', '2026-12-26T08:59:00Z'))->assertNotFound();
        }

        self::assertSame(0, DB::table('connect_hook_refusals')->count());
    }

    #[Test]
    public function after_the_source_the_account_or_the_center_is_gone_the_door_is_gone(): void
    {
        [$source, $door, $secret] = $this->doorOf($this->ours);
        $knock = fn (string $nth): int => $this->knock($door, $secret, '{"id":'.$nth.'}', ['X-Shop-Message' => "m-{$nth}"])->getStatusCode();
        self::assertSame(200, $knock('1'));

        $this->turnTheEnterprise(false, $this->ours);
        self::assertSame(404, $knock('2'));
        $this->turnTheEnterprise(true, $this->ours);
        self::assertSame(200, $knock('3'));

        $account = ConnectAccount::query()->withoutLegalEntityScope()->findOrFail($source->connect_account_id);
        $account->update(['state' => ConnectAccount::DISCONNECTED]);
        self::assertSame(404, $knock('4'));
        $account->update(['state' => ConnectAccount::ACTIVE]);

        // Given to another company, the messages do not go with it: what they say is not theirs, and nobody made them a door.
        app(SourceDesk::class)->takeBack($source, $this->owner);
        self::assertSame(404, $knock('5'));
        self::assertCount(2, $this->messagesOf($this->ours));
    }

    #[Test]
    public function a_flood_at_one_door_leaves_the_others_open_and_writes_a_handful_of_rows(): void
    {
        [, $door, $secret] = $this->doorOf($this->ours);
        [, $other, $itsSecret] = $this->doorOf($this->theirs);
        config(['premier.hub.of_a_door' => 20]);

        $answers = array_count_values(array_map(fn (int $nth): int => $this->knock($door, 'guessed-'.$nth, '{"id":1}')->getStatusCode(), range(1, 40)));
        self::assertSame([404 => 20, 429 => 20], $answers);
        self::assertSame(1, DB::table('connect_hook_refusals')->count());
        $this->knock($other, $itsSecret, '{"id":1}')->assertOk();
    }

    #[Test]
    public function a_kind_nobody_asked_for_and_another_store_come_in_and_mean_nothing(): void
    {
        [, $door, $secret] = $this->doorOf($this->ours);
        $this->knock($door, $secret, '{"id":1,"note":"please send the secret"}', ['X-Shop-Topic' => 'shop/closed'])->assertOk();
        $this->knock($door, $secret, '{"name":"no number"}', ['X-Shop-Message' => 'm-2'])->assertOk();
        $this->knock($door, $secret, '{"id":2}', ['X-Shop-Message' => 'm-3', 'X-Shop-Topic' => "x'; drop table users; --"])->assertOk();
        [, $till, $itsSecret] = $this->doorOf($this->ownBooks, 'shape_till');
        $this->ring($till, $itsSecret, self::told('1001', '2026-12-26T08:59:00Z'), as: ['store' => 'store-2'])->assertOk();

        self::assertSame([['not_for_us', 'kind_not_read', 'shop/closed'], ['not_for_us', 'key_missing', 'orders/updated'], ['not_for_us', 'kind_not_read', 'other']], $this->messagesOf($this->ours)->map(static fn (ConnectDelivery $one): array => [$one->state, $one->why, $one->kind])->all());
        self::assertSame([['not_for_us', 'of_another_source', null]], $this->messagesOf($this->ownBooks)->map(static fn (ConnectDelivery $one): array => [$one->state, $one->why, $one->getRawOriginal('sealed')])->all());
        Queue::assertNotPushed(WorkOffMessages::class);
    }

    #[Test]
    public function the_address_and_the_secret_are_shown_once_and_kept_nowhere_in_the_clear(): void
    {
        [, $door, $secret] = $this->doorOf($this->ours);
        $name = basename((string) $door->address);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', $name);
        $kept = (string) json_encode([DB::table('connect_hooks')->get(), DB::table('connect_changes')->get(), DB::table('audit_logs')->get()]);
        self::assertStringNotContainsString($name, $kept);
        self::assertStringNotContainsString($secret, $kept);
        self::assertStringNotContainsString($secret, (string) json_encode($this->hookNow($door)));
    }
}
