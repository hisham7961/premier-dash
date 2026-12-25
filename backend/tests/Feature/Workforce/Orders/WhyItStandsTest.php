<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Orders;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Workforce\Orders\WhyItStands;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** A reason is told in words, whichever piece gave it, and never by its key. */
final class WhyItStandsTest extends TestCase
{
    #[Test]
    public function a_reason_that_names_a_day_says_the_day_and_a_missing_figure_says_why_it_is_missing(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $said = (string) WhyItStands::said('books_not_read_since:2027-03-01', $locale);
            $this->assertStringContainsString('2027-03-01', $said);
            $this->assertStringNotContainsString(':about', $said);
            $this->assertSame(Unavailable::describe(Unavailable::MISSING_EXCHANGE_RATE)[$locale], WhyItStands::said(Unavailable::MISSING_EXCHANGE_RATE, $locale));
            $this->assertNotNull(WhyItStands::said('the_employee_is_not_at_work', $locale));
            $this->assertNull(WhyItStands::said('nobody_knows_this_reason', $locale));
        }
    }
}
