<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Models\AiConversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/**
 * Who may do what with tax after the upgrade, worked out from the roles and the people as they stood.
 *
 * Nobody who worked on tax loses a door, and nobody gains one they had no part of. What the owner
 * decided to close, and the one place where a door is wider, are held here by name and explained in
 * `docs/UPGRADE.md`.
 */
final class TaxPermissionMappingTest extends TestCase
{
    use LinksALegalEntity;
    use RefreshDatabase;

    /** Everything that opened something of tax until now, alone or with another. */
    private const OLD = [
        'finance.view', 'finance.view_tax', 'legal.view', 'legal.view_financial_exposure', 'legal.manage_obligations',
        'legal.approve_actions', 'legal.manage_entities', 'admin.manage_settings', 'reports.export',
    ];

    private const IN_FINANCE = ['finance.view', 'finance.view_tax'];

    private const ESTIMATES = ['legal.view', 'legal.view_financial_exposure'];

    /** What a door asked for before, and what it asks for now. Each list is needed whole. */
    private const DOORS = [
        'the tax settings' => [self::IN_FINANCE, [...self::IN_FINANCE, 'tax.view_registrations']],
        'an amount of tax in the books' => [self::IN_FINANCE, [...self::IN_FINANCE, 'tax.view_exposure']],
        'an estimate of tax' => [self::ESTIMATES, [...self::ESTIMATES, 'tax.view_exposure']],
        'a calculation is prepared' => [['legal.view', 'legal.manage_obligations'], ['legal.view', 'tax.prepare_calculations']],
        'a calculation is decided' => [['legal.view', 'legal.approve_actions'], ['legal.view', 'tax.review_calculations']],
        'a return is prepared' => [['legal.view', 'legal.manage_obligations'], ['legal.view', 'tax.prepare_returns']],
        'a return is approved' => [['legal.view', 'legal.approve_actions'], ['legal.view', 'tax.approve_returns']],
        'a return is sent' => [['legal.view', 'legal.approve_actions'], ['legal.view', 'tax.approve_returns', 'legal.approve_actions']],
        'how a tax is worked out is changed' => [[...self::IN_FINANCE, 'admin.manage_settings'], [...self::IN_FINANCE, 'tax.view_registrations', 'tax.manage_settings']],
        'a file with amounts in the books' => [['reports.export', ...self::IN_FINANCE], ['reports.export', ...self::IN_FINANCE, 'tax.view_exposure', 'tax.export']],
        'a file with an estimate' => [['reports.export', ...self::ESTIMATES], ['reports.export', ...self::ESTIMATES, 'tax.view_exposure', 'tax.export']],
    ];

    /** @var array<string, int>|null */
    private ?array $ids = null;

    private int $roles = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
    }

    #[Test]
    public function whatever_a_role_held_it_opens_the_same_doors_and_no_other(): void
    {
        $differs = [];

        foreach ($this->everyRoleAfterwards() as [$held, $now]) {
            foreach (self::DOORS as $door => [$before, $after]) {
                if (self::opens($before, $held) !== self::opens($after, $now)) {
                    $differs[$door][] = implode(', ', $held);
                }
            }

            self::assertNotContains('tax.approve_settings', $now, 'nobody had it before, so the owner gives it');
        }

        self::assertSame([], $differs);
    }

    /** Where a company is registered was open to all who read the centre. The owner closed it to those alone. */
    #[Test]
    public function the_one_door_that_closes_does_so_only_for_whoever_had_no_part_in_tax(): void
    {
        $lost = [];

        foreach ($this->everyRoleAfterwards() as [$held, $now]) {
            $hasToDoWithTax = self::opens(self::IN_FINANCE, $held) || self::opens(self::ESTIMATES, $held)
                || array_intersect($held, ['legal.manage_obligations', 'legal.approve_actions', 'legal.manage_entities']) !== [];
            self::assertSame($hasToDoWithTax, in_array('tax.view_registrations', $now, true), implode(', ', $held));

            if (! $hasToDoWithTax) {
                self::assertSame([], self::ofTax($now), implode(', ', $held));
                $lost[] = $held;
            }
        }

        self::assertContains(['legal.view'], $lost);
    }

    /** A registration was written in two places by two kinds of people. Either may now ask in both. */
    #[Test]
    public function whoever_could_write_a_registration_in_one_place_may_ask_for_it_in_the_other(): void
    {
        foreach ($this->everyRoleAfterwards() as [$held, $now]) {
            $somewhere = in_array('legal.manage_entities', $held, true) || self::opens([...self::IN_FINANCE, 'admin.manage_settings'], $held);

            self::assertSame($somewhere, in_array('tax.manage_registrations', $now, true), implode(', ', $held));
        }
    }

    #[Test]
    public function somebody_whose_account_differs_from_their_role_keeps_what_they_themselves_could_do(): void
    {
        $role = $this->roleWith([...self::IN_FINANCE, 'legal.view', 'legal.manage_obligations', 'reports.export']);
        $outside = (int) DB::table('roles')->where('key', 'external_accountant')->value('id');
        $people = [
            'as the role' => $this->person($role),
            'without the tax pages' => $this->person($role, ['finance.view_tax' => false]),
            'without the work' => $this->person($role, ['legal.manage_obligations' => false]),
            'with the approvals' => $this->person($role, ['legal.approve_actions' => true]),
            'by themselves' => $this->person($this->roleWith([]), ['legal.view' => true, 'legal.view_financial_exposure' => true]),
            'from outside' => $this->person($outside, ['legal.approve_actions' => true]),
        ];

        $this->upgraded();

        $theirs = array_map(static fn (int $id): array => self::ofTax(User::query()->findOrFail($id)->grantedPermissionKeys()), $people);
        self::assertSame([
            'as the role' => ['tax.export', 'tax.prepare_calculations', 'tax.prepare_returns', 'tax.view_exposure', 'tax.view_registrations'],
            'without the tax pages' => ['tax.prepare_calculations', 'tax.prepare_returns', 'tax.view_registrations'],
            'without the work' => ['tax.export', 'tax.view_exposure', 'tax.view_registrations'],
            'with the approvals' => ['tax.approve_returns', 'tax.export', 'tax.prepare_calculations', 'tax.prepare_returns', 'tax.review_calculations', 'tax.view_exposure', 'tax.view_registrations'],
            'by themselves' => ['tax.view_exposure', 'tax.view_registrations'],
            // What an adviser may open is worked out from their engagement, each time.
            'from outside' => [],
        ], $theirs);

        // The account says something of its own only where it differs from the role.
        self::assertSame(0, DB::table('permission_user')->where('user_id', $people['as the role'])->count());
    }

    /** An answer from before the upgrade says what it takes to read it in the permissions of its day. */
    #[Test]
    public function what_was_kept_about_tax_asks_for_the_permission_its_page_asks_for_now(): void
    {
        [, $first, $second] = $this->seedCompanies();
        $taxed = $this->legalEntity($first);
        $licensed = $this->legalEntity($second);
        $this->registered((int) $taxed->id, 'vat');
        $this->registered((int) $licensed->id, 'commercial_licence');
        $answer = $this->keptAnswer(...);
        $answers = [
            'tax that is due' => $answer('legal_tax_due', $taxed->id),
            'where one with a tax stands' => $answer('legal_standing', $taxed->id),
            'where one with a licence stands' => $answer('legal_standing', $licensed->id),
            'what was sold' => $answer('query_metrics', $taxed->id),
        ];
        $files = [
            'a year' => $this->keptFile('annual_report', ['legal_entity_id' => $taxed->id]),
            'licences of both' => $this->keptFile('legal_licences', ['legal_entity_ids' => [$taxed->id, $licensed->id]]),
        ];

        // Twice, because an upgrade that stopped halfway is started again.
        $this->upgraded('2027_03_12_093000_what_was_kept_about_tax_asks_for_its_permissions');
        $this->upgraded('2027_03_12_093000_what_was_kept_about_tax_asks_for_its_permissions');

        self::assertSame([
            'tax that is due' => ['legal.view', 'tax.view_exposure'],
            'where one with a tax stands' => ['legal.view', 'tax.view_registrations'],
            'where one with a licence stands' => ['legal.view'],
            'what was sold' => ['legal.view'],
        ], array_map(static fn (int $id): array => json_decode((string) DB::table('ai_messages')->where('id', $id)->value('required_permissions'), true), $answers));

        $says = array_map(static fn (int $id): array => json_decode((string) DB::table('report_exports')->where('id', $id)->value('filters'), true), $files);
        self::assertSame(['tax_numbers'], $says['a year']['carries']);
        self::assertSame([(int) $taxed->id], $says['licences of both']['tax_numbers_of']);
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Every combination of the old permissions, each on a role of its own, and what the role holds
     * after the upgrade.
     *
     * @return list<array{0: list<string>, 1: list<string>}>
     */
    private function everyRoleAfterwards(): array
    {
        $roles = [];

        for ($which = 0; $which < 1 << count(self::OLD); $which++) {
            $held = array_values(array_filter(self::OLD, static fn (int $nth): bool => (bool) ($which >> $nth & 1), ARRAY_FILTER_USE_KEY));
            $roles[$this->roleWith($held)] = $held;
        }

        $this->upgraded();

        $now = [];

        foreach (DB::table('permission_role as r')->join('permissions as p', 'p.id', '=', 'r.permission_id')->whereIn('r.role_id', array_keys($roles))->get(['r.role_id', 'p.key']) as $row) {
            $now[(int) $row->role_id][] = (string) $row->key;
        }

        return array_map(static fn (int $role): array => [$roles[$role], $now[$role] ?? []], array_keys($roles));
    }

    /** The upgrade, on a database that has not heard of the new permissions. */
    private function upgraded(string $migration = '2027_03_12_091000_tax_has_permissions_of_its_own'): void
    {
        if (str_contains($migration, '_091000_')) {
            DB::table('permissions')->where('key', 'like', 'tax.%')->delete();
        }

        (require database_path('migrations/'.$migration.'.php'))->up();

        $named = DB::table('permissions')->where('group', 'tax')->pluck('key')->all();
        self::assertEqualsCanonicalizing(self::ofTax(array_keys(Permissions::catalogue())), $named, 'a release that never seeds has to name them itself');
    }

    /** @param  list<string>  $permissions */
    private function roleWith(array $permissions): int
    {
        $ids = $this->ids ??= DB::table('permissions')->pluck('id', 'key')->all();
        $n = ++$this->roles;
        $role = (int) DB::table('roles')->insertGetId([
            'key' => 'fixture_'.$n, 'name' => 'Fixture '.$n, 'name_ar' => 'تجربة '.$n, 'is_system' => false, 'sort_order' => 900,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('permission_role')->insert(array_map(static fn (string $key): array => ['role_id' => $role, 'permission_id' => $ids[$key]], $permissions));

        return $role;
    }

    /** @param  array<string, bool>  $otherwise  where the account says other than the role */
    private function person(int $role, array $otherwise = []): int
    {
        $person = $this->userWith([]);
        $person->forceFill(['role_id' => $role])->save();

        foreach ($otherwise as $key => $granted) {
            DB::table('permission_user')->insert([
                'user_id' => $person->id, 'permission_id' => DB::table('permissions')->where('key', $key)->value('id'), 'granted' => $granted,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return (int) $person->id;
    }

    private function registered(int $entity, string $kind): void
    {
        DB::table('legal_entity_registrations')->insert([
            'legal_entity_id' => $entity, 'kind' => $kind, 'status' => 'active', 'provenance' => 'asserted', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function keptAnswer(string $tool, int $entity): int
    {
        $companies = DB::table('companies')->orderBy('id')->pluck('id')->all();
        $talk = AiConversation::query()->create(['user_id' => $this->userWith([])->id, 'title' => 'Fixture', 'company_ids' => $companies]);

        return (int) DB::table('ai_messages')->insertGetId([
            'ai_conversation_id' => $talk->id, 'role' => 'assistant', 'content' => 'An invented answer.', 'company_ids' => json_encode($companies),
            'evidence' => json_encode(['calls' => [['tool' => $tool, 'arguments' => []]]]), 'required_permissions' => json_encode(['legal.view']),
            'legal_entity_ids' => json_encode([$entity]), 'created_at' => now(),
        ]);
    }

    /** @param  array<string, mixed>  $filters */
    private function keptFile(string $report, array $filters): int
    {
        return (int) DB::table('report_exports')->insertGetId([
            'user_id' => $this->userWith([])->id, 'report_key' => $report, 'format' => 'csv', 'filters' => json_encode($filters),
            'status' => 'completed', 'download_token' => bin2hex(random_bytes(20)), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * @param  list<string>  $needs
     * @param  list<string>  $held
     */
    private static function opens(array $needs, array $held): bool
    {
        return array_diff($needs, $held) === [];
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private static function ofTax(array $permissions): array
    {
        $of = array_values(array_filter($permissions, static fn (string $key): bool => str_starts_with($key, 'tax.')));
        sort($of);

        return $of;
    }
}
