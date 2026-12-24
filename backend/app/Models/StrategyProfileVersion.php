<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * What was known about a company when somebody approved it. The database refuses a change of one; what has
 * become different is the next version. Read through `CompanyKnowledge`.
 */
class StrategyProfileVersion extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'content' => 'array', 'approved_at' => 'immutable_datetime'];
    }

    /**
     * Write the next version of a company.
     *
     * @param  array<string, list<Statement>>  $sections  by `Section`
     */
    public static function make(LegalEntity $company, array $sections, User $by, ?string $note = null): self
    {
        return DB::transaction(static function () use ($company, $sections, $by, $note): self {
            // Two people approving at once write two versions, one after the other.
            LegalEntity::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();

            return self::query()->create([
                'legal_entity_id' => $company->id,
                'version' => 1 + (int) self::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->max('version'),
                'content' => array_map(static fn (array $statements): array => array_map(static fn (Statement $one): array => $one->toKept(), $statements), $sections),
                'digest' => Knowledge::digestOf($sections),
                'approved_by' => $by->id,
                'approved_at' => now(),
                'note' => $note,
            ]);
        });
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }
}
