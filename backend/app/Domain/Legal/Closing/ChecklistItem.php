<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

/**
 * One declared step of a financial close — V4 §12 R12.3.
 *
 * A value object, not a row. The whole set lives in {@see ChecklistRegistry} and the database holds
 * only *completions*, which is R12.3's "items are declared in code and never created from request
 * input" read literally: there is no table a request could insert an item into, so there is no
 * endpoint that has to remember to refuse.
 *
 * ## `blocking` is what makes the checklist mean something
 *
 * An item that does not block is a reminder. An item that blocks holds the period away from ready
 * until somebody records that it was done — and R12.16 requires that any blocking item which is
 * "missing or unknown" does exactly that. Since an item with no completion row *is* unknown, a
 * blocking item defaults to holding the close back, and nothing has to decide that it should.
 *
 * ## `responsibility` is a permission, because a role in this codebase is a set of permissions
 *
 * R12.3 asks for "a responsible role". Naming a job title would be decoration — nothing could check
 * it — so the item names the permission a person must hold to record it complete, which is a thing
 * {@see ChecklistRegistry::mayComplete()} can actually test and {@see ClosingWorkspace} does test
 * before writing. The owner holds everything, as everywhere else in this codebase.
 *
 * ## `evidence` is a sentence, not a schema
 *
 * What the person should have in front of them before they tick the item. It is prose because the
 * evidence is outside this platform — a bank statement, a stock sheet, a signed confirmation — and
 * a structured field would imply Premier can verify it. §12's own closing sentence is about naming
 * the data the chartered accountant will need; this is where each item names its own.
 *
 * ## `check` is the ledger check that asks about the same thing
 *
 * A person says a step was done and a check says what the books show. Where both speak of one thing
 * the step names the check, and while something it found stands open the step cannot be recorded: two
 * answers to one question would otherwise stand on one page.
 *
 * ## Books that are a company's own
 *
 * Where the books are a company's own and not on Odoo, a sentence that speaks of Odoo would ask for what
 * is not there. Such an item carries a second one for those books, and the step is the same.
 */
final readonly class ChecklistItem
{
    /**
     * @param  list<string>  $scopes  the closing scopes this item appears in
     * @param  ?string  $check  the key of the ledger check that asks about the same thing
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $labelAr,
        public string $evidence,
        public string $evidenceAr,
        public string $responsibility,
        public bool $blocking,
        public array $scopes,
        public ?string $check = null,
        private ?string $evidenceOfOwnBooks = null,
        private ?string $evidenceOfOwnBooksAr = null,
    ) {}

    public function appliesTo(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }

    /**
     * The item as a client reads it. Both languages always, never the request's locale only: the
     * handset and the web both render from one payload and a locale-selected label would make the
     * API answer depend on a header.
     *
     * @param  bool  $ownBooks  whether the books are a company's own and not on Odoo
     * @return array<string, mixed>
     */
    public function toArray(bool $ownBooks = false): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'label_ar' => $this->labelAr,
            'evidence' => $ownBooks ? $this->evidenceOfOwnBooks ?? $this->evidence : $this->evidence,
            'evidence_ar' => $ownBooks ? $this->evidenceOfOwnBooksAr ?? $this->evidenceAr : $this->evidenceAr,
            'responsibility' => $this->responsibility,
            'blocking' => $this->blocking,
            'check' => $this->check,
        ];
    }
}
