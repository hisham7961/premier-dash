<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Law;

use App\Models\StrategyCompany;
use App\Models\StrategyOpportunity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ChancesInACompany;
use Tests\Support\ChangesTheLaw;
use Tests\TestCase;

/** An idea is weighed again when the law of its country moves. One about another country keeps what it was weighed with. */
final class TheLawReachesChancesTest extends TestCase
{
    use ChancesInACompany;
    use ChangesTheLaw;
    use RefreshDatabase;

    #[Test]
    public function an_idea_is_weighed_again_in_the_country_and_the_company_the_rule_is_about(): void
    {
        $this->chancesFrom();
        $this->theLawIsRead();
        $this->profiled(self::usualProfile());
        $this->country('KW');
        $this->country('BH');
        $here = (int) $this->begun()['id'];
        $there = (int) $this->begun(['title' => 'A shop in Bahrain', 'title_ar' => 'متجر في البحرين', 'country' => 'BH'])['id'];
        $this->weighed();

        $this->travel(1)->hours();
        $rule = $this->aRuleComes('KW');
        $this->assertSame([true, false], [$this->wasWeighedAgain($here), $this->wasWeighedAgain($there)]);
        $this->weighed();

        $this->travelTo('2026-07-20 08:00:00');
        $rule = $this->itIsReplaced($rule, '2026-07-16');
        $this->assertSame([true, false], [$this->wasWeighedAgain($here), $this->wasWeighedAgain($there)]);
        $this->weighed();

        $this->travel(1)->hours();
        $this->itIsTakenBack($rule);
        $this->assertSame([true, false], [$this->wasWeighedAgain($here), $this->wasWeighedAgain($there)]);
        $this->weighed();

        // A company the center rests for hears nothing.
        $this->travel(1)->hours();
        $this->unattended($this->ours, fn () => StrategyCompany::query()->where('legal_entity_id', $this->ours->id)->update(['is_paused' => true, 'paused_at' => now()]));
        $this->aRuleComes('BH');
        $this->assertSame([false, false], [$this->wasWeighedAgain($here), $this->wasWeighedAgain($there)]);
    }

    /** From here on whatever is weighed carries a later moment. */
    private function weighed(): void
    {
        $this->unattended($this->ours, static fn () => StrategyOpportunity::query()->whateverItNeeds()->update(['worked_at' => now()]));
        $this->since = CarbonImmutable::now();
    }

    private function wasWeighedAgain(int $id): bool
    {
        $at = $this->unattended($this->ours, static fn (): ?\DateTimeInterface => StrategyOpportunity::query()->whateverItNeeds()->findOrFail($id)->worked_at);

        return $at === null || $at > $this->since;
    }

    private CarbonImmutable $since;
}
