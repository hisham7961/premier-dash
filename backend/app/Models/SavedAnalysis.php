<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved question. LOCAL only; never written to Odoo.
 *
 * The row holds a question, not an answer: registry identifiers, a period, a grain,
 * filters, a tax presentation and a sort. It carries no authority — every execution
 * revalidates the definition against the reader running it, so sharing a saved analysis
 * shares the question and never the data behind it.
 */
class SavedAnalysis extends Model
{
    use HasFactory;

    /** The shape of `definition`, so a later format change can migrate rather than misread. */
    public const DEFINITION_VERSION = 1;

    public const KIND_ANALYSIS = 'analysis';

    public const KIND_REPORT = 'report';

    /** Put together for an authority. Written and read by `CustomReport` alone, so it is not one a caller may ask for by name. */
    public const KIND_CUSTOM = 'custom_report';

    public const KINDS = [self::KIND_ANALYSIS, self::KIND_REPORT];

    protected $table = 'saved_analyses';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'definition' => 'array',
            'definition_version' => 'integer',
            'shared' => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Whether this reader may run it: their own, or one somebody chose to share.
     *
     * Running it still resolves every metric, dimension and company against this reader.
     */
    public function isVisibleTo(User $user): bool
    {
        return $this->user_id === $user->id || $this->shared;
    }

    /** Only the author may rename, redefine, share or delete it. */
    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }
}
