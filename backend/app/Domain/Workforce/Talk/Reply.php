<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Ai\Answer\Block;

/** An answer out of records while it is put together, in the language of its reader. */
final class Reply
{
    /** @var list<array<string, mixed>> */
    public array $blocks = [];

    /** @var list<array<string, mixed>> */
    public array $sources = [];

    /** @var list<string> */
    public array $restsOn = [];

    private string $text = '';

    public function __construct(private readonly bool $arabic) {}

    /** @param  array{en: string, ar: string}  $both */
    public function in(array $both): string
    {
        return $both[$this->arabic ? 'ar' : 'en'];
    }

    /** @param  array<string, int|string>  $with */
    public function say(string $key, array $with = []): self
    {
        $said = $this->in(TalkWords::say('talk.'.$key, $with));
        $this->text .= ($this->text === '' ? '' : "\n").$said;
        $this->blocks[] = Block::paragraph($said);

        return $this;
    }

    /** @param  list<string>  $items */
    public function list(array $items): self
    {
        if ($items !== []) {
            $this->blocks[] = Block::list($items);
            $this->text .= "\n".implode("\n", array_map(static fn (string $one): string => '- '.$one, $items));
        }

        return $this;
    }

    /** After the first of many: how many more there are. Nothing is said where these were all. */
    public function andMore(int $number): self
    {
        return $number > 0 ? $this->say('and_more', ['number' => $number]) : $this;
    }

    /** @param  array<string, mixed>  $offer */
    public function offer(array $offer): self
    {
        $this->blocks[] = Block::offer($offer);

        return $this;
    }

    public function from(string $kind, int $id, string $label, string $to, int $entity): self
    {
        $this->sources[] = ['kind' => $kind, 'record_id' => (string) $id, 'label' => $label, 'href' => $to, 'legal_entity_id' => $entity];

        return $this;
    }

    public function text(): string
    {
        return $this->text;
    }
}
