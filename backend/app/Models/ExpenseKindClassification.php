<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What kind of expense one account is for in one company, on the days it says, where Odoo does not say.
 *
 * A row is never rewritten. One that a later one takes days from is marked as replaced, and the days
 * that were left to it stand on a row of their own that says which it was carried from.
 */
class ExpenseKindClassification extends Model
{
    use CompanyScoped;

    public const PROPOSED = 'proposed';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const REPLACED = 'replaced';

    public const WITHDRAWN = 'withdrawn';

    /** A later one, approved here, took some of its days. */
    public const BY_ANOTHER = 'classification';

    /** Odoo says the kind itself now, and what it says stands. */
    public const BY_THE_SOURCE = 'source';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'valid_from' => 'immutable_date',
            'valid_to' => 'immutable_date',
            'decided_at' => 'immutable_datetime',
            'replaced_at' => 'immutable_datetime',
            'applied_at' => 'immutable_datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(AccountingAccount::class, 'accounting_account_id')->withoutGlobalScopes();
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by')->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
