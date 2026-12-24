<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs\Research;

use App\Domain\Legal\Documents\Reading\DatesInText;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;

/**
 * The figures a rule states that its passage does not have in digits.
 *
 * A passage can be right and the figure beside it made up, and that is the mistake a reader of a law
 * is least likely to see. A law may also write its figures in words, so this is a list of what to
 * compare and never a verdict.
 */
final class FiguresOfARule
{
    private const COUNTED = ['decimal', 'integer', 'years', 'day', 'period_days'];

    /** @return list<string> */
    public static function notIn(string $passage, LegalRuleVersion $version): array
    {
        $stated = [];
        $outcome = is_array($version->outcome) ? $version->outcome : [];

        foreach (RuleOutcome::fieldsFor((string) $version->rule?->kind) as $field => $declared) {
            if (in_array($declared['type'], self::COUNTED, true)) {
                $stated[] = $outcome[$field] ?? null;
            }
        }

        $inputs = is_array($version->inputs) ? $version->inputs : [];
        $counted = array_keys(array_filter($inputs, static fn (mixed $spec): bool => in_array($spec['type'] ?? null, [RuleInputs::DECIMAL, RuleInputs::INTEGER], true)));
        self::literals($version->expression, $counted, $stated);

        $written = self::written($passage);
        $figures = array_map(self::plain(...), array_filter($stated, static fn (mixed $one): bool => is_int($one) || (is_string($one) && is_numeric($one))));

        return array_values(array_unique(array_diff($figures, $written)));
    }

    /**
     * What there is to settle about the days of a rule, held against its passage.
     *
     * @return list<array{en: string, ar: string}>
     */
    public static function daysNotIn(string $passage, LegalRuleVersion $version): array
    {
        $from = $version->effective_from?->toDateString();
        $to = $version->effective_to?->toDateString();
        $said = [];

        if ($from === null) {
            $said[] = [
                'en' => 'No day it begins on is written down, because none was read in the passage. Write it down from the text before it is put in force.',
                'ar' => 'لم يُدوَّن يوم بدء العمل به لأنه لم يُقرأ في المقطع. دوّنه من النص قبل بدء العمل به.',
            ];
        } elseif (! DatesInText::names($passage, $from)) {
            $said[] = [
                'en' => 'The day it begins on is not named in the passage. Compare it with the text.',
                'ar' => 'يوم بدء العمل به غير مذكور في المقطع. قارنه بالنص.',
            ];
        }

        if ($to !== null && ! DatesInText::names($passage, $to)) {
            $said[] = [
                'en' => 'The day it ends on is not named in the passage. Compare it with the text.',
                'ar' => 'يوم انتهاء العمل به غير مذكور في المقطع. قارنه بالنص.',
            ];
        }

        return $said;
    }

    /**
     * What the condition compares a figure with.
     *
     * @param  list<string>  $counted  the inputs that are figures
     * @param  list<mixed>  $stated
     */
    private static function literals(mixed $node, array $counted, array &$stated): void
    {
        if (! is_array($node)) {
            return;
        }

        if (in_array($node['input'] ?? null, $counted, true)) {
            array_push($stated, $node['value'] ?? null, ...array_values(is_array($node['values'] ?? null) ? $node['values'] : []));

            return;
        }

        foreach ($node as $below) {
            self::literals($below, $counted, $stated);
        }
    }

    /** @return list<string> every figure in the words, whichever digits they are written in */
    public static function written(string $passage): array
    {
        // Arabic and Persian digits stand in two rows of ten, each in its order.
        $western = (string) preg_replace_callback(
            '/[\x{0660}-\x{0669}\x{06F0}-\x{06F9}]/u',
            static fn (array $digit): string => (string) (mb_ord($digit[0]) % 16),
            strtr($passage, ['٫' => '.', '٬' => ',']),
        );
        // The comma that parts the thousands is not part of the figure.
        $joined = (string) preg_replace('/(?<=\d),(?=\d{3}(?!\d))/', '', $western);
        preg_match_all('/\d+(?:\.\d+)?/', $joined, $found);

        return array_map(self::plain(...), $found[0]);
    }

    private static function plain(int|string $figure): string
    {
        return (string) BigDecimal::of($figure)->strippedOfTrailingZeros();
    }
}
