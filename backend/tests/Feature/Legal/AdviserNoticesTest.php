<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\EngagementInForce;
use App\Domain\Access\Permissions;
use App\Domain\Notifications\NotificationTypes;
use App\Models\Company;
use App\Models\LegalAdviceRequest;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\LinksALegalEntity;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * An adviser asks for something, and whoever was asked is told once. An answer is told the same way.
 *
 * What was asked for and what was answered stay on the page: a notice reaches a locked phone.
 */
final class AdviserNoticesTest extends TestCase
{
    use EngagesAnAdviser;
    use LinksALegalEntity;
    use RefreshDatabase;
    use SignsInAfresh;

    private const RUNS_THE_ADVISERS = [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ADVISORS];

    private Company $company;

    private LegalEntity $entity;

    private User $asked;

    private User $adviser;

    private UserLegalEntityAccess $engagement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->entity = $this->legalEntity($this->company, ['name' => 'Lantern Holding', 'name_ar' => 'لانترن القابضة']);
        $this->asked = $this->userWith(self::RUNS_THE_ADVISERS, [(int) $this->company->id]);
        $this->adviser = $this->adviserFromOutside();
        $this->engagement = $this->engage($this->adviser, $this->entity, ['granted_by' => $this->asked->id]);
        Queue::fake();
    }

    #[Test]
    public function whoever_is_asked_is_told_once_and_nobody_else_is(): void
    {
        $colleague = $this->userWith(self::RUNS_THE_ADVISERS, [(int) $this->company->id]);
        $request = $this->ask()->assertCreated()->json('data.id');
        // The same question again is the same question.
        $this->ask()->assertOk()->assertJsonPath('data.id', $request);

        $this->looked();
        $this->looked();

        $told = $this->toldTo($this->asked);
        self::assertCount(1, $told);
        self::assertSame('/legal/advisors/'.$this->entity->id.'/engagements/'.$this->engagement->id, $told[0]->deep_link);
        self::assertSame([(int) $this->entity->id, null], [(int) $told[0]->legal_entity_id, $told[0]->company_id]);
        self::assertEquals(['advice_request_id' => $request, 'engagement_id' => (int) $this->engagement->id, 'said' => 'asked'], $told[0]->data);
        self::assertCount(0, $this->toldTo($colleague));
        self::assertCount(0, $this->toldTo($this->adviser));
    }

    /** Whoever has to be told may be in a meeting: the notice names the business and nothing typed. */
    #[Test]
    public function the_notice_repeats_nothing_that_was_typed_and_holds_no_figure(): void
    {
        $request = (int) $this->ask()->json('data.id');
        $this->looked();
        $this->answer($request)->assertOk();
        $this->looked();

        $both = [...$this->toldTo($this->asked), ...$this->toldTo($this->adviser)];
        self::assertCount(2, $both);

        foreach ($both as $told) {
            $words = $told->title.$told->title_ar.$told->body.$told->body_ar;
            self::assertStringNotContainsString('Cobble', json_encode($told->getAttributes(), JSON_THROW_ON_ERROR));
            self::assertDoesNotMatchRegularExpression('/\d/', $words);
            self::assertStringContainsString('Lantern Holding', $told->body);
            self::assertStringContainsString('لانترن القابضة', $told->body_ar);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $told->title_ar);
        }
    }

    #[Test]
    public function the_adviser_is_told_once_that_there_is_an_answer(): void
    {
        $request = (int) $this->ask()->json('data.id');
        $this->looked();
        self::assertCount(0, $this->toldTo($this->adviser));

        $this->answer($request)->assertOk();
        $this->looked();
        $this->looked();

        $told = $this->toldTo($this->adviser);
        self::assertCount(1, $told);
        self::assertSame('/legal/portal?entity='.$this->entity->id, $told[0]->deep_link);
        self::assertSame('answered', $told[0]->data['said']);
        self::assertCount(1, $this->toldTo($this->asked), 'whoever answered is not told that they did');

        // It is in their own list, on the address an adviser may open.
        $this->app->forgetInstance(EngagementInForce::class);
        $this->callAs($this->adviser, 'GET', '/api/v1/notifications')->assertOk()
            ->assertJsonPath('data.0.deep_link', '/legal/portal?entity='.$this->entity->id);
    }

    /** An answer given days ago is on the page, and is not news. */
    #[Test]
    public function an_old_answer_is_not_announced(): void
    {
        $request = (int) $this->ask()->json('data.id');
        $this->answer($request)->assertOk();
        LegalAdviceRequest::query()->withoutLegalEntityScope()->whereKey($request)->update(['answered_at' => now()->subDays(5)]);

        $this->looked();
        self::assertCount(0, $this->toldTo($this->adviser));
    }

    /** Whoever was asked has left, or runs the advisers no longer: those who do are told instead. */
    #[Test]
    public function a_request_waits_for_nobody_who_cannot_answer_it(): void
    {
        $this->ask()->assertCreated();
        $colleague = $this->userWith(self::RUNS_THE_ADVISERS, [(int) $this->company->id]);
        $reads = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
        $elsewhere = $this->userWith(self::RUNS_THE_ADVISERS, [(int) Company::query()->whereKeyNot($this->company->id)->value('id')]);
        $this->asked->update(['is_active' => false]);

        $this->looked();

        self::assertCount(1, $this->toldTo($colleague));
        self::assertCount(0, $this->toldTo($reads), 'nobody is sent to a page that refuses them');
        self::assertCount(0, $this->toldTo($elsewhere));
        self::assertCount(0, $this->toldTo($this->asked));
    }

    /** The end of an engagement is the end of what was said under it, on both sides. */
    #[Test]
    public function nothing_is_said_under_an_engagement_that_has_ended(): void
    {
        $open = (int) $this->ask()->json('data.id');
        $answered = (int) $this->ask(['title' => 'The lease of the second warehouse'])->json('data.id');
        $this->answer($answered)->assertOk();
        $this->engagement->update(['expires_at' => now()->subMinute()]);

        $this->looked();
        self::assertSame(0, Notification::query()->where('type', NotificationTypes::LEGAL_ADVISER_REQUEST)->count());

        // And one that was told before it ended is no longer in the adviser's list.
        $this->engagement->update(['expires_at' => now()->addMonth()]);
        $this->looked();
        self::assertCount(1, $this->toldTo($this->adviser));
        self::assertCount(1, $this->toldTo($this->asked));
        self::assertNotSame($open, $answered);

        $this->engagement->update(['revoked_at' => now(), 'revoked_by' => $this->asked->id, 'revoked_reason' => 'The work is done']);
        self::assertSame([], $this->callAs($this->adviser, 'GET', '/api/v1/notifications')->assertOk()->json('data'));
    }

    /** Two businesses of one owner engage the same adviser, and each hears of its own. */
    #[Test]
    public function one_business_hears_nothing_of_what_was_asked_of_another(): void
    {
        $second = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        $sister = $this->legalEntity($second, ['name' => 'Harbour Holding', 'name_ar' => 'هاربر القابضة']);
        $theirs = $this->userWith(self::RUNS_THE_ADVISERS, [(int) $second->id]);
        $this->engage($this->adviser, $sister, ['granted_by' => $theirs->id]);
        $this->ask()->assertCreated();

        $this->looked();

        self::assertCount(1, $this->toldTo($this->asked));
        self::assertCount(0, $this->toldTo($theirs));
    }

    /** @param  array<string, mixed>  $more */
    private function ask(array $more = []): TestResponse
    {
        return $this->callAs($this->adviser, 'POST', '/api/v1/legal/portal/entities/'.$this->entity->id.'/requests', $more + [
            'kind' => LegalAdviceRequest::MISSING_DATA,
            'title' => 'The statement of Cobble Bank for 2025',
            'detail' => 'The Cobble account ending in 4471',
        ]);
    }

    private function answer(int $request): TestResponse
    {
        return $this->callAs($this->asked, 'POST',
            "/api/v1/legal/entities/{$this->entity->id}/engagements/{$this->engagement->id}/requests/{$request}/answer",
            ['answer' => 'Cobble closed that account.']);
    }

    private function looked(): void
    {
        $this->artisan('notifications:evaluate --type='.NotificationTypes::LEGAL_ADVISER_REQUEST)->assertSuccessful();
    }

    /** @return list<Notification> */
    private function toldTo(User $person): array
    {
        return array_values(Notification::query()
            ->where('user_id', $person->id)
            ->where('type', NotificationTypes::LEGAL_ADVISER_REQUEST)
            ->orderBy('id')->get()->all());
    }
}
