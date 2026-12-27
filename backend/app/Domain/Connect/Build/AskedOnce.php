<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Connect\Contracts\AsksAProvider;
use App\Domain\Connect\Contracts\Call;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Reply;
use App\Models\ConnectAccount;

/**
 * Lets one question through and holds every further one back, whatever the description would ask next. What came back
 * is kept for as long as this object lives, so that what nobody described can be told.
 *
 * @internal
 */
final class AskedOnce implements AsksAProvider
{
    public ?Reply $reply = null;

    public ?Call $call = null;

    public function __construct(private readonly AsksAProvider $way) {}

    public function ask(ConnectAccount $account, Call $call): Reply
    {
        if ($this->call !== null) {
            throw new Refused(Refused::NOT_ASKED, 'asked_once');
        }

        $this->call = $call;

        return $this->reply = $this->way->ask($account, $call);
    }
}
