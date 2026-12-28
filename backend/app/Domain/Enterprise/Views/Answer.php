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

    /** It is there, and nothing of it is open to this reader. */
    public const WITHHELD = 'withheld';

    /** Nothing it rests on has ever come in, and it says what would have to. */
    public const UNAVAILABLE = 'unavailable';

    /** Whatever blocks stand in it, they hold nothing that was counted. */
    public const SAYS_NOTHING = [self::EMPTY, self::UNAVAILABLE, self::WITHHELD];

    /**
     * @param  list<Block>  $blocks
     * @param  list<Covered>  $coverage
     * @param  array<int|string, Said>  $gaps  what this answer does not know, each in a sentence; under the key of its block where one failed
     * @param  array<int|string, Said>  $withheld  what stands here for somebody with a further right, under the key of its block
     * @param  list<string>  $opened  rights that opened a part of it beside those of the view: a file of it asks for them again
     * @param  bool  $isHarmed  a part of it failed, which its gaps say: it is told and never kept
     */
    public function __construct(public array $blocks, public ?string $state = null, public array $coverage = [], public array $gaps = [], public array $withheld = [], public ?CarbonImmutable $asOf = null, public ?Said $method = null, public bool $isHarmed = false, public array $opened = []) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['state' => $this->state, 'blocks' => $this->blocks, 'coverage' => $this->coverage, 'gaps' => self::withTheirBlocks($this->gaps), 'withheld' => self::withTheirBlocks($this->withheld), 'as_of' => $this->asOf?->toIso8601String(), 'method' => $this->method];
    }

    /**
     * Who shows one block alone has to tell apart that it is gone, that it is closed and that it failed just now.
     *
     * @param  array<int|string, Said>  $sentences
     * @return list<array{key: string, text: string, text_ar: string, block: ?string}>
     */
    private static function withTheirBlocks(array $sentences): array
    {
        return array_map(static fn (Said $one, int|string $block): array => [...$one->jsonSerialize(), 'block' => is_string($block) ? $block : null], $sentences, array_keys($sentences));
    }
}
