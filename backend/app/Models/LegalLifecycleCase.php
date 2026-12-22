<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The work of forming one company, or of closing one.
 *
 * It follows what registrars, banks and tax offices do and does none of it. A case with every step
 * finished has formed nothing: the company exists when its registrar's proof is on file.
 */
class LegalLifecycleCase extends Model
{
    use LegalEntityScoped;

    public const INCORPORATION = 'incorporation';

    public const DISSOLUTION = 'dissolution';

    public const KINDS = [self::INCORPORATION, self::DISSOLUTION];

    public const FINISHED = 'finished';

    public const GIVEN_UP = 'given_up';

    protected $table = 'legal_lifecycle_cases';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['opened_on' => 'date', 'closed_on' => 'date'];
    }

    public function isOpen(): bool
    {
        return $this->closed_on === null;
    }

    public function stages(): HasMany
    {
        return $this->hasMany(LegalLifecycleStage::class)->orderBy('position')->orderBy('id');
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by')->withTrashed();
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by')->withTrashed();
    }
}
