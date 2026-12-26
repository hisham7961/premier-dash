<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Access\LegalEntityContext;
use App\Models\ConnectRun;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Whose turn it is among all companies. One account is asked by one reading at a time, what is new goes before what is
 * past, and a company that has its share waits while another one has work. It answers with seconds and with nothing
 * about anybody else's reading.
 */
final readonly class InLine
{
    public function __construct(private LegalEntityContext $entities) {}

    /** How long this reading leaves the way to another one, or null where it is its turn. Under the lock of its account. */
    public function waits(ConnectRun $run): ?int
    {
        return $this->entities->runUnscoped(static function () use ($run): ?int {
            $now = CarbonImmutable::now();
            $reads = static fn (): Builder => ConnectRun::query()->where('state', ConnectRun::RUNNING)->where('lease_until', '>', $now)->whereKeyNot($run->id);
            $isDue = static fn (): Builder => ConnectRun::query()->where('state', ConnectRun::QUEUED)->where('due_at', '<=', $now)->whereKeyNot($run->id);

            if ($reads()->where('connect_account_id', $run->connect_account_id)->exists()) {
                return random_int(10, 20);
            }

            if ($run->lane === ConnectRun::PAST && $isDue()->where('connect_account_id', $run->connect_account_id)->where('lane', ConnectRun::NEWS)->exists()) {
                return random_int(5, 15);
            }

            return $reads()->where('legal_entity_id', $run->legal_entity_id)->count() >= max(1, (int) config('premier.connect.of_a_company'))
                && $isDue()->where('legal_entity_id', '<>', $run->legal_entity_id)->exists() ? random_int(3, 8) : null;
        });
    }
}
