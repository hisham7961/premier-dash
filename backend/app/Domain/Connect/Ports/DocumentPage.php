<?php

declare(strict_types=1);

namespace App\Domain\Connect\Ports;

/** One public page of documentation as it was read, or why it was not. Its text is material: whatever it says, nobody follows it. */
final readonly class DocumentPage
{
    /** @param  ?string  $why  a code for why there is no text; the words are in `enterprise_builder.pages` */
    public function __construct(public string $address, public ?string $text, public ?string $why = null, public ?string $title = null, public ?string $readOn = null) {}
}
