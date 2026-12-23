<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Access\Recovery\RecoveryDoor;
use App\Domain\Access\Roles;
use App\Domain\Access\TwoFactor;
use App\Domain\Access\Vouching;
use App\Domain\Legal\Advisers\AdviceSubject;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Platform\IntegrationProvider;
use App\Models\AccountRecovery;
use App\Models\AdvisorAccountEvent;
use App\Models\AuditLog;
use App\Models\FederatedIdentity;
use App\Models\LegalAdviceReview;
use App\Models\LegalRuleVersion;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\PreparesFilings;
use Tests\Support\RecoversAccounts;
use Tests\TestCase;

/**
 * An adviser's name goes under something once a second colleague says that the account is theirs.
 *
 * It is nobody who had a way into the account, and for a signature nobody who asks for it. It is asked
 * for again after anybody else has done something to the account.
 */
final class AdviserVouchingTest extends TestCase
{
    use EngagesAnAdviser;
    use PreparesFilings;
    use RecoversAccounts;
    use RefreshDatabase;

    private const HOW = 'I rang their office and asked them myself.';

    private const MIGRATION = 'migrations/2027_04_15_093000_a_colleague_says_that_an_account_is_the_advisers_own.php';

    /** Who made the link the adviser opened their account with. */
    private User $inviter;

    /** Who had nothing to do with it. */
    private User $second;

    private User $boss;

    private User $adviser;

    private UserLegalEntityAccess $engagement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        $this->entity->forceFill(['country_code' => 'ZZ'])->save();
        $this->boss = $this->userWith([], [], true);
        $this->inviter = $this->runsTheAdvisers();
        $this->second = $this->runsTheAdvisers();
        $this->adviser = $this->openedBy($this->inviter, 'fern.adviser');
        $this->engagement = $this->engage($this->adviser, $this->entity, ['areas' => ['obligations', 'rules'], 'granted_by' => $this->inviter->id]);
        $this->licensed($this->adviser);
    }

    // ── What a signature waits for ────────────────────────────────────────────────────

    #[Test]
    public function a_signature_is_asked_for_and_taken_once_a_second_colleague_says_whose_account_it_is(): void
    {
        $version = (int) $this->draftOfARule()->id;

        self::assertSame(['nobody_vouches'], $this->refusedAsking($version, $this->inviter));
        self::assertSame(['nobody_vouches'], $this->callAs($this->inviter, 'GET', $this->desk())->assertOk()->json('meta.cannot_sign.*.key'));
        self::assertSame(['your_account_is_not_vouched_for'], $this->callAs($this->adviser, 'GET', $this->portal())->assertOk()->json('data.cannot_sign.*.key'));
        // Their view of a duty is no signature, and is asked for as ever.
        $this->asks($this->inviter, (int) $this->duty->id, AdviceSubject::OBLIGATION)->assertCreated();

        $this->vouches($this->second, 'By phone')->assertUnprocessable()->assertJsonValidationErrors('how');
        $this->vouches($this->second)->assertCreated()->assertJsonPath('data.given.0.how', self::HOW);
        self::assertSame(['you_vouch_already'], $this->vouches($this->second)->assertUnprocessable()->json('problems'));

        $page = $this->pageOf($this->inviter);
        self::assertSame([$this->second->name, now()->toIso8601String(), null], [$page['vouching']['given'][0]['by'], $page['vouching']['given'][0]['at'], $page['vouching']['ended']]);
        self::assertSame([true, ['accounting']], [$page['vouched'], $page['may_sign_in']]);
        $entry = AuditLog::query()->where('action', Vouching::GIVEN)->sole();
        self::assertSame([(int) $this->second->id, (string) $this->adviser->id], [(int) $entry->user_id, $entry->subject_id]);
        self::assertStringNotContainsString('rang their office', (string) json_encode($entry->toArray()));

        // The word of whoever asks is no second person's.
        self::assertSame(['only_who_asks_vouches'], $this->refusedAsking($version, $this->second));
        self::assertSame(['only_who_asks_vouches'], $this->callAs($this->second, 'GET', $this->desk())->assertOk()->json('meta.cannot_sign.*.key'));
        self::assertSame([], $this->callAs($this->inviter, 'GET', $this->desk())->assertOk()->json('meta.cannot_sign'));
        self::assertSame([], $this->callAs($this->adviser, 'GET', $this->portal())->assertOk()->json('data.cannot_sign'));

        $review = (int) $this->asks($this->inviter, $version)->assertCreated()->json('data.id');
        self::assertSame([], $this->callAs($this->adviser, 'GET', $this->portal('/reviews/'.$review))->assertOk()->json('meta.cannot_sign'));
        $this->signs($review)->assertOk()
            ->assertJsonPath('data.vouched.by', $this->second->name)
            ->assertJsonPath('data.signed_before_vouching', null);

        $word = AdvisorAccountEvent::query()->where('kind', AdvisorAccountEvent::VOUCHED)->sole();
        self::assertSame((int) $word->id, (int) $this->kept($review)->vouching_id);
        self::assertSame(['by' => $this->second->name, 'at' => $word->done_at->toIso8601String()], $this->asTheBusinessReadsIt($review)['vouched']);

        // What was signed on it stays signed on it.
        $this->takesBack($this->inviter)->assertOk();
        self::assertSame($this->second->name, $this->asTheBusinessReadsIt($review)['vouched']['by']);
    }

    #[Test]
    public function a_question_that_was_open_is_not_signed_after_the_word_was_taken_back(): void
    {
        $this->vouches($this->second)->assertCreated();
        $review = (int) $this->asks($this->inviter, (int) $this->draftOfARule()->id)->assertCreated()->json('data.id');
        $this->takesBack($this->second)->assertOk()->assertJsonPath('data.ended.why', 'They told me that a partner reads it too.');
        self::assertSame(['no_vouching_stands'], $this->takesBack($this->second)->assertUnprocessable()->json('problems'));

        self::assertSame(['your_account_is_not_vouched_for'], $this->callAs($this->adviser, 'GET', $this->portal('/reviews/'.$review))->assertOk()->json('meta.cannot_sign.*.key'));
        self::assertSame(['your_account_is_not_vouched_for'], $this->signs($review)->assertUnprocessable()->json('problems'));
        self::assertSame([LegalAdviceReview::OPEN, null, null], [$this->kept($review)->state, $this->kept($review)->signed_as, $this->kept($review)->vouching_id]);

        // Whoever asked says it now, which is still nobody else.
        $asked = $this->runsTheAdvisers();
        $this->kept($review)->update(['asked_by' => $asked->id]);
        $this->vouches($asked)->assertCreated();
        self::assertSame(['your_account_is_not_vouched_for'], $this->signs($review)->assertUnprocessable()->json('problems'));

        // Without a signature it is answered as before.
        $seen = $this->seenOf($review);
        $this->callAs($this->adviser, 'POST', $this->portal('/reviews/'.$review.'/verdict'), ['verdict' => 'queried', 'remarks' => 'Which year is meant?', 'seen' => $seen])->assertOk()
            ->assertJsonPath('data.vouched', null)->assertJsonPath('data.signed_before_vouching', null);
    }

    // ── Who can say it ────────────────────────────────────────────────────────────────

    #[Test]
    public function nobody_who_had_a_way_into_the_account_says_whose_it_is(): void
    {
        self::assertSame(['you_let_them_in'], $this->refusedVouching($this->inviter));
        self::assertSame(['you_let_them_in'], $this->callAs($this->inviter, 'GET', $this->address())->assertOk()->json('meta.cannot_vouch.*.key'));
        self::assertSame([], $this->callAs($this->second, 'GET', $this->address())->assertOk()->json('meta.cannot_vouch'));

        // Somebody the first of them could sign in as is not a second person.
        $this->second->forceFill(['created_by' => $this->inviter->id])->save();
        self::assertSame(['same_as_who_let_them_in'], $this->refusedVouching($this->second));
        $this->second->forceFill(['created_by' => null])->save();

        // An owner gives the account a password. From then on they had the way in, and whoever made the link has it no more.
        $this->callAs($this->boss, 'PUT', '/api/v1/admin/users/'.$this->adviser->id.'/password', ['password' => 'Said-on-the-telephone-1!'])->assertOk();
        self::assertSame(['password_was_given_here'], $this->refusedVouching($this->inviter));
        $this->choosesTheirOwn('Said-on-the-telephone-1!');
        self::assertSame(['you_let_them_in'], $this->refusedVouching($this->boss));
        $this->vouches($this->inviter)->assertCreated();
    }

    /** A linked account opens this one without the password, so whoever confirms it asks about that too. */
    #[Test]
    public function another_account_that_opens_this_one_is_named_to_whoever_confirms_it(): void
    {
        self::assertSame([], $this->pageOf($this->second)['vouching']['linked']);
        FederatedIdentity::query()->create([
            'user_id' => $this->adviser->id, 'provider' => IntegrationProvider::GOOGLE_SIGN_IN, 'subject' => 'made-up-subject',
            'email_at_link' => 'somebody@example.test', 'linked_by' => $this->adviser->id, 'linked_at' => now(),
        ]);

        $linked = $this->callAs($this->second, 'GET', $this->address())->assertOk()->assertDontSee('somebody@example.test')->json('data.vouching.linked');
        self::assertSame([__('legal_advisers.opens_through.google_sign_in', locale: 'en')], array_column($linked, 'text'));
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $linked[0]['text_ar']);

        foreach (IntegrationProvider::SIGN_IN_PROVIDERS as $provider) {
            self::assertTrue(trans()->has('legal_advisers.opens_through.'.$provider, 'ar', false), $provider);
        }
    }

    #[Test]
    public function an_account_nobody_can_speak_of_yet_is_named_with_the_reason(): void
    {
        $manager = $this->runsTheAdvisers();
        $unopened = User::query()->findOrFail($this->invited($manager, 'moss.adviser')->json('data.id'));
        $this->engage($unopened, $this->entity);
        self::assertSame(['account_not_opened'], $this->refusedVouching($this->second, $unopened));

        $this->adviser->forceFill(['recovering_since' => now()])->save();
        self::assertSame(['account_is_being_recovered'], $this->refusedVouching($this->second));
        $this->adviser->forceFill(['recovering_since' => null, 'is_active' => false])->save();
        self::assertSame(['not_an_adviser'], $this->refusedVouching($this->second));
        $this->adviser->forceFill(['is_active' => true])->save();

        // It is for those who run the advisers, with their password typed again, about one they can see.
        $this->callAs($this->second, 'POST', $this->address('/vouching'), ['how' => self::HOW], freshPassword: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        $this->callAs($this->colleague(), 'POST', $this->address('/vouching'), ['how' => self::HOW])->assertForbidden();
        $elsewhere = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ADVISORS]);
        $this->callAs($elsewhere, 'POST', $this->address('/vouching'), ['how' => self::HOW])->assertNotFound();
        $this->callAs($elsewhere, 'POST', $this->address('/vouching/withdrawal'), ['reason' => 'It is not theirs.'])->assertNotFound();
        self::assertSame(0, AdvisorAccountEvent::query()->where('kind', AdvisorAccountEvent::VOUCHED)->count());
    }

    // ── What ends it ──────────────────────────────────────────────────────────────────

    /** @return iterable<string, array{0: string, 1: Closure(self): mixed}> what it is called, and somebody doing it */
    public static function whatSomebodyElseDoes(): iterable
    {
        $changes = static fn (array $to): Closure => static fn (self $here): TestResponse => $here
            ->callAs($here->boss, 'PATCH', '/api/v1/admin/users/'.$here->adviser->id, $to)->assertOk();

        yield 'a password an owner gives' => [AdvisorAccountEvent::PASSWORD, static fn (self $here): TestResponse => $here
            ->callAs($here->boss, 'PUT', '/api/v1/admin/users/'.$here->adviser->id.'/password', ['password' => 'Said-on-the-telephone-1!'])->assertOk()];
        yield 'an account that was closed and brought back' => [AdvisorAccountEvent::PASSWORD, static function (self $here): void {
            $here->callAs($here->boss, 'DELETE', '/api/v1/admin/users/'.$here->adviser->id)->assertSuccessful();
            $here->callAs($here->boss, 'POST', '/api/v1/admin/users/'.$here->adviser->id.'/restore')->assertOk();
        }];
        yield 'a password typed on the server' => [AdvisorAccountEvent::PASSWORD, static fn (self $here): mixed => $here
            ->artisan('premier:reset-password', ['--email' => 'fern.adviser'])
            ->expectsQuestion('New password', 'Typed-on-the-server-1!')->expectsQuestion('Confirm password', 'Typed-on-the-server-1!')
            ->assertSuccessful()->run()];
        yield 'another address' => [AdvisorAccountEvent::ADDRESS, $changes(['email' => 'elsewhere@example.test'])];
        yield 'another name to sign in with' => [AdvisorAccountEvent::ADDRESS, $changes(['username' => 'somebody.else'])];
        yield 'another person\'s name' => [AdvisorAccountEvent::NAME, $changes(['name' => 'Somebody Else'])];
        yield 'a new link into the account' => [AdvisorAccountEvent::LINK, static fn (self $here): AccountRecovery => $here->aNewLink()];
    }

    #[Test]
    #[DataProvider('whatSomebodyElseDoes')]
    public function the_word_ends_with_what_somebody_else_does_to_the_account(string $what, Closure $done): void
    {
        $this->vouches($this->second)->assertCreated();
        $done($this);

        $page = $this->pageOf($this->second);
        self::assertSame([[], __('legal_advisers.vouching_ended.'.$what, locale: 'en'), false, []], [
            $page['vouching']['given'], $page['vouching']['ended']['text'], $page['vouched'], $page['may_sign_in'],
        ]);
        self::assertSame(['because' => $what], AuditLog::query()->where('action', Vouching::ENDED)->sole()->context);
        self::assertSame(['nobody_vouches'], $this->refusedAsking((int) $this->draftOfARule()->id, $this->inviter));
    }

    #[Test]
    public function whoever_made_a_later_link_had_a_way_in_as_well(): void
    {
        $recovery = $this->aNewLink();
        app(RecoveryDoor::class)->end($recovery, $this->adviser->refresh(), AccountRecovery::WITHDRAWN, $this->boss);

        // It was never used, so the password is the one from the first link, and two of them had read one.
        self::assertSame(['you_let_them_in'], $this->refusedVouching($this->inviter));
        self::assertSame(['you_let_them_in'], $this->refusedVouching($this->boss));

        // Once a password is chosen with one, the links before it are no way in any longer.
        $recovery = $this->aNewLink(AccountRecovery::SET);
        app(RecoveryDoor::class)->end($recovery, $this->adviser->refresh(), AccountRecovery::FINISHED, $this->adviser);
        self::assertSame(['you_let_them_in'], $this->refusedVouching($this->boss));
        $this->vouches($this->inviter)->assertCreated();
    }

    #[Test]
    public function what_the_adviser_does_themselves_ends_nothing(): void
    {
        $this->vouches($this->second)->assertCreated();

        $this->choosesTheirOwn('longer-than-eleven');
        $this->asNobody()->postJson('/api/v1/auth/login', ['email' => 'fern.adviser', 'password' => 'Nobody-else-knows-it-1!', 'device_name' => 'Phone'])->assertOk();
        $this->callAs($this->boss, 'PATCH', '/api/v1/admin/users/'.$this->adviser->id, ['locale' => 'ar'])->assertOk();

        self::assertCount(1, $this->pageOf($this->second)['vouching']['given']);
        self::assertSame(0, AuditLog::query()->where('action', Vouching::ENDED)->count());
    }

    // ── What there was before ─────────────────────────────────────────────────────────

    #[Test]
    public function accounts_there_are_say_who_let_them_in_and_earlier_signatures_that_they_are_earlier(): void
    {
        $this->vouches($this->second)->assertCreated();
        $review = (int) $this->asks($this->inviter, (int) $this->draftOfARule()->id)->assertCreated()->json('data.id');
        $this->signs($review)->assertOk();
        (require database_path(self::MIGRATION))->down();

        $byHand = $this->adviserFromOutside('external_lawyer', 'Birch Adviser');
        $wrote = static fn (string $action, User $about, User $by, string $on): AuditLog => AuditLog::query()->create([
            'user_id' => $by->id, 'actor_type' => 'user', 'action' => $action, 'subject_type' => User::class, 'subject_id' => (string) $about->id, 'created_at' => $on,
        ]);
        $wrote('admin.user_created', $byHand, $this->inviter, '2026-11-02 08:00:00');
        $wrote('admin.user_password_set', $byHand, $this->boss, '2026-11-20 08:00:00');
        $wrote('auth.password_reset_by_console', $byHand, $byHand, '2026-11-25 08:00:00');
        $wrote('admin.user_password_set', $this->colleague(), $this->boss, '2026-11-20 08:00:00');

        (require database_path(self::MIGRATION))->up();

        $lines = static fn (User $of): array => AdvisorAccountEvent::query()->where('user_id', $of->id)->orderBy('id')->get()
            ->map(static fn (AdvisorAccountEvent $line): array => [$line->kind, $line->done_by])->all();
        self::assertSame([[AdvisorAccountEvent::OPENED, (int) $this->inviter->id]], $lines($this->adviser));
        self::assertSame([[AdvisorAccountEvent::PASSWORD, (int) $this->inviter->id], [AdvisorAccountEvent::PASSWORD, (int) $this->boss->id], [AdvisorAccountEvent::PASSWORD, null]], $lines($byHand));
        self::assertSame([], $lines($this->colleague()));

        // Nobody's word is made up for them, and what was signed stays signed.
        self::assertSame(['nobody_vouches'], $this->refusedAsking((int) $this->draftOfARule()->id, $this->inviter));
        $read = $this->asTheBusinessReadsIt($review);
        self::assertSame([null, __('legal_advisers.note.signed_before_vouching', locale: 'en')], [$read['vouched'], $read['signed_before_vouching']['text']]);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $read['signed_before_vouching']['text_ar']);
        self::assertNotNull($read['signed_as']);
    }

    // ── The people ────────────────────────────────────────────────────────────────────

    private function runsTheAdvisers(): User
    {
        return $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ADVISORS, Permissions::FINANCE_VIEW_TAX], [(int) $this->company->id]);
    }

    private function invited(User $by, string $name): TestResponse
    {
        return $this->callAs($by, 'POST', '/api/v1/legal/advisors', ['name' => 'Fern Adviser', 'username' => $name, 'role' => Roles::EXTERNAL_ACCOUNTANT])->assertCreated();
    }

    private function openedBy(User $maker, string $name): User
    {
        $made = $this->invited($maker, $name);
        $this->asNobody()->postJson('/api/v1/auth/invitation', [
            'token' => Str::after((string) $made->json('data.link'), '#'), 'password' => 'longer-than-eleven', 'password_confirmation' => 'longer-than-eleven',
        ])->assertOk();

        return User::query()->findOrFail($made->json('data.id'));
    }

    private function asNobody(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders();
    }

    private function choosesTheirOwn(string $instead): void
    {
        $this->callAs($this->adviser->refresh(), 'PUT', '/api/v1/auth/password', [
            'current_password' => $instead, 'password' => 'Nobody-else-knows-it-1!', 'password_confirmation' => 'Nobody-else-knows-it-1!',
        ])->assertOk();
    }

    /** An owner lets the adviser back in, who lost the telephone with their second factor. */
    private function aNewLink(string $mode = AccountRecovery::CONFIRM): AccountRecovery
    {
        foreach ([$this->boss, $this->adviser] as $one) {
            $one->refresh()->forceFill(['two_factor_secret' => app(TwoFactor::class)->generateSecret(), 'two_factor_confirmed_at' => now()])->save();
        }

        $opened = $this->opened($this->boss->createToken('a browser')->plainTextToken, $this->adviser, ['password_mode' => $mode]);

        return AccountRecovery::query()->findOrFail($opened->json('data.id'));
    }

    // ── What they do ──────────────────────────────────────────────────────────────────

    private function address(string $rest = '', ?User $of = null): string
    {
        return '/api/v1/legal/advisors/'.($of ?? $this->adviser)->id.$rest;
    }

    private function vouches(User $by, string $how = self::HOW, ?User $for = null): TestResponse
    {
        return $this->callAs($by, 'POST', $this->address('/vouching', $for), ['how' => $how]);
    }

    /** @return list<string> */
    private function refusedVouching(User $by, ?User $for = null): array
    {
        return $this->vouches($by, for: $for)->assertUnprocessable()->json('problems');
    }

    private function takesBack(User $by): TestResponse
    {
        return $this->callAs($by, 'POST', $this->address('/vouching/withdrawal'), ['reason' => 'They told me that a partner reads it too.']);
    }

    /** @return array<string, mixed> the adviser's page, as a colleague reads it */
    private function pageOf(User $reader): array
    {
        return $this->callAs($reader, 'GET', $this->address())->assertOk()->json('data');
    }

    private function desk(string $rest = ''): string
    {
        return '/api/v1/legal/entities/'.$this->entity->id.'/engagements/'.$this->engagement->id.$rest;
    }

    private function portal(string $rest = ''): string
    {
        return '/api/v1/legal/portal/entities/'.$this->entity->id.$rest;
    }

    private function asks(User $by, int $id, string $kind = AdviceSubject::RULE_VERSION): TestResponse
    {
        return $this->callAs($by, 'POST', $this->desk('/reviews'), ['kind' => $kind, 'subject_id' => $id]);
    }

    /** @return list<string> */
    private function refusedAsking(int $id, User $by): array
    {
        return $this->asks($by, $id)->assertUnprocessable()->json('problems');
    }

    private function seenOf(int $review): string
    {
        return (string) $this->callAs($this->adviser, 'GET', $this->portal('/reviews/'.$review))->assertOk()->json('data.versions.now');
    }

    private function signs(int $review): TestResponse
    {
        $seen = $this->seenOf($review);

        return $this->callAs($this->adviser, 'POST', $this->portal('/reviews/'.$review.'/rule-signature'), ['seen' => $seen]);
    }

    private function kept(int $review): LegalAdviceReview
    {
        return LegalAdviceReview::query()->withoutLegalEntityScope()->findOrFail($review);
    }

    /** @return array<string, mixed> */
    private function asTheBusinessReadsIt(int $review): array
    {
        return collect($this->callAs($this->inviter, 'GET', $this->desk())->assertOk()->json('data.reviews'))->firstWhere('id', $review);
    }

    /** A version somebody reviewed and nobody put in force. */
    private function draftOfARule(): LegalRuleVersion
    {
        static $made = 0;

        return $this->approvedRule(
            $this->jurisdiction, RuleOutcome::RATE, ['rate' => '6', 'unit' => 'percent', 'tax' => TaxType::SALES],
            key: 'sales.vouched_'.++$made, packCode: 'FIX.sales', topic: 'sales_tax', activate: false, publish: false,
        );
    }
}
