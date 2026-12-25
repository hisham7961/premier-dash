<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Talk;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Chat\Colleagues;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Quality\WhoMayReview;
use App\Domain\Workforce\Talk\AssistantDesk;
use App\Domain\Workforce\Talk\MessageDraft;
use App\Domain\Workforce\Talk\Messages;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TalkInAnOffice;
use Tests\TestCase;

/** The assistant of one person: it reads what they allow, works for them alone, and nobody else learns what about. */
final class PersonalAssistantTest extends TestCase
{
    use RefreshDatabase;
    use TalkInAnOffice;

    private User $person;

    private WorkforceDeployment $hala;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheTalk();
        $this->person = $this->colleague([P::WORKFORCE_USE_AI, P::AI_USE, P::FINANCE_VIEW]);
        $this->hala = $this->assistantOf($this->person, [P::FINANCE_VIEW, P::PURCHASES_VIEW]);
    }

    #[Test]
    public function a_person_asks_for_one_and_it_works_only_after_it_was_approved(): void
    {
        $other = $this->colleague([P::WORKFORCE_USE_AI, P::AI_USE]);
        $url = "/api/v1/workforce/offices/{$this->oursOffice->id}/assistant";
        $this->callAs($other, 'GET', $url)->assertOk()->assertJsonPath('data.assistant', null)->assertJsonPath('data.may_ask_for_one', true);
        $made = $this->callAs($other, 'POST', $url)->assertJsonPath('problems', null)->assertCreated()->assertJsonPath('data.is_ready', false)->assertJsonPath('data.context', null)->json('data.assistant.id');
        $this->callAs($other, 'POST', $url)->assertOk()->assertJsonPath('data.assistant.id', $made);
        $this->askAbout($other, AskedAbout::ASSISTANT, (int) substr($made, 1), 'What waits for me?')->assertUnprocessable();
        $this->callAs($this->colleague(), 'POST', $url)->assertForbidden();
    }

    #[Test]
    public function nothing_is_allowed_until_the_person_allows_it_and_no_more_than_they_hold(): void
    {
        $url = "/api/v1/workforce/offices/{$this->oursOffice->id}/assistant";
        // Its role could read purchases as well. The person does not hold that, so it is not offered.
        $offered = $this->callAs($this->person, 'GET', $url)->assertOk()->json('data.offered');
        self::assertSame([[P::FINANCE_VIEW, false]], array_map(static fn (array $one): array => [$one['permission'], $one['allowed']], $offered));
        self::assertNotContains(P::FINANCE_VIEW, $this->ceiling());

        $this->callAs($this->person, 'PUT', $url, ['permissions' => [P::PURCHASES_VIEW]])->assertUnprocessable()->assertJsonPath('details.0.code', 'not_yours_to_allow');
        $this->callAs($this->person, 'PUT', $url, ['permissions' => [P::FINANCE_VIEW]])->assertOk()->assertJsonPath('data.offered.0.allowed', true);
        self::assertContains(P::FINANCE_VIEW, $this->ceiling());
        self::assertFalse(app(AuthorityCeiling::class)->within($this->ceiling(), fn (): bool => $this->owner->fresh()->hasPermission(P::PURCHASES_VIEW)));

        // Allowing is not holding: once the person has lost it, their assistant has.
        $this->callAs($this->person, 'PUT', $url, ['permissions' => []])->assertOk();
        self::assertNotContains(P::FINANCE_VIEW, $this->ceiling());
    }

    #[Test]
    public function work_that_stands_on_what_was_taken_back_is_cancelled(): void
    {
        $this->pastTheDoors(fn () => $this->hala->forceFill(['person_allows' => [P::FINANCE_VIEW]])->save());
        $stays = $this->given($this->hala, ['title' => 'Order my notes'], $this->person);
        $goes = $this->given($this->hala, ['title' => 'Read my invoices'], $this->person);
        $this->pastTheDoors(static fn () => WorkforceOrder::query()->whereKey($goes->id)->update(['needs' => json_encode([P::FINANCE_VIEW])]));

        self::assertSame([], $this->inOffice($this->oursOffice, $this->person, fn (): array => app(AssistantDesk::class)->allow(AssistantDesk::of($this->person, $this->oursOffice), $this->oursOffice, $this->person, [])));
        self::assertSame(['queued', 'cancelled'], [$this->raw($stays)->stage->value, $this->raw($goes)->stage->value]);
    }

    #[Test]
    public function every_tick_says_what_it_lets_the_assistant_read_what_stands_on_it_and_what_goes_with_it(): void
    {
        $this->pastTheDoors(fn () => $this->hala->forceFill(['person_allows' => [P::FINANCE_VIEW]])->save());
        $reads = $this->given($this->hala, ['title' => 'Read my invoices'], $this->person);
        $this->given($this->hala, ['title' => 'Order my notes'], $this->person);
        $this->pastTheDoors(static fn () => WorkforceOrder::query()->whereKey($reads->id)->update(['needs' => json_encode([P::FINANCE_VIEW])]));

        $ticks = $this->callAs($this->person, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/assistant")->assertOk()->json('data.offered');
        // What the role reads and the person does not hold is not offered.
        self::assertSame([P::FINANCE_VIEW], array_column($ticks, 'permission'));
        [, $name, $nameAr, , $says, $saysAr] = P::catalogue()[P::FINANCE_VIEW];
        self::assertSame([$name, $nameAr, $says, $saysAr, true, 1], [$ticks[0]['name'], $ticks[0]['name_ar'], $ticks[0]['says'], $ticks[0]['says_ar'], $ticks[0]['allowed'], $ticks[0]['open_work']]);
        self::assertIsList($ticks[0]['opens']);
    }

    #[Test]
    public function nobody_but_its_person_learns_of_its_work_at_any_door(): void
    {
        $order = $this->given($this->hala, ['title' => 'Plan my leave quietly'], $this->person);
        self::assertSame((int) $this->person->id, $order->private_to);
        $result = $this->cameOut($order, 'The leave is planned.');
        $base = "/api/v1/workforce/offices/{$this->oursOffice->id}";

        foreach ([$this->insider, $this->owner] as $other) {
            foreach (['orders', 'tasks', 'tasks/board', 'search?words=leave', 'results', 'messages?box=all', 'employees', 'organisation', "deployments/{$this->hala->id}/history"] as $door) {
                self::assertStringNotContainsString('leave', (string) $this->callAs($other, 'GET', "$base/$door")->getContent(), $door);
            }

            self::assertSame(0, $this->callAs($other, 'GET', "$base/tasks?state=all")->assertOk()->json('meta.total'));
            $this->callAs($other, 'GET', "$base/orders/{$order->id}")->assertNotFound();
            $this->callAs($other, 'POST', "$base/orders/{$order->id}/cancel", ['seen' => 0, 'why' => 'Not needed'])->assertNotFound();
            $this->callAs($other, 'GET', "$base/results/{$result->id}")->assertNotFound();
            $this->callAs($other, 'GET', "$base/employees/{$this->hala->id}/talk")->assertNotFound();
            $this->askAbout($other, AskedAbout::ASSISTANT, (int) $this->hala->id, 'What is planned?')->assertUnprocessable();
            // Whoever hands its work on neither reads what it is nor puts it into other hands.
            self::assertStringNotContainsString('leave quietly', (string) $this->callAs($other, 'POST', "$base/deployments/{$this->hala->id}/hand-over", ['to' => 'u'.$other->id, 'reviews' => 'u'.$other->id, 'done' => 'Nothing yet.', 'open' => 'All of it.'])->getContent());
            self::assertSame((int) $this->hala->id, (int) $this->pastTheDoors(fn (): ?int => $order->fresh()->deployment_id));
            self::assertStringNotContainsString('Plan my leave quietly', (string) $this->callAs($other, 'GET', '/api/v1/tasks')->getContent());
        }

        self::assertStringContainsString('Plan my leave quietly', (string) $this->callAs($this->person, 'GET', "$base/orders")->assertOk()->getContent());
        // Whoever reviews in the office is not asked to look at it, nor is anybody told that it is looked at.
        self::assertSame(['it_is_private'], $this->pastTheDoors(fn (): array => array_values(array_intersect(['it_is_private'], app(WhoMayReview::class)->keepsPerson($this->owner, $result, $order, $this->oursOffice)))));
        self::assertNotContains('it_is_private', $this->pastTheDoors(fn (): array => app(WhoMayReview::class)->keepsPerson($this->person, $result, $order, $this->oursOffice)));
        $look = $this->pastTheDoors(fn (): WorkforceReview => WorkforceReview::query()->create([
            'office_id' => $this->oursOffice->id, 'order_id' => $order->id, 'deliverable_id' => $result->id, 'kind' => WorkforceReview::DUE, 'level' => 'person', 'why' => 'asked_by_its_risk',
            'reviewer_user_id' => $this->person->id, 'needs' => $result->needs, 'digest' => $result->digest, 'plan_version' => $result->plan_version, 'worker_id' => $result->deployment_id, 'worker_version_id' => $result->version_id,
        ]));
        self::assertSame([0, 1], array_map(fn (User $reader): int => $this->callAs($reader, 'GET', "$base/quality/reviews")->assertOk()->json('meta.total'), [$this->owner, $this->person]));
        $this->callAs($this->owner, 'GET', "$base/quality/reviews/{$look->id}")->assertNotFound();
        self::assertStringNotContainsString("\"d{$this->hala->id}\"", (string) $this->callAs($this->insider, 'GET', "$base/whom")->assertOk()->getContent());
        self::assertSame(['it_is_somebody_elses_assistant'], $this->giveWork($this->hala, by: $this->insider)->problems);
    }

    #[Test]
    public function without_a_model_it_answers_out_of_records_and_writes_to_nobody_but_its_person(): void
    {
        $this->given($this->person, ['title' => 'Sign the lease', 'dueOn' => now()->addDays(3)->toDateString()]);
        $ask = fn (string $question): string => self::saidIn($this->askAbout($this->person, AskedAbout::ASSISTANT, (int) $this->hala->id, $question)->assertCreated());

        self::assertStringContainsString('Sign the lease', $ask('What waits for me?'));
        self::assertStringContainsString('You have no unread messages.', $ask('هل لدي رسائل؟'));
        self::assertStringContainsString('You have no meeting planned.', $ask('Which meetings do I have?'));
        $this->meet(['people' => [(int) $this->person->id], 'startsAt' => now()->addDay()->setTime(9, 0)->toImmutable()]);
        self::assertStringContainsString(now()->addDay()->setTime(9, 0)->setTimezone(app(OfficeClock::class)->zone($this->oursOffice))->format('Y-m-d H:i'), $ask('Which meetings do I have?'));
        self::assertStringContainsString('No language model is ready', $ask('Write me a poem about gloves'));

        $order = $this->given($this->hala, ['title' => 'Order my notes'], $this->person);
        self::assertSame(['an_assistant_speaks_for_nobody'], $this->inOffice($this->oursOffice, $this->person, fn (): array => app(Messages::class)->send(
            new MessageDraft('note', 'Hello', ['order', (int) $order->id], Assignee::person($this->insider)), ActingFor::employee($this->hala, $this->person, $this->oursOffice, [], $order),
        ))[1]);
    }

    /** @return list<string> the most its answers may read now */
    private function ceiling(): array
    {
        return app(Colleagues::class)->subject(AskedAbout::ASSISTANT, (string) $this->hala->id, $this->person->fresh())->ceiling;
    }

    private function raw(WorkforceOrder $order): WorkforceOrder
    {
        return $this->pastTheDoors(static fn () => WorkforceOrder::query()->whateverItNeeds()->findOrFail($order->id));
    }
}
