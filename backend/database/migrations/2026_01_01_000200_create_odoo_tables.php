<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('odoo_connections', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('Primary');
            $table->string('base_url');                       // e.g. https://your-company.odoo.com
            $table->string('database_name')->nullable();      // X-Odoo-Database when required
            $table->string('provider', 16)->default('mock');  // mock | json2

            // Credentials: ciphertext only. Never logged, never serialised to any API response.
            $table->text('api_key_encrypted')->nullable();
            $table->string('api_key_last_four', 8)->nullable();
            $table->timestamp('api_key_created_at')->nullable();
            $table->timestamp('api_key_expires_at')->nullable(); // Odoo 19 keys: max 3 months
            $table->timestamp('api_key_reminder_sent_at')->nullable();

            $table->boolean('is_active')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->jsonb('version_info')->nullable();
            $table->jsonb('server_capabilities')->nullable();

            // Transport tuning
            $table->unsignedSmallInteger('timeout_seconds')->default(30);
            $table->unsignedSmallInteger('max_concurrency')->default(4);
            $table->unsignedSmallInteger('max_retries')->default(3);
            $table->unsignedSmallInteger('page_size')->default(200);

            // Circuit breaker + health
            $table->string('circuit_state', 16)->default('closed'); // closed | open | half_open
            $table->timestamp('circuit_opened_at')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestamp('last_health_check_at')->nullable();
            $table->string('health_state', 16)->default('unknown'); // healthy | degraded | down | unknown
            $table->text('last_error')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Result of fields_get / model probing: what this database actually exposes to us.
        Schema::create('odoo_capabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->string('model', 96);
            $table->boolean('available')->default(false);
            $table->boolean('readable')->default(false);
            $table->jsonb('fields')->nullable();       // field name => {type, string, required, store}
            $table->jsonb('missing_fields')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('probed_at')->nullable();
            $table->timestamps();
            $table->unique(['odoo_connection_id', 'model']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odoo_capabilities');
        Schema::dropIfExists('odoo_connections');
    }
};
