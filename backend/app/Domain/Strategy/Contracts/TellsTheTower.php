<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

/** A piece with something to say on the control tower. Tagged with the name of this interface. */
interface TellsTheTower
{
    /** @return list<TowerCard> only what the reader may see. What is left out is left out by whoever knows its permission */
    public function cards(TowerAsk $ask): array;
}
