<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Talk\MeetingDesk;
use App\Domain\Workforce\Talk\MeetingDraft;
use App\Domain\Workforce\Talk\MessageDraft;
use App\Domain\Workforce\Talk\Messages;
use App\Domain\Workforce\Work\WorkResult;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceMeeting;
use App\Models\WorkforceMessage;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Testing\TestResponse;

/** An office in which people and employees write to each other, meet and are asked. */
trait TalkInAnOffice
{
    use WorkInAnOffice;

    /** @param  list<string>  $more */
    private function openTheTalk(array $more = []): void
    {
        $this->openTheWork();
        $this->insider = $this->colleague([P::WORKFORCE_ASSIGN, P::WORKFORCE_REVIEW, P::WORKFORCE_STOP, P::WORKFORCE_USE_AI, P::AI_USE, P::WORKFORCE_VIEW_COSTS, ...$more]);
    }

    /** @param  list<string>  $rights  besides the one to open the office */
    private function colleague(array $rights = []): User
    {
        return $this->userWith([P::STRATEGY_VIEW, P::LEGAL_VIEW, P::WORKFORCE_VIEW, ...$rights], [$this->books['ours']->id]);
    }

    /** @param  array<string, mixed>  $as */
    private function write(User|WorkforceDeployment $from, string $words, array $as, ?WorkforceOrder $order = null, ?WorkforceOffice $in = null): array
    {
        $in ??= $this->oursOffice;

        return $this->inOffice($in, $from instanceof User ? $from : $this->insider, fn (): array => app(Messages::class)->send(new MessageDraft(...($as + ['kind' => 'note', 'words' => $words])), $this->as($from, $order, $in)));
    }

    /** @param  array<string, mixed>  $as */
    private function written(User|WorkforceDeployment $from, string $words, array $as, ?WorkforceOrder $order = null): WorkforceMessage
    {
        [$message, $problems] = $this->write($from, $words, $as, $order);
        self::assertSame([], $problems);

        return $message;
    }

    /** @param  array<string, mixed>  $as */
    private function meet(array $as = [], ?User $by = null): WorkforceMeeting
    {
        $by ??= $this->insider;
        [$meeting, $problems] = $this->inOffice($this->oursOffice, $by, fn (): array => app(MeetingDesk::class)->call(new MeetingDraft(...($as + ['subject' => 'Margin of gloves', 'aim' => 'To find out why the margin fell'])), $this->as($by)));
        self::assertSame([], $problems);

        return $meeting;
    }

    /** @param  list<string>  $needs */
    private function cameOut(WorkforceOrder $order, string $line = 'The margin fell by 4 points.', array $needs = [], array $findings = []): WorkforceDeliverable
    {
        return $this->pastTheDoors(static function () use ($order, $line, $needs, $findings): WorkforceDeliverable {
            $result = new WorkResult(asked: ['title' => 'Asked', 'purpose' => 'To know', 'result' => 'An answer', 'form' => 'answer', 'plan' => 1, 'method' => null, 'period' => null, 'companies' => [], 'input' => []], answer: [['en' => $line, 'ar' => 'انخفض الهامش 4 نقاط.']], findings: $findings);

            return WorkforceDeliverable::query()->create([
                'office_id' => $order->office_id, 'order_id' => $order->id, 'number' => 1, 'form' => 'answer', 'content' => $result->toArray(), 'digest' => $result->digest(), 'state' => WorkforceDeliverable::PASSED,
                'plan_version' => $order->refresh()->plan_version, 'needs' => $needs, 'deployment_id' => $order->deployment_id, 'review' => 'checks', 'checks' => [], 'checked_at' => now(), 'settled_at' => now(),
            ]);
        });
    }

    /** @param  list<string>  $role  what its role could read */
    private function assistantOf(User $person, array $role = [], array $allows = [], string $state = WorkforceDeployment::ACTIVE): WorkforceDeployment
    {
        $one = $this->employ($this->oursOffice, ['permissions' => [P::WORKFORCE_VIEW, P::WORKFORCE_USE_AI, P::AI_USE, ...$role]], ['kind' => WorkforceEmployee::PERSONAL, 'for_user_id' => $person->id, 'name_en' => 'Hala', 'name_ar' => 'هلا'], state: $state);
        $this->pastTheDoors(static fn () => $one->forceFill(['person_allows' => $allows])->save());

        return $one;
    }

    /** One question in the one conversation of the platform. */
    private function askAbout(User $person, string $kind, int $id, string $question, array $more = []): TestResponse
    {
        return $this->callAs($person, 'POST', '/api/v1/ai/conversations/ask', ['question' => $question, 'context' => ['kind' => $kind, 'id' => (string) $id]] + $more);
    }

    private static function saidIn(TestResponse $answer): string
    {
        return json_encode($answer->json('data.message.blocks'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
