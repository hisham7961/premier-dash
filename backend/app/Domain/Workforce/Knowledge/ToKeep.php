<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

/** Something to be kept for later in one office: what, about what, where it comes from and until when. */
final readonly class ToKeep
{
    /**
     * @param  string  $kind  `lesson`, `fact`, `preference`, `handover`
     * @param  array{kind: string, id: int|string, title: string|null}|null  $source  null where a person says it themselves
     * @param  list<string>  $restsOn  permissions its reader has to hold
     */
    public function __construct(public string $kind, public string $about, public string $text, public ?array $source = null, public array $restsOn = [], public ?string $until = null) {}
}
