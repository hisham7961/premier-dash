<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Strategy\Said;
use JsonSerializable;

/** One column of a table. `figure` holds a `Metric`, `state` a word with its tone, `words` a sentence or a name. */
final readonly class Column implements JsonSerializable
{
    public const WORDS = 'words';

    public const FIGURE = 'figure';

    public const STATE = 'state';

    public const DAY = 'day';

    public const MOMENT = 'moment';

    /** @param  bool  $isMain  one of the two or three a phone shows before a row is opened */
    public function __construct(public string $key, public Said $title, public string $type = self::WORDS, public bool $isMain = false, public ?string $sort = null) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['key' => $this->key, 'title' => $this->title, 'type' => $this->type, 'is_main' => $this->isMain, 'sort' => $this->sort];
    }

    /**
     * What a cell of the kind `state` holds.
     *
     * @param  ?string  $tone  of `Block`, null for a state that is neither good nor bad
     * @return array{said: Said|string, tone: ?string}
     */
    public static function state(Said|string $said, ?string $tone = null): array
    {
        return ['said' => $said, 'tone' => $tone];
    }
}
