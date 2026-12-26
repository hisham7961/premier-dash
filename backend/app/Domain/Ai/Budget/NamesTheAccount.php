<?php

declare(strict_types=1);

namespace App\Domain\Ai\Budget;

/**
 * On whose account a model or a paid source is asked at this moment. The keeper asks for it at every call, so no
 * engine has to pass it on and none can leave it out. Answered by the workforce center; where nobody answers, there
 * is no account and everything is as it was before.
 */
interface NamesTheAccount
{
    public function now(): ?ChargedTo;

    /**
     * The models whoever is at work may be answered by, by their names at the gateway. Null: nobody narrowed it.
     * None at all is an empty list, and then no model is asked.
     *
     * @return list<string>|null
     */
    public function models(): ?array;
}
