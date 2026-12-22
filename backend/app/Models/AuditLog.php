<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\AuditSeal;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only record of who did what. Secrets are redacted before the write.
 *
 * "Append-only" is enforced here, not merely intended. There is no endpoint that edits or
 * deletes an entry, but an endpoint is not the only way code reaches a model: a future
 * cleanup command, a cascade, or a well-meant `update()` somewhere would all go through
 * Eloquent. A trail that can be tidied up is not a trail, so the model refuses both, and so does
 * the table itself for whatever reaches it another way. An entry carries a mark made when it was
 * written, which is how a change made round both is found.
 */
class AuditLog extends Model
{
    use HasFactory;

    protected $table = 'audit_logs';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::creating(static function (AuditLog $entry): void {
            // The moment is part of what is marked, so it is settled here and not by the table.
            $entry->created_at ??= now();
            $entry->seal = AuditSeal::ofEntry($entry);
        });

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
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
