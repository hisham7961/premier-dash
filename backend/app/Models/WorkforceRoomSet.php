<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A room an office keeps to use it again: its walls and furniture, and nobody in it. Written by `Office\RoomSetDesk`. */
class WorkforceRoomSet extends Model
{
    use KeptInAnOffice;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['body' => 'array', 'archived_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }
}
