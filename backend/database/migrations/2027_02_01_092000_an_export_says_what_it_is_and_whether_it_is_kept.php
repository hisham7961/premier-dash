<?php

declare(strict_types=1);

use App\Domain\Support\ArtifactClass;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an export row could not say about its file: what kind of document it is, exactly which bytes
 * it holds, what they were checked against, and whether somebody is relying on them.
 *
 * A file somebody relies on is held. The pruner deletes everything else after the retention window,
 * and a package made for a signed close, or a filing somebody approved, has to be there a year on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_exports', function (Blueprint $table): void {
            $table->string('artifact_class', 32)->nullable();
            $table->char('content_sha256', 64)->nullable();
            // What the file was checked against, by what, and what came of it.
            $table->jsonb('validation')->nullable();
            // Who is relying on the file (`closing_package`, `filing`). Null for an ordinary export.
            $table->string('held_for', 32)->nullable();
            $table->timestampTz('held_at')->nullable();
        });

        $classes = implode(', ', array_map(static fn (string $class): string => "'{$class}'", ArtifactClass::ALL));

        DB::statement("ALTER TABLE report_exports ADD CONSTRAINT report_exports_artifact_class_is_known CHECK (artifact_class IS NULL OR artifact_class IN ({$classes}))");
        DB::statement("ALTER TABLE report_exports ADD CONSTRAINT report_exports_sha256_is_lowercase_hex CHECK (content_sha256 IS NULL OR content_sha256 ~ '^[0-9a-f]{64}$')");
        DB::statement('ALTER TABLE report_exports ADD CONSTRAINT report_exports_a_hold_is_dated CHECK ((held_for IS NULL) = (held_at IS NULL))');
    }

    public function down(): void
    {
        foreach (['a_hold_is_dated', 'sha256_is_lowercase_hex', 'artifact_class_is_known'] as $name) {
            DB::statement("ALTER TABLE report_exports DROP CONSTRAINT report_exports_{$name}");
        }

        Schema::table('report_exports', function (Blueprint $table): void {
            $table->dropColumn(['artifact_class', 'content_sha256', 'validation', 'held_for', 'held_at']);
        });
    }
};
