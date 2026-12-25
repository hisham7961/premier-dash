<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Workforce\Orders\OrderLimits;
use Carbon\CarbonImmutable;

/** A meeting as somebody asks for it. The office and who calls it come from whoever acts. */
final readonly class MeetingDraft
{
    /**
     * @param  list<string>  $agenda
     * @param  list<int>  $people  by their number, without whoever calls it
     * @param  array<int, string>  $employees  what each is asked for, by the number of the employee; an empty line asks for the aim
     * @param  list<array{kind: string, id: int}>  $evidence
     * @param  array{0: string, 1: int}|null  $about  `order`, `project` or `department`
     * @param  array<string, int>  $limits  of the work of each employee; {@see OrderLimits}
     * @param  CarbonImmutable|null  $startsAt  null begins it now
     * @param  bool  $keepsWords  whether what people say in it is kept, of those who agree
     */
    public function __construct(
        public string $subject,
        public string $aim,
        public string $kind = 'work',
        public array $agenda = [],
        public array $people = [],
        public array $employees = [],
        public array $evidence = [],
        public ?array $about = null,
        public array $limits = [],
        public ?CarbonImmutable $startsAt = null,
        public bool $keepsWords = false,
        public ?string $key = null,
    ) {}
}
