<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

/** A paper or a registration of the compliance center that may prove a right to a brand. */
final readonly class ProofOfARight implements \JsonSerializable
{
    public const DOCUMENT = 'legal_document';

    public const REGISTRATION = 'legal_entity_registration';

    /**
     * @param  array{en: string, ar: string}  $title
     * @param  string|null  $until  the day it lapses
     * @param  list<string>  $needs  permissions its reader has to hold
     */
    public function __construct(
        public string $type,
        public int $id,
        public int $version,
        public array $title,
        public ?string $from,
        public ?string $until,
        public ?string $link,
        public array $needs,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['type' => $this->type, 'id' => $this->id, 'title' => $this->title['en'], 'title_ar' => $this->title['ar'], 'from' => $this->from, 'until' => $this->until, 'link' => $this->link];
    }
}
