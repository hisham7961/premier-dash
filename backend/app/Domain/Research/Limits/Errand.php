<?php

declare(strict_types=1);

namespace App\Domain\Research\Limits;

use App\Models\LegalEntity;
use App\Models\User;
use InvalidArgumentException;

/**
 * For whom something is looked up and what for: a company, a kind of work, one run of it, and a watchlist
 * where it belongs to one.
 *
 * It stays on this side. What is read is shared by everybody, and nothing of an errand goes with it.
 */
final readonly class Errand
{
    /** @param  int|null  $askedBy  a person, or null where nobody is waiting for it */
    private function __construct(
        public int $companyId,
        public string $module,
        public string $runKey,
        public ?int $watchlistId,
        public ?int $askedBy,
        public ?int $paidBy = null,
    ) {
        if (! in_array($module, ResearchModule::ALL, true)) {
            throw new InvalidArgumentException("'{$module}' is no kind of work that research is done for.");
        }

        if ($runKey === '' || strlen($runKey) > 80) {
            throw new InvalidArgumentException('A run needs a key of at most 80 letters, the same for as long as it lasts.');
        }
    }

    /**
     * @param  LegalEntity  $company  already found by whoever begins this, inside their own scope
     * @param  string  $runKey  lasting: the same when the run is carried on tomorrow, also across the end of a month
     */
    public static function for(LegalEntity $company, string $module, string $runKey, ?int $watchlistId = null, ?User $askedBy = null, ?User $paidBy = null): self
    {
        return new self((int) $company->id, $module, $runKey, $watchlistId, $askedBy?->id, $paidBy?->id);
    }

    /** The errand a row of the ledger was written for. */
    public static function ofRow(int $companyId, string $module, string $runKey, ?int $watchlistId): self
    {
        return new self($companyId, $module, $runKey, $watchlistId, null);
    }

    public function isInternal(): bool
    {
        return in_array($this->module, ResearchModule::INTERNAL, true);
    }
}
