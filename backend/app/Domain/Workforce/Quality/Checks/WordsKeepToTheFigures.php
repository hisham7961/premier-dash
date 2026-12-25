<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Ai\Answer\FigureCheck;
use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Severity;

/** No number in the wording that the parts do not hold, none in another currency, and none given as measured that was estimated. */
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
            $known->measured($figure->value, $figure->currency);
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
            self::estimatesAreHidden($result, $words) => Found::failed('an_estimate_given_as_measured', ['numbers' => $numbers]),
            default => Found::passed(['numbers' => $numbers]),
        };
    }

    /** Where every figure is an estimate, a wording that never says so gives them as measured. */
    private static function estimatesAreHidden(Inspected $result, string $words): bool
    {
        $known = array_filter($result->figures(), static fn ($one): bool => $one->value !== null);

        return $known !== [] && ! array_any($known, static fn ($one): bool => ! $one->estimated)
            && preg_match('/\d/', $words) === 1 && preg_match('/estimat|expect|forecast|approx|about|likely|تقدير|مقدّ?ر|متوقّ?ع|توقّ?ع|تقريب|نحو|حوالي/iu', $words) !== 1;
    }
}
