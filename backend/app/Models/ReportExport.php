<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Support\KeptFile;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A generated export file. The download URL is keyed on an unguessable token and expires;
 * the token is checked together with the requesting user, so a leaked URL alone is useless.
 */
class ReportExport extends Model
{
    use HasFactory;

    /**
     * The whole status vocabulary, in one place because three files used to each believe in
     * a different one: the table's own comment said `ready`, the runner wrote `completed`,
     * and the pruner looked for `ready`, which is why no export file was ever deleted.
     */
    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public const EXPIRED = 'expired';

    /** The states in which a file may exist on disk and so may need pruning. */
    public const HOLDS_A_FILE = [self::COMPLETED];

    /** Why a file is kept past the retention window. See `ReportRunner::hold()`. */
    public const HELD_FOR_CLOSING = 'closing_package';

    public const HELD_FOR_FILING = 'filing';

    /** An adviser was asked to put their name under it. */
    public const HELD_FOR_REVIEW = 'adviser_review';

    /** The states from which the work can still be asked to stop. */
    public const IN_FLIGHT = [self::QUEUED, self::RUNNING];

    /** The file was encrypted with the application's own key before it reached the disk. */
    public const SEALED_WITH_APP_KEY = 'app_key';

    protected $guarded = ['id'];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'expires_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'queued_at' => 'datetime',
            'cancel_requested_at' => 'datetime',
            'validation' => 'array',
            'held_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The companies whose figures are in this file, as the request that asked for it recorded them.
     *
     * @return list<int>
     */
    public function companyIds(): array
    {
        $companies = is_array($this->filters) ? $this->filters['companies'] ?? [] : [];

        return array_values(array_unique(array_map(intval(...), array_filter((array) $companies, is_numeric(...)))));
    }

    /**
     * The legal entities this file is about, as the request that asked for it recorded them.
     *
     * @return list<int>
     */
    public function legalEntityIds(): array
    {
        $filters = is_array($this->filters) ? $this->filters : [];
        $named = [$filters['legal_entity_id'] ?? null, ...(array) ($filters['legal_entity_ids'] ?? [])];

        return array_values(array_unique(array_map(intval(...), array_filter($named, is_numeric(...)))));
    }

    /**
     * The file as it was made, or null where there is none on the disk.
     *
     * The only way to what is in it: on the disk it is sealed. Whoever calls this has already asked
     * whether the reader may have it.
     */
    public function file(): ?KeptFile
    {
        return KeptFile::on(self::disk(), $this->file_path, $this->encryption !== null);
    }

    public static function disk(): string
    {
        return (string) config('premier.exports.disk', 'local');
    }

    public function isDownloadable(): bool
    {
        return $this->status === self::COMPLETED
            && $this->file_path !== null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
