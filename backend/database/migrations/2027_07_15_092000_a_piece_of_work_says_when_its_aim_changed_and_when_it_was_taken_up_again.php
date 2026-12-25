<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** An acceptance stands for the aim it was given on, so what ends it is kept beside it, in the order it happened. */
return new class extends Migration
{
    private const BEFORE = "'question', 'answer', 'handover', 'reason', 'done', 'accepted', 'declined', 'evidence', 'outside'";

    public function up(): void
    {
        $this->knows(self::BEFORE.", 'redirected', 'reopened'");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE workforce_order_notes DISABLE TRIGGER workforce_order_notes_are_kept');
        DB::statement("UPDATE workforce_order_notes SET kind = 'reason' WHERE kind IN ('redirected', 'reopened')");
        DB::statement('ALTER TABLE workforce_order_notes ENABLE TRIGGER workforce_order_notes_are_kept');
        $this->knows(self::BEFORE);
    }

    private function knows(string $kinds): void
    {
        DB::statement("ALTER TABLE workforce_order_notes DROP CONSTRAINT workforce_order_notes_kind_known, ADD CONSTRAINT workforce_order_notes_kind_known CHECK (kind IN ({$kinds}))");
    }
};
