<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillCall;

/** How a skill comes to its answer: by a tool, by the figures of a company, by a desk that keeps drafts. */
interface Way
{
    /** What it takes in, as fields of a JSON schema. @return array<string, array<string, mixed>> */
    public function takes(): array;

    /** Which of these there is no beginning without. @return list<string> */
    public function requires(): array;

    /** What it may give back: the keys of its figures and tables, or null where they follow from what was asked. @return array{figures: list<string>|null, tables: list<string>|null} */
    public function gives(): array;

    /** What makes it another way, for the digest of the definition. */
    public function named(): string;

    /** @return int how many parts it went to */
    public function take(SkillCall $call, Reading $reading): int;
}
