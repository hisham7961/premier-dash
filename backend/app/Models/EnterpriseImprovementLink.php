<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What an improvement hangs on, by its number: the record stays where it is. A case or a leak hangs on one that is alive and on no other. */
class EnterpriseImprovementLink extends Model
{
    use LegalEntityScoped;

    public const INCIDENT = 'incident';

    public const CASE = 'case';

    public const LEAK = 'leak';

    public const OPPORTUNITY = 'opportunity';

    public const DECISION = 'decision';

    public const TASK = 'task';

    public const PROJECT = 'project';

    public const HYPOTHESIS = 'hypothesis';

    public const SCENARIO = 'scenario';

    public const KINDS = [self::INCIDENT, self::CASE, self::LEAK, self::OPPORTUNITY, self::DECISION, self::TASK, self::PROJECT, self::HYPOTHESIS, self::SCENARIO];

    /** Those that are money, and so in one place only. */
    public const MONEY = [self::CASE, self::LEAK];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['record_id' => 'integer', 'holds' => 'boolean', 'came_before' => 'decimal:6', 'added_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<EnterpriseImprovement, $this> */
    public function improvement(): BelongsTo
    {
        return $this->belongsTo(EnterpriseImprovement::class, 'enterprise_improvement_id');
    }
}
