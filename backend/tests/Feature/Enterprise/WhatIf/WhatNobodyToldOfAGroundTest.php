<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\WhatIf;

use App\Domain\Access\Permissions as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TreasuryWorld;
use Tests\TestCase;

/** Money of which nobody told whether it may be used is not known to be free, on every page that says how much may be. */
final class WhatNobodyToldOfAGroundTest extends TestCase
{
    use RefreshDatabase;
    use TreasuryWorld;

    #[Test]
    public function restricted_money_nobody_told_of_is_not_known_and_every_answer_says_so(): void
    {
        $this->travelTo('2026-05-15 09:00:00');
        $this->openTheEnterprise([...self::TREASURER, P::FINANCE_VIEW, P::FINANCE_VIEW_EXPENSES, P::PURCHASES_VIEW, P::ENTERPRISE_SIMULATE]);
        $this->sources($this->ours);
        $this->allWasRead();
        $books = $this->mirror('ours');
        $books->entry('BNK/1', '2026-05-01', [[$books->account('asset_cash', 'Invented bank'), '1000', '0'], [$books->account('equity', 'Invented capital'), '0', '1000']]);
        $url = static fn (string $path): string => '/api/v1/enterprise/views/what-if/models/'.$path.'?companies=';

        $restricted = $this->actingAs($this->owner, 'sanctum')->getJson($url('treasury').$this->ours->id)->assertOk()->json('data.parts.0.values.restricted');
        $this->assertSame([null, 'not_known'], [$restricted['value'], $restricted['state']]);
        $this->assertStringContainsString('Nobody told', $restricted['why']['en']);

        $of = fn (array $with = []): string => json_encode($this->postJson($url('treasury/run').$this->ours->id, ['whole' => ['days' => '60'], ...$with])->assertOk()->json('data.blocks'));
        $this->assertStringContainsString('limits.treasury.restricted_not_told', $of());
        $this->assertStringNotContainsString('restricted_not_told', $of(['parts' => [['key' => 'c'.$this->ours->id, 'values' => ['restricted' => '0']]]]));

        // The group takes the same word over, and needs what an order is worth and costs to answer at all.
        $group = $this->postJson($url('group/run').$this->ours->id, ['parts' => [['key' => 'c'.$this->ours->id, 'values' => ['order_value' => '10', 'goods' => '50']]]])->assertOk()->json('data.blocks');
        $this->assertStringContainsString('limits.group.restricted_not_told', json_encode($group));
    }
}
