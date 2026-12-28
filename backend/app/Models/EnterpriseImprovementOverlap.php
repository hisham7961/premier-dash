<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** That two improvements may speak of the same money, and what a person said of it: how much of the later one is in the earlier one already, or that they have nothing to do with each other. */
class EnterpriseImprovementOverlap extends Model
{
    use LegalEntityScoped;

    public const ASKED = 'asked';

    public const SHARED = 'shared';

    public const APART = 'apart';

    public const STATES = [self::ASKED, self::SHARED, self::APART];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['said_at' => 'immutable_datetime', 'found_at' => 'immutable_datetime', 'share' => 'decimal:4'];
    }

    /** @return BelongsTo<EnterpriseImprovement, $this> */
    public function first(): BelongsTo
    {
        return $this->belongsTo(EnterpriseImprovement::class, 'first_id');
    }

    /** @return BelongsTo<EnterpriseImprovement, $this> */
    public function second(): BelongsTo
    {
        return $this->belongsTo(EnterpriseImprovement::class, 'second_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sayer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'said_by')->withTrashed();
    }
}
