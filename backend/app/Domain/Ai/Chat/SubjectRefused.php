<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * The thing the reader says they are looking at cannot be opened by them.
 *
 * Three ways that happens, and they are deliberately answered the same way: the kind is not
 * one the product knows about, the record is outside the reader's companies, or the reader
 * lacks the permission that module sits behind. One message for all three, because a
 * different message for "it exists but is not yours" is an existence oracle — ask about
 * customer 1, then 2, then 3, and the wording tells you which ids are real.
 */
final class SubjectRefused extends RuntimeException
{
    public function asValidation(string $locale = 'en'): ValidationException
    {
        return ValidationException::withMessages([
            'context' => $locale === 'ar'
                ? 'لا يمكن فتح ما طُلب السؤال عنه ضمن صلاحياتك.'
                : 'The thing this question is about is not something you can open.',
        ]);
    }
}
