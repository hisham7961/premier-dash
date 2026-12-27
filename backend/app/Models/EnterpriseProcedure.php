<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** How something is done in a company: its number, what kind it is, whom it is for and who answers for it. What it says stands in its versions. */
class EnterpriseProcedure extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const KINDS = ['procedure', 'policy', 'rule', 'lesson', 'guide'];

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['number' => 'integer', 'keeps_months' => 'integer'];
    }

    /** @return HasMany<EnterpriseProcedureVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(EnterpriseProcedureVersion::class)->orderByDesc('version');
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }
}
