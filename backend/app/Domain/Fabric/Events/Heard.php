<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use InvalidArgumentException;

/** What came of an event with one who heard it: codes and numbers, kept with its turn. */
final readonly class Heard
{
    /** Marks a turn of which nothing came. */
    public const NOTHING = 'nothing';

    /**
     * @param  string  $came  a code of `enterprise_hub.came`
     * @param  array<string, int>  $numbers
     */
    private function __construct(public string $came, public array $numbers, public ?int $againIn) {}

    /** @param  array<string, int>  $numbers */
    public static function done(string $came, array $numbers = []): self
    {
        return new self(self::code($came), $numbers, null);
    }

    /** It was heard, and there was nothing to do about it. Played again it is heard once more, where one that had an effect is not. */
    public static function nothing(string $why): self
    {
        return new self(self::code($why), [self::NOTHING => 1], null);
    }

    /** It is not the time for it. It is heard again later, and that is no failure. */
    public static function later(string $why, int $seconds): self
    {
        return new self(self::code($why), [], max(1, $seconds));
    }

    private static function code(string $given): string
    {
        return preg_match('/^[a-z_]{1,64}$/D', $given) === 1 ? $given : throw new InvalidArgumentException('What came of an event is a code.');
    }

    /** @return array<string, int|string> */
    public function told(): array
    {
        return ['came' => $this->came, ...$this->numbers];
    }
}
