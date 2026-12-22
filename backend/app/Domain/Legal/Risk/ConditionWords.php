<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleWords;

/**
 * The conditions of a rule and what each came to for one risk.
 *
 * The rule's own words are {@see RuleWords}'. What is added here is what only a risk has: an answer
 * somebody gave for this one breach, which is not a thing on record and may name people.
 */
final class ConditionWords
{
    private const ANSWERED = ['en' => 'The answer given: :value.', 'ar' => 'الإجابة المذكورة: :value.'];

    private const ANSWERED_OUT_OF_SIGHT = [
        'en' => 'It was answered. The answer can name people or companies, so reading it takes that permission.',
        'ar' => 'أُجيب عنه. قد تذكر الإجابة أشخاصاً أو شركات، فقراءتها تحتاج إلى صلاحية ذلك.',
    ];

    /**
     * A stored trace, line for line.
     *
     * @param  array<string, mixed>  $trace  as {@see RuleEvaluator} wrote it
     * @param  array<string, mixed>  $inputs  what the rule declares
     * @param  array<string, mixed>  $answers  what a person answered, by input
     * @return array{text: array{en: string, ar: string}, state: string, because: array{en: string, ar: string}|null, children: list<array<string, mixed>>}|null
     */
    public static function tree(array $trace, array $inputs, array $answers, RiskDisclosure $disclosure): ?array
    {
        $said = RuleWords::trace($trace, $inputs);

        return $said === null ? null : self::line($said, $trace, $inputs, $answers, $disclosure);
    }

    /**
     * @param  array<string, mixed>  $said
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $inputs
     * @param  array<string, mixed>  $answers
     * @return array{text: array{en: string, ar: string}, state: string, because: array{en: string, ar: string}|null, children: list<array<string, mixed>>}
     */
    private static function line(array $said, array $line, array $inputs, array $answers, RiskDisclosure $disclosure): array
    {
        $below = array_values(array_filter((array) ($line['children'] ?? []), is_array(...)));
        $input = (string) ($line['input'] ?? '');

        return [
            'text' => $said['text'],
            'state' => RiskConditions::STATES[$said['answer']],
            'because' => match (true) {
                // Said once, beneath the conditions, with who can put it right. On every line that
                // reads it, it would bury the ones that are not missing.
                ($line['reason'] ?? null) === 'no_evidence' => null,
                array_key_exists($input, $answers) => self::answered($line, (array) ($inputs[$input] ?? []), $disclosure),
                default => $said['because'],
            },
            'children' => array_map(
                static fn (array $one, array $under): array => self::line($one, $under, $inputs, $answers, $disclosure),
                $said['children'],
                $below,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $spec
     * @return array{en: string, ar: string}|null
     */
    private static function answered(array $line, array $spec, RiskDisclosure $disclosure): ?array
    {
        if (! $disclosure->parties) {
            return self::ANSWERED_OUT_OF_SIGHT;
        }

        // A list is not repeated on the line: the question beneath still shows everything ticked.
        if (! is_scalar($line['evidence'] ?? null)) {
            return null;
        }

        $value = RuleWords::value($line['evidence'], $spec);

        return [
            'en' => strtr(self::ANSWERED['en'], [':value' => $value['en']]),
            'ar' => strtr(self::ANSWERED['ar'], [':value' => $value['ar']]),
        ];
    }
}
