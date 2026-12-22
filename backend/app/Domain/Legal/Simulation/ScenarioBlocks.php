<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

/**
 * One kind of scenario, answered.
 *
 * Each implementation decides which situations to put to which rules and nothing more: reading the
 * rules, citing them, pricing a penalty and finding a cost are done once, by the classes beside this
 * one, so that a rule means the same thing in every scenario.
 */
interface ScenarioBlocks
{
    /**
     * @return array{tax: array<string, mixed>, legal_impact: list<array<string, mixed>>, risks: list<array<string, mixed>>, ruled_out?: list<array<string, mixed>>, comparisons?: list<array<string, mixed>>, reliefs?: list<array<string, mixed>>}
     */
    public function blocks(ScenarioRun $run): array;
}
