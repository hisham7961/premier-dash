<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Acts;

use Illuminate\Database\Eloquent\Model;

/**
 * Something only a person may do outside, that the file says is wanted.
 *
 * It names the act from the catalogue, the record it is about and the rule behind it. It carries no
 * sum, no name of anybody and no words somebody typed: those belong to the exact act, which is put
 * together and approved by itself when a person takes this up.
 */
final readonly class WantedAct
{
    /**
     * @param  string  $act  an operation of the catalogue that no machine does alone
     * @param  string  $kind  which kind of record it is about, by the name {@see ActsWanted} knows it under
     * @param  string  $standsAt  the state of that record, which must not have moved when this is decided
     * @param  string|null  $amountIs  `recorded` or `worked_out`, where the act is to pay something
     */
    public function __construct(
        public string $act,
        public string $kind,
        public Model $about,
        public string $standsAt,
        public ?int $legalEntityId,
        public ?int $companyId = null,
        public ?int $jurisdictionId = null,
        public ?int $obligationId = null,
        public ?int $ruleVersionId = null,
        public ?string $period = null,
        public ?string $dueOn = null,
        public ?string $amountIs = null,
    ) {}

    /** What an approval of it is an approval of. @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'act' => $this->act,
            'legal_entity_id' => $this->legalEntityId,
            'company_id' => $this->companyId,
            'about' => ['kind' => $this->kind, 'id' => (int) $this->about->getKey()],
            'stands_at' => $this->standsAt,
            'obligation_id' => $this->obligationId,
            'rule_version_id' => $this->ruleVersionId,
            'period' => $this->period,
            'due_on' => $this->dueOn,
            'amount_is' => $this->amountIs,
        ];
    }

    /** One request for one act about one record, however many reviews find that it is wanted. */
    public function key(): string
    {
        return 'proposed-act:'.($this->legalEntityId ?? 'book-'.$this->companyId).':'.$this->act.':'.$this->kind.':'.$this->about->getKey();
    }
}
