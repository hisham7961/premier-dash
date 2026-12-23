<?php

declare(strict_types=1);

use App\Domain\Access\Roles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A notice is answered by somebody of the business. One that only an adviser took on waits again.
 *
 * What a notice asks is whether anybody here has the matter, and it is raised a level where nobody has.
 * One that is still open is raised with the next look, and what was settled since is not. Who pressed
 * the button, and when, stays in the audit trail.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('notifications')
            ->whereIn('acknowledged_by', DB::table('users')
                ->join('roles', 'roles.id', '=', 'users.role_id')
                ->whereIn('roles.key', Roles::OUTSIDE)
                ->select('users.id'))
            ->update(['acknowledged_at' => null, 'acknowledged_by' => null]);
    }

    /** Nothing here was invented, so nothing is taken back. */
    public function down(): void {}
};
