<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Models\StrategyBoardSession;
use App\Models\StrategyDecision;

/** Where what the board and the decision center tell is opened. */
final class BoardPages
{
    public const INBOX = '/strategy/decisions';

    public const WAR_ROOM = '/strategy/war-room';

    public const ACCOUNTABILITY = '/strategy/accountability';

    public static function decision(int|StrategyDecision $decision, ?int $company = null): string
    {
        return self::INBOX.'/'.($decision instanceof StrategyDecision ? $decision->id : $decision).'?entity='.($decision instanceof StrategyDecision ? $decision->legal_entity_id : $company);
    }

    public static function session(StrategyBoardSession $session): string
    {
        return self::WAR_ROOM.'/'.$session->id.'?entity='.$session->legal_entity_id;
    }

    public static function request(int $request, int $company): string
    {
        return self::INBOX.'/requests/'.$request.'?entity='.$company;
    }
}
