<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Strategy\Said;
use JsonSerializable;
use LogicException;

/** What one piece adds to a brief: facts, or that it looked and nothing changed. */
final readonly class BriefPart implements JsonSerializable
{
    /**
     * @param  list<BriefFact>  $facts
     * @param  bool  $isAllRead  everything it rests on was read in these days, so what it does not tell of did not happen
     */
    private function __construct(public string $section, public Said $title, public array $facts, public bool $nothingChanged, public bool $isAllRead) {}

    /**
     * @param  list<BriefFact>  $facts
     * @param  bool  $isAllRead  only where that is known: one page that was read says nothing of the others
     */
    public static function of(string $section, Said $title, array $facts, bool $isAllRead = false): self
    {
        return $facts === []
            ? throw new LogicException('A part without facts says that nothing changed, or is not there.')
            : new self($section, $title, $facts, false, $isAllRead);
    }

    /** Only where that is known: everything it rests on was read in these days. */
    public static function nothingChanged(string $section, Said $title): self
    {
        return new self($section, $title, [], true, true);
    }

    /** @return array{section: string, title: Said, facts: list<BriefFact>, nothing_changed: bool} */
    public function jsonSerialize(): array
    {
        return ['section' => $this->section, 'title' => $this->title, 'facts' => $this->facts, 'nothing_changed' => $this->nothingChanged];
    }
}
