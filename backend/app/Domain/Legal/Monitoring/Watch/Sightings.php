<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

/** What a look came back with, and what it could not look at. Finding nothing is neither. */
final class Sightings
{
    /** @var list<Sighting> */
    private array $found = [];

    /** @var list<array{why: string, company_id: ?int}> */
    private array $notLooked = [];

    /** A sighting of no records is no sighting. */
    public function saw(Sighting $sighting): self
    {
        if ($sighting->count() > 0) {
            $this->found[] = $sighting;
        }

        return $this;
    }

    public function couldNotLook(string $why, ?int $companyId = null): self
    {
        $entry = ['why' => $why, 'company_id' => $companyId];

        if (! in_array($entry, $this->notLooked, true)) {
            $this->notLooked[] = $entry;
        }

        return $this;
    }

    /** @return list<Sighting> */
    public function found(): array
    {
        return $this->found;
    }

    /** @return list<array{why: string, company_id: ?int}> */
    public function notLooked(): array
    {
        return $this->notLooked;
    }
}
