<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Models\StrategyOpportunity;
use App\Models\StrategyPaper;

/** Where the pages of the opportunities are, for whatever points at one. */
final class ChancePages
{
    public const ALL = '/strategy/opportunities';

    public const PAPERS = '/strategy/feasibility';

    public static function all(int $company, string $rest = ''): string
    {
        return self::ALL.'?entity='.$company.$rest;
    }

    public static function one(StrategyOpportunity $one): string
    {
        return self::ALL.'/'.$one->id.'?entity='.$one->legal_entity_id;
    }

    public static function paper(StrategyPaper $paper): string
    {
        return self::PAPERS.'/'.$paper->id.'?entity='.$paper->legal_entity_id;
    }
}
