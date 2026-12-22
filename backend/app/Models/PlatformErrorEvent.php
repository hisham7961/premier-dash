<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One occurrence of a fault, with the scrubbed context that was in scope.
 *
 * `context` is written by the capturer AFTER its privacy policy has been applied, so this model
 * never scrubs anything itself — a model that scrubbed on read would be a model whose unscrubbed
 * column is one `->getAttributes()` away from a log line.
 */
class PlatformErrorEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'occurred_at' => 'immutable_datetime',
            'status' => 'integer',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(PlatformErrorGroup::class, 'platform_error_group_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * The scrubbed trace, as a list of lines.
     *
     * @return list<string>
     */
    public function trace(): array
    {
        $context = is_array($this->context) ? $this->context : [];
        $trace = $context['trace'] ?? [];

        if (! is_array($trace)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $line): string => is_string($line) ? $line : '',
            $trace,
        ), static fn (string $line): bool => $line !== ''));
    }
}
