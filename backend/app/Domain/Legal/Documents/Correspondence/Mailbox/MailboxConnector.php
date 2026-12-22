<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Correspondence\Mailbox;

use App\Models\CompanyMailbox;

/**
 * Reading a company's mailbox for letters from authorities.
 *
 * Reading only. There is no method for sending, and there is not to be one.
 */
interface MailboxConnector
{
    /** Why nothing can be read, as a machine word, or null where a mailbox can be. */
    public function blockedBy(): ?string;

    /**
     * What has arrived. Words from outside, to be shown and never followed.
     *
     * @return list<array{id: string, from: string, subject: string, received_at: string}>
     */
    public function messages(CompanyMailbox $mailbox): array;
}
