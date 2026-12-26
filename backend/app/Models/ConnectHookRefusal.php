<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How often on a day something was turned away at a door for one reason. Nothing of what came is kept. */
class ConnectHookRefusal extends Model
{
    use LegalEntityScoped;

    public const NOT_SIGNED = 'not_signed';

    public const SIGNED_WRONGLY = 'signed_wrongly';

    public const MOMENT_MISSING = 'moment_missing';

    /** Signed well, and at another time than ours: an old one that is sent again, or a clock that is wrong. */
    public const MOMENT_OFF = 'moment_off';

    public const NOT_READABLE = 'not_readable';

    public const WHY = [self::NOT_SIGNED, self::SIGNED_WRONGLY, self::MOMENT_MISSING, self::MOMENT_OFF, self::NOT_READABLE];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['on_day' => 'immutable_date', 'times' => 'integer', 'off_by' => 'integer', 'first_at' => 'immutable_datetime', 'last_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<ConnectHook, $this> */
    public function hook(): BelongsTo
    {
        return $this->belongsTo(ConnectHook::class, 'connect_hook_id');
    }
}
