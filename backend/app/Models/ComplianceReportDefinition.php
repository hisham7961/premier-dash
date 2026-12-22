<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A compliance report kept under a name. It stores the question and never an answer.
 *
 * @property array<int, string> $columns
 * @property array<string, mixed> $filters
 */
class ComplianceReportDefinition extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['columns' => 'array'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** No filter at all is an empty object, not an empty list. */
    protected function filters(): Attribute
    {
        return Attribute::make(
            get: static fn (?string $stored): array => (array) json_decode($stored ?? '{}', true),
            set: static fn (?array $filters): string => (string) json_encode((object) ($filters ?? []), JSON_UNESCAPED_UNICODE),
        );
    }
}
