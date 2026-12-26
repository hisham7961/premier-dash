<?php

declare(strict_types=1);

namespace Tests\Unit\Workforce;

use App\Domain\Workforce\Work\Questions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WhatIsAnsweredToAQuestionTest extends TestCase
{
    #[Test]
    #[TestWith(['30'])]
    #[TestWith(['٣٠'])]
    #[TestWith([' ۳۰ '])]
    public function a_number_is_read_in_the_digits_it_was_written_in(string $written): void
    {
        self::assertSame([['days' => 30], []], Questions::form([['name' => 'days', 'type' => 'number']], ['days' => $written]));
    }

    #[Test]
    public function words_are_no_number(): void
    {
        self::assertSame([[], ['days']], Questions::form([['name' => 'days', 'type' => 'number']], ['days' => 'ثلاثون']));
    }
}
