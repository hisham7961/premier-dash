<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a template of an office said in one version. It is never written over. */
class WorkforceTemplateVersion extends Model
{
    use KeptInAnOffice;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $attributes = ['written_by' => '[]'];

    protected function casts(): array
    {
        return ['terms' => 'array', 'written_by' => 'array', 'office_id' => 'integer', 'number' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    /** @return list<int> everybody whose words it holds. Nobody approves a template, so they go along with its words */
    public function writers(): array
    {
        return array_values(array_unique([(int) $this->made_by, ...array_map(intval(...), $this->written_by)]));
    }

    /** @return BelongsTo<User, $this> */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }
}
