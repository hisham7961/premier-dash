<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Tax\LossSchedule;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\TaxLedgerEntry;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * What this business's taxable result came to for one period — V4 §10, R10.17.
 *
 * Signed: negative is a loss arising, positive is a profit that losses may be set against, and
 * nought is a period with neither. One row rather than a losses table and a profits table, because
 * a period has one result and two tables could both claim to hold it.
 *
 * It is the period's own result, before any loss brought forward is taken off it. That is the
 * schedule's to do, and a figure recorded after it would have the same loss taken twice.
 *
 * It is asserted and not derived. Accounting profit is not taxable profit — the adjustments a tax
 * law makes to it are exactly what this platform holds no approved rule for — so a figure taken
 * from the books here would be the wrong figure under a right-looking name.
 *
 * {@see LossSchedule} is the only reader. It stores nothing: the balance
 * carried forward is worked out from these rows and the rules in force each time it is asked.
 */
class LegalTaxPeriodResult extends Model
{
    use HasFactory;
    use LegalEntityScoped;
    use TaxLedgerEntry;

    protected $fillable = [
        'legal_entity_id',
        'jurisdiction_id',
        'tax_type',
        'period_from',
        'period_to',
        'result',
        'currency_code',
        'basis',
        'basis_ar',
        'status',
        'content_digest',
        'proposed_by',
        'proposed_at',
        'decided_by',
        'decided_at',
        'decision_note',
        'supersedes_id',
        'superseded_by_id',
    ];

    public static function figureColumn(): string
    {
        return 'result';
    }

    public static function claimColumns(): array
    {
        return ['basis', 'basis_ar'];
    }
}
