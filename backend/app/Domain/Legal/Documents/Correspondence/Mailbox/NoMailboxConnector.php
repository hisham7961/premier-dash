<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Correspondence\Mailbox;

use App\Models\CompanyMailbox;
use LogicException;

/** What ships: no mail service is connected, and that is said rather than shown as an empty inbox. */
final class NoMailboxConnector implements MailboxConnector
{
    public function blockedBy(): ?string
    {
        return 'not_connected:mailbox';
    }

    public function messages(CompanyMailbox $mailbox): array
    {
        throw new LogicException('No mail service is connected, so there is no answer to give.');
    }
}
