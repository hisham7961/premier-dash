<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Strategy\Said;
use JsonSerializable;
use LogicException;

/** What one piece adds to a brief: facts, or that it looked and nothing changed. */
final readonly class BriefPart implements JsonSerializable
{
    /** @param  list<BriefFact>  $facts */
    private function __construct(public string $section, public Said $title, public array $facts, public bool $nothingChanged) {}

    /** @param  list<BriefFact>  $facts */
    public static function of(string $section, Said $title, array $facts): self
    {
        return $facts === []
            ? throw new LogicException('A part without facts says that nothing changed, or is not there.')
            : new self($section, $title, $facts, false);
    }

    /** Only where that is known: everything it rests on was read in these days. */
    public static function nothingChanged(string $section, Said $title): self
    {
        return new self($section, $title, [], true);
    }

    /** @return array{section: string, title: Said, facts: list<BriefFact>, nothing_changed: bool} */
    public function jsonSerialize(): array
    {
        return ['section' => $this->section, 'title' => $this->title, 'facts' => $this->facts, 'nothing_changed' => $this->nothingChanged];
    }
}
