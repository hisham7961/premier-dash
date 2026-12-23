<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a person said about a contact that may be one of the companies of a group.
 *
 * A name and a tax number recognise most of them. Where they fit several companies, or contradict
 * each other, somebody says once which company it is, or that it is none of them, and why.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consolidation_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consolidation_group_id')->constrained()->cascadeOnDelete();
            // A contact of one Odoo account, in the books of every company that is kept there.
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            // Null where it is none of the companies of the group.
            $table->foreignId('is_company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->text('note');
            // Of the name and the tax number it had then. With others it is asked about again.
            $table->char('contact_digest', 64);
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('settled_at');
            $table->timestampsTz();
            $table->unique(['consolidation_group_id', 'partner_id'], 'consolidation_contacts_once');
            $table->index('partner_id');
            $table->index('is_company_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consolidation_contacts');
    }
};
