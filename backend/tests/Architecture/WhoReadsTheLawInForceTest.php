<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A pack of invented rules exists to try the platform on. It is approved and in force like any other,
 * so whoever asks which rules are in force has to leave it out, or a place nobody has researched is
 * answered for by a rule somebody made up.
 *
 * What each reader does with an invented rule is held by `InventedLawStandsApartTest`. This holds that
 * nobody new asks without leaving them out.
 */
final class WhoReadsTheLawInForceTest extends TestCase
{
    /**
     * Those that ask for every rule in force and do not leave the invented ones out where they ask.
     *
     * @var array<string, string>
     */
    private const LEFT_OUT_ELSEWHERE = [
        'Domain/Legal/Derived/SoldInto.php' => 'Looks only among the rules of real packs, which the question around this one names.',
        'Domain/Legal/Packs/FormsOfCompany.php' => 'Says of each form whether only an invented rule describes it, and the check of a rule lets no other rule than an invented one name it.',
        'Http/Controllers/Api/V1/Legal/GuardrailPolicyController.php' => 'Shows whoever writes a policy each rule with why nothing may be refused over it, and an invented one says so.',
        'Providers/Legal/WhatIsThere.php' => 'The packs in force among the real ones, which the same question names a line before.',
    ];

    #[Test]
    public function whoever_asks_what_is_in_force_leaves_invented_rules_out(): void
    {
        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__.'/../../app', \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with((string) $file, '.php') && self::askedOfAll(php_strip_whitespace((string) $file)) !== []) {
                $found[] = str_replace(realpath(__DIR__.'/../../app').'/', '', (string) realpath((string) $file));
            }
        }

        sort($found);
        self::assertSame(array_keys(self::LEFT_OUT_ELSEWHERE), $found, 'Put real() on the question, or say here who leaves the invented rules out.');
    }

    #[Test]
    public function a_question_about_every_rule_is_told_from_one_about_a_rule_somebody_named(): void
    {
        $asked = [
            "LegalRuleVersion::query()->where('status', LegalRuleVersion::ACTIVE)->get();" => 1,
            "CountryPackVersion::query()->whereIn('status', CountryPackVersion::READABLE)->pluck('id');" => 1,
            "LegalRuleVersion::query()->inForceOn(\$day)->whereHas('rule', fn (\$rule) => \$rule->where('kind', 'tax'))->get();" => 1,
            "LegalRuleVersion::query()->real()->where('status', LegalRuleVersion::ACTIVE)->get();" => 0,
            "LegalRuleVersion::query()->whereKey(\$id)->where('status', 'active')->exists();" => 0,
            "LegalRuleVersion::query()->where('legal_rule_id', \$rule)->where('status', LegalRuleVersion::ACTIVE)->first();" => 0,
            // Not about what is in force.
            "CountryPack::query()->orderBy('code')->get();" => 0,
        ];

        foreach ($asked as $code => $times) {
            self::assertCount($times, self::askedOfAll($code), $code);
        }
    }

    /** @return list<string> each question about the rules or packs in force that names none and leaves none out */
    private static function askedOfAll(string $code): array
    {
        preg_match_all('/\b(?:LegalRuleVersion|LegalRule|CountryPackVersion|CountryPack)::query\(\)/', $code, $calls, PREG_OFFSET_CAPTURE);
        $questions = array_map(static fn (array $call): string => self::upToItsEnd($code, $call[1]), $calls[0]);

        return array_values(array_filter($questions, static fn (string $said): bool => preg_match("/::(?:ACTIVE|READABLE)\\b|'active'|inForceOn\\(/", $said) === 1
            && preg_match('/->real\(\)|test_only/', $said) !== 1
            && preg_match("/->(?:whereKey|find|findOrFail)\\(|where(?:In)?\\('(?:id|legal_rule_id|country_pack_id|country_pack_version_id)'/", $said) !== 1));
    }

    private static function upToItsEnd(string $code, int $from): string
    {
        $depth = 0;

        for ($at = $from; $at < strlen($code); $at++) {
            if (str_contains('([{', $code[$at])) {
                $depth++;
            } elseif (str_contains(')]}', $code[$at]) && $depth-- === 0) {
                break;
            } elseif (str_contains(';,', $code[$at]) && $depth === 0) {
                break;
            }
        }

        return substr($code, $from, $at - $from);
    }
}
