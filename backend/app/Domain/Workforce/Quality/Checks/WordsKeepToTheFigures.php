<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Ai\Answer\AmountsInWords;
use App\Domain\Ai\Answer\FigureCheck;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Gates;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Severity;
use App\Domain\Workforce\Quality\SpelledNumbers;

/**
 * No number in the wording that the parts do not hold, none in another currency, and none given as measured that was
 * estimated. An amount that is written out in words cannot be held to them, and is left to a reader.
 */
final readonly class WordsKeepToTheFigures implements Check
{
    public function key(): string
    {
        return 'words_keep_to_the_figures';
    }

    public function severity(): Severity
    {
        return Severity::Critical;
    }

    public function look(Inspected $result): Found
    {
        $words = $result->worded();

        if ($words === '') {
            return Found::nothingToCheck('nothing_was_worded');
        }

        $known = new FigureCheck;

        foreach ($result->figures() as $figure) {
            $known->measuredMany([['value' => $figure->value, 'currency' => $figure->currency, 'state' => $figure->estimated ? Metric::ESTIMATED : Metric::OK]]);
            $known->measured($figure->asOf);
        }

        foreach ($result->pieces as $piece) {
            $known->measuredMany($piece->result->tables);
            $known->measuredMany(array_map(static fn (array $one): array => [$one['title'] ?? null, $one['as_of'] ?? null, $one['id'] ?? null], $piece->result->sources));
            $known->measuredMany(array_map(static fn (array $one): array => $one['words'], $piece->result->findings));
            $known->measuredMany($piece->result->coverage ?? []);
        }

        $numbers = count($known->numbersIn($words));
        $strange = count($known->unmatched($words));
        $converted = count($known->inAnotherCurrency($words));

        return match (true) {
            $converted > 0 => Found::failed('a_number_in_another_currency', ['numbers' => $numbers, 'strange' => $converted]),
            $strange > 0 => Found::failed('a_number_nobody_measured', ['numbers' => $numbers, 'strange' => $strange]),
            $known->estimatesGivenAsMeasured($words) !== [] => Found::failed('an_estimate_given_as_measured', ['numbers' => $numbers]),
            ($spelled = SpelledNumbers::in(AmountsInWords::inDigits($words))) > 0 => Found::noted(Gates::IN_WORDS, ['numbers' => $numbers, 'in_words' => $spelled]),
            default => Found::passed(['numbers' => $numbers]),
        };
    }
}
