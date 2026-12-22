<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\Audit\AuditFinding;
use App\Domain\Legal\Audit\FindingConfidence;
use App\Domain\Legal\Audit\FindingType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * A historical finding cannot be built without its seven attributes, and none of them can be dropped
 * from what is stored and served.
 */
final class FindingShapeTest extends TestCase
{
    /** Attribute, as it is stored and served, and the constructor argument that carries it. */
    private const CARRIED_BY = [
        'finding_type' => 'type',
        'scope' => 'scope',
        'evidence' => 'evidence',
        'methodology' => 'methodologyByLocale',
        'confidence' => 'confidence',
        'affected_periods' => 'affectedPeriods',
        'remediation' => 'remediation',
    ];

    #[Test]
    public function the_constructor_asks_for_all_seven_and_defaults_none_of_them(): void
    {
        self::assertSame(AuditFinding::ATTRIBUTES, array_keys(self::CARRIED_BY));

        $parameters = [];

        foreach ((new ReflectionClass(AuditFinding::class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $parameters[$parameter->getName()] = $parameter;
        }

        foreach (self::CARRIED_BY as $attribute => $argument) {
            $parameter = $parameters[$argument] ?? null;

            self::assertInstanceOf(ReflectionParameter::class, $parameter, "Nothing carries {$attribute}.");
            self::assertFalse($parameter->isOptional(), "{$attribute} can be left out.");

            $type = $parameter->getType();
            self::assertInstanceOf(ReflectionNamedType::class, $type);
            self::assertFalse($type->allowsNull(), "{$attribute} can be null.");
        }
    }

    #[Test]
    public function what_is_stored_and_served_carries_all_seven_in_both_languages(): void
    {
        $row = $this->finding()->toArray();

        foreach (AuditFinding::ATTRIBUTES as $attribute) {
            self::assertArrayHasKey($attribute, $row);
            self::assertNotSame('', $row[$attribute]);
            self::assertNotSame([], $row[$attribute]);
        }

        foreach (['methodology', 'remediation'] as $sentence) {
            self::assertNotSame($row[$sentence], $row[$sentence.'_ar'], "{$sentence} is one language twice.");
        }
    }

    /** What the run was asked to look at, and what this finding is about, are kept apart. */
    #[Test]
    public function the_scope_and_the_affected_periods_are_two_facts(): void
    {
        $row = $this->finding()->toArray();

        self::assertSame(['from' => '2020-01-01', 'to' => '2025-12-31'], $row['scope']);
        self::assertSame(['2023-Q2'], $row['affected_periods']);
    }

    private function finding(): AuditFinding
    {
        return new AuditFinding(
            type: FindingType::RECORDED_TAX_DIFFERS_FROM_RULE_IN_FORCE,
            scope: ['from' => '2020-01-01', 'to' => '2025-12-31'],
            evidence: [['kind' => 'period_comparison', 'period_key' => '2023-Q2']],
            methodologyByLocale: FindingType::describe(FindingType::RECORDED_TAX_DIFFERS_FROM_RULE_IN_FORCE),
            confidence: FindingConfidence::RULE_APPLIED,
            affectedPeriods: ['2023-Q2'],
            remediation: ['en' => 'Compare the period with the return filed for it.', 'ar' => 'قارِن الفترة بالإقرار المقدَّم عنها.'],
        );
    }
}
