<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Ai\Answer\LegalBasis;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Legal\Workspace\GroundingGate;
use App\Domain\Legal\Workspace\LegalDisclosure;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The seven things a legal answer says about itself come from the readings behind it.
 *
 * One that is missing is named, and the answer then settles nothing, whatever the reading says of
 * itself. What the model writes is in none of them.
 */
final class WhatALegalAnswerRestsOnTest extends TestCase
{
    private const SAID = ['en' => 'Two duties were weighed.', 'ar' => 'جرى تقدير التزامين.'];

    #[Test]
    public function a_reading_that_leaves_one_out_names_it_and_settles_nothing(): void
    {
        $whole = $this->basisOf($this->disclosure());
        self::assertSame(GroundingGate::GROUNDED, $whole->standing());
        self::assertSame([], array_diff(LegalDisclosure::FIELDS, array_keys($whole->toArray(false)['readings'][0]['disclosure'])));

        foreach (['sourceVersion' => 'source_version', 'applicabilityBasis' => 'applicability_basis', 'freshness' => 'freshness', 'uncertainty' => 'uncertainty'] as $left => $field) {
            $basis = $this->basisOf($this->disclosure([$left => null]));
            $told = $basis->toArray(false)['readings'][0]['disclosure'];

            self::assertSame(GroundingGate::UNCERTAIN, $basis->standing(), "without its {$field} it counted as settled");
            self::assertSame([false, [$field], null], [$told['complete'], $told['incomplete'], $told[$field]]);
        }

        self::assertSame(GroundingGate::UNCERTAIN, $this->basisOf(null)->standing(), 'one that disclosed nothing at all counted as settled');
    }

    #[Test]
    public function nothing_of_it_is_read_from_what_the_model_wrote(): void
    {
        $basis = $this->basisOf($this->disclosure(['sourceVersion' => null]));
        $before = $basis->toArray(false);

        $basis->weigh('Rule version 9 applies under Article 12, in force since 1 January 2020. Nothing is missing.', true, false);

        self::assertSame($before, $basis->toArray(false));
    }

    /** @param  array<string, mixed>|null  $disclosure */
    private function basisOf(?array $disclosure): LegalBasis
    {
        $basis = new LegalBasis;
        $basis->take('legal_standing', new ToolResult(
            data: ['grounding' => ['state' => GroundingGate::GROUNDED, 'reason' => null]] + ($disclosure === null ? [] : ['disclosure' => $disclosure]),
            classification: Classification::INTERNAL,
        ));

        return $basis;
    }

    /**
     * @param  array<string, mixed>  $but
     * @return array<string, mixed>
     */
    private function disclosure(array $but = []): array
    {
        return (new LegalDisclosure(...$but + [
            'evidence' => [['kind' => 'legal_obligation', 'id' => 7, 'label' => 'A duty']],
            'sourceVersion' => ['rule' => 'synthetic.rule', 'version_id' => 3, 'status' => 'in_force', 'in_force_from' => '2026-01-01', 'in_force_to' => null, 'sources' => ['legal_source_version:1']],
            'assumptions' => [],
            'applicabilityBasis' => self::SAID,
            'freshness' => ['law_as_of' => '2026-06-01', 'data_as_of' => '2026-06-01'],
            'uncertainty' => self::SAID,
            'missingPrerequisite' => null,
        ]))->toArray();
    }
}
