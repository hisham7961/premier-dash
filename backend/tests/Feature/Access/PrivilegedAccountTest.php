<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Domain\Access\Recovery\PrivilegedAccount;
use App\Domain\Access\Recovery\RecoveryTerms;
use App\Domain\Access\Roles;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\AccountRecovery;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecoversAccounts;
use Tests\TestCase;

/**
 * Whose account one person may let somebody back into alone, and whose takes two.
 *
 * It rests on what a permission does. So the approvals are asked which ones decide for two people, and
 * an operation that is added later is asked about here without anybody naming it.
 */
final class PrivilegedAccountTest extends TestCase
{
    use RecoversAccounts;
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        $this->seedCompanies();
        $this->owner = $this->userWith([], isOwner: true);
    }

    /** @return list<string> */
    private function because(User $subject, ?User $by = null): array
    {
        return app(PrivilegedAccount::class)->because($subject->refresh(), $by ?? $this->owner);
    }

    private function holding(string ...$permissions): User
    {
        return $this->userWith(array_values($permissions));
    }

    #[Test]
    public function whoever_decides_an_operation_of_two_people_is_let_back_in_by_two(): void
    {
        $asked = 0;

        foreach (ApprovalOperation::catalogue() as $operation => $declared) {
            if (! ApprovalOperation::needsASecondPerson($operation)) {
                continue;
            }

            if ($declared['permission'] === null) {
                self::assertTrue(ApprovalOperation::isForTheOneNamed($operation), "{$operation} takes two people and says of nobody who the second one is");

                continue;
            }

            self::assertNotSame([], $this->because($this->holding($declared['permission'])), $operation);
            $asked++;
        }

        self::assertGreaterThan(10, $asked);

        foreach (Permissions::givenByAnOwnerOnly() as $permission) {
            self::assertNotSame([], $this->because($this->holding($permission)), $permission);
        }
    }

    #[Test]
    public function what_the_business_wants_two_people_for_counts_as_well(): void
    {
        $alone = array_filter(
            ApprovalOperation::catalogue(),
            fn (array $declared, string $operation): bool => ! ApprovalOperation::needsASecondPerson($operation)
                && $declared['permission'] !== null && $this->because($this->holding($declared['permission'])) === [],
            ARRAY_FILTER_USE_BOTH,
        );
        self::assertNotSame([], $alone);
        $operation = (string) array_key_first($alone);
        $subject = $this->holding($alone[$operation]['permission']);

        AppSetting::set(ApprovalOperation::SECOND_PERSON_SETTING, [$operation]);

        self::assertSame([PrivilegedAccount::APPROVES], $this->because($subject));
    }

    /** An owner is often the only one who may let people in, and lets in everybody who has a shipped role. */
    #[Test]
    public function nobody_with_a_role_as_it_is_shipped_takes_a_second_person_where_an_owner_opens(): void
    {
        $asked = [];

        foreach (Role::query()->whereIn('key', array_keys(Roles::catalogue()))->where('key', '!=', Roles::OWNER)->get() as $role) {
            $subject = $this->holding();
            $subject->forceFill(['role_id' => $role->id])->save();

            self::assertSame([], $this->because($subject), $role->key);
            $asked[] = $role->key;
        }

        self::assertEqualsCanonicalizing(array_values(array_diff(array_keys(Roles::catalogue()), [Roles::OWNER])), $asked);
    }

    /** Seeing how old the figures are is reading. Starting a job again is not. */
    #[Test]
    public function the_queues_open_to_whoever_administers_and_not_to_whoever_reads_the_state_of_the_sync(): void
    {
        self::assertFalse(Gate::forUser($this->holding(Permissions::ADMIN_VIEW_SYNC_HEALTH))->allows('viewHorizon'));
        self::assertTrue(Gate::forUser($this->holding(Permissions::ADMIN_MANAGE_SETTINGS))->allows('viewHorizon'));
        self::assertContains(Permissions::ADMIN_MANAGE_SETTINGS, Permissions::thatAdminister());
        self::assertNotContains(Permissions::ADMIN_VIEW_SYNC_HEALTH, Permissions::thatAdminister());
    }

    /** Whoever gave somebody their password has what the link asks for, and the person may not know yet that it changed. */
    #[Test]
    public function a_password_or_a_name_that_somebody_else_gave_lately_takes_a_second_person(): void
    {
        [$administrator, $token] = $this->somebody([...self::MAY_RECOVER, Permissions::ADMIN_MANAGE_USERS]);
        [$another] = $this->administrator();
        [$subject] = $this->somebody();
        self::assertSame([], $this->because($subject, $administrator));

        // The password, by whoever would open the recovery.
        $this->by($this->confirmed($token), 'PUT', "/admin/users/{$subject->id}/password", ['password' => 'Said-Out-Loud-4-You!'])->assertOk();
        self::assertSame([PrivilegedAccount::KNOWN, PrivilegedAccount::CHANGED], $this->because($subject, $administrator));
        self::assertSame([PrivilegedAccount::CHANGED], $this->because($subject, $another));
        self::assertSame([], $this->because($subject));

        $opened = $this->opened($token, $subject)->assertJsonPath('data.state.code', AccountRecovery::WAITING)->assertJsonMissingPath('meta.link');
        self::assertSame([PrivilegedAccount::KNOWN, PrivilegedAccount::CHANGED], array_column($opened->json('data.second_person_because'), 'code'));
        $this->by($this->confirmed($token), 'POST', "/admin/recoveries/{$opened->json('data.id')}/withdrawal")->assertOk();

        // Whoever set it knows it for as long as it stands, and nobody else has cause to ask after that.
        $this->travel(RecoveryTerms::CHANGED_DAYS)->days();
        self::assertSame([PrivilegedAccount::KNOWN], $this->because($subject, $administrator));
        self::assertSame([], $this->because($subject, $another));

        // The name, which is all they need to know to stop it.
        $this->by($this->confirmed($token), 'PATCH', "/admin/users/{$subject->id}", ['email' => 'somewhere.else@premier-dash.test'])->assertOk();
        self::assertSame([PrivilegedAccount::CHANGED], $this->because($subject, $another));
        self::assertSame([], $this->because($subject));

        // A password of their own is known to them alone, and a change of anything else is no change of these.
        $subject->refresh()->givePassword(Hash::make('Nobody-Else-Knows-7!'), $subject)->save();
        $this->travel(RecoveryTerms::CHANGED_DAYS)->days();
        $this->by($this->confirmed($token), 'PATCH', "/admin/users/{$subject->id}", ['timezone' => 'Asia/Dubai'])->assertOk();
        self::assertSame([], $this->because($subject, $administrator));
    }

    /** A recovery that is opened at the same moment waits for the change, and reads who made it once the account is let go. */
    #[Test]
    public function who_changed_an_account_is_on_the_trail_before_the_account_is_let_go(): void
    {
        [, $token] = $this->somebody(isOwner: true);
        $around = DB::transactionLevel();
        $written = [];
        AuditLog::created(static function (AuditLog $entry) use (&$written): void {
            $written[$entry->action] = DB::transactionLevel();
        });

        $id = $this->by($this->confirmed($token), 'POST', '/admin/users', [
            'name' => 'Reed Harbour', 'username' => 'reed.harbour', 'password' => 'Said-Out-Loud-4-You!',
            'role_id' => Role::query()->where('key', Roles::MANAGER)->value('id'), 'company_ids' => [],
        ])->assertCreated()->json('data.id');
        $this->by($this->confirmed($token), 'PUT', "/admin/users/{$id}/password", ['password' => 'Said-Once-More-4-You!'])->assertOk();
        $this->by($this->confirmed($token), 'PATCH', "/admin/users/{$id}", ['email' => 'reed.harbour@premier-dash.test'])->assertOk();
        $this->by($this->confirmed($token), 'DELETE', "/admin/users/{$id}")->assertSuccessful();
        $this->by($this->confirmed($token), 'POST', "/admin/users/{$id}/restore")->assertOk();

        foreach (['admin.user_created', 'admin.user_password_set', 'admin.user_updated', 'admin.user_restored'] as $act) {
            self::assertGreaterThan($around, $written[$act] ?? 0, $act);
        }
    }

    #[Test]
    public function every_reason_is_said_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $language) {
            $said = (array) __('account_recovery.because', locale: $language);

            self::assertEqualsCanonicalizing(PrivilegedAccount::REASONS, array_keys($said), $language);
            self::assertStringContainsString($language === 'en' ? 'fourteen' : 'أربعة عشر', $said[PrivilegedAccount::CHANGED]);
        }

        self::assertSame(14, RecoveryTerms::CHANGED_DAYS, 'the sentence says it in words');
    }
}
