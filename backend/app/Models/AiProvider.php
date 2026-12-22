<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ai\Privacy\Classification;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A provider the gateway can route to.
 *
 * The only interesting thing on it is `max_classification`, which is where "this company's
 * customer names may leave the building through here" is written down. It starts at `none`:
 * approved for nothing. A provider added to the registry can be reached by nothing until
 * somebody decides otherwise and the record says who and when.
 */
class AiProvider extends Model
{
    use HasFactory;

    /**
     * The deterministic stand-in used in development and demo mode.
     *
     * It answers from fixtures, costs nothing and reaches no network, which is why it is the
     * one provider that does not need a verified generation behind it. Everything it returns
     * is labelled as a mock answer; the brief forbids ever passing one off as a real one.
     */
    public const KIND_MOCK = 'mock';

    protected $guarded = ['id'];

    /**
     * The same defaults the table carries, so a model created through Eloquent reports them
     * before it is read back. Without this a freshly created provider answers `null` to "are
     * you enabled" and "what are you approved for", and null read as a permission is how a
     * provider nobody approved gets used once.
     */
    protected $attributes = [
        'is_local' => false,
        'max_classification' => Classification::NONE,
        'is_enabled' => false,
    ];

    protected function casts(): array
    {
        return [
            'is_local' => 'boolean',
            'is_enabled' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    /** @return HasMany<AiModel, $this> */
    public function models(): HasMany
    {
        return $this->hasMany(AiModel::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    /**
     * What this provider is approved for, read fail-closed.
     *
     * The column defaults to `none` in the database, but a row created through Eloquent does
     * not carry a database default until it is read back — so the attribute is null on a model
     * that was just created and never refreshed. Null read as "no ceiling" is the worst
     * possible reading, so anything unrecognised resolves to `none`: approved for nothing.
     */
    public function classificationCeiling(): string
    {
        $ceiling = (string) ($this->max_classification ?? '');

        return in_array($ceiling, Classification::ceilings(), true) ? $ceiling : Classification::NONE;
    }

    /** May data of this classification be sent to this provider? */
    public function mayReceive(string $classification): bool
    {
        return $this->is_enabled
            && ! Classification::exceeds($classification, $this->classificationCeiling());
    }

    public function isMock(): bool
    {
        return (string) $this->kind === self::KIND_MOCK;
    }

    /** Approved for nothing — the state every provider starts in. */
    public function approvedForNothing(): bool
    {
        return $this->classificationCeiling() === Classification::NONE;
    }
}
