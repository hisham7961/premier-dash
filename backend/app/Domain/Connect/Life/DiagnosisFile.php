<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

/** What the file of a {@see Diagnosis} says it is, for the policy that decides on files. */
final class DiagnosisFile
{
    public const VIEW = 'enterprise_diagnosis';

    public const FORMAT = 'json';
}
