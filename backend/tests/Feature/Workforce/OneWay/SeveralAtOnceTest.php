<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\OneWay;

use App\Models\User;
use App\Models\WorkforceDeployment;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TheOneWay;
use Tests\Support\WorkersOfTheirOwn;
use Tests\TestCase;

/**
 * Two of the house at the same moment, each a process with a connection of its own: a request through its address, a
 * worker of the queue or the clock of the server. Each meeting ends as if one had come after the other, and none waits
 * for another for ever.
 */
final class SeveralAtOnceTest extends TestCase
{
    use TheOneWay;
    use WorkersOfTheirOwn;

    private int $analyst = 0;

    #[Test]
    public function each_meeting_of_two_ends_as_one(): void
    {
        $this->openTheWay();
        $this->does('writes', 'POST', 'departments', ['keys' => ['finance']]);
        $this->analyst = $this->comesToWork('financial_analyst')['id'];

        $this->twoWorkersAtOneRun();
        $this->aHoldAgainstAStepThatBegins('pause', 0);
        $this->aHoldAgainstAStepThatBegins('stop', 300);
        $this->aHoldAgainstAStepThatBegins('pause', 900);
        $this->twoSayYesToOneApproval();
        $this->theSameMessageTwice();
        $this->oneMeetingIsClosedTwice();
        $this->twoClocksAtOneSchedule();
        $this->twoForTheLastDeskOfAFloor();
        $this->theyAgree('all of it');
    }

    private function twoWorkersAtOneRun(): void
    {
        $order = $this->given('Two workers');
        $this->together([['works'], ['works'], ['works']]);
        $this->assertDoneOnce($order);
    }

    /** Pressed as it begins, or while it is between two of its steps: it lies by, and goes on with the same run at once after the lift. */
    private function aHoldAgainstAStepThatBegins(string $kind, int $later): void
    {
        $order = $this->given('Held: '.$kind);
        $told = $this->does('governs', 'GET', 'emergency/foreseen?scope=office');
        $this->together([['works'], $this->asked('governs', 'POST', 'emergency', ['scope' => 'office', 'kind' => $kind, 'why' => 'Something is wrong', 'confirmed' => array_map(static fn (array|string $one): string => $one['key'] ?? $one, $told['warnings'])], $later)]);
        self::assertContains($this->stands($order), ['waiting', 'queued', 'in_review'], $kind);
        self::assertSame(0, DB::table('workforce_runs')->where('order_id', $order)->whereIn('state', ['running', 'stopping'])->count(), 'nothing runs under a hold');
        $hold = DB::table('workforce_holds')->whereNull('lifted_at')->sole();
        $this->does('governs', 'POST', "emergency/{$hold->id}/lift", ['why' => 'It was nothing']);
        $this->theClockComesBy();
        $this->assertDoneOnce($order, 1);
    }

    private function twoSayYesToOneApproval(): void
    {
        $lesson = $this->does('gives', 'POST', 'academy/lessons', ['title' => 'Rent first', 'language' => 'en', 'recommended' => 'Look at the rent before the sales.', 'order_id' => $this->given('Something to learn from')]);
        $lesson = $this->does('gives', 'POST', "academy/lessons/{$lesson['id']}/act", ['act' => 'review', 'lock_version' => $lesson['lock_version'], 'cause' => 'likely', 'better' => 'Name the rent first.']);
        $lesson = $this->does('gives', 'POST', "academy/lessons/{$lesson['id']}/act", ['act' => 'propose', 'lock_version' => $lesson['lock_version']]);
        $one = $this->does('appoints', 'GET', 'approvals/'.$lesson['approval_id']);
        $yes = fn (): array => $this->asked('appoints', 'POST', "approvals/{$one['id']}/approve", ['digest' => $one['digest']]);
        $this->assertOneOf($this->together([$yes(), $yes()]));
        self::assertSame(1, DB::table('workforce_knowledge')->count());
        self::assertSame('adopted', $this->does('gives', 'GET', 'academy/lessons/'.$lesson['id'])['state']['key']);
    }

    private function theSameMessageTwice(): void
    {
        $order = (int) DB::table('workforce_orders')->max('id');
        $sent = fn (): array => $this->asked('gives', 'POST', 'messages', ['kind' => 'note', 'words' => 'The rent is new', 'about' => ['kind' => 'order', 'id' => $order], 'key' => 'the-same-press']);
        self::assertEqualsCanonicalizing([200, 200, 201], array_column($this->together([$sent(), $sent(), $sent()]), 'status'));
        self::assertSame(1, DB::table('workforce_messages')->count());
    }

    private function oneMeetingIsClosedTwice(): void
    {
        $meeting = $this->does('decides', 'POST', 'meetings', ['subject' => 'June', 'aim' => 'To agree on June', 'kind' => 'work', 'people' => [$this->who('gives')->id]])['id'];
        $this->does('decides', 'POST', "meetings/{$meeting}/join");
        $seen = $this->does('decides', 'GET', 'meetings/'.$meeting)['seen'];
        $ends = fn (): array => $this->asked('decides', 'POST', "meetings/{$meeting}/end", ['seen' => $seen]);
        $this->assertOneOf($this->together([$ends(), $ends()]));
        self::assertSame(1, DB::table('workforce_events')->where('type', 'meeting.ended')->count());
    }

    private function twoClocksAtOneSchedule(): void
    {
        $made = $this->does('gives', 'POST', 'schedules', ['deployment' => $this->analyst, 'name' => 'Each morning', 'every' => 'day', 'at' => '08:00', 'method' => 'finance_picture', 'purpose' => 'To know what is earned']);
        self::assertSame('on', $made['state']);
        $this->travelTo('2026-06-09 08:01:00 Asia/Kuwait');
        $this->together(array_fill(0, 3, ['premier:workforce-turns']));
        $order = DB::table('workforce_orders')->where('kind', 'scheduled')->sole();
        $this->theClockComesBy();
        $this->assertDoneOnce((int) $order->id);
    }

    private function twoForTheLastDeskOfAFloor(): void
    {
        $two = array_map(fn (string $name): WorkforceDeployment => $this->employ($this->oursOffice, as: ['name_en' => $name]), ['Nora', 'Sara']);
        $this->together([['premier:workforce-desks'], ['premier:workforce-desks']]);
        $seats = fn (): array => DB::table('workforce_seats')->where('office_id', $this->here()->id)->whereNull('left_at')->pluck('seat', 'deployment_id')->all();
        self::assertCount(3, array_unique($seats()), 'each has a desk of its own, whichever clock gave it');

        // Both are put at the last one that is free, by two who saw it free.
        $house = $this->does('writes', 'GET', 'layout');
        $desks = array_map(static fn (array $one): string => $one['id'].':1', array_filter(array_merge(...array_column($house['layout']['floors'][0]['rooms'], 'pieces')), static fn (array $one): bool => $one['kind'] === 'desk'));
        $left = array_values(array_diff($desks, $seats()));
        self::assertNotSame([], $left);
        $said = $this->together(array_map(fn (WorkforceDeployment $one): array => $this->asked('writes', 'PUT', 'layout/seats', ['who' => 'd'.$one->id, 'seat' => end($left)]), $two));
        $this->assertOneOf($said);
        self::assertContains(['desk_is_taken'], array_column($said, 'problems'));
        self::assertCount(3, array_unique($seats()));
    }

    /** @param  list<array<string, mixed>>  $said */
    private function assertOneOf(array $said): void
    {
        $status = array_column($said, 'status');
        sort($status);
        self::assertSame([1, 1], [$status[0] === 200 ? 1 : 0, in_array($status[1], [409, 422], true) ? 1 : 0], (string) json_encode($said));
    }

    /** @param  int  $cutOff  how many steps may have been refused in their middle, and made another time */
    private function assertDoneOnce(int $order, int $cutOff = 0): void
    {
        self::assertSame('in_review', $this->stands($order));
        self::assertSame(1, DB::table('workforce_runs')->where('order_id', $order)->count());
        self::assertSame(1, DB::table('workforce_deliverables')->where('order_id', $order)->count());
        self::assertLessThanOrEqual($cutOff, DB::table('workforce_run_steps')->join('workforce_runs', 'workforce_runs.id', 'run_id')->where('order_id', $order)->selectRaw('sum(tries - 1) as more')->value('more'));
    }

    private function given(string $title): int
    {
        return $this->does('gives', 'POST', 'orders', ['title' => $title, 'purpose' => 'To know what is earned', 'to' => 'd'.$this->analyst, 'expects' => ['result' => 'The month'], 'input' => ['method' => 'finance_picture', 'period' => ['from' => '2026-05-01', 'to' => '2026-05-31']], 'begins' => true])['id'];
    }

    /** A request as it is sent by this person, whose password was typed again just now. @return list<string> */
    private function asked(string $who, string $how, string $where, array $with = [], int $later = 0): array
    {
        $token = $this->who($who)->createToken('Their own device')->plainTextToken;
        PersonalAccessToken::findToken($token)?->forceFill(['reauth_confirmed_at' => now()])->save();

        return ['asks', $token, $how, '/api/v1/workforce/offices/'.$this->here()->id.'/'.$where, (string) json_encode($with), (string) $later];
    }

    /**
     * @param  list<list<string>>  $each
     * @return list<array<string, mixed>>
     */
    private function together(array $each): array
    {
        $said = $this->atOnce(self::class, array_map(static fn (array $one): array => [now()->toIso8601String(), ...$one], $each));
        self::assertSame([], array_values(array_filter(array_column($said, 'broke'))));

        return $said;
    }

    /** @return array<string, mixed> */
    public static function work(string ...$with): array
    {
        [$moment, $does] = $with;
        Date::setTestNow($moment);
        config(['queue.default' => 'database']);

        if ($does === 'asks') {
            [,, $token, $how, $where, $body, $later] = $with;
            usleep(1000 * (int) $later);
            $answer = app(Kernel::class)->handle(Request::create($where, $how, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: $body));

            return ['status' => $answer->getStatusCode(), 'problems' => json_decode((string) $answer->getContent(), true)['problems'] ?? [], 'broke' => $answer->getStatusCode() >= 500 ? mb_substr((string) $answer->getContent(), 0, 400) : null];
        }

        $queues = implode(',', DB::table('jobs')->distinct()->pluck('queue')->all()) ?: 'default';
        $code = $does === 'works' ? Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--queue' => $queues]) : Artisan::call($does);

        return ['status' => $code, 'broke' => $code === 0 ? null : Artisan::output()];
    }
}
