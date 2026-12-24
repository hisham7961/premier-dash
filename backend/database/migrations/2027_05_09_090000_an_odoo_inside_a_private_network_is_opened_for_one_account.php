<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One address inside a private network, for one Odoo account, with everybody who had a part in opening it.
 *
 * What was asked for is not changed afterwards: another address, port or certificate is another request.
 * How far a request has come is read from its dates. The permission is given to nobody: it stays with an
 * owner until an owner gives it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('odoo_private_destinations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained('odoo_connections')->cascadeOnDelete();
            $table->string('host', 253);
            $table->unsignedInteger('port');
            $table->jsonb('addresses');
            // Public by nature. A private key is refused before anything is stored.
            $table->text('certificate')->nullable();
            $table->string('certificate_kind', 16)->nullable();
            $table->string('reason', 500);
            $table->timestampTz('expires_at')->nullable();

            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('requested_at');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();

            $table->foreignId('tested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('tested_at')->nullable();
            $table->boolean('test_passed')->nullable();
            $table->string('test_result', 60)->nullable();
            $table->string('certificate_seen_sha256', 64)->nullable();
            $table->timestampTz('certificate_seen_until')->nullable();

            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('activated_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['odoo_connection_id', 'id']);
        });

        DB::statement('create unique index odoo_private_destinations_one_open on odoo_private_destinations (odoo_connection_id) where revoked_at is null');
        DB::statement("alter table odoo_private_destinations add constraint odoo_private_destinations_named check (host <> '' and port between 1 and 65535 and jsonb_typeof(addresses) = 'array' and jsonb_array_length(addresses) between 1 and 4)");
        DB::statement("alter table odoo_private_destinations add constraint odoo_private_destinations_trusts check ((certificate is null) = (certificate_kind is null) and (certificate_kind is null or certificate_kind in ('authority', 'server')))");
        DB::statement('alter table odoo_private_destinations add constraint odoo_private_destinations_in_order check ((activated_at is null or (approved_at is not null and tested_at is not null and test_passed is true)) and (tested_at is null or approved_at is not null))');

        $this->nameThePermission();
    }

    public function down(): void
    {
        Schema::dropIfExists('odoo_private_destinations');

        $id = DB::table('permissions')->where('key', Permissions::ADMIN_APPROVE_PRIVATE_ODOO)->value('id');
        DB::table('permission_role')->where('permission_id', $id)->delete();
        DB::table('permission_user')->where('permission_id', $id)->delete();
        DB::table('permissions')->where('id', $id)->delete();
    }

    private function nameThePermission(): void
    {
        // A fresh installation names every permission when it is seeded.
        if (DB::table('permissions')->doesntExist()) {
            return;
        }

        $key = Permissions::ADMIN_APPROVE_PRIVATE_ODOO;
        [$group, $name, $nameAr, $sensitive, $description] = Permissions::catalogue()[$key];
        $said = ['group' => $group, 'name' => $name, 'name_ar' => $nameAr, 'description' => $description, 'is_sensitive' => $sensitive, 'updated_at' => now()];

        if (DB::table('permissions')->where('key', $key)->update($said) === 0) {
            DB::table('permissions')->insert(['key' => $key, 'sort_order' => (int) DB::table('permissions')->max('sort_order') + 10, 'created_at' => now()] + $said);
        }
    }
};
