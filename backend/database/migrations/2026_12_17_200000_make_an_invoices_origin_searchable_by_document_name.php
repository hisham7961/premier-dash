<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A trigram index on `invoices.invoice_origin`.
 *
 * V3 §22 asks an order for its related invoices and §23 asks an invoice for the sales or purchase
 * documents behind it. Odoo records that link as text — `account.move.invoice_origin` holds the
 * source document's *name*, comma-separated when one invoice covers several orders — and the mirror
 * has no line-level link to use instead, because Odoo's own link is a many-to-many between lines
 * that the sync does not read.
 *
 * So the lookup is "which invoices name SO0012 as one of their origins", and the exact answer comes
 * from `exists (select 1 from unnest(string_to_array(invoice_origin, ',')) … where btrim(token) =
 * ?)` — whole tokens, so `SO0012` does not answer for `SO00120`. That test cannot be indexed: it
 * calls two functions on every row. What can be indexed is a substring prefilter in front of it,
 * and `pg_trgm` is what makes `LIKE '%SO0012%'` indexable.
 *
 * Measured here, 200,000 rows of realistic origin text, filtered to one company, the query
 * `RelatedDocuments::documentsNaming()` issues:
 *
 *   token test alone, no prefilter          47.27 ms   Seq Scan
 *   with a position() prefilter, indexed    11.31 ms   Seq Scan — index not used
 *   with a LIKE prefilter, indexed           0.81 ms   Bitmap Index Scan
 *
 * The middle row is why the application code spells the prefilter `LIKE` rather than the tidier
 * `position(? in invoice_origin) > 0`: `pg_trgm` teaches the planner about `LIKE`, `ILIKE` and the
 * match operators only, and `position` is an ordinary function call it cannot see into. The tidier
 * spelling silently cost the whole index.
 *
 * Unlike the two composite indexes the trigram migration of 2026_12_17_010000 measured and
 * deliberately did not ship, this one earns its write cost: it is the difference between 0.81 ms
 * and 47 ms on a page the owner opens from every order and every invoice, and `pg_trgm` is already
 * installed and already indexing three other columns of this same table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE INDEX IF NOT EXISTS invoices_invoice_origin_trgm_index ON invoices USING gin (invoice_origin gin_trgm_ops)');
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS invoices_invoice_origin_trgm_index');
    }
};
