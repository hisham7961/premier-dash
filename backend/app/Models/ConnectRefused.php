<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A row or a message that could not be taken in, kept aside with the reason. The value that was wrong is not in it. */
class ConnectRefused extends Model
{
    use LegalEntityScoped;

    public const ROW = 'row';

    public const MESSAGE = 'message';

    public const KINDS = [self::ROW, self::MESSAGE];

    public const OPEN = 'open';

    /** It came in after all. */
    public const PLAYED = 'played';

    /** Somebody said that it need not come in. */
    public const GIVEN_UP = 'given_up';

    public const STATES = [self::OPEN, self::PLAYED, self::GIVEN_UP];

    protected $table = 'connect_refused';

    protected $guarded = ['id'];

    protected $attributes = ['kind' => self::ROW, 'state' => self::OPEN, 'times' => 1];

    protected function casts(): array
    {
        return ['times' => 'integer', 'first_at' => 'immutable_datetime', 'last_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class);
    }

    /** @return BelongsTo<User, $this> */
    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by')->withTrashed();
    }
}
