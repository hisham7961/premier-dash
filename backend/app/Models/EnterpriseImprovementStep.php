<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What happened to an improvement, by whom and why. Written once. */
class EnterpriseImprovementStep extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['with' => 'array', 'made_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<EnterpriseImprovement, $this> */
    public function improvement(): BelongsTo
    {
        return $this->belongsTo(EnterpriseImprovement::class, 'enterprise_improvement_id');
    }

    /** @return BelongsTo<User, $this> */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }
}
