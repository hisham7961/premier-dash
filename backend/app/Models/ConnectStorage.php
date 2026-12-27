<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;

/** The whole name of a storage a provider laid a report in, and whether somebody said yes to it for this one account. */
final class ConnectStorage extends Model
{
    use LegalEntityScoped;

    public const ASKED = 'asked';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const TAKEN_BACK = 'taken_back';

    public const STATES = [self::ASKED, self::APPROVED, self::REFUSED, self::TAKEN_BACK];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::ASKED];

    protected function casts(): array
    {
        return ['seen_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime'];
    }

    /** That somebody has said yes to one at the account of a reading since it stands still, for a question about `connect_runs`. */
    public static function approvedSince(Builder $yes): Builder
    {
        return $yes->from('connect_storages')->whereColumn('connect_storages.connect_account_id', 'connect_runs.connect_account_id')
            ->where('connect_storages.state', self::APPROVED)->whereColumn('connect_storages.decided_at', '>=', 'connect_runs.updated_at');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
