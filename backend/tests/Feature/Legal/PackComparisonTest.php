<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Packs\PackComparison;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleOutcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

final class PackComparisonTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RecordsALegalEntity;
    use RefreshDatabase;

    /** @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>}> */
    public static function turnedAround(): iterable
    {
        $a = ['compare' => ['input' => 'exports', 'op' => '=', 'value' => true]];
        $b = ['compare' => ['input' => 'small', 'op' => '=', 'value' => true]];
        $c = ['compare' => ['input' => 'agent', 'op' => '=', 'value' => true]];

        yield 'the whole condition denied' => [['any' => [$a, $b]], ['not' => ['any' => [$a, $b]]]];
        yield 'all of three becomes one or the other two' => [
            ['all' => [$a, ['any' => [$b, $c]]]], ['any' => [$a, ['all' => [$b, $c]]]],
        ];
    }

    /**
     * @param  array<string, mixed>  $was
     * @param  array<string, mixed>  $now
     */
    #[Test]
    #[DataProvider('turnedAround')]
    public function a_condition_that_was_turned_around_is_not_called_the_same(array $was, array $now): void
    {
        $this->seedPermissions();
        $place = $this->placeOnTheMap('ZZ', 'ZZ');
        $inputs = array_fill_keys(['exports', 'small', 'agent'], ['type' => 'boolean', 'source' => 'supplied']);
        $inputs = array_intersect_key($inputs, array_flip(RuleExpression::inputsRead($was)));
        $first = $this->approvedRule($place, RuleOutcome::APPLICABILITY, [], expression: $was, inputs: $inputs);
        $second = clone $first;
        $second->forceFill(['expression' => $now]);

        self::assertFalse($first->saysTheSameAs($second));
        $told = PackComparison::differences($first, $second);
        self::assertSame(['conditions'], array_column($told, 'code'));
        self::assertNotSame($told[0]['was'], $told[0]['now']);
        self::assertStringStartsWith('1. ', $told[0]['was'][0]['en'], 'Where a condition stands is part of what it says.');
    }

    /** The cases are the proof an approver reads, so what one expects is part of what changed. */
    #[Test]
    public function a_case_that_now_expects_the_opposite_is_not_called_the_same(): void
    {
        $this->seedPermissions();
        $first = $this->approvedRule($this->placeOnTheMap('ZZ', 'ZZ'), RuleOutcome::APPLICABILITY, []);
        $cases = $first->cases;
        self::assertNotEmpty($cases);
        $cases[0]['expects'] = 'no';
        $second = clone $first;
        $second->forceFill(['cases' => $cases]);

        self::assertNotEquals($first->cases, $second->cases);
        $told = PackComparison::differences($first, $second);
        self::assertSame(['cases'], array_column($told, 'code'));
        self::assertStringContainsString('It does not apply', $told[0]['now'][0]['en']);
    }

    /** What the words cannot show is still said to have changed. */
    #[Test]
    public function a_condition_written_in_another_order_is_listed_with_the_words_of_both(): void
    {
        $this->seedPermissions();
        $a = ['compare' => ['input' => 'exports', 'op' => '=', 'value' => true]];
        $b = ['compare' => ['input' => 'small', 'op' => '=', 'value' => true]];
        $inputs = array_fill_keys(['exports', 'small'], ['type' => 'boolean', 'source' => 'supplied']);
        $first = $this->approvedRule($this->placeOnTheMap('ZZ', 'ZZ'), RuleOutcome::APPLICABILITY, [], expression: ['all' => [$a, $b]], inputs: $inputs);
        $second = clone $first;
        $second->forceFill(['expression' => ['all' => [$b, $a]]]);

        self::assertSame(['conditions'], array_column(PackComparison::differences($first, $second), 'code'));
        self::assertSame([], PackComparison::differences($first, clone $first), 'A rule that was stated again word for word did not change.');
    }
}
