<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Tower;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ChecksWork;
use Tests\TestCase;

final class QualityInTheTowerTest extends TestCase
{
    use ChecksWork;
    use RefreshDatabase;

    #[Test]
    public function what_waits_for_a_look_is_counted_for_whoever_may_read_it(): void
    {
        $this->openTheQuality();
        $review = $this->reviewsOf($this->done(self::found(), ['risk' => 'sensitive']))->sole();
        $by = $this->reviewerOf($review);
        $of = fn (User $who): array => $this->callAs($who, 'GET', $this->at('tower'))->assertOk()->json('data.counts.quality');

        self::assertSame(['waiting' => 1, 'for_you' => 1, 'waiting_long' => 0, 'given_today' => 0, 'sent_back_today' => 0], $of($by));
        $line = $this->callAs($by, 'GET', $this->at('tower/quality.for_you'))->assertOk()->assertJsonPath('meta.total', 1)->json('data.0');
        self::assertSame([$review->id, 'waiting', '/workforce/quality/reviews/'.$review->id.'?office='.$this->oursOffice->id], [$line['id'], $line['state'], $line['to']]);
        self::assertNotNull($line['title']['en']);

        $this->give($by, $review, 'returned', [['issue' => 'wrong_figure', 'severity' => 'material', 'said' => 'The figure is of another month']])->assertOk();
        self::assertSame(['waiting' => 0, 'for_you' => 0, 'waiting_long' => 0, 'given_today' => 1, 'sent_back_today' => 1], $of($by));
        self::assertSame(1, $this->callAs($by, 'GET', $this->at('tower/quality.sent_back_today'))->json('meta.total'));
    }
}
