<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The port an Odoo answers on, allowed together with its host.
 *
 * An Odoo on a server of its own often answers on another port than 443. The host could be authorised on the
 * page and its port could not: that took a setting of the server, which nobody on the page was told of. A port
 * in the server's own setting is open for every host, and one in this table for its host alone.
 *
 * Kept the way the hosts are: nothing is deleted, and who opened a port and who closed it stays readable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('odoo_authorized_host_ports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('odoo_authorized_host_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('port');

            $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('authorized_at');

            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('revoked_at')->nullable();

            $table->timestamps();

            $table->unique(['odoo_authorized_host_id', 'port'], 'odoo_authorized_host_ports_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odoo_authorized_host_ports');
    }
};
