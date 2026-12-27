<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A connector while it is being written: by a person, or proposed from a published description or from pages of
 * documentation. Nothing is read by it. Handed in, it becomes a version.
 */
class ConnectProposal extends Model
{
    use LegalEntityScoped;

    public const OPEN = 'open';

    /** Pages of documentation are being read for it. */
    public const READING = 'reading';

    public const WRITTEN = 'written';

    public const DROPPED = 'dropped';

    public const STATES = [self::OPEN, self::READING, self::WRITTEN, self::DROPPED];

    public const BY_A_PERSON = 'person';

    public const FROM_A_CONTRACT = 'contract';

    public const FROM_A_DESCRIPTION = 'description';

    public const FROM_PAGES = 'pages';

    public const FROM_A_VERSION = 'version';

    public const ORIGINS = [self::BY_A_PERSON, self::FROM_A_CONTRACT, self::FROM_A_DESCRIPTION, self::FROM_PAGES, self::FROM_A_VERSION];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::OPEN, 'lines' => '[]', 'left_out' => '{}', 'proven' => '{}', 'pages' => '[]', 'lock_version' => 1];

    protected function casts(): array
    {
        return ['told' => 'array', 'lines' => 'array', 'left_out' => 'array', 'proven' => 'array', 'authors' => 'array', 'pages' => 'array', 'lock_version' => 'integer'];
    }

    /** @return BelongsTo<ConnectManifest, $this> */
    public function follows(): BelongsTo
    {
        return $this->belongsTo(ConnectManifest::class, 'follows_id');
    }

    /** @return BelongsTo<ConnectManifest, $this> */
    public function became(): BelongsTo
    {
        return $this->belongsTo(ConnectManifest::class, 'became_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }
}
