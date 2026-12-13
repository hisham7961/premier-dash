<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only record of who did what. Secrets are redacted before the write.
 *
 * "Append-only" is enforced here, not merely intended. There is no endpoint that edits or
 * deletes an entry, but an endpoint is not the only way code reaches a model: a future
 * cleanup command, a cascade, or a well-meant `update()` somewhere would all go through
 * Eloquent. A trail that can be tidied up is not a trail, so the model refuses both.
 */
class AuditLog extends Model
{
    use HasFactory;

    protected $table = 'audit_logs';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new \LogicException('Audit log entries cannot be modified.');
        });

        static::deleting(static function (): never {
            throw new \LogicException('Audit log entries cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'context' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
