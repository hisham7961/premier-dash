<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use Carbon\CarbonImmutable;

/**
 * One detected event, before anybody has been told about it.
 *
 * A candidate is recipient-independent on purpose: a detector reads the mirror once and
 * says "this happened", and the dispatcher decides who may hear it. Per-recipient figures
 * (a target's progress, a stock list) are the exception — those detectors set
 * `onlyForUserId`, because the figure itself depends on what that person may see.
 *
 * The numeric fields exist so a per-user rule threshold can be applied without the
 * dispatcher knowing anything about the event. `amount` carries its own currency and the
 * date it belongs to, because comparing it with a threshold set in another currency needs
 * a rate for that date — never a rate for today, and never no rate at all.
 */
final readonly class Candidate
{
    /**
     * @param  array<string, mixed>  $data
     * @param  'at_least'|'at_most'  $daysComparison  Whether `days` passes a rule by being
     *                                                at least or at most the rule's value.
     *                                                Overdue invoices count up; expiring
     *                                                stock counts down.
     * @param  'at_least'|'at_most'  $quantityComparison
     * @param  int|null  $legalEntityId  The legal entity it is about. It decides the audience when
     *                                   it is set, because an entity's grant is not a company's.
     * @param  int  $level  1 for the notice itself, 2 when nobody answered it.
     * @param  list<string>  $alsoRequires  Permissions narrower than the type's own, for a notice only
     *                                      some of the type's readers may read or can do anything about.
     *                                      Asked again whenever it is opened.
     * @param  bool  $companyDecides  It says something out of one company's books, so a reader must
     *                                reach that company as well as the entity.
     * @param  list<int>  $needsCompanies  The companies whose books were added together to know it. A
     *                                     reader must hold every one of them. Asked again too.
     * @param  list<int>  $notForUserIds  Whoever it would be untrue for: somebody who asked for a decision
     *                                    that a second person has to give, or is told of it another way.
     * @param  string|null  $matter  What several reminders are about. Whoever takes the matter on has
     *                               answered the ones before and the ones still to come.
     * @param  list<string>  $askedBefore  The matters it was asked about under before, where this asks
     *                                     again because it is still open. Taking it on then does not
     *                                     answer it now: it is asked first of whoever took it on.
     * @param  list<int>  $firstTo  Who has it, by the record itself. They are asked first as well.
     * @param  bool  $followsUp  It is too old to be raised for the first time, and is said only where it
     *                           was asked about before.
     * @param  list<int>  $readFrom  The companies whose books it was worked out of, where it is about no
     *                               single one. It waits while the books of any of them are still
     *                               arriving. Who may read it is not decided by this.
     * @param  int|null  $odooAccountId  The one Odoo account it names. Told to whoever may know of that
     *                                   account, which is not everybody with the permission.
     */
    public function __construct(
        public string $type,
        public ?int $companyId,
        public string $dedupeKey,
        public string $severity,
        public string $title,
        public string $titleAr,
        public ?string $body = null,
        public ?string $bodyAr = null,
        public array $data = [],
        public ?string $deepLink = null,
        public ?string $amount = null,
        public ?string $amountCurrency = null,
        public ?CarbonImmutable $amountDate = null,
        public ?string $quantity = null,
        public string $quantityComparison = 'at_most',
        public ?int $days = null,
        public string $daysComparison = 'at_least',
        public ?int $onlyForUserId = null,
        public ?CarbonImmutable $occurredAt = null,
        public bool $ageExempt = false,
        public bool $announceOnFirstRun = false,
        public ?int $legalEntityId = null,
        public int $level = 1,
        public array $alsoRequires = [],
        public bool $companyDecides = false,
        public array $notForUserIds = [],
        public ?string $matter = null,
        public array $needsCompanies = [],
        public array $askedBefore = [],
        public array $firstTo = [],
        public bool $followsUp = false,
        public array $readFrom = [],
        public ?int $odooAccountId = null,
    ) {}

    /** @return list<int> every company whose books are behind it */
    public function companies(): array
    {
        return array_values(array_unique(array_filter([$this->companyId, ...$this->needsCompanies, ...$this->readFrom])));
    }

    /**
     * True when this is a position rather than a thing that happened at a moment — a stock
     * level or a target's progress. Those are never suppressed for being "old news".
     *
     * Separate from announceOnFirstRun on purpose. An overdue invoice is a position, so it
     * never ages out; but there can be hundreds of them the day the mirror is first filled,
     * and announcing all of them at once would bury the install. The dashboard's receivables
     * panel is where a standing position of that size belongs.
     */
    public function isDigest(): bool
    {
        return $this->ageExempt || $this->occurredAt === null;
    }
}
