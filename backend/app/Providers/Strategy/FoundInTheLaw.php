<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Ports\LegalReference;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Said;

/** What was come upon while the records were read, before it is told as one standing. */
final class FoundInTheLaw
{
    /** @var list<Said> */
    public array $blockers = [];

    /** @var list<Said> */
    public array $conditions = [];

    /** @var list<array{what: Said, metric: Metric}> */
    public array $costs = [];

    /** @var list<LegalReference> */
    public array $references = [];

    /** Whether something that matters is not known, so that nothing in the way does not mean clear. */
    public bool $isOpen = false;

    /** The oldest day on which something that is told here was read. */
    private ?string $oldest = null;

    public function restsOn(string $day): void
    {
        if ($day !== '' && ($this->oldest === null || $day < $this->oldest)) {
            $this->oldest = $day;
        }
    }

    /** The oldest day of what is told here where that is before the day named, so that it may have changed since. */
    public function oldestBefore(string $day): ?string
    {
        return $this->oldest !== null && $this->oldest < $day ? $this->oldest : null;
    }

    public function condition(Said $said, bool $open = false): void
    {
        $this->conditions[] = $said;
        $this->isOpen = $this->isOpen || $open;
    }

    /** @param  string  ...$needs  the permissions the amount takes, for whoever keeps it for later */
    public function cost(Said $what, Metric $metric, string ...$needs): void
    {
        $this->costs[] = ['what' => $what, 'metric' => $metric->withMeta(['needs' => array_values($needs)])];
    }

    public function standing(string $state, string $asOf): LegalStanding
    {
        return new LegalStanding($state, $this->blockers, $this->conditions, $this->costs, $this->references, $asOf, $this->oldest);
    }
}
