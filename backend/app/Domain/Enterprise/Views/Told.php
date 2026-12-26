<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views;

use JsonSerializable;

/** An answer with the question it belongs to, as it leaves the server. This is what every client, file and widget reads. */
final readonly class Told implements JsonSerializable
{
    /**
     * @param  array{companies: list<array<string, mixed>>, left_out: list<array<string, mixed>>, days: array<string, mixed>, against: array<string, mixed>|null, against_is: string, currency: ?string, tax_basis: string, only: array<string, mixed>, page: int, size: int, sort: ?string}  $asked
     * @param  array<string, list<array{value: int|string, title: Said|string}>>  $choices  what it can be narrowed by, by filter
     */
    public function __construct(public ViewDefinition $view, public array $asked, public array $choices, public Answer $answer) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['view' => $this->view, 'asked' => [...$this->asked, 'only' => (object) $this->asked['only']], 'choices' => (object) $this->choices, ...$this->answer->jsonSerialize()];
    }
}
