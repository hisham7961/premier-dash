<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use JsonSerializable;

/** One thing the compliance center holds, named so that a reader can open it there. */
final readonly class LegalReference implements JsonSerializable
{
    /**
     * @param  string  $type  `rule`, `source`, `study`, `agreement`, `obligation`
     * @param  string|null  $link  its address in the compliance center, or null where it has none
     */
    public function __construct(
        public string $type,
        public int $id,
        public ?int $version,
        public string $title,
        public string $titleAr,
        public ?string $link = null,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['type' => $this->type, 'id' => $this->id, 'version' => $this->version, 'title' => $this->title, 'title_ar' => $this->titleAr, 'link' => $this->link];
    }
}
