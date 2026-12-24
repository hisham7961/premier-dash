<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Work;

use LogicException;

/**
 * Every kind of task of the center. A piece adds its own in its provider, on `afterResolving`, and the
 * port `StrategyTasks` carries them to the task board.
 */
final class KindsOfWork
{
    /** @var array<string, KindOfWork> */
    private array $kinds = [];

    public function register(KindOfWork $kind): void
    {
        if (isset($this->kinds[$kind->kind])) {
            throw new LogicException("The kind of task '{$kind->kind}' belongs to one class of record.");
        }

        $this->kinds[$kind->kind] = $kind;
    }

    /** @return array<string, KindOfWork> */
    public function all(): array
    {
        return $this->kinds;
    }
}
