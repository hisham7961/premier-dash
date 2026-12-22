<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a company's own books, as its file said it. */
class LegalAccountingEntry extends Model
{
    use LegalEntityScoped;

    public const TYPES = ['income', 'expense', 'asset', 'liability', 'equity'];

    public $timestamps = false;

    protected $table = 'legal_accounting_entries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['entry_date' => 'date', 'debit' => 'string', 'credit' => 'string'];
    }

    /** What counts: the lines of files somebody accepted and nobody has taken back. */
    public function scopeAccepted(Builder $query): Builder
    {
        return $query->whereHas('import', static fn (Builder $import): Builder => $import->where('state', LegalAccountingImport::ACCEPTED));
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(LegalAccountingImport::class, 'legal_accounting_import_id');
    }
}
