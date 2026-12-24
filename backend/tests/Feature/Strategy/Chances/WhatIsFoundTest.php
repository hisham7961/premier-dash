<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Chances;

use App\Models\StrategyOpportunity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ChancesInACompany;
use Tests\TestCase;

final class WhatIsFoundTest extends TestCase
{
    use ChancesInACompany;
    use RefreshDatabase;

    public function test_two_products_bought_together_are_an_opportunity_and_it_is_found_once(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $this->basket();
        $this->mirror('ours')->readEverything();

        $turn = $this->findChances();

        self::assertSame('done', $turn?->came_to['state'] ?? null, json_encode($turn?->toArray()));
        $answers = $this->answers();
        self::assertSame('found', $answers['bought_together'], json_encode($answers));
        $bundle = $this->chance('bundle');
        self::assertStringContainsString('Rose water', $bundle->titled['en']);
        self::assertNotNull($this->chance('enter_market'));
        self::assertNull($this->findChances(), 'Looked at once a day.');
        $count = $this->unattended($this->ours, static fn (): int => StrategyOpportunity::query()->count());
        $this->laterBy(1);
        self::assertSame('done', $this->findChances()?->came_to['state']);
        self::assertSame($count, $this->unattended($this->ours, static fn (): int => StrategyOpportunity::query()->count()));
        self::assertSame(1, $this->unattended($this->ours, fn (): int => $this->chance('bundle')->signs()->count()));
    }

    private function basket(): void
    {
        $books = $this->mirror('ours');
        [$rose, $oud, $soap] = [$books->product('Rose water'), $books->product('Oud oil'), $books->product('Soap')];

        for ($day = 1; $day <= 28; $day++) {
            $lines = $day <= 8 ? [['product' => $rose], ['product' => $oud]] : [['product' => $soap]];
            $books->order('B/'.$day, sprintf('2026-06-%02d', $day), $lines);
        }

        $this->linesKnowTheirProducts();
    }
}
