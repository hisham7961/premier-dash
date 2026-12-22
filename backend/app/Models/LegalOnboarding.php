<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How far somebody has got in entering a company, and what they said they would come back to. */
class LegalOnboarding extends Model
{
    use LegalEntityScoped;

    /** The company runs on Odoo here. A second person confirms which one it is. */
    public const IN_ODOO = 'in_odoo';

    /** The company exists and its books are kept somewhere else. */
    public const WITHOUT_ODOO = 'without_odoo';

    /** The company does not exist yet. */
    public const PLANNED = 'planned';

    /** Brought in from the companies that were already here, by a command and nobody's hand. */
    public const BROUGHT_IN = 'brought_in';

    /** The three a person can choose. */
    public const WAYS = [self::IN_ODOO, self::WITHOUT_ODOO, self::PLANNED];

    protected $table = 'legal_onboardings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['steps' => 'array', 'finished_at' => 'datetime'];
    }

    public function scopeUnfinished(Builder $query): Builder
    {
        return $query->whereNull('finished_at');
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by')->withTrashed();
    }

    public function finishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finished_by')->withTrashed();
    }
}
