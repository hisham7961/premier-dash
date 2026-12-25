<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** That somebody was told something: who, through which employee, for what and which items. Never what they say. */
class WorkforceKnowledgeRead extends Model
{
    use KeptInAnOffice;

    public const RECALL = 'recall';

    public const SEARCH = 'search';

    public const OPENED = 'opened';

    public const PREVIEW = 'preview';

    /** @var list<string> */
    public const PURPOSES = [self::RECALL, self::SEARCH, self::OPENED, self::PREVIEW];

    public $timestamps = false;

    protected $table = 'workforce_knowledge_reads';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['items' => 'array', 'read_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function reader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'deployment_id');
    }
}
