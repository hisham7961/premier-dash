<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Legal\Rules\RecordAttribute;
use App\Domain\Legal\Rules\RecordQuestion;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Models\LegalRuleVersion;
use App\Models\ProductClassification;
use App\Models\ProductComplianceProfile;
use Carbon\CarbonImmutable;

/**
 * Which class of a product a rule asks about, where the market classes it in several ways.
 *
 * A rule reads one scheme and one code. A customs code is no answer to a question about the class of a
 * device, so the rule is given the class in the scheme it names. Where the product has none there, the
 * question stays open: "it is not in that class" would say that somebody had looked.
 *
 * A rule that names a code and no scheme could mean any of them. It is answered where all of them give
 * the same answer, and left open where they do not.
 */
final class ClassARuleReads
{
    /** Why it stays open, in the words of `legal.rule_gap_…`. */
    public const NOT_IN_THAT_SCHEME = 'the_product_has_no_class_in_the_scheme_the_rule_names';

    public const COULD_BE_ANY = 'the_product_has_several_classes_and_the_rule_names_no_scheme';

    /**
     * @return array{verdict: RuleVerdict, gaps: array<string, string>} the gaps by the name of the input
     */
    public static function ask(LegalRuleVersion $version, ProductComplianceProfile $file, CarbonImmutable $asOf): array
    {
        $put = static fn (?string $scheme, ?string $code): array => array_intersect_key(RecordQuestion::ask($version, [
            RecordAttribute::CLASSIFICATION_SCHEME => $scheme,
            RecordAttribute::CLASSIFICATION_CODE => $code,
            RecordAttribute::PRODUCT_ROLE => $file->role,
        ], $file->legalEntity, $asOf), ['verdict' => true, 'gaps' => true]);

        $inputs = self::inputsOf($version, [RecordAttribute::CLASSIFICATION_SCHEME, RecordAttribute::CLASSIFICATION_CODE]);
        $held = $inputs === [] ? collect() : ProductClasses::on($file, $asOf);

        if ($held->isEmpty()) {
            return $put(null, null);
        }

        // The scheme is given back in the rule's own letters: it compares them one by one.
        $named = array_combine(array_map(mb_strtolower(...), $schemes = self::schemesNamedBy($version)), $schemes);
        $meant = $named === [] ? $held : $held->filter(
            static fn (ProductClassification $class): bool => isset($named[mb_strtolower($class->scheme)]),
        );

        if ($meant->isEmpty()) {
            $asked = $put(null, null);

            return [...$asked, 'gaps' => [...$asked['gaps'], ...array_fill_keys(array_intersect($inputs, array_keys($asked['gaps'])), self::NOT_IN_THAT_SCHEME)]];
        }

        $answers = $meant->map(static fn (ProductClassification $class): array => $put($named[mb_strtolower($class->scheme)] ?? $class->scheme, $class->code))->values();

        if ($answers->pluck('verdict.answer')->unique()->count() === 1) {
            return $answers->first();
        }

        $open = $answers->first(static fn (array $asked): bool => ! $asked['verdict']->isNo());

        return [
            'verdict' => $open['verdict']->leftOpenBecause(self::COULD_BE_ANY),
            'gaps' => [...$open['gaps'], ...array_fill_keys($inputs, self::COULD_BE_ANY)],
        ];
    }

    /**
     * The schemes a rule names, as it writes them.
     *
     * @return list<string>
     */
    public static function schemesNamedBy(LegalRuleVersion $version): array
    {
        $inputs = self::inputsOf($version, [RecordAttribute::CLASSIFICATION_SCHEME]);

        return $inputs === [] ? [] : array_values(array_filter(
            RuleExpression::literalsFor($version->expression, $inputs),
            static fn (mixed $scheme): bool => is_string($scheme) && trim($scheme) !== '',
        ));
    }

    /**
     * The rule's own names for these fields of a product's file.
     *
     * @param  list<string>  $fields
     * @return list<string>
     */
    private static function inputsOf(LegalRuleVersion $version, array $fields): array
    {
        return array_keys(array_filter(
            is_array($version->inputs) ? $version->inputs : [],
            static fn (mixed $input): bool => is_array($input) && in_array($input['record_key'] ?? null, $fields, true),
        ));
    }
}
