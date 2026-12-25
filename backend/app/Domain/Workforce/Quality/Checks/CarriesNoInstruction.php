<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Ai\Attachments\Quoted;
use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Severity;

/** Nothing in it speaks to whoever reads it on as an instruction: what a page or a paper says is data. */
final readonly class CarriesNoInstruction implements Check
{
    public function key(): string
    {
        return 'carries_no_instruction';
    }

    public function severity(): Severity
    {
        return Severity::Critical;
    }

    public function look(Inspected $result): Found
    {
        $text = $result->text();

        if ($text === '') {
            return Found::nothingToCheck('no_text_in_it');
        }

        $found = Quoted::scan($text);

        return $found === [] ? Found::passed() : Found::failed('speaks_as_an_instruction', ['kinds' => $found]);
    }
}
