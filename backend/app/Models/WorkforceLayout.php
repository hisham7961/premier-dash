<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The house of an office in one version. The current one and those before are never rewritten; a draft is its maker's. */
class WorkforceLayout extends Model
{
    use KeptInAnOffice;

    public const DRAFT = 'draft';

    public const CURRENT = 'current';

    public const PAST = 'past';

    /** @var list<string> */
    public const STATES = [self::DRAFT, self::CURRENT, self::PAST];

    protected $guarded = ['id'];

    protected $attributes = ['empty' => '{}', 'told' => '[]'];

    protected function casts(): array
    {
        return ['body' => 'array', 'empty' => 'array', 'told' => 'array', 'number' => 'integer', 'from_number' => 'integer', 'seen_number' => 'integer', 'lock_version' => 'integer', 'published_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> nobody where the office did it by itself */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }
}
