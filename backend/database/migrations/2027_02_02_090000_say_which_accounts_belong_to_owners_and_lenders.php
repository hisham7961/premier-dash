<?php

declare(strict_types=1);

use App\Domain\Business\AccountRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an account is for, where Odoo's own type does not say.
 *
 * Odoo files a partner's current account, a bank loan and next year's subscription income under
 * `liability_current` together. Telling them apart by an account's name would be a guess in a
 * bilingual chart, so the company says it here, one account at a time, and a check that needs to
 * know answers "not checked" until it has.
 *
 * The third of three such tables, and the same shape as the two before it. There is no `source`
 * column: Odoo gives none of these roles an account type of its own, so nothing could ever be
 * discovered and every row is somebody's decision.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('accounting_account_id')->constrained('accounting_accounts')->cascadeOnDelete();
            $table->string('role', 48);
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();

            // An account two companies share is copied once and belongs to one of them, so one row
            // per account is one row per account for everybody.
            $table->unique('accounting_account_id');
            $table->index(['company_id', 'role']);
        });

        $roles = "'".implode("', '", AccountRoles::all())."'";
        DB::statement("ALTER TABLE account_roles ADD CONSTRAINT account_roles_role_is_known CHECK (role IN ({$roles}))");
    }

    public function down(): void
    {
        Schema::dropIfExists('account_roles');
    }
};
