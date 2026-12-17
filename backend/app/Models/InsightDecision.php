<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One reader's decision about one finding - dismissed, saved, or marked for follow-up.
 *
 * Premier's own record of a person's reading, not business data, which is why it is not
 * `CompanyScoped`: the row belongs to a user and carries no figures, and every read is narrowed to
 * `user_id` instead. The companies the finding was about are stored for display and audit, and the
 * finding itself is recomputed rather than copied - see the migration's own note.
 */
final class InsightDecision extends Model
{
    use HasFactory;

    public const DISMISSED = 'dismissed';

    public const SAVED = 'saved';

    public const FOLLOW_UP = 'follow_up';

    /** @var list<string> */
    public const STATES = [self::DISMISSED, self::SAVED, self::FOLLOW_UP];

    protected $fillable = [
        'user_id',
        'fingerprint',
        'kind',
        'subject',
        'period_start',
        'period_end',
        'company_ids',
        'state',
        'note',
        'follow_up_on',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'follow_up_on' => 'date',
            'company_ids' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
