<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The books a company keeps here have permissions of their own, and each can be given for one legal entity.
 *
 * Whoever read their statements until now goes on reading them, and whoever wrote in them goes on
 * writing. Nobody else is given anything, and approving stays with an owner until an owner gives it.
 */
return new class extends Migration
{
    private const TABLE = 'user_entity_permissions';

    private const FROM_OUTSIDE = ['external_accountant', 'external_lawyer', 'external_auditor', 'external_advisor'];

    /** What reading every entry of them took until now. */
    private const READ = [
        'legal.view', 'finance.view', 'finance.view_expenses', 'finance.view_payroll_expenses', 'finance.view_profit',
        'finance.view_receivables', 'finance.view_payables', 'finance.view_bank_balances',
    ];

    public function up(): void
    {
        DB::statement('create extension if not exists btree_gist');

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('purpose');
            $table->timestamp('starts_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('revoked_reason')->nullable();
            $table->foreignId('replaces_id')->nullable()->constrained(self::TABLE)->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_entity_id', 'permission_id']);
        });

        foreach ([
            'begins_before_it_ends_check' => 'check (expires_at is null or starts_at < expires_at)',
            'revocation_check' => 'check ((revoked_at is null) = (revoked_reason is null))',
            'one_at_a_time' => 'exclude using gist (user_id with =, permission_id with =, legal_entity_id with =, '
                ."(case when starts_at < least(expires_at, revoked_at, 'infinity'::timestamp) "
                ."then tsrange(starts_at, least(expires_at, revoked_at)) else 'empty'::tsrange end) with &&)",
        ] as $name => $rule) {
            DB::statement('alter table '.self::TABLE.' add constraint '.self::TABLE."_{$name} {$rule}");
        }

        // A fresh installation names every permission when it is seeded, and has nobody to carry over.
        $carries = DB::table('permissions')->where('key', 'legal.manage_entities')->exists();
        $this->nameThem();

        if ($carries) {
            $this->carryOver();
        }
    }

    public function down(): void
    {
        // The table goes. A grant with a role or to a person stays: a code rollback revokes nothing.
        Schema::dropIfExists(self::TABLE);
        DB::table('permissions')->whereIn('key', Permissions::givenByEntity())->delete();
    }

    private function carryOver(): void
    {
        $ids = DB::table('permissions')->whereIn('key', Permissions::givenByEntity())->pluck('id', 'key');
        $outside = DB::table('roles')->whereIn('key', self::FROM_OUTSIDE)->pluck('id')->all();
        $ofRole = [];

        foreach (DB::table('permission_role as held')->join('permissions as p', 'p.id', '=', 'held.permission_id')->get(['held.role_id', 'p.key']) as $row) {
            $ofRole[(int) $row->role_id][] = (string) $row->key;
        }

        foreach (DB::table('roles')->whereNotIn('id', $outside)->where('key', '<>', 'owner')->get(['id', 'key']) as $role) {
            $gives = self::earned($ofRole[(int) $role->id] ?? []);

            // The role whose work this is, for whoever of them may open the legal centre.
            if ($role->key === 'accountant') {
                $gives = array_values(array_unique([...$gives, Permissions::BOOKS_PREPARE, Permissions::BOOKS_RECORD, Permissions::BOOKS_REVIEW, Permissions::BOOKS_VIEW_STATEMENTS, Permissions::BOOKS_EXPORT]));
            }

            foreach (array_diff($gives, $ofRole[(int) $role->id] ?? []) as $key) {
                DB::table('permission_role')->insert(['role_id' => $role->id, 'permission_id' => $ids[$key]]);
                $ofRole[(int) $role->id][] = $key;
            }
        }

        $byName = [];

        foreach (DB::table('permission_user as held')->join('permissions as p', 'p.id', '=', 'held.permission_id')->get(['held.user_id', 'held.granted', 'p.key']) as $row) {
            $byName[(int) $row->user_id][(string) $row->key] = (bool) $row->granted;
        }

        foreach (DB::table('users')->where('is_owner', false)->where(static fn ($some) => $some->whereNull('role_id')->orWhereNotIn('role_id', $outside))->get(['id', 'role_id']) as $person) {
            $said = $byName[(int) $person->id] ?? [];
            $role = $ofRole[(int) $person->role_id] ?? [];

            // Nothing was decided about them by name, so their role answers for them.
            if ($said === []) {
                continue;
            }

            $held = array_values(array_diff([...$role, ...array_keys(array_filter($said))], array_keys(array_filter($said, static fn (bool $given): bool => ! $given))));
            $before = array_diff($held, Permissions::givenByEntity());
            $earned = self::earned($before);

            foreach (Permissions::givenByEntity() as $key) {
                [$has, $should] = [in_array($key, $role, true), in_array($key, $earned, true)];

                // Something their role reads was taken from them by name, so this is taken as well.
                if ($has !== $should && ! array_key_exists($key, $said) && ($should || self::isLessThan($before, $role))) {
                    DB::table('permission_user')->insert(['user_id' => $person->id, 'permission_id' => $ids[$key], 'granted' => $should, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    /**
     * What of the new permissions somebody could do until now with what they held.
     *
     * @param  array<array-key, string>  $held
     * @return list<string>
     */
    private static function earned(array $held): array
    {
        $reads = array_diff(self::READ, $held) === [];
        $writes = in_array('legal.manage_entities', $held, true) && in_array('finance.view', $held, true) && in_array('legal.view', $held, true);

        return [
            ...($writes ? [Permissions::BOOKS_PREPARE] : []),
            ...($writes && $reads ? [Permissions::BOOKS_RECORD, Permissions::BOOKS_REVIEW] : []),
            ...($reads ? [Permissions::BOOKS_VIEW_STATEMENTS] : []),
        ];
    }

    /**
     * Whether something that opened these books with their role was taken from this person by name.
     *
     * @param  array<array-key, string>  $held
     * @param  array<array-key, string>  $role
     */
    private static function isLessThan(array $held, array $role): bool
    {
        return array_diff(array_intersect([...self::READ, 'legal.manage_entities'], $role), $held) !== [];
    }

    /** Production migrates and never seeds, so what a release can ask for is named by the release itself. */
    private function nameThem(): void
    {
        $sort = (int) DB::table('permissions')->max('sort_order');

        foreach (Permissions::givenByEntity() as $key) {
            [$group, $name, $nameAr, $sensitive, $description] = Permissions::catalogue()[$key];
            $said = ['group' => $group, 'name' => $name, 'name_ar' => $nameAr, 'description' => $description, 'is_sensitive' => $sensitive, 'updated_at' => now()];

            if (DB::table('permissions')->where('key', $key)->update($said) === 0) {
                DB::table('permissions')->insert(['key' => $key, 'sort_order' => $sort += 10, 'created_at' => now()] + $said);
            }
        }
    }
};
