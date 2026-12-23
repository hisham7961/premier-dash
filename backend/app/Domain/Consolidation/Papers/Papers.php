<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Papers;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/** The four kinds of paper a group has, each found by the record it is or by the approval it asks for. */
final readonly class Papers
{
    /** @var list<Paper> */
    private array $kinds;

    public function __construct(StructurePaper $structure, PolicyPaper $policy, ChartPaper $chart, EntryPaper $entry)
    {
        $this->kinds = [$structure, $policy, $chart, $entry];
    }

    public function of(Model $paper): Paper
    {
        foreach ($this->kinds as $kind) {
            if ($paper instanceof ($kind->model())) {
                return $kind;
            }
        }

        throw new InvalidArgumentException('That is no paper of a group.');
    }

    public function for(string $operation): ?Paper
    {
        foreach ($this->kinds as $kind) {
            if ($kind->operation() === $operation) {
                return $kind;
            }
        }

        return null;
    }
}
