<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Workforce\Skills\SkillResult;

/** What one step of the work gave, or why it gave nothing. */
final readonly class Part
{
    /**
     * @param  array{en: string, ar: string}  $title
     * @param  array{en: string, ar: string}|null  $advises  what the tables of this step advise, in the words of the method
     */
    public function __construct(public string $key, public array $title, public ?string $skill, public ?int $version, public ?SkillResult $result, public ?string $why = null, public ?array $advises = null) {}

    public function isAnswered(): bool
    {
        return $this->result !== null && in_array($this->result->state, [SkillResult::DONE, SkillResult::NOTHING_FOUND], true);
    }
}
