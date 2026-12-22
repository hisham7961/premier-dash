<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One step of a run: what it looked at, what it made, and what it could not do.
 *
 * The database refuses a step that is marked as done and lists something it left undone.
 */
class LegalOfficerStep extends Model
{
    use LegalEntityScoped;

    public const RUNNING = 'running';

    public const DONE = 'done';

    /** It looked, and there was nothing to do. */
    public const NOTHING = 'nothing';

    /** It did some of it. What it could not do is listed on it. */
    public const PARTLY = 'partly';

    /** It was not allowed, now. */
    public const REFUSED = 'refused';

    public const FAILED = 'failed';

    /** @var list<string> */
    public const STATES = [self::RUNNING, self::DONE, self::NOTHING, self::PARTLY, self::REFUSED, self::FAILED];

    /** A step that is not taken again when its run is taken up. */
    public const SETTLED = [self::DONE, self::NOTHING, self::PARTLY, self::REFUSED];

    protected $guarded = ['id'];

    protected $attributes = ['seen' => '[]', 'left_undone' => '[]'];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'seen' => 'array',
            'left_undone' => 'array',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(LegalOfficerRun::class, 'legal_officer_run_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(LegalOfficerItem::class);
    }
}
