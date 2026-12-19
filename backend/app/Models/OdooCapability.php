<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a specific Odoo database actually exposes to the integration user.
 *
 * Written by the discovery command, read by every mapper and by the UI so that a feature
 * backed by an absent model or field is disabled rather than showing fabricated data.
 */
class OdooCapability extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'available' => 'boolean',
            'readable' => 'boolean',
            'fields' => 'array',
            'missing_fields' => 'array',
            'probed_at' => 'datetime',
            'shape_change' => 'array',
            'shape_changed_at' => 'datetime',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(OdooConnection::class, 'odoo_connection_id');
    }

    public function hasField(string $field): bool
    {
        return $this->available && isset(($this->fields ?? [])[$field]);
    }

    /**
     * @param  list<string>  $candidates
     * @return list<string>
     */
    public function presentFields(array $candidates): array
    {
        $fields = $this->fields ?? [];

        return array_values(array_filter($candidates, fn (string $f) => isset($fields[$f])));
    }
}
