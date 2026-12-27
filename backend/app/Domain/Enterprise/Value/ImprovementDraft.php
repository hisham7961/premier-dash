<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Domain\Strategy\Said;

/** What somebody, or something that looks for it, says could be better. Said twice for one cause and one thing it is one improvement. */
final readonly class ImprovementDraft
{
    /**
     * @param  string  $kind  one of `EnterpriseImprovement::KINDS`
     * @param  string  $cause  one of {@see Causes::ALL}
     * @param  string  $about  what it is about: a record as `campaign:source:4:77`, or what a person typed
     * @param  string  $area  whose finding it is, one of {@see Causes::AREAS}
     * @param  string|Said  $title  what a person called it, or what the center says
     * @param  list<array{kind: string, id: int}>  $links
     * @param  list<string>  $needs  what its reader has to hold beside the ledger itself
     */
    public function __construct(
        public string $kind,
        public string $cause,
        public string $about,
        public string $area,
        public string|Said $title,
        public string $from,
        public string $until,
        public ?Amount $estimated = null,
        public array $links = [],
        public array $needs = [],
    ) {}

    public function causeKey(): string
    {
        return $this->cause.'|'.Causes::about($this->about);
    }
}
