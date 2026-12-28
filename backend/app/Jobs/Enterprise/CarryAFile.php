<?php

declare(strict_types=1);

namespace App\Jobs\Enterprise;

use App\Domain\Access\Permissions;
use App\Domain\Connect\Files\Takes;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Models\ConnectImport;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Throwable;

/** Looks a file through, takes it in or takes it back, for somebody who still may when their turn comes. */
final class CarryAFile implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    /** What is smaller is done while whoever brought it waits. */
    public const SMALL = 512 * 1024;

    public int $tries = 2;

    public int $backoff = 30;

    public int $timeout = 900;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $company, public readonly int $import, public readonly int $by)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public static function now(ConnectImport $import, User $by): void
    {
        $asked = [(int) $import->legal_entity_id, (int) $import->id, (int) $by->id];

        $import->file_bytes <= self::SMALL ? self::dispatchSync(...$asked) : self::dispatch(...$asked);
    }

    public function handle(Takes $takes, OpenCompanies $companies): void
    {
        $by = User::query()->where('is_active', true)->find($this->by);

        if ($by === null || $companies->whyNot($by, $this->company, Permissions::ENTERPRISE_CONNECT) !== null) {
            $takes->brokeOff($this->company, $this->import, 'not_allowed_any_more');

            return;
        }

        $takes->carryOn($this->company, $this->import);
    }

    public function failed(?Throwable $why): void
    {
        app(Takes::class)->brokeOff($this->company, $this->import, 'the_worker_stopped');
    }
}
