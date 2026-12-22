<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A link to one room of one company, made for one person and never shown again.
 *
 * Whoever holds it is a guest of that room and of nothing else. They have no account here.
 */
class LegalDataRoomLink extends Model
{
    use LegalEntityScoped;

    public const STANDING = 'standing';

    public const EXPIRED = 'expired';

    public const REVOKED = 'revoked';

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'first_opened_at' => 'datetime',
            'last_opened_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function state(): string
    {
        return match (true) {
            $this->revoked_at !== null => self::REVOKED,
            $this->expires_at->isPast() => self::EXPIRED,
            default => self::STANDING,
        };
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(LegalDataRoom::class, 'legal_data_room_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by')->withTrashed();
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by')->withTrashed();
    }
}
