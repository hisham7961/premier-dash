<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One turn of the legal officer over one legal person's file.
 *
 * Its steps are its checkpoint: a run that was cut off is taken up at the first step that has no end.
 * It is finished only when every step did everything it set out to, and anything less is said.
 */
class LegalOfficerRun extends Model
{
    use LegalEntityScoped;

    public const BY_SCHEDULE = 'schedule';

    public const ASKED = 'asked';

    public const RUNNING = 'running';

    public const FINISHED = 'finished';

    /** It got to the end, and something on the way could not be done. */
    public const INCOMPLETE = 'incomplete';

    /** It never got to the end. */
    public const FAILED = 'failed';

    /** It was not allowed to start. */
    public const REFUSED = 'refused';

    /** @var list<string> */
    public const STATES = [self::RUNNING, self::FINISHED, self::INCOMPLETE, self::FAILED, self::REFUSED];

    /** The states in which it is over. */
    public const ENDED = [self::FINISHED, self::INCOMPLETE, self::FAILED, self::REFUSED];

    protected $guarded = ['id'];

    protected $attributes = ['models' => '[]', 'operations' => '[]', 'company_ids' => '[]', 'left_out' => '[]', 'taken_up' => 1];

    protected function casts(): array
    {
        return [
            'models' => 'array',
            'operations' => 'array',
            'company_ids' => 'array',
            'left_out' => 'array',
            'taken_up' => 'integer',
            'started_at' => 'immutable_datetime',
            'due_on' => 'date',
            'seen_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function mandate(): BelongsTo
    {
        return $this->belongsTo(LegalOfficerMandate::class, 'legal_officer_mandate_id');
    }

    public function grantor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by')->withTrashed();
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    public function steps(): HasMany
    {
        return $this->hasMany(LegalOfficerStep::class)->orderBy('position');
    }

    public function items(): HasMany
    {
        return $this->hasMany(LegalOfficerItem::class);
    }
}
