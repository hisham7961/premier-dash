<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One use of a skill in an office: which, on whose behalf, how it ended, what it rested on and what it cost. It says
 * neither what was asked nor what came out. Only added to, by `SkillDesk`.
 *
 * @property string $skill_key
 * @property int $version
 * @property int $on_behalf_of
 * @property int|null $deployment_id
 * @property int|null $order_id
 * @property string $state
 * @property string|null $why
 * @property int $took_ms
 * @property array<string, int> $sources
 * @property list<array{kind: string, id: int}> $made
 * @property list<string> $rests_on
 * @property array{covered: int, of: int, what: string}|null $coverage
 * @property string|null $cost
 * @property string|null $cost_currency
 * @property CarbonImmutable $used_at
 */
class WorkforceSkillUse extends Model
{
    use KeptInAnOffice;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sources' => 'array', 'made' => 'array', 'rests_on' => 'array', 'coverage' => 'array', 'used_at' => 'immutable_datetime', 'version' => 'integer', 'took_ms' => 'integer'];
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'deployment_id');
    }
}
