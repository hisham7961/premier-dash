<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\AdviserInvitations;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\Roles;
use App\Domain\Access\TwoPeople;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * Where an act takes two people, two accounts are not enough: one of them must not be the other's to
 * sign in to.
 */
final class TwoPeopleTest extends TestCase
{
    use RefreshDatabase, SignsInAfresh;

    private const USERS = '/api/v1/admin/users';

    private const APPROVALS = '/api/v1/legal/approvals';

    /** Everybody here may record what a company decided, and may say yes to it. */
    private const WORKS = [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES];

    private const HANDED_OVER = 'Handed-Over-In-Person-1!';

    private const THEIR_OWN = 'Chosen-By-Themselves-2!';

    private Company $company;

    private User $owner;

    private User $administrator;

    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->owner = $this->userWith([], isOwner: true);
        $this->administrator = $this->userWith([...self::WORKS, Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS], [$this->company->id]);
        $this->colleague = $this->userWith(self::WORKS, [$this->company->id]);
    }

    #[Test]
    public function an_account_somebody_made_is_no_second_person_beside_them(): void
    {
        $made = $this->madeBy($this->administrator);

        $this->refuses($this->administrator, $made, TwoPeople::THEY_MADE_YOUR_ACCOUNT);
        $this->refuses($made, $this->administrator, TwoPeople::YOU_MADE_THEIR_ACCOUNT);

        // Choosing a password of their own changes nothing about who made it.
        $this->choosesTheirOwn($made);
        $this->refuses($this->administrator, $made, TwoPeople::THEY_MADE_YOUR_ACCOUNT);

        // To anybody else they are a colleague like the others, both ways round.
        $this->accepts($this->colleague, $made);
        $this->accepts($made, $this->colleague);
        $this->accepts($made, $this->owner);
    }

    #[Test]
    public function somebody_who_signs_in_with_a_password_they_were_given_is_no_second_person_for_who_gave_it(): void
    {
        $this->setsThePasswordOf($this->colleague, $this->administrator);

        $this->refuses($this->administrator, $this->colleague, TwoPeople::THEY_SET_YOUR_PASSWORD);
        $this->refuses($this->colleague, $this->administrator, TwoPeople::YOU_SET_THEIR_PASSWORD);

        $this->choosesTheirOwn($this->colleague);

        $this->accepts($this->administrator, $this->colleague);
        $this->accepts($this->colleague, $this->administrator);
    }

    #[Test]
    public function an_owner_who_asks_waits_until_the_other_has_a_password_of_their_own(): void
    {
        $made = $this->madeBy($this->owner);

        // What a colleague asks for goes on being an owner's to decide.
        $this->accepts($made, $this->owner);
        $this->refuses($this->owner, $made, TwoPeople::THEY_SET_YOUR_PASSWORD);

        $this->choosesTheirOwn($made);
        $this->accepts($this->owner, $made);
    }

    #[Test]
    public function an_act_that_one_person_may_decide_asks_for_nobody_else(): void
    {
        $made = $this->madeBy($this->administrator);

        self::assertFalse(ApprovalOperation::needsASecondPerson(ApprovalOperation::PLANNING_SCENARIO_APPROVE));
        $this->answer($made, $this->asked($this->administrator, ApprovalOperation::PLANNING_SCENARIO_APPROVE))->assertOk();

        // The same request, once the business asks for two people there.
        AppSetting::set(ApprovalOperation::SECOND_PERSON_SETTING, [ApprovalOperation::PLANNING_SCENARIO_APPROVE]);
        $this->answer($made, $this->asked($this->administrator, ApprovalOperation::PLANNING_SCENARIO_APPROVE))->assertUnprocessable()->assertJsonPath('problems', [TwoPeople::THEY_MADE_YOUR_ACCOUNT]);
    }

    #[Test]
    public function the_request_says_beforehand_why_it_is_not_theirs_and_can_still_be_turned_down(): void
    {
        $made = $this->madeBy($this->administrator);
        $request = $this->asked($this->administrator);
        $seen = collect($this->callAs($made, 'GET', self::APPROVALS)->assertOk()->json('data'))->firstWhere('id', $request->id);

        self::assertFalse($seen['may_decide']);
        self::assertSame(TwoPeople::THEY_MADE_YOUR_ACCOUNT, $seen['why_not_yours']['code']);
        self::assertStringContainsString('Somebody else has to decide it', $seen['why_not_yours']['en']);
        self::assertStringContainsString('شخص غيرك', $seen['why_not_yours']['ar']);

        // On the trail with whoever tried, as every refused yes is.
        $this->answer($made, $request)->assertUnprocessable();
        self::assertSame($made->id, AuditLog::query()->where('action', 'legal.approval.decision_refused')->sole()->user_id);

        // A no authorises nothing, so it is anybody's who may decide.
        $this->callAs($made, 'POST', self::APPROVALS."/{$request->id}/refusal", ['seen_digest' => $request->payload_digest, 'note' => 'The date is wrong'])->assertOk();
    }

    /** @return array<string, array{0: string, 1: 'the_other'|'themselves'|null}> which act, and who knows the password after it */
    public static function acts(): array
    {
        return [
            'made by hand' => ['made', 'the_other'],
            'set by somebody' => ['set', 'the_other'],
            'brought back' => ['restored', 'the_other'],
            'changed by themselves' => ['changed', 'themselves'],
            'reset at the keyboard of the server' => ['console', 'themselves'],
            'invited and not opened yet' => ['invited', null],
            'opened by the adviser' => ['accepted', 'themselves'],
        ];
    }

    #[Test]
    #[DataProvider('acts')]
    public function it_is_kept_who_knows_the_password_after_every_act_that_gives_one(string $act, ?string $whose): void
    {
        $by = $this->owner;

        $account = match ($act) {
            'made' => $this->madeBy($by),
            'set' => $this->setsThePasswordOf($this->colleague, $by),
            'restored' => $this->restored($this->colleague, $by),
            'changed' => $this->choosesTheirOwn($this->setsThePasswordOf($this->colleague, $by)),
            'console' => $this->resetAtTheConsole($this->setsThePasswordOf($this->colleague, $by)),
            'invited' => $this->invited($by)[0],
            'accepted' => app(AdviserInvitations::class)->accept($this->invited($by)[1], self::THEIR_OWN),
        };

        self::assertSame(match ($whose) {
            'the_other' => $by->id,
            'themselves' => $account->id,
            null => null,
        }, $account->fresh()->password_set_by);
        self::assertSame(in_array($act, ['made', 'invited', 'accepted'], true) ? $by->id : null, $account->fresh()->created_by);
    }

    #[Test]
    public function the_list_of_accounts_says_who_made_one_and_who_still_knows_its_password(): void
    {
        $made = $this->madeBy($this->administrator);
        $row = fn (): array => collect($this->callAs($this->owner, 'GET', self::USERS)->assertOk()->json('data'))->firstWhere('id', $made->id);

        self::assertSame([$this->administrator->name, $this->administrator->name], [$row()['made_by'], $row()['password_given_by']]);

        $this->choosesTheirOwn($made);
        self::assertSame([$this->administrator->name, null], [$row()['made_by'], $row()['password_given_by']]);
    }

    /**
     * An installation that is upgraded: the columns are new, and the trail goes back further than they do.
     */
    #[Test]
    public function an_account_from_before_is_filled_in_from_the_trail_and_left_empty_where_that_says_nothing(): void
    {
        $made = $this->madeBy($this->administrator);
        $chose = $this->choosesTheirOwn($this->madeBy($this->administrator));
        $given = $this->setsThePasswordOf($this->choosesTheirOwn($this->madeBy($this->administrator)), $this->owner);
        // One came back through a recovery and kept their password, one chose a new one in it.
        $kept = $this->madeBy($this->administrator);
        $new = $this->madeBy($this->administrator);

        foreach ([[$kept, false], [$new, true]] as [$account, $chosen]) {
            AuditLog::query()->create([
                'user_id' => $account->id, 'actor_type' => 'user', 'action' => 'auth.account_recovery_finished', 'subject_type' => User::class,
                'subject_id' => (string) $account->id, 'context' => ['they_chose_a_new_password' => $chosen],
            ]);
        }

        $migration = require database_path('migrations/2027_04_13_090000_who_made_an_account_and_who_knows_its_password.php');
        $before = DB::table('users')->orderBy('id')->get(['id', 'created_by', 'password_set_by'])->keyBy('id');
        $migration->down();
        $migration->up();
        $after = DB::table('users')->orderBy('id')->get(['id', 'created_by', 'password_set_by'])->keyBy('id');

        foreach ([[$made, $this->administrator->id], [$chose, $chose->id], [$given, $this->owner->id], [$kept, $this->administrator->id], [$new, $new->id]] as [$account, $knows]) {
            self::assertSame([$this->administrator->id, $knows], [$after[$account->id]->created_by, $after[$account->id]->password_set_by]);
        }

        // Nobody wrote down how these came to be, so nobody is refused anything for their sake.
        self::assertSame([null, null], [$after[$this->colleague->id]->created_by, $after[$this->colleague->id]->password_set_by]);
        self::assertEquals($before->except([$new->id]), $after->except([$new->id]));
    }

    // ── How an account comes to be, and to have the password it has ──────────────────────────────

    private function madeBy(User $by): User
    {
        static $number = 0;
        $number++;

        $id = $this->callAs($by, 'POST', self::USERS, [
            'name' => 'Example colleague '.$number,
            'username' => 'colleague-'.$number,
            'password' => self::HANDED_OVER,
            'role_id' => Role::query()->where('key', 'test_role')->value('id'),
            'company_ids' => [$this->company->id],
            'permission_overrides' => array_map(static fn (string $key): array => ['key' => $key, 'granted' => true], self::WORKS),
        ])->assertCreated()->json('data.id');

        return User::query()->findOrFail($id);
    }

    private function setsThePasswordOf(User $whose, User $by): User
    {
        $this->callAs($by, 'PUT', self::USERS."/{$whose->id}/password", ['password' => self::HANDED_OVER])->assertOk();

        return $whose;
    }

    private function choosesTheirOwn(User $person): User
    {
        $this->callAs($person->fresh(), 'PUT', '/api/v1/auth/password', [
            'current_password' => self::HANDED_OVER, 'password' => self::THEIR_OWN, 'password_confirmation' => self::THEIR_OWN,
        ])->assertOk();

        return $person;
    }

    private function restored(User $whose, User $by): User
    {
        $whose->delete();
        $this->callAs($by, 'POST', self::USERS."/{$whose->id}/restore")->assertOk();

        return $whose;
    }

    private function resetAtTheConsole(User $whose): User
    {
        $this->artisan('premier:reset-password', ['--email' => $whose->email])
            ->expectsQuestion('New password', self::THEIR_OWN)
            ->expectsQuestion('Confirm password', self::THEIR_OWN)
            ->assertSuccessful();

        return $whose;
    }

    /** @return array{0: User, 1: string} the adviser and the word that opens their account */
    private function invited(User $by): array
    {
        [$adviser, , $token] = app(AdviserInvitations::class)->invite($by, [
            'name' => 'Example adviser', 'username' => 'example-adviser', 'email' => null, 'role' => Roles::OUTSIDE[0], 'locale' => 'en',
        ]);

        return [$adviser, $token];
    }

    // ── Asking, and answering ────────────────────────────────────────────────────────────────────

    private function asked(User $by, string $operation = ApprovalOperation::GOVERNANCE_ACT_RECORD): Approval
    {
        app(CompanyContext::class)->resolve($by->fresh());
        [$row, $problems] = app(ApprovalGate::class)->request($operation, $by, ['decided_on' => '2026-11-01', 'body' => 'members', 'try' => Approval::query()->count()], companyId: $this->company->id);

        self::assertSame([], $problems);

        return $row;
    }

    private function answer(User $by, Approval $request): TestResponse
    {
        return $this->callAs($by->fresh(), 'POST', self::APPROVALS."/{$request->id}/approval", ['seen_digest' => $request->payload_digest, 'qualification' => 'Company secretary']);
    }

    private function refuses(User $asks, User $answers, string $why): void
    {
        $request = $this->asked($asks);

        $this->answer($answers, $request)->assertUnprocessable()->assertJsonPath('problems', [$why])->assertJsonPath('details.0.code', $why);
        self::assertTrue($request->refresh()->isPending());
    }

    private function accepts(User $asks, User $answers): void
    {
        $this->answer($answers, $this->asked($asks))->assertOk()->assertJsonPath('data.status', Approval::APPROVED);
    }
}
