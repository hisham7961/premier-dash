<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Support\CalculationArtifacts;
use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\KeptOverOneBook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One calculation, exactly as it came out.
 *
 * Written once and never edited: a trigger refuses the update. `payload` is canonical text, so the
 * bytes that were digested are the bytes that are read back. See
 * {@see CalculationArtifacts} for how one is keyed.
 */
class CalculationArtifact extends Model
{
    use CompanyScoped;
    use KeptOverOneBook;

    public $timestamps = false;

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'metric_ids' => 'array',
            'rule_pack_versions' => 'array',
            'inputs' => 'array',
            'record_references' => 'array',
            'as_of' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /**
     * The stored answer, read back.
     *
     * @return array<string, mixed>
     */
    public function answer(): array
    {
        return (array) json_decode((string) $this->payload, true, 512, JSON_THROW_ON_ERROR);
    }
}
