<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Said;
use JsonSerializable;

/** One card of the control tower: a figure or a count, how it stands, and where it leads. */
final readonly class TowerCard implements JsonSerializable
{
    /** It is as it should be. */
    public const GOOD = 'good';

    /** Somebody should look. */
    public const WATCH = 'watch';

    /** Somebody has to act. */
    public const ACT = 'act';

    /** It is told and not judged. */
    public const PLAIN = 'plain';

    /** Nothing is known, and `said` says why. */
    public const UNKNOWN = 'unknown';

    /**
     * @param  string  $key  lasting: `<piece>.<card>`
     * @param  Said  $said  one sentence on how it stands
     * @param  string|null  $asOf  the day it was worked out for
     * @param  string|null  $coverage  how much of what it takes is known, out of 100
     * @param  string|null  $link  an address of the web that the table of pages knows
     */
    public function __construct(
        public string $key,
        public Said $title,
        public string $state,
        public Said $said,
        public ?Figure $figure = null,
        public ?int $count = null,
        public ?string $asOf = null,
        public ?string $coverage = null,
        public ?string $link = null,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'key' => $this->key, 'title' => $this->title, 'state' => $this->state, 'said' => $this->said, 'figure' => $this->figure,
            'count' => $this->count, 'as_of' => $this->asOf, 'coverage' => $this->coverage, 'link' => $this->link,
        ];
    }
}
