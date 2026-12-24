<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\AdviserInvitations;
use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Engagement;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\LinkSecret;
use App\Domain\Access\Permissions;
use App\Domain\Access\Recovery\PrivilegedAccount;
use App\Domain\Access\Roles;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Documents\DocumentPrivilege;
use App\Domain\Notifications\Channels\Channels;
use App\Domain\Notifications\Channels\DeliveryAttempt;
use App\Domain\Notifications\NotificationTypes;
use App\Jobs\SendNoticeByChannel;
use App\Models\AdviserAssignment;
use App\Models\AdvisorInvitation;
use App\Models\Approval;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\LegalAdviceNote;
use App\Models\LegalAdviceRequest;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClassConstant;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\KeepsLegalDocuments;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * Somebody from outside reaches one legal entity, for as long as they are engaged for it and as far
 * as the engagement says.
 *
 * Nothing else lets them further: not a company ticked on their account, a session that was open, a
 * file made earlier, a notice waiting to go out, or a number written into a request.
 */
final class AdviserEngagementTest extends TestCase
{
    use EngagesAnAdviser;
    use KeepsLegalDocuments;
    use RefreshDatabase;
    use SignsInAfresh;

    private const ADVISERS = '/api/v1/legal/advisors';

    private const RUNS_THE_ADVISERS = [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ADVISORS];

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepLegalDocuments();
    }

    // ── Who they are ──────────────────────────────────────────────────────────────────

    #[Test]
    public function somebody_from_outside_begins_with_nothing(): void
    {
        foreach (Roles::OUTSIDE as $key) {
            $role = Role::query()->where('key', $key)->sole();
            self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) $role->name_ar, $key);
            self::assertNotSame('', trim((string) $role->description), $key);
            self::assertSame([Permissions::LEGAL_VIEW], $role->permissions->pluck('key')->all(), $key);

            // As if somebody had taken them for one of their own people.
            $adviser = $this->adviserFromOutside($key);
            $adviser->companies()->sync([(int) $this->cedarBooks->id]);
            $adviser->permissionOverrides()->sync(Permission::query()->where('key', Permissions::DASHBOARD_VIEW)->pluck('id')->all());
            $adviser = $adviser->fresh();

            self::assertSame([], $adviser->permissionKeys(), $key);
            self::assertSame([], app(CompanyContext::class)->resolve($adviser)->ids(), $key);
            self::assertSame([], app(LegalEntityContext::class)->resolve($adviser)->ids(), $key);
        }
    }

    #[Test]
    public function an_invitation_opens_the_account_once_and_the_account_opens_nothing(): void
    {
        $asked = ['name' => 'Brook Auditor', 'username' => 'brook.auditor', 'role' => Roles::EXTERNAL_AUDITOR, 'locale' => 'ar'];
        $this->asNobody()->postJson(self::ADVISERS, $asked)->assertUnauthorized();

        $manager = $this->person(self::RUNS_THE_ADVISERS);
        $this->callAs($this->onlooker(), 'POST', self::ADVISERS, $asked)->assertForbidden();
        $this->callAs($manager, 'POST', self::ADVISERS, $asked, freshPassword: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        self::assertNull(User::findBySignInIdentifier('brook.auditor'));

        $made = $this->callAs($manager, 'POST', self::ADVISERS, $asked)->assertCreated();
        [$page, $secret] = explode('#', (string) $made->json('data.link'));
        self::assertSame(url('/invitation'), $page);
        self::assertSame(64, strlen($secret));
        self::assertSame(LinkSecret::digest($secret), AdvisorInvitation::query()->sole()->token_hash);

        // It is said once: neither the adviser's page nor the trail can say it again.
        $this->callAs($manager, 'GET', self::ADVISERS.'/'.$made->json('data.id'))->assertOk()->assertDontSee($secret);
        self::assertStringNotContainsString($secret, (string) json_encode(AuditLog::query()->get()->toArray()));

        $this->look($secret)->assertOk()->assertJsonPath('data.signs_in_as', 'brook.auditor')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->choose($secret, 'eleven-long')->assertUnprocessable();
        $this->choose($secret, 'longer-than-eleven')->assertOk()->assertJsonMissingPath('data.token');

        $session = (string) $this->asNobody()
            ->postJson('/api/v1/auth/login', ['email' => 'brook.auditor', 'password' => 'longer-than-eleven', 'device_name' => 'Phone'])
            ->assertOk()
            ->json('token');
        $me = $this->onTheirPhone($session, 'GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('user.from_outside', true);
        self::assertSame([[], [], []], [$me->json('user.companies'), $me->json('user.permissions'), $me->json('user.engagements')]);
        $this->onTheirPhone($session, 'GET', '/api/v1/legal/obligations')->assertForbidden()->assertJsonPath('error', 'no_engagement');
        $this->onTheirPhone($session, 'GET', $this->documentsUrl())->assertNotFound();
    }

    /** One that was used, one that was taken back, one that ran out and one that never was. */
    #[Test]
    public function every_link_that_opens_nothing_answers_alike(): void
    {
        $manager = $this->person(self::RUNS_THE_ADVISERS);
        $invite = fn (string $name): TestResponse => $this
            ->callAs($manager, 'POST', self::ADVISERS, ['name' => 'Reed Adviser', 'username' => $name, 'role' => Roles::EXTERNAL_LAWYER])
            ->assertCreated();
        $secretOf = static fn (TestResponse $made): string => Str::after((string) $made->json('data.link'), '#');

        $used = $secretOf($invite('reed.one'));
        $this->choose($used, 'longer-than-eleven')->assertOk();

        $second = $invite('reed.two');
        $this->callAs($manager, 'POST', self::ADVISERS.'/'.$second->json('data.id').'/invitation/withdrawal')->assertOk();
        $ranOut = $secretOf($invite('reed.three'));
        $this->travel(AdviserInvitations::daysItOpens() + 1)->days();

        $answers = [];

        foreach (['used' => $used, 'taken back' => $secretOf($second), 'ran out' => $ranOut, 'never was' => Str::random(64)] as $what => $secret) {
            foreach ([$this->look($secret), $this->choose($secret, 'longer-than-eleven'), $this->choose($secret, 'short')] as $answer) {
                $answer->assertNotFound()->assertJsonPath('error', 'invitation_cannot_be_used');
                $answers[$what][] = $answer->getContent();
            }
        }

        self::assertCount(1, array_unique(array_merge(...array_values($answers))));
        self::assertSame(1, AdvisorInvitation::query()->whereNotNull('accepted_at')->count());
    }

    /** An account that was switched off keeps what it signs in with, and is brought back and not made again. */
    #[Test]
    public function whoever_invites_an_adviser_of_before_is_told_how_the_account_comes_back(): void
    {
        $manager = $this->person(self::RUNS_THE_ADVISERS);
        $owner = $this->userWith([], [], true);
        $who = ['name' => 'Brook Auditor', 'role' => Roles::EXTERNAL_AUDITOR];
        $invite = fn (array $names): TestResponse => $this->callAs($manager, 'POST', self::ADVISERS, $who + $names);
        $adviser = $invite(['username' => 'brook.auditor', 'email' => 'brook@auditors.test'])->assertCreated()->json('data.id');

        $invite(['username' => 'Brook.Auditor'])->assertUnprocessable()->assertJsonPath('problems', ['name_is_taken']);
        $this->callAs($owner, 'DELETE', '/api/v1/admin/users/'.$adviser)->assertOk();
        self::assertNotContains($adviser, $this->callAs($manager, 'GET', self::ADVISERS)->assertOk()->json('data.*.id'));

        foreach ([['username' => 'Brook.Auditor'], ['email' => 'Brook@auditors.test'], ['username' => 'brook.new', 'email' => 'brook@auditors.test']] as $names) {
            $refused = $invite($names)->assertUnprocessable()->assertJsonPath('problems', ['name_of_a_closed_account']);
            self::assertStringContainsString('restore', $refused->json('details.0.en'));
            self::assertStringContainsString('يستعيده', $refused->json('details.0.ar'));
        }
        self::assertSame(1, AdvisorInvitation::query()->count());

        $this->callAs($owner, 'POST', "/api/v1/admin/users/{$adviser}/restore")->assertOk();
        $this->callAs($manager, 'GET', self::ADVISERS)->assertOk()->assertJsonFragment(['signs_in_as' => 'brook.auditor']);

        // Two people inviting the same person at once: the second is told, and leaves nothing behind.
        User::creating(static function (User $new): void {
            if ($new->username === 'reed.adviser') {
                User::factory()->create(['username' => 'other.name', 'email' => $new->email]);
            }
        });
        $invite(['username' => 'reed.adviser', 'email' => 'reed@advisers.test'])->assertUnprocessable()->assertJsonPath('problems', ['name_is_taken']);
        self::assertNull(User::findBySignInIdentifier('reed.adviser'));
    }

    /**
     * Whoever makes a link has read it, so by the time it is used it opens no more than they may
     * themselves.
     */
    #[Test]
    public function a_link_into_an_account_goes_with_the_right_of_whoever_made_it(): void
    {
        $manager = $this->person(self::RUNS_THE_ADVISERS);
        $owner = $this->userWith([], [], true);
        $made = $this->callAs($manager, 'POST', self::ADVISERS, ['name' => 'Brook Auditor', 'username' => 'brook.auditor', 'role' => Roles::EXTERNAL_AUDITOR])->assertCreated();
        $adviser = User::query()->findOrFail($made->json('data.id'));
        $page = self::ADVISERS.'/'.$adviser->id;
        $secretOf = static fn (TestResponse $answer): string => Str::after((string) $answer->json('data.link'), '#');
        $opens = fn (): bool => match ($this->look($secretOf($made))->status()) {
            200 => true, 404 => false,
        };
        self::assertTrue($opens());

        // They run the advisers no longer, or no longer work here.
        $runs = Permission::query()->where('key', Permissions::LEGAL_MANAGE_ADVISORS)->value('id');
        $manager->permissionOverrides()->updateExistingPivot($runs, ['granted' => false]);
        self::assertFalse($opens());
        $manager->permissionOverrides()->updateExistingPivot($runs, ['granted' => true]);
        self::assertTrue($opens());
        $manager->forceFill(['is_active' => false])->save();
        self::assertFalse($opens());
        $manager->forceFill(['is_active' => true])->save();
        self::assertTrue($opens());

        // Engaged since by a business they do not reach, whose records the link would let them read.
        $there = $this->engage($adviser, $this->harbour);
        self::assertFalse($opens());
        $this->callAs($manager, 'GET', $page)->assertOk()->assertJsonPath('data.invitation.state', 'ended')->assertDontSee('Harbour');
        $this->callAs($manager, 'POST', $page.'/invitation')->assertUnprocessable()
            ->assertJsonPath('problems', ['link_is_an_owners_to_make'])
            ->assertDontSee('Harbour');
        $there->update(['revoked_at' => now(), 'revoked_by' => $owner->id, 'revoked_reason' => 'Somebody else does it']);
        self::assertTrue($opens());

        // Engaged for their own, from next week and for more of it than they may see.
        $this->engage($adviser, $this->cedar, ['opens_accounting' => true, 'starts_at' => now()->addWeek()]);
        self::assertFalse($opens());

        // The owner has all of it, and makes a link that works.
        $new = $this->callAs($owner, 'POST', $page.'/invitation')->assertCreated();
        $this->choose($secretOf($new), 'longer-than-eleven')->assertOk();
        self::assertSame(1, AdvisorInvitation::query()->whereNotNull('accepted_at')->count());
    }

    /** What two engagements have in common is less than either of them opens. */
    #[Test]
    public function an_advisers_account_is_taken_over_by_nobody_who_lacks_what_one_engagement_opens(): void
    {
        $adviser = $this->adviserFromOutside();
        $this->engage($adviser, $this->cedar, ['opens_accounting' => true]);
        $this->engage($adviser, $this->harbour);
        self::assertSame([Permissions::LEGAL_VIEW], $adviser->fresh()->permissionKeys());

        $administrator = $this->person([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS, Permissions::LEGAL_VIEW]);
        $was = $adviser->fresh()->password;
        $this->callAs($administrator, 'PUT', '/api/v1/admin/users/'.$adviser->id.'/password', ['password' => 'longer-than-eleven'])
            ->assertForbidden()
            ->assertJsonPath('error', 'outside_account');
        self::assertSame($was, $adviser->fresh()->password);

        self::assertContains(PrivilegedAccount::MORE_THAN_YOU, app(PrivilegedAccount::class)->because($adviser->fresh(), $administrator->fresh()));
    }

    /**
     * That a business takes advice, from whom, and what licence it was shown, is known to whoever
     * asked them in and to whoever works on an entity they are engaged for.
     */
    #[Test]
    public function an_adviser_is_known_to_whoever_engaged_them_and_to_nobody_else(): void
    {
        $manager = $this->person(self::RUNS_THE_ADVISERS);
        $colleague = $this->person([...self::RUNS_THE_ADVISERS, Permissions::REPORTS_EXPORT]);
        $elsewhere = $this->person(self::RUNS_THE_ADVISERS, $this->harbour, $this->harbourBooks);
        $owner = $this->userWith([], [], true);

        $id = (int) $this->callAs($manager, 'POST', self::ADVISERS, ['name' => 'Brook Auditor', 'username' => 'brook.auditor', 'role' => Roles::EXTERNAL_AUDITOR])->assertCreated()->json('data.id');
        $adviser = User::query()->findOrFail($id);
        $licence = $this->licensed($adviser, 'audit');
        $page = self::ADVISERS.'/'.$id;
        $listed = fn (User $reader): array => $this->callAs($reader, 'GET', self::ADVISERS)->assertOk()->json('data.*.id');

        // Invited and not engaged yet: known to whoever invited them, and to the owner.
        self::assertSame([[$id], [], [], [$id]], array_map($listed, [$manager, $colleague, $elsewhere, $owner]));

        $this->engage($adviser, $this->cedar);
        self::assertSame([[$id], [$id], [], [$id]], array_map($listed, [$manager, $colleague, $elsewhere, $owner]));
        $this->callAs($colleague, 'GET', $page)->assertOk()->assertJsonPath('data.standings.0.number', $licence->number);

        foreach ([
            ['GET', $page, []],
            ['POST', $page.'/invitation', []],
            ['POST', $page.'/invitation/withdrawal', []],
            ['POST', $page.'/credentials', ['discipline' => 'audit', 'body' => 'x', 'number' => 'x', 'jurisdiction_id' => $licence->jurisdiction_id, 'valid_from' => '2026-01-01', 'attested_on' => 'x']],
            ['POST', $page.'/credentials/'.$licence->id.'/withdrawal', ['reason' => 'It lapsed']],
        ] as [$method, $address, $body]) {
            $this->callAs($elsewhere, $method, $address, $body)->assertNotFound()->assertDontSee('Brook')->assertDontSee($licence->number);
        }

        self::assertNull($licence->fresh()?->withdrawn_at);
        self::assertSame(1, AdvisorInvitation::query()->whereNull('withdrawn_at')->count());

        // Engaged there as well, they are known there, and still not that they work here.
        $this->engage($adviser, $this->harbour, ['purpose' => 'To audit one year']);
        $there = $this->callAs($elsewhere, 'GET', $page)->assertOk();
        self::assertSame([(int) $this->harbour->id], $there->json('data.engagements.*.entity.id'));
        $there->assertDontSee('Cedarline');
    }

    // ── What is agreed to ─────────────────────────────────────────────────────────────

    #[Test]
    public function nobody_opens_to_an_adviser_more_than_they_hold(): void
    {
        $adviser = $this->adviserFromOutside();
        $manager = $this->person(self::RUNS_THE_ADVISERS);

        $refused = $this->callAs($manager, 'POST', $this->engagementsUrl(), $this->terms($adviser, ['opens' => array_keys(Engagement::CATEGORIES), 'copies' => true]))->assertUnprocessable();
        self::assertEqualsCanonicalizing(
            [...array_map(static fn (string $part): string => 'more_than_you_hold:'.$part, array_keys(Engagement::CATEGORIES)), 'more_than_you_hold:copies'],
            $refused->json('problems'),
        );

        // Some pages show what not everybody here may see.
        $this->callAs($manager, 'POST', $this->engagementsUrl(), $this->terms($adviser, ['areas' => ['obligations', 'tax']]))->assertUnprocessable()
            ->assertJsonPath('problems', ['more_than_you_hold:areas']);

        // And the form is told, so that it offers none of them.
        self::assertEqualsCanonicalizing(
            ['tax', 'corporate', 'copies', ...array_keys(Engagement::CATEGORIES)],
            $this->callAs($manager, 'GET', $this->engagementsUrl())->assertOk()->json('meta.beyond_you'),
        );

        // Whoever does not reach the business cannot let anybody into it.
        $elsewhere = $this->person(self::RUNS_THE_ADVISERS, $this->harbour, $this->harbourBooks);
        $this->callAs($elsewhere, 'POST', $this->engagementsUrl(), $this->terms($adviser))->assertNotFound();
        self::assertSame(0, UserLegalEntityAccess::query()->where('user_id', $adviser->id)->count());

        $this->callAs($manager, 'POST', $this->engagementsUrl(), $this->terms($adviser))->assertCreated()->assertJsonPath('data.state', Engagement::STANDING);
        self::assertSame([Permissions::LEGAL_VIEW], $adviser->fresh()->permissionKeys());
    }

    #[Test]
    public function whoever_asks_for_an_engagement_does_not_decide_on_it_where_two_people_are_wanted(): void
    {
        $adviser = $this->adviserFromOutside();
        $first = $this->person(self::RUNS_THE_ADVISERS);
        $second = $this->person([...self::RUNS_THE_ADVISERS, Permissions::REPORTS_EXPORT]);
        AppSetting::set(ApprovalOperation::SECOND_PERSON_SETTING, [ApprovalOperation::ADVISER_ENGAGE], 'legal');

        $asked = $this->callAs($first, 'POST', $this->engagementsUrl(), $this->terms($adviser))->assertCreated()
            ->assertJsonPath('data', null)
            ->assertJsonPath('meta.waits_for_approval', true);
        $approval = Approval::query()->withoutGlobalScopes()->findOrFail($asked->json('meta.approval_id'));
        $decide = fn (User $by): TestResponse => $this->callAs($by, 'POST', '/api/v1/legal/approvals/'.$approval->id.'/approval', ['seen_digest' => $approval->payload_digest]);

        $this->callAs($first, 'GET', $this->engagementsUrl())->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.waiting.0.approval_id', (int) $approval->id)
            ->assertJsonPath('meta.waiting.0.asked_by', $first->name);
        $decide($first)->assertUnprocessable()->assertJsonPath('problems', ['needs_a_second_person']);
        $this->callAs($adviser, 'GET', $this->documentsUrl())->assertNotFound();

        $decide($second)->assertOk();
        $given = UserLegalEntityAccess::query()->where('user_id', $adviser->id)->sole();
        self::assertSame([(int) $first->id, (int) $approval->id], [(int) $given->granted_by, (int) $given->approval_id]);
        $this->callAs($adviser, 'GET', $this->documentsUrl())->assertOk();

        // Where the business did not ask for two, one is enough.
        AppSetting::set(ApprovalOperation::SECOND_PERSON_SETTING, [], 'legal');
        $another = $this->adviserFromOutside('external_lawyer', 'Reed Lawyer');
        $this->callAs($first, 'POST', $this->engagementsUrl(), $this->terms($another, ['discipline' => 'law']))->assertCreated()
            ->assertJsonPath('meta.waits_for_approval', false)
            ->assertJsonPath('data.state', Engagement::STANDING);
    }

    /** What an account opens is weighed when it is recovered, so nobody asks for more then and nobody says yes to it. */
    #[Test]
    public function an_adviser_who_is_being_let_back_in_is_engaged_once_that_is_over(): void
    {
        $adviser = $this->adviserFromOutside();
        $first = $this->person(self::RUNS_THE_ADVISERS);
        $second = $this->person([...self::RUNS_THE_ADVISERS, Permissions::REPORTS_EXPORT]);
        AppSetting::set(ApprovalOperation::SECOND_PERSON_SETTING, [ApprovalOperation::ADVISER_ENGAGE], 'legal');
        $ask = fn (): TestResponse => $this->callAs($first, 'POST', $this->engagementsUrl(), $this->terms($adviser));

        $adviser->forceFill(['recovering_since' => now()])->save();
        $ask()->assertUnprocessable()->assertJsonPath('problems', ['is_being_let_back_in'])
            ->assertJsonPath('details.0.ar', __('legal_advisers.problems.is_being_let_back_in', locale: 'ar'));

        $adviser->forceFill(['recovering_since' => null])->save();
        $approval = Approval::query()->withoutGlobalScopes()->findOrFail($ask()->assertCreated()->json('meta.approval_id'));
        $decide = fn (): TestResponse => $this->callAs($second, 'POST', '/api/v1/legal/approvals/'.$approval->id.'/approval', ['seen_digest' => $approval->payload_digest]);

        // The recovery was opened after somebody had asked.
        $adviser->forceFill(['recovering_since' => now()])->save();
        $decide()->assertUnprocessable()->assertJsonPath('problems', ['is_being_let_back_in']);
        self::assertSame(0, UserLegalEntityAccess::query()->where('user_id', $adviser->id)->count());

        $adviser->forceFill(['recovering_since' => null])->save();
        $decide()->assertOk();
        self::assertSame(1, UserLegalEntityAccess::query()->where('user_id', $adviser->id)->count());
    }

    // ── What it opens, and where it ends ──────────────────────────────────────────────

    /** @return iterable<string, array{bool, string}> whether somebody ends it, and what the adviser is told */
    public static function endings(): iterable
    {
        yield 'its last day has passed' => [false, 'engagement_ended'];
        yield 'somebody took it back' => [true, 'engagement_revoked'];
    }

    #[Test]
    #[DataProvider('endings')]
    public function an_engagement_that_ends_closes_an_open_session_a_finished_file_and_a_notice_on_its_way(bool $byHand, string $told): void
    {
        $manager = $this->person(self::RUNS_THE_ADVISERS);
        $adviser = $this->adviserFromOutside();
        $engagement = $this->engage($adviser, $this->cedar, [
            'areas' => Engagement::AREAS, 'may_take_copies' => true, 'granted_by' => $manager->id, 'expires_at' => now()->addHour(),
        ]);
        $this->dutyOf($this->cedar);
        $this->assign($engagement, AdviserAssignment::REGISTER, 'report:registers');
        $session = $adviser->createToken('Phone', ['*'])->plainTextToken;

        $file = (string) $this->onTheirPhone($session, 'POST', '/api/v1/legal/entities/'.$this->cedar->id.'/compliance-reports/exports', ['dataset' => 'registers', 'format' => 'csv'])
            ->assertCreated()
            ->json('data.download_url');
        $notice = Notification::query()->create([
            'user_id' => $adviser->id, 'legal_entity_id' => $this->cedar->id, 'type' => NotificationTypes::LEGAL_ADVISER_REQUEST,
            'title' => 'An answer is waiting', 'title_ar' => 'وصلك رد', 'dedupe_key' => 'fixture-answer',
        ]);
        $open = ['/api/v1/legal/obligations?legal_entity_id='.$this->cedar->id, $this->documentsUrl(), $file];

        foreach ($open as $page) {
            $this->onTheirPhone($session, 'GET', $page)->assertOk();
        }
        self::assertNotSame(DeliveryAttempt::NOT_PERMITTED, $this->sent($notice));

        $byHand
            ? $this->callAs($manager, 'POST', $this->engagementsUrl().'/'.$engagement->id.'/end', ['reason' => 'The review is finished'])->assertOk()
            : $this->travel(2)->hours();

        foreach ($open as $page) {
            $answer = $this->onTheirPhone($session, 'GET', $page)->assertForbidden()->assertJsonPath('error', $told);
            self::assertNotSame($answer->json('message'), $answer->json('message_ar'));
        }
        self::assertSame(DeliveryAttempt::NOT_PERMITTED, $this->sent($notice));

        // The session itself is still theirs: it says by name what ended, and that nothing is open.
        $this->onTheirPhone($session, 'GET', '/api/v1/auth/me')->assertOk()
            ->assertJsonPath('user.permissions', [])
            ->assertJsonPath('user.engagements.0.entity.name', 'Cedarline Trading')
            ->assertJsonPath('user.engagements.0.state', Str::after($told, 'engagement_'))
            ->assertJsonPath('user.engagements.0.permissions', []);
    }

    #[Test]
    public function an_adviser_of_one_business_reaches_nothing_of_the_next(): void
    {
        $adviser = $this->adviserFromOutside();
        $engagement = $this->engage($adviser, $this->cedar, ['areas' => Engagement::AREAS, 'opens_owners' => true, 'granted_by' => $this->person(self::RUNS_THE_ADVISERS)->id]);
        $theirs = $this->file($this->licencePaper(), 'cedar.pdf', ['title' => 'Cedarline licence']);
        $this->assign($engagement, 'document', (int) $theirs['id']);
        $duty = $this->dutyOf($this->harbour);
        $paper = $this->paperOf($this->harbour, 'Harbour licence');
        $this->noteOf($this->harbour, 'Harbour asks about its lease');
        $b = (int) $this->harbour->id;

        foreach ([
            '/api/v1/legal/entities/'.$b, $this->documentsUrl($this->harbour), $this->documentsUrl($this->harbour).'/'.$paper->id,
            '/api/v1/legal/entities/'.$b.'/calendar', '/api/v1/legal/entities/'.$b.'/cases',
            '/api/v1/legal/obligations?legal_entity_id='.$b, '/api/v1/legal/obligations?entities='.$b, '/api/v1/legal/obligations/'.$duty->id,
            '/api/v1/legal/portal/entities/'.$b, '/api/v1/legal/portal/entities/'.$b.'/notes', '/api/v1/legal/portal/entities/'.$b.'/documents',
            // Under the address of their own business as well.
            $this->documentsUrl().'/'.$paper->id,
        ] as $address) {
            $this->callAs($adviser, 'GET', $address)->assertNotFound()->assertDontSee('Harbour');
        }

        // Word for word what a number nobody has answers.
        self::assertSame(
            $this->callAs($adviser, 'GET', '/api/v1/legal/entities/999999/documents')->assertNotFound()->getContent(),
            $this->callAs($adviser, 'GET', $this->documentsUrl($this->harbour))->getContent(),
        );

        foreach ([$this->cedar->id.','.$b, 'all', $b.','.$this->cedar->id] as $several) {
            $this->callAs($adviser, 'GET', '/api/v1/legal/obligations?entities='.$several)->assertForbidden()->assertJsonPath('error', 'one_entity_at_a_time');
        }

        foreach (['/api/v1/legal/control-tower', '/api/v1/legal/group-comparison', '/api/v1/dashboard'] as $combined) {
            $this->callAs($adviser, 'GET', $combined)->assertForbidden()->assertJsonPath('error', 'outside_engagement');
        }

        // A number written into the address or into what is sent opens nothing more.
        $honest = $this->callAs($adviser, 'GET', $this->documentsUrl())->assertOk()->json('data.*.id');
        self::assertSame([$theirs['id']], $honest);

        foreach (['company_id', 'companies', 'company_ids', 'legal_entity_id', 'entities'] as $name) {
            $forged = $this->callAs($adviser, 'GET', $this->documentsUrl().'?'.$name.'='.($name === 'legal_entity_id' || $name === 'entities' ? $b : $this->harbourBooks->id));
            $forged->assertDontSee('Harbour');
            self::assertSame([], array_diff($forged->json('data.*.id') ?? [], $honest), $name);
        }

        $this->callAs($adviser, 'POST', '/api/v1/legal/portal/entities/'.$this->cedar->id.'/requests', [
            'kind' => 'missing_data', 'title' => 'The lease of the warehouse', 'company_id' => $this->harbourBooks->id, 'legal_entity_id' => $b,
        ])->assertCreated();
        self::assertSame([(int) $this->cedar->id], LegalAdviceRequest::query()->withoutGlobalScopes()->pluck('legal_entity_id')->map(intval(...))->all());
    }

    #[Test]
    public function an_adviser_of_two_businesses_is_held_to_one_at_a_time(): void
    {
        $adviser = $this->adviserFromOutside();
        $first = $this->engage($adviser, $this->cedar, ['opens_owners' => true]);
        $second = $this->engage($adviser, $this->harbour);
        [$here, $there] = [$this->dutyOf($this->cedar), $this->dutyOf($this->harbour)];
        $this->assign($first, 'obligation', (int) $here->id);
        $this->assign($second, 'obligation', (int) $there->id);
        $this->assign($first, 'document', (int) $this->paperOf($this->cedar, 'Agreement with Cobble', DocumentCategory::CONTRACT)->id);
        $this->assign($second, 'document', (int) $this->paperOf($this->harbour, 'Agreement with Reed', DocumentCategory::CONTRACT)->id);

        // Two have what is asked for, and nothing says which.
        $this->callAs($adviser, 'GET', '/api/v1/legal/obligations')->assertUnprocessable()->assertJsonPath('error', 'which_engagement');

        foreach ([[$this->cedar, $here], [$this->harbour, $there]] as [$entity, $duty]) {
            $list = $this->callAs($adviser, 'GET', '/api/v1/legal/obligations?legal_entity_id='.$entity->id)->assertOk();
            self::assertSame([(int) $duty->id], $list->json('data.*.id'));
            $this->callAs($adviser, 'GET', '/api/v1/legal/obligations/'.$duty->id)->assertOk();
        }

        // What one of them opened to be read is not open in the other.
        self::assertSame('Agreement with Cobble', $this->callAs($adviser, 'GET', $this->documentsUrl())->assertOk()->json('data.0.title'));
        self::assertSame(DocumentDisclosure::MASK, $this->callAs($adviser, 'GET', $this->documentsUrl($this->harbour))->assertOk()->json('data.0.title'));
    }

    #[Test]
    public function each_part_is_opened_by_itself_and_what_stays_closed_says_so(): void
    {
        $contract = $this->file($this->contractPaper(), 'contract.pdf', ['title' => 'Agreement with Cobble', 'classification' => DocumentCategory::CONTRACT]);
        $advice = $this->file($this->licencePaper(), 'advice.pdf', ['title' => 'Advice on the dispute', 'classification' => DocumentCategory::COMMERCIAL_LICENCE]);
        $clerk = $this->clerk();
        [, $problems] = app(DocumentPrivilege::class)->mark(LegalDocument::query()->findOrFail($advice['id']), 'Written by counsel', null, $clerk);
        self::assertSame([], $problems);

        foreach (Engagement::CATEGORIES as $part => ['column' => $column, 'keys' => $keys]) {
            $adviser = $this->adviserFromOutside();
            $given = $this->engage($adviser, $this->cedar, ['areas' => Engagement::AREAS, 'may_take_copies' => true, $column => true]);
            // Given by name, and what the engagement leaves closed about them stays closed.
            $this->assign($given, 'document', (int) $contract['id']);
            $this->assign($given, 'document', (int) $advice['id']);
            $this->assign($given, AdviserAssignment::REGISTER, 'tax_position');
            // Beside its own, what the pages and the copies come with.
            $always = [Permissions::LEGAL_VIEW, Permissions::TAX_VIEW_REGISTRATIONS, Permissions::REPORTS_EXPORT, Permissions::TAX_EXPORT];
            self::assertEqualsCanonicalizing([...$always, ...$keys], $adviser->fresh()->permissionKeys(), $part);

            [$owners, $privileged, $accounts] = [$part === Engagement::OWNERS, $part === Engagement::PRIVILEGED, $part === Engagement::ACCOUNTING];
            $papers = collect($this->callAs($adviser, 'GET', $this->documentsUrl())->assertOk()->json('data'))->keyBy('id');
            self::assertSame($owners ? 'Agreement with Cobble' : DocumentDisclosure::MASK, $papers[$contract['id']]['title'], $part);
            self::assertSame(! $owners, $papers[$contract['id']]['masked'], $part);

            // A paper that is privileged is not said to be there.
            self::assertSame($privileged, $papers->has($advice['id']), $part);
            $this->callAs($adviser, 'GET', $this->documentsUrl().'/'.$advice['id'])->assertStatus($privileged ? 200 : 404);
            $this->callAs($adviser, 'GET', $this->copyOf((int) $advice['id']))->assertStatus($privileged ? 403 : 404);

            // A file can name people on any line of it.
            $copy = $this->callAs($adviser, 'GET', $this->copyOf((int) $contract['id']))->assertStatus($owners ? 200 : 403);

            if (! $owners) {
                $copy->assertJsonPath('problems', ['withheld:file'])->assertJsonStructure(['message', 'message_ar']);
            }

            self::assertSame($accounts ? [(int) $this->cedarBooks->id] : [], CompanyContext::givenTo($adviser->fresh()), $part);
            $this->callAs($adviser, 'GET', '/api/v1/legal/entities/'.$this->cedar->id.'/tax-position?from=2026-01-01&to=2026-03-31')->assertStatus($accounts ? 200 : 403);
        }

        // With all of it open the same file is theirs, unless copies were left out.
        $trusted = $this->adviserFromOutside();
        $engagement = $this->engage($trusted, $this->cedar, ['opens_owners' => true, 'opens_privileged' => true, 'may_take_copies' => true]);
        $this->assign($engagement, 'document', (int) $advice['id']);
        $this->callAs($trusted, 'GET', $this->copyOf((int) $advice['id']))->assertOk();
        self::assertSame((int) $engagement->id, AuditLog::query()->where('action', 'legal.document.downloaded')->where('user_id', $trusted->id)->sole()->context['engagement_id']);

        $engagement->update(['may_take_copies' => false]);
        $this->callAs($trusted, 'GET', $this->copyOf((int) $advice['id']))->assertForbidden()->assertJsonPath('error', 'no_copies');
    }

    /** The law of a place is theirs to read. What this business files on there, and whether that was ever taken, is not said with it. */
    #[Test]
    public function the_law_of_a_place_comes_without_what_this_business_files_on(): void
    {
        $adviser = $this->adviserFromOutside();
        $this->assign($this->engage($adviser, $this->cedar, ['areas' => ['rules']]), AdviserAssignment::REGISTER, 'law');
        $url = '/api/v1/legal/jurisdictions/'.self::aPlaceThatIsNowhere()->id.'/coverage';

        self::assertSame('none', $this->callAs($this->clerk(), 'GET', $url)->assertOk()->json('data.published.forms.code'));
        $theirs = $this->callAs($adviser, 'GET', $url)->assertOk();
        self::assertArrayHasKey('published', $theirs->json('data'));
        self::assertNull($theirs->json('data.published'));
    }

    // ── What is written down ──────────────────────────────────────────────────────────

    #[Test]
    public function an_adviser_reads_the_log_of_their_own_engagement_and_of_no_other(): void
    {
        $adviser = $this->adviserFromOutside();
        $other = $this->adviserFromOutside('external_lawyer', 'Reed Lawyer');
        $this->engage($adviser, $this->cedar);
        $this->engage($adviser, $this->harbour);
        $this->engage($other, $this->cedar);

        $this->callAs($adviser, 'GET', $this->documentsUrl())->assertOk();
        $this->callAs($other, 'GET', $this->documentsUrl())->assertOk();
        $this->callAs($adviser, 'GET', '/api/v1/legal/obligations?legal_entity_id='.$this->harbour->id)->assertOk();
        // A page their engagement does not open is on the log with why it was refused.
        $this->callAs($adviser, 'GET', '/api/v1/legal/entities/'.$this->cedar->id.'/cases')->assertForbidden();

        $log = fn (User $reader, LegalEntity $entity, string $more = ''): TestResponse => $this
            ->callAs($reader, 'GET', '/api/v1/legal/portal/entities/'.$entity->id.'/activity'.$more);

        $mine = $log($adviser, $this->cedar)->assertOk()->assertJsonPath('meta.total', 2);
        self::assertSame(['advisor.refused', 'advisor.read'], $mine->json('data.*.action'));
        self::assertSame(['outside_engagement', null], $mine->json('data.*.why'));
        self::assertSame([$adviser->name], array_values(array_unique($mine->json('data.*.by'))));
        self::assertSame('documents', $mine->json('data.1.area'));
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $mine->json('data.1.area_label.name_ar'));

        self::assertSame(['obligations'], $log($adviser, $this->harbour)->assertOk()->json('data.*.area'));
        $log($other, $this->harbour)->assertNotFound();

        foreach (['company_id='.$this->harbourBooks->id, 'legal_entity_id='.$this->harbour->id, 'user_id='.$other->id] as $forged) {
            self::assertSame($mine->json('data'), $log($adviser, $this->cedar, '?'.$forged)->assertOk()->json('data'), $forged);
        }
    }

    #[Test]
    public function what_lets_somebody_in_or_turns_them_away_is_watched(): void
    {
        $watched = (new ReflectionClassConstant(AuditLogger::class, 'SECURITY_ACTIONS'))->getValue();

        foreach ([
            'advisor.invited', 'advisor.account_opened', 'advisor.engagement_requested', 'advisor.engaged', 'advisor.engagement_ended', 'advisor.refused',
            'dataroom.released', 'dataroom.link_issued', 'dataroom.link_revoked', 'dataroom.entered', 'dataroom.document_viewed', 'dataroom.document_downloaded', 'dataroom.access_refused',
        ] as $act) {
            self::assertContains($act, $watched);
        }
    }

    // ── Shorthand ─────────────────────────────────────────────────────────────────────

    /** Somebody with no session at all. */
    private function asNobody(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders();
    }

    private function look(string $secret): TestResponse
    {
        return $this->asNobody()->postJson('/api/v1/auth/invitation/look', ['token' => $secret]);
    }

    private function choose(string $secret, string $password): TestResponse
    {
        return $this->asNobody()->postJson('/api/v1/auth/invitation', ['token' => $secret, 'password' => $password, 'password_confirmation' => $password]);
    }

    /**
     * One session, opened once and used until the end of the test.
     *
     * @param  array<string, mixed>  $body
     */
    private function onTheirPhone(string $session, string $method, string $uri, array $body = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$session)->json($method, $uri, $body);
    }

    private function engagementsUrl(): string
    {
        return '/api/v1/legal/entities/'.$this->cedar->id.'/engagements';
    }

    private function copyOf(int $document): string
    {
        return '/api/v1/legal/portal/entities/'.$this->cedar->id.'/documents/'.$document.'/download';
    }

    /**
     * @param  array<string, mixed>  $given
     * @return array<string, mixed>
     */
    private function terms(User $adviser, array $given = []): array
    {
        $today = now()->setTimezone('Asia/Kuwait');

        return $given + [
            'signs_in_as' => $adviser->signInIdentifier(),
            'discipline' => 'accounting',
            'purpose' => 'To review the filings of one year',
            'from' => $today->toDateString(),
            'until' => $today->addMonth()->toDateString(),
            'areas' => ['obligations', 'filings', 'documents'],
        ];
    }

    private function paperOf(LegalEntity $entity, string $title, string $kind = DocumentCategory::COMMERCIAL_LICENCE): LegalDocument
    {
        return LegalDocument::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $entity->id, 'classification' => $kind, 'title' => $title, 'title_ar' => $title, 'state' => LegalDocument::ACTIVE,
        ]);
    }

    private function noteOf(LegalEntity $entity, string $body): void
    {
        $colleague = $this->adviserFromOutside('external_lawyer', 'Reed Lawyer');
        LegalAdviceNote::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $entity->id, 'engagement_id' => $this->engage($colleague, $entity)->id, 'written_by' => $colleague->id, 'body' => $body,
        ]);
    }

    /** What became of it when the queue came to it just now. */
    private function sent(Notification $notice): string
    {
        app()->call([new SendNoticeByChannel((int) $notice->id, Channels::EMAIL), 'handle']);

        return (string) NotificationDelivery::query()->where('notification_id', $notice->id)->orderByDesc('id')->firstOrFail()->outcome;
    }
}
