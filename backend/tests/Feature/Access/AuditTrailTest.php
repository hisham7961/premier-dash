<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Console\Commands\CheckAuditTrail;
use App\Domain\Access\AuditLogger;
use App\Domain\Access\AuditTrail;
use App\Domain\Access\AuditTrailCheck;
use App\Domain\Access\Permissions;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\Notification;
use App\Models\OdooConnection;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The audit trail can show that it has not been changed, and is read under its readers' own grants.
 *
 * Every test that changes an entry first switches off the table's own refusal, because the person
 * it stands for could: whoever owns the database can.
 */
final class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    private AuditTrail $trail;

    private OdooConnection $connection;

    private Company $one;

    private Company $two;

    private ?User $officer = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$this->connection, $this->one, $this->two] = $this->seedCompanies();
        $this->trail = $this->app->make(AuditTrail::class);
    }

    #[Test]
    public function an_entry_reads_back_as_the_one_that_was_written(): void
    {
        $actor = $this->userWith([], [$this->one->id]);

        // What `jsonb` does not keep as it was sent: the order of keys, and how a number is written.
        $this->write('fixture.awkward', $actor, changes: [
            'zebra' => ['from' => 10.0, 'to' => 0.1 + 0.2], 'alpha' => ['from' => null, 'to' => 'نصّ عربي / with a slash "and quotes"'],
            'list' => [3, 1, 2], 'nested' => ['z' => ['b' => true, 'a' => []], 'a' => 9007199254740993],
        ]);
        $this->write('fixture.plain');

        self::assertSame(2, $this->trail->seal());

        $found = $this->trail->check();

        self::assertSame(AuditTrailCheck::WHOLE, $found->verdict(), json_encode($found->toArray(), JSON_THROW_ON_ERROR));
        self::assertSame([2, 0, 0], [$found->entries, $found->waiting, $found->unmarked]);
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function changes(): iterable
    {
        yield 'what was done' => ['action', 'fixture.something_else'];
        yield 'who did it, by name' => ['actor_label', 'somebody@example.test'];
        yield 'who did it, by account' => ['user_id', 'another'];
        yield 'whose company it was on' => ['company_id', 'another'];
        yield 'whose legal entity it was on' => ['legal_entity_id', 777];
        yield 'which record' => ['subject_id', '99'];
        yield 'from where' => ['ip', '203.0.113.9'];
        yield 'what changed' => ['changes', '{"amount":{"from":1,"to":3}}'];
        yield 'the rest of it' => ['context', '{"note":"nothing happened"}'];
        yield 'when' => ['created_at', '2020-01-01 00:00:00'];
        yield 'the mark itself' => ['seal', '1/1/00000000:'.'0123456789abcdef'];
    }

    #[Test]
    #[DataProvider('changes')]
    public function whatever_is_changed_in_an_entry_is_found(string $column, mixed $value): void
    {
        $actor = $this->userWith([], [$this->one->id]);
        $other = $this->userWith([], [$this->one->id]);
        $entity = $this->legalPersonOf($this->one);

        $this->write('fixture.before', $actor);
        $entry = $this->write('fixture.changed', $actor, $entity, ['amount' => ['from' => 1, 'to' => 2]], $this->one->id);
        $this->write('fixture.after', $actor);
        $this->trail->seal();

        $this->goingRoundTheTable(fn () => DB::table('audit_logs')->where('id', $entry->id)->update([
            $column => $value !== 'another' ? $value : ['user_id' => $other->id, 'company_id' => $this->two->id][$column],
        ]));

        $found = $this->trail->check();

        self::assertSame(AuditTrailCheck::CHANGED, $found->verdict());
        self::assertSame(1, $found->altered);
        self::assertSame([$entry->id], $found->entriesToLookAt);
        self::assertSame([0, 0], [$found->missing, $found->foreign]);
    }

    #[Test]
    public function an_entry_that_has_gone_is_missed_by_its_number_and_so_is_one_put_there_by_hand(): void
    {
        $first = $this->write('fixture.first');
        $second = $this->write('fixture.second');
        $this->write('fixture.third');
        $this->trail->seal();

        $this->goingRoundTheTable(fn () => DB::table('audit_logs')->where('id', $second->id)->delete());

        $gone = $this->trail->check();
        self::assertSame([AuditTrailCheck::CHANGED, 1, [$second->id]], [$gone->verdict(), $gone->missing, $gone->entriesToLookAt]);
        // One thing happened, and it is said once.
        self::assertSame([0, 0], [$gone->brokenSeals, $gone->altered]);

        // Written straight into the table, where no mark is made: an alibi, for instance.
        $this->goingRoundTheTable(fn () => DB::table('audit_logs')->insert(['id' => $second->id, 'action' => 'fixture.invented', 'created_at' => $first->created_at]));

        $invented = $this->trail->check();
        self::assertSame([AuditTrailCheck::CHANGED, 0, 1], [$invented->verdict(), $invented->missing, $invented->foreign]);
        self::assertSame([$second->id], $invented->entriesToLookAt);
    }

    #[Test]
    public function an_entry_not_sealed_yet_is_counted_as_waiting_and_sealed_the_next_time(): void
    {
        $this->write('fixture.first');
        $this->trail->seal();
        $late = $this->write('fixture.late');

        self::assertSame(1, $this->trail->check()->waiting);
        self::assertSame(1, $this->trail->seal());
        self::assertSame(0, $this->trail->seal());

        // The number of an entry whose transaction ended after the ones around it were sealed.
        $this->goingRoundTheTable(function () use ($late): void {
            DB::table('audit_logs')->where('id', $late->id)->update(['action' => 'fixture.other']);
        });
        self::assertSame([$late->id], $this->trail->check()->entriesToLookAt);
    }

    #[Test]
    public function the_seals_answer_for_each_other(): void
    {
        foreach (range(1, 3) as $batch) {
            $this->write("fixture.batch_{$batch}");
            $this->trail->seal();
        }

        self::assertSame(AuditTrailCheck::WHOLE, $this->trail->check()->verdict());

        DB::beginTransaction();
        $this->goingRoundTheTable(fn () => DB::table('audit_seals')->where('number', 2)->delete());
        $found = $this->trail->check();
        self::assertSame([AuditTrailCheck::CHANGED, [3]], [$found->verdict(), $found->sealsToLookAt], 'a batch was taken out of the middle');
        DB::rollBack();

        DB::beginTransaction();
        $this->goingRoundTheTable(fn () => DB::table('audit_seals')->where('number', 2)->update(['entry_count' => 9]));
        self::assertContains(2, $this->trail->check()->sealsToLookAt, 'a seal was rewritten');
        DB::rollBack();
    }

    #[Test]
    public function a_trail_cut_short_with_its_seals_is_found_only_against_the_security_log(): void
    {
        $this->write('fixture.first');
        $this->trail->seal();
        $this->write('fixture.the_one_somebody_minds');
        $this->trail->seal();

        $inTheLog = $this->trail->check()->lastSeal;
        self::assertNotNull($inTheLog);
        self::assertSame(AuditTrailCheck::WHOLE, $this->trail->check($inTheLog)->verdict());

        $this->goingRoundTheTable(function (): void {
            DB::table('audit_logs')->where('action', 'fixture.the_one_somebody_minds')->delete();
            DB::table('audit_seals')->where('number', 2)->delete();
        });

        // What is left adds up, which is exactly why the last seal is kept somewhere else too.
        self::assertSame(AuditTrailCheck::WHOLE, $this->trail->check()->verdict());

        $against = $this->trail->check($inTheLog);
        self::assertTrue($against->cutShort);
        self::assertSame(AuditTrailCheck::CHANGED, $against->verdict());
        $this->artisan('premier:check-audit-trail', ['--last-seal' => $inTheLog])->assertFailed();
    }

    #[Test]
    public function removing_an_account_or_a_company_is_not_a_change_to_what_they_did(): void
    {
        $actor = $this->userWith([], [$this->one->id]);
        $this->write('fixture.by_somebody_who_left', $actor, companyId: $this->two->id);
        $this->trail->seal();

        $actor->forceDelete();
        DB::table('companies')->where('id', $this->two->id)->delete();

        $entry = AuditLog::query()->where('action', 'fixture.by_somebody_who_left')->sole();
        self::assertNull($entry->user_id);
        self::assertNull($entry->company_id);
        self::assertSame($actor->email, $entry->actor_label);
        self::assertSame(AuditTrailCheck::WHOLE, $this->trail->check()->verdict());
    }

    #[Test]
    public function a_new_key_reads_what_the_old_one_marked_and_a_lost_key_is_not_called_good_news(): void
    {
        $this->write('fixture.under_the_old_key');
        $this->trail->seal();

        config(['premier.audit.seal_key' => 'a-key-of-its-own-for-this-fixture']);
        $this->write('fixture.under_the_new_key');
        $this->trail->seal();
        self::assertSame(AuditTrailCheck::WHOLE, $this->trail->check()->verdict());

        config(['premier.audit.seal_key' => 'the-next-key-of-this-fixture', 'premier.audit.previous_seal_keys' => ['a-key-of-its-own-for-this-fixture']]);
        self::assertSame(AuditTrailCheck::WHOLE, $this->trail->check()->verdict());

        config(['premier.audit.previous_seal_keys' => []]);
        $found = $this->trail->check();
        self::assertSame(AuditTrailCheck::CANNOT_SAY, $found->verdict());
        self::assertSame([0, 2], [$found->altered, $found->unreadable], 'one entry and one seal');
    }

    #[Test]
    public function what_was_written_before_there_were_marks_is_held_to_what_it_said_when_it_was_sealed(): void
    {
        $id = DB::table('audit_logs')->insertGetId(['action' => 'fixture.from_before', 'context' => '{"b":1,"a":2}']);
        $this->trail->seal();
        $this->write('fixture.marked');
        $this->trail->seal();

        $found = $this->trail->check();
        self::assertSame([AuditTrailCheck::WHOLE, 1, 0], [$found->verdict(), $found->unmarked, $found->foreign]);

        $this->goingRoundTheTable(fn () => DB::table('audit_logs')->where('id', $id)->update(['context' => '{"b":1,"a":3}']));

        $found = $this->trail->check();
        self::assertSame([AuditTrailCheck::CHANGED, [1]], [$found->verdict(), $found->sealsToLookAt]);
    }

    #[Test]
    public function the_table_refuses_to_be_edited_whoever_asks(): void
    {
        $entry = $this->write('fixture.kept', $this->userWith([], [$this->one->id]));
        $this->trail->seal();

        $attempts = [
            fn () => DB::table('audit_logs')->where('id', $entry->id)->update(['action' => 'fixture.other']),
            fn () => DB::table('audit_logs')->where('id', $entry->id)->delete(),
            fn () => DB::statement('TRUNCATE audit_logs'),
            fn () => DB::table('audit_seals')->update(['entry_count' => 9]),
            fn () => DB::table('audit_seals')->delete(),
            fn () => DB::statement('TRUNCATE audit_seals'),
        ];

        foreach ($attempts as $number => $attempt) {
            try {
                DB::transaction($attempt);
                self::fail("attempt {$number} went through");
            } catch (QueryException $refused) {
                self::assertStringContainsString('only added to', $refused->getMessage());
            }
        }

        foreach ([fn () => $entry->update(['action' => 'fixture.other']), fn () => $entry->delete()] as $attempt) {
            try {
                $attempt();
                self::fail('the model let an entry be changed');
            } catch (LogicException $refused) {
                self::assertStringStartsWith('Audit log entries cannot be', $refused->getMessage());
            }
        }
    }

    #[Test]
    public function the_nightly_reading_says_what_it_found_to_the_log_the_page_and_the_owner(): void
    {
        $owner = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_AUDIT_LOG], [$this->one->id], isOwner: true);
        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/admin/audit-log')->assertOk()->assertJsonPath('meta.last_check', null);

        $entry = $this->write('fixture.kept');
        $this->artisan('premier:check-audit-trail')->assertSuccessful();

        $check = $this->getJson('/api/v1/admin/audit-log')->assertOk()->json('meta.last_check');
        self::assertSame(['whole', 0, 0], [$check['verdict'], $check['altered'], $check['missing']]);
        // Read first, sealed after: this time it was only waiting.
        self::assertSame(0, $this->trail->check()->missing);

        $this->goingRoundTheTable(fn () => DB::table('audit_logs')->where('id', $entry->id)->delete());
        $this->artisan('premier:check-audit-trail')->assertFailed();

        $check = $this->getJson('/api/v1/admin/audit-log')->assertOk()->json('meta.last_check');
        self::assertSame(['changed', 1], [$check['verdict'], $check['missing']]);

        $this->artisan('notifications:evaluate', ['--type' => ['security_event']]);
        $this->artisan('premier:check-audit-trail')->assertFailed();
        $this->artisan('notifications:evaluate', ['--type' => ['security_event']]);

        self::assertGreaterThan(0, Notification::query()->where('user_id', $owner->id)
            ->where('title', 'Entries in the audit log were changed or removed after they were written')->count());
        self::assertSame(3, AuditLog::query()->whereIn('action', [CheckAuditTrail::FOUND_WHOLE, CheckAuditTrail::FOUND_CHANGED])->count());
    }

    /** Who was given which company is what the trail is read for, and it is no column of the account. */
    #[Test]
    public function what_somebody_was_given_is_on_the_trail_beside_what_they_had_before(): void
    {
        $colleague = $this->userWith([Permissions::LEGAL_VIEW], [$this->one->id]);
        $this->actingAs($this->userWith([], [], true));
        $change = fn (array $to) => $this->patchJson("/api/v1/admin/users/{$colleague->id}", $to)->assertOk();
        $said = fn (string $act): array => AuditLog::query()->where('action', $act)->where('subject_id', (string) $colleague->id)->orderBy('id')->get()
            ->map(static fn (AuditLog $entry): array => $entry->context)->all();

        $change(['company_ids' => [$this->two->id, $this->one->id]]);
        $change(['company_ids' => [$this->two->id]]);
        self::assertEquals([
            ['before' => [$this->one->id], 'after' => [$this->one->id, $this->two->id]],
            ['before' => [$this->one->id, $this->two->id], 'after' => [$this->two->id]],
        ], $said('admin.company_access_changed'));

        $before = $colleague->permissionOverrides()->get()->mapWithKeys(static fn ($permission): array => [$permission->key => (bool) $permission->pivot->granted])->all();
        $change(['permission_overrides' => [['key' => Permissions::SALES_VIEW, 'granted' => true], ['key' => Permissions::LEGAL_VIEW, 'granted' => false]]]);
        self::assertEquals(
            [['before' => $before, 'after' => [Permissions::LEGAL_VIEW => false, Permissions::SALES_VIEW => true]]],
            $said('admin.permissions_changed'),
        );

        // The form sends everything it shows, so most of what arrives is what was there already.
        $change(['name' => 'Another Name', 'company_ids' => [$this->two->id], 'permission_overrides' => [['key' => Permissions::LEGAL_VIEW, 'granted' => false], ['key' => Permissions::SALES_VIEW, 'granted' => true]]]);
        self::assertCount(2, $said('admin.company_access_changed'));
        self::assertCount(1, $said('admin.permissions_changed'));
    }

    #[Test]
    public function the_trail_is_read_under_the_same_grants_as_the_records_it_is_about(): void
    {
        $mine = $this->legalPersonOf($this->one);
        $theirs = $this->legalPersonOf($this->two);
        $permissions = [Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_AUDIT_LOG];

        $this->write('fixture.entity_mine', on: $mine);
        $this->write('fixture.entity_theirs', on: $theirs);
        $this->write('fixture.company_mine', companyId: $this->one->id);
        $this->write('fixture.company_theirs', companyId: $this->two->id);
        $this->write('fixture.platform');
        // An entity's entry is read under the entity, whichever company it was filed under.
        $this->write('fixture.entity_theirs_filed_under_mine', on: $theirs, companyId: $this->one->id);

        $read = function (User $reader): array {
            Sanctum::actingAs($reader);
            $answer = $this->getJson('/api/v1/admin/audit-log?action=fixture.')->assertOk();
            $shown = array_values(array_unique(array_column($answer->json('data'), 'action')));
            sort($shown);

            self::assertSame($shown, array_values(array_filter($answer->json('meta.actions'), static fn (string $action): bool => str_starts_with($action, 'fixture.'))));
            self::assertSame(count($answer->json('data')), $answer->json('meta.total'));

            return $shown;
        };

        self::assertSame(['fixture.company_mine', 'fixture.entity_mine', 'fixture.platform'], $read($this->userWith($permissions, [$this->one->id])));
        self::assertSame(['fixture.platform'], $read($this->userWith($permissions)));
        self::assertCount(6, $read($this->userWith($permissions, [], isOwner: true)));

        // Nor by asking for the other company by its number.
        Sanctum::actingAs($this->userWith($permissions, [$this->one->id]));
        self::assertSame([], $this->getJson('/api/v1/admin/audit-log?company_id='.$this->two->id)->assertOk()->json('data'));
    }

    /** What a company is called here, what it does and whether it is counted, for those who were given it. */
    #[Test]
    public function what_is_changed_about_a_company_itself_is_read_by_those_who_were_given_it(): void
    {
        $change = function (array $sent, string $at = ''): void {
            $admin = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_COMPANIES], [], isOwner: true);
            $admin->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();
            Sanctum::actingAs($admin);
            $this->json($at === '' ? 'PATCH' : 'PUT', '/api/v1/admin/companies/'.$this->two->id.$at, $sent)->assertOk();
        };
        $read = function (array $companyIds, bool $isOwner = false): array {
            Sanctum::actingAs($this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_AUDIT_LOG], $companyIds, $isOwner));

            return array_column($this->getJson('/api/v1/admin/audit-log?action=admin.')->assertOk()->json('data'), 'action');
        };

        $change(['display_name_override' => 'The second one']);
        $change(['preset' => ActivityRegistry::presets()[0]], '/profile');

        self::assertEqualsCanonicalizing(['admin.company_presentation_updated', 'admin.company_profile_set'], $read([$this->two->id]));
        self::assertSame([], $read([$this->one->id]));

        $change(['is_selected' => false]);

        self::assertSame([], $read([$this->one->id]));
        self::assertContains('admin.company_deselected', $read([], isOwner: true));
    }

    /** @param array<string, mixed> $changes */
    private function write(string $action, ?User $actor = null, ?LegalEntity $on = null, array $changes = [], ?int $companyId = null): AuditLog
    {
        return $this->app->make(AuditLogger::class)->log($action, $on, $changes, ['note' => 'a fixture'], $actor, $companyId);
    }

    private function legalPersonOf(Company $company): LegalEntity
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'kind' => 'registered', 'name' => "Fixture person of company {$company->id}", 'country_code' => 'KW',
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'company_id' => $company->id, 'odoo_connection_id' => $this->connection->id,
            'link_state' => 'verified', 'proposed_by' => $this->officer()->id, 'proposed_at' => now(), 'verified_by' => $this->officer()->id, 'verified_at' => now(),
        ]);

        return $entity;
    }

    private function officer(): User
    {
        return $this->officer ??= $this->userWith([], [$this->one->id, $this->two->id]);
    }

    /** As whoever owns the database would. */
    private function goingRoundTheTable(callable $act): void
    {
        DB::unprepared('ALTER TABLE audit_logs DISABLE TRIGGER USER; ALTER TABLE audit_seals DISABLE TRIGGER USER;');

        try {
            $act();
        } finally {
            DB::unprepared('ALTER TABLE audit_logs ENABLE TRIGGER USER; ALTER TABLE audit_seals ENABLE TRIGGER USER;');
        }
    }
}
