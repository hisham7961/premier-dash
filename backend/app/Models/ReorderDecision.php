<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * LOCAL ONLY. What an owner decided about one reorder recommendation, and when, and who.
 *
 * V3 §34 asks for local approval, rejection and notes, and forbids marking a recommendation as
 * ordered without evidence or an explicit local status. Both halves are structural here: nothing
 * writes to Odoo, nothing is read from it, and the row carries no `odoo_connection_id`, no
 * `odoo_id` and no `synced_at` — the three columns every mirror table has. A purchase order
 * appearing in Odoo does not set `ordered`; a person does.
 *
 * Append-only. A decision is about a figure and the figure moves, so each one keeps the quantity,
 * point, cost and risk it was taken against, and the current decision for a product is the latest
 * row rather than a column somebody overwrote.
 */
class ReorderDecision extends Model
{
    use HasFactory;

    /** The owner intends to buy this. */
    public const APPROVED = 'approved';

    /** The owner has decided not to. */
    public const REJECTED = 'rejected';

    /**
     * The owner has placed the order, in their own purchasing system.
     *
     * §34's "explicit local status": somebody set this, on this row, with their name on it. It is
     * never inferred from a purchase order turning up in the mirror, because a purchase order in
     * Odoo for the same product in the same week is not evidence that *this* recommendation was
     * acted on — and a figure that quietly marks itself done is the one nobody checks.
     */
    public const ORDERED = 'ordered';

    /** The decision is withdrawn: appended rather than deleted, so the history survives it. */
    public const CLEARED = 'cleared';

    public const STATUSES = [self::APPROVED, self::REJECTED, self::ORDERED, self::CLEARED];

    /** The statuses that say something is still to be bought. */
    public const OPEN = [self::APPROVED];

    protected $table = 'reorder_decisions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'decided_at' => 'immutable_datetime',
            'quantity' => 'decimal:6',
            'reorder_point' => 'decimal:6',
            'cost' => 'decimal:6',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
