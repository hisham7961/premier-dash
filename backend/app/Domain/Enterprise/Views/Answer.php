<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views;

use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Strategy\Said;
use Carbon\CarbonImmutable;
use JsonSerializable;

/**
 * What a view answers. Its state is the worst thing that has to be known before anything on it is believed; `Views`
 * fills it from the coverage where the view does not say.
 */
final readonly class Answer implements JsonSerializable
{
    public const READY = 'ready';

    /** Some of what it rests on is missing, and the coverage says what. */
    public const PARTIAL = 'partial';

    /** It is right for an earlier moment than it should be. */
    public const STALE = 'stale';

    /** Everything was asked and there is nothing. */
    public const EMPTY = 'empty';

    /** Nothing it rests on has ever come in, and it says what would have to. */
    public const UNAVAILABLE = 'unavailable';

    /**
     * @param  list<Block>  $blocks
     * @param  list<Covered>  $coverage
     * @param  list<Said>  $gaps  what this answer does not know, each in a sentence
     * @param  list<Said>  $withheld  what stands here for somebody with a further right
     * @param  list<string>  $opened  rights that opened a part of it beside those of the view: a file of it asks for them again
     * @param  bool  $isHarmed  a part of it failed, which its gaps say: it is told and never kept
     */
    public function __construct(public array $blocks, public ?string $state = null, public array $coverage = [], public array $gaps = [], public array $withheld = [], public ?CarbonImmutable $asOf = null, public ?Said $method = null, public bool $isHarmed = false, public array $opened = []) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['state' => $this->state, 'blocks' => $this->blocks, 'coverage' => $this->coverage, 'gaps' => $this->gaps, 'withheld' => $this->withheld, 'as_of' => $this->asOf?->toIso8601String(), 'method' => $this->method];
    }
}
