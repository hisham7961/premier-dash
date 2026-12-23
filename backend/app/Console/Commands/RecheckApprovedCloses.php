<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyContext;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Jobs\RecheckApprovedClose;
use App\Models\ClosingPeriod;
use Illuminate\Console\Command;

/**
 * Queue a second look at every signed close.
 *
 * It only chooses which periods to look at. Whether one still stands is decided by the job, for the
 * one set of books that period belongs to.
 */
final class RecheckApprovedCloses extends Command
{
    protected $signature = 'premier:recheck-closes';

    protected $description = 'Return a signed close to review where its figures have moved since';

    public function handle(CompanyContext $companies, CapabilityStates $parts): int
    {
        $signed = $companies->runUnscoped(static fn (): array => ClosingPeriod::query()
            ->where('status', '=', ClosingLifecycle::APPROVED)
            ->orderBy('id')
            ->get(['id', 'company_id', 'legal_entity_id'])
            ->map(static fn (ClosingPeriod $period): array => [(int) $period->id, $period->book()])
            ->all());
        $books = array_column($signed, 1);
        $on = $parts->awakeCompanies(CapabilityRegister::CLOSING, self::numbers($books, 'companyId'));
        $own = $parts->awake(CapabilityRegister::CLOSING, self::numbers($books, 'entityId'));
        $signed = array_filter($signed, static fn (array $close): bool => $close[1]->isOwn()
            ? in_array($close[1]->entityId, $own, true)
            : in_array($close[1]->companyId, $on, true));

        foreach ($signed as [$period, $book]) {
            RecheckApprovedClose::dispatch($period, $book->companyId, $book->entityId);
        }

        $this->info(count($signed).' signed periods queued for a second look.');

        return self::SUCCESS;
    }

    /**
     * @param  list<Book>  $books
     * @return list<int>
     */
    private static function numbers(array $books, string $kept): array
    {
        return array_values(array_unique(array_filter(array_map(static fn (Book $book): ?int => $book->{$kept}, $books))));
    }
}
