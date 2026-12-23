<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Closing\ChecklistItem;
use App\Domain\Legal\Closing\ChecklistRegistry;
use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\KeptOverOneBook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A recorded completion of one declared checklist item — V4 §12 R12.3.
 *
 * The row exists **only** where somebody has said the item is done. There is no row for an
 * outstanding item and no status column that could hold one, because the items themselves are
 * declared in {@see ChecklistRegistry} and R12.3 forbids one being created from request input.
 *
 * The consequence is the one §12 asks for: the outstanding set is the registry minus these rows, so
 * it cannot drift from what is stored, and an item nobody has recorded reads as *unknown* rather
 * than as *satisfied*. §35's "unknown is not compliant" is therefore the default state of this table
 * rather than a rule a presenter has to remember.
 *
 * ## A key the registry no longer declares
 *
 * {@see self::definition()} answers null for it, and the presenter reports it as retired rather
 * than dropping it. A completion recorded against an item that has since been withdrawn from the
 * registry is still a thing a named person did on a date, and a close whose history silently loses
 * steps is a close nobody can reconstruct.
 */
class ClosingChecklistItem extends Model
{
    use CompanyScoped;
    use KeptOverOneBook;

    protected $table = 'legal_closing_checklist_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
        ];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(ClosingPeriod::class, 'closing_period_id');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by')->withTrashed();
    }

    /** What the registry says this key is, or null where it no longer declares one. */
    public function definition(): ?ChecklistItem
    {
        return ChecklistRegistry::get((string) $this->item_key);
    }
}
