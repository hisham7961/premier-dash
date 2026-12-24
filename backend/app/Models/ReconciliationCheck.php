<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Reconciliation\ComparisonNote;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of V3 §31's financial reconciliation: one measure, one company, one currency, one
 * period, and what each side made it add up to.
 *
 * Deliberately not company-scoped. A reconciliation line is administration of the connection, read
 * behind `admin.view_sync_health`, and the company scope is applied by the endpoint that reads it —
 * a reader entitled to one company's figures sees that company's lines and no others. Scoping the
 * model would also make the per-connection view impossible to assemble without bypassing it.
 */
class ReconciliationCheck extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'source_records' => 'integer',
            'local_records' => 'integer',
            'note_keys' => 'array',
            'checked_at' => 'datetime',
        ];
    }

    /**
     * Its note in both languages, and what was written for a file where there is no reason to say it with.
     *
     * @return array{en: ?string, ar: ?string}
     */
    public function saidInWords(): array
    {
        return ComparisonNote::said((array) ($this->note_keys ?? [])) ?? ['en' => $this->note, 'ar' => $this->note];
    }
}
