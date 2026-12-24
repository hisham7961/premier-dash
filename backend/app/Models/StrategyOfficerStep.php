<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\CompanyAuthority;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One piece of work of the officer: what it was, whether it was done, and why not.
 *
 * That there was such a piece everybody may see who sees the center there. What it came to names what a reader
 * has to hold, because it counts what rests on figures.
 *
 * @property list<string> $needs
 */
class StrategyOfficerStep extends Model
{
    use LegalEntityScoped;

    public const WAITING = 'waiting';

    public const WAITS_FOR_A_YES = 'waits_for_a_yes';

    public const AT_WORK = 'at_work';

    public const DONE = 'done';

    public const NOTHING = 'nothing';

    public const PARTLY = 'partly';

    public const REFUSED = 'refused';

    public const FAILED = 'failed';

    public const LEFT_OUT = 'left_out';

    public const STATES = [
        self::WAITING, self::WAITS_FOR_A_YES, self::AT_WORK, self::DONE, self::NOTHING, self::PARTLY, self::REFUSED, self::FAILED, self::LEFT_OUT,
    ];

    public const OWED = [self::WAITING, self::WAITS_FOR_A_YES, self::AT_WORK];

    protected $guarded = ['id'];

    protected $attributes = ['did' => '[]', 'could_not' => '[]', 'counts' => '{}', 'needs' => '[]', 'takes' => 0];

    protected function casts(): array
    {
        return [
            'due_on' => 'immutable_date', 'weight' => 'integer', 'takes' => 'integer', 'did' => 'array', 'could_not' => 'array', 'counts' => 'array', 'needs' => 'array',
            'begun_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime', 'answered_at' => 'immutable_datetime',
        ];
    }

    public function mayBeReadInFullBy(User $reader): bool
    {
        return array_filter($this->needs, fn (string $needed): bool => ! CompanyAuthority::holdsForEntity($reader, $needed, (int) $this->legal_entity_id)) === [];
    }

    /** @return BelongsTo<StrategyOfficerRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(StrategyOfficerRun::class, 'run_id');
    }

    /** @return BelongsTo<User, $this> */
    public function answeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by')->withTrashed();
    }
}
