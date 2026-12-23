<?php

declare(strict_types=1);

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * What a specific Odoo database actually exposes to the integration user.
 *
 * Written by the discovery command, read by every mapper and by the UI so that a feature
 * backed by an absent model or field is disabled rather than showing fabricated data.
 */
class OdooCapability extends Model
{
    use HasFactory;

    /** Odoo has no such model on this database. */
    public const NOT_INSTALLED = 'not_installed';

    /** It has one, and the integration user may not read it. */
    public const NOT_PERMITTED = 'not_permitted';

    /** It can be read, and a field it cannot be copied without is not offered. */
    public const FIELDS_MISSING = 'fields_missing';

    /** @var (Closure(string, array<string, mixed>): list<string>)|null which fields a model cannot be copied without and lacks */
    private static ?Closure $cannotDoWithout = null;

    protected $guarded = ['id'];

    /**
     * What is read from Odoo is decided where Odoo is read, and a record does not reach there for it.
     * That part says it here when the application starts.
     *
     * It is given the model and the fields Odoo offers, because a field may stand under another name.
     *
     * @param  Closure(string, array<string, mixed>): list<string>  $missingFrom
     */
    public static function cannotDoWithout(Closure $missingFrom): void
    {
        self::$cannotDoWithout = $missingFrom;
    }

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

    /** Why this model cannot be copied from this account, or null where it can. */
    public function obstacle(): ?string
    {
        return match (true) {
            ! $this->available => self::NOT_INSTALLED,
            ! $this->readable => self::NOT_PERMITTED,
            $this->requiredButMissing() !== [] => self::FIELDS_MISSING,
            default => null,
        };
    }

    /** @return list<string> */
    public function requiredButMissing(): array
    {
        $missingFrom = self::$cannotDoWithout ?? throw new LogicException('Nobody has said which fields a model cannot be copied without.');

        return $missingFrom((string) $this->model, $this->fields ?? []);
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
