<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An account at a provider, held by one company. It is only ever read from. Its secret stands in a table of its own and
 * never here; whose the things found in it are is said by each {@see ConnectSource}.
 */
class ConnectAccount extends Model
{
    use LegalEntityScoped;

    public const SHIPPED = 'shipped';

    public const WRITTEN = 'written';

    public const FILE = 'file';

    /** Whether its reader comes with the platform, was written here, or is a table brought in by hand. */
    public const ORIGINS = [self::SHIPPED, self::WRITTEN, self::FILE];

    public const DRAFT = 'draft';

    public const VALIDATED = 'validated';

    public const AUTHORISED = 'authorised';

    public const TESTED = 'tested';

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const NEEDS_AUTHORITY = 'needs_authority';

    public const DISCONNECTED = 'disconnected';

    public const RETIRED = 'retired';

    public const STATES = [self::DRAFT, self::VALIDATED, self::AUTHORISED, self::TESTED, self::ACTIVE, self::PAUSED, self::NEEDS_AUTHORITY, self::DISCONNECTED, self::RETIRED];

    /** Ended by a person. Whoever wants it again begins a new one. */
    public const OVER = [self::DISCONNECTED, self::RETIRED];

    protected $guarded = ['id'];

    protected $attributes = ['origin' => self::SHIPPED, 'settings' => '{}', 'state' => self::DRAFT, 'lock_version' => 1];

    public function isOver(): bool
    {
        return in_array($this->state, self::OVER, true);
    }

    protected function casts(): array
    {
        return [
            'manifest_version' => 'integer', 'version_before' => 'integer', 'lock_version' => 'integer', 'rights_allowed' => 'array', 'proven_at' => 'immutable_datetime',
            'state_at' => 'immutable_datetime', 'asked_at' => 'immutable_datetime', 'answered_at' => 'immutable_datetime', 'failing_since' => 'immutable_datetime',
        ];
    }

    /**
     * What was typed about it, by the key of the setting. One without any is still named and not a list.
     *
     * @return Attribute<array<string, mixed>, array<string, mixed>>
     */
    protected function settings(): Attribute
    {
        return Attribute::make(
            get: static fn (?string $kept): array => (array) json_decode($kept ?? '{}', true),
            set: static fn (?array $given): string => (string) json_encode((object) ($given ?? [])),
        );
    }

    /** Why asking it does not work now. Null says that nothing failed, and `answered_at` alone that something worked. */
    public function ails(): ?string
    {
        return $this->failing_since === null ? null : $this->failing_why;
    }

    /** @return BelongsTo<LegalEntity, $this> who holds it */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    /** @return HasMany<ConnectSecret, $this> with those that ended; none of them shows what it is */
    public function secrets(): HasMany
    {
        return $this->hasMany(ConnectSecret::class);
    }

    /** @return HasMany<ConnectChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(ConnectChange::class);
    }

    /** @return HasMany<ConnectSource, $this> those of the companies in scope; what it holds for others is not told here */
    public function sources(): HasMany
    {
        return $this->hasMany(ConnectSource::class);
    }
}
