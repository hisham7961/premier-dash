<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One paper in a data room, at the version it had when it was put there, and what may be done with it.
 */
class LegalDataRoomDocument extends Model
{
    use LegalEntityScoped;

    /** Read on the page. */
    public const VIEW = 'view';

    /** Read, and printed from the page. */
    public const PRINT = 'print';

    /** Read, printed and taken away as a file, as many times as was agreed. */
    public const DOWNLOAD = 'download';

    /** @var list<string> */
    public const ALLOWS = [self::VIEW, self::PRINT, self::DOWNLOAD];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'download_limit' => 'integer',
            'downloads' => 'integer',
            'removed_at' => 'datetime',
        ];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(LegalDataRoom::class, 'legal_data_room_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    public function adder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by')->withTrashed();
    }

    /**
     * Those still in the room.
     *
     * @param  Builder<LegalDataRoomDocument>  $query
     */
    public function scopeKept(Builder $query): void
    {
        $query->whereNull('removed_at');
    }

    /**
     * Those somebody agreed to send out, which are all a recipient ever learns of.
     *
     * @param  Builder<LegalDataRoomDocument>  $query
     */
    public function scopeReleased(Builder $query): void
    {
        $query->whereNull('removed_at')->whereNotNull('approval_id');
    }

    public function downloadsLeft(): int
    {
        return max(0, (int) $this->download_limit - (int) $this->downloads);
    }
}
