<?php

declare(strict_types=1);

namespace Tests\Unit\Strategy;

use App\Domain\Strategy\Board\BoardTold;
use App\Domain\Strategy\Said;
use App\Models\StrategyDecision;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What the center says is read by a person, in both languages. */
final class SaidTest extends TestCase
{
    #[Test]
    public function a_day_and_a_moment_in_a_sentence_are_read_as_a_person_says_them_and_kept_as_they_were(): void
    {
        $said = Said::of('strategy_bridges.law.read_long_ago', ['day' => '2026-08-26', 'days' => '365']);
        $this->assertStringContainsString('26 August 2026', $said->in('en'));
        $this->assertStringContainsString('26 أغسطس 2026', $said->in('ar'));
        $this->assertStringContainsString('26 August 2026', $said->jsonSerialize()['text']);
        $this->assertSame('2026-08-26', $said->toKept()['with']['day']);
        // A model that words it is given the day as it is kept, so that what it writes can be compared.
        $this->assertStringContainsString('2026-08-26', $said->withItsDaysAsKept('en'));

        $moment = Said::of('strategy_bridges.law.read_long_ago', ['day' => '2026-08-26 15:05', 'days' => '365']);
        $this->assertStringContainsString('26 August 2026, 15:05', $moment->in('en'));
        $this->assertStringContainsString('26 أغسطس 2026، 15:05', $moment->in('ar'));
    }

    #[Test]
    public function what_only_looks_like_a_day_stays_as_it_was_written(): void
    {
        foreach (['2026-13-45', 'A-2026-08-26', '2026-08-26 to 2026-09-01', '1200'] as $written) {
            $this->assertStringContainsString($written, Said::of('strategy_bridges.law.read_long_ago', ['day' => $written, 'days' => '1'])->in('en'));
        }
    }

    #[Test]
    public function the_name_of_a_decision_the_center_asked_for_has_its_day_in_words(): void
    {
        $asked = Said::of('strategy_guard.incident', ['title' => Said::of('strategy_bridges.law.read_long_ago', ['day' => '2026-08-26', 'days' => '365'])]);
        $title = BoardTold::titleOf((new StrategyDecision)->forceFill(['asked' => $asked->toKept()]));

        $this->assertStringContainsString('26 August 2026', $title['en']);
        $this->assertStringContainsString('26 أغسطس 2026', $title['ar']);
    }

    #[Test]
    public function a_text_of_another_part_has_its_days_in_words_and_an_address_keeps_its_own(): void
    {
        $title = ['en' => 'Cash is forecast to run short by 2026-12-19.', 'ar' => 'يُتوقع نفاد النقد بحلول 2026-12-19'];
        $said = Said::of('strategy_guard.incident', ['title' => $title])->jsonSerialize();
        $this->assertStringContainsString('run short by 19 December 2026.', $said['text']);
        $this->assertStringContainsString('بحلول 19 ديسمبر 2026', $said['text_ar']);

        $fenced = Said::of('strategy_guard.incident', ['title' => ['en' => 'Short by 2026-12-19.', 'ar' => "نفاد النقد بحلول \u{2066}2026-12-19\u{2069}"]]);
        $this->assertSame('نفاد النقد بحلول 19 ديسمبر 2026', $fenced->in('ar'), 'a day in words runs as its sentence does');

        foreach (['https://news.example/2026-12-19/soap', 'report-2026-12-19.pdf', 'A-2026-12-19-B', '2026-13-45'] as $kept) {
            $this->assertSame($kept, Said::daysInWords($kept, 'en'));
        }
    }
}
