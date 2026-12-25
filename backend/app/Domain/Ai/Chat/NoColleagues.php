<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

use App\Domain\Ai\Answer\Answer;
use App\Models\User;

/** No office, so there is nobody of one to speak with. */
final class NoColleagues implements Colleagues
{
    public function subject(string $kind, string $id, User $reader): ?AskedAbout
    {
        return null;
    }

    public function answer(AskedAbout $about, User $reader, string $question, string $locale): ?Answer
    {
        return null;
    }
}
