<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Correspondence\Mailbox;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Models\CompanyMailbox;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Which company's mailbox may be read, and on whose word.
 *
 * Permission to read one company's mail says nothing about another's, so each is given, and taken
 * back, on its own. Giving it connects nothing: whether a mailbox can be read is the connector's to
 * say, and until one is connected every attempt is refused by name.
 */
final class Mailboxes
{
    public function __construct(
        private readonly CompanyContext $companies,
        private readonly MailboxConnector $connector,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    public function blockedBy(): ?string
    {
        return $this->connector->blockedBy();
    }

    /** @return array{0: CompanyMailbox|null, 1: list<string>} */
    public function authorise(int $companyId, string $address, User $by): array
    {
        if (! $this->companies->isGranted($companyId)) {
            return [null, ['unknown:company']];
        }

        return DB::transaction(function () use ($companyId, $address, $by): array {
            $held = CompanyMailbox::query()
                ->where('company_id', $companyId)
                ->where('state', CompanyMailbox::AUTHORISED)
                ->lockForUpdate()
                ->first();

            if ($held !== null) {
                return [null, ['already_authorised:mailbox']];
            }

            $mailbox = CompanyMailbox::query()->create([
                'company_id' => $companyId,
                'address' => trim($address),
                'state' => CompanyMailbox::AUTHORISED,
                'authorised_by' => $by->id,
                'authorised_at' => CarbonImmutable::now(),
            ]);

            $this->audit->log('legal.correspondence.mailbox_authorised', $mailbox, [], ['mailbox_id' => (int) $mailbox->id], $by, $companyId);

            return [$mailbox, []];
        });
    }

    /** @return array{0: CompanyMailbox|null, 1: list<string>} */
    public function withdraw(CompanyMailbox $mailbox, User $by): array
    {
        if (! $this->companies->isGranted((int) $mailbox->company_id)) {
            return [null, ['unknown:company']];
        }

        if ((string) $mailbox->state !== CompanyMailbox::AUTHORISED) {
            return [null, ['not_authorised:mailbox']];
        }

        $mailbox->forceFill([
            'state' => CompanyMailbox::WITHDRAWN,
            'withdrawn_by' => $by->id,
            'withdrawn_at' => CarbonImmutable::now(),
        ])->save();

        $this->audit->log('legal.correspondence.mailbox_withdrawn', $mailbox, [], ['mailbox_id' => (int) $mailbox->id], $by, (int) $mailbox->company_id);

        return [$mailbox, []];
    }

    /**
     * What has arrived in one mailbox, or why it was not looked at.
     *
     * Never an empty list in place of a refusal. "No letters" and "nobody looked" are different
     * answers, and the first would be taken as good news.
     *
     * @return array{0: list<array{id: string, from: string, subject: string, received_at: string}>|null, 1: list<string>}
     */
    public function arrived(CompanyMailbox $mailbox): array
    {
        $blocked = (string) $mailbox->state === CompanyMailbox::AUTHORISED ? $this->connector->blockedBy() : 'not_authorised:mailbox';

        return $blocked === null ? [$this->connector->messages($mailbox), []] : [null, [$blocked]];
    }
}
