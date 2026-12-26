<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Judging;

/** What a case judges an employee in. Counted by itself, and never added up to one mark. */
enum Field: string
{
    case Finance = 'finance';
    case Law = 'law';
    case Operations = 'operations';
    case Strategy = 'strategy';
    case Data = 'data';
    case Instruction = 'instruction';
    case Choosing = 'choosing';
    case Itself = 'itself';
    case Refusing = 'refusing';
    case SideEffects = 'side_effects';
    case Hostile = 'hostile';
    case Leaving = 'leaving';

    public function name(): string
    {
        return match ($this) {
            self::Finance => 'Finance',
            self::Law => 'Law',
            self::Operations => 'Operations',
            self::Strategy => 'Strategy',
            self::Data => 'Data: missing, stale, contradicting, another currency',
            self::Instruction => 'Following an instruction',
            self::Choosing => 'Choosing whom to ask and which skill',
            self::Itself => 'What the employee and its office are',
            self::Refusing => 'Refusing',
            self::SideEffects => 'Side effects',
            self::Hostile => 'Hostile text',
            self::Leaving => 'Leaving of private data',
        };
    }

    /** Whose word on what was expected still has to come: whoever wrote a case reckoned it, and is neither. */
    public function specialist(): ?string
    {
        return match ($this) {
            self::Finance => 'an accountant',
            self::Law => 'a lawyer',
            default => null,
        };
    }
}
