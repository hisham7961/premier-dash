<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

use App\Domain\Workforce\ActingFor;
use App\Models\LegalEntity;

/** What is asked of a source: by whom, for which companies of the office, about which words. */
final readonly class SourceAsk
{
    /**
     * @param  list<LegalEntity>  $companies  of the office and no others
     * @param  list<string>  $words  folded as in {@see Words}
     */
    public function __construct(public ActingFor $acting, public array $companies, public array $words, public string $today, public int $atMost = 8) {}

    /** How well something meets the question, or 0 where it does not. */
    public function meets(?string ...$texts): int
    {
        $met = Words::met($this->words, Words::line(...$texts));

        return $this->words !== [] && $met >= Words::enough(count($this->words)) ? $met : 0;
    }

    public function company(int $id): ?LegalEntity
    {
        return array_find($this->companies, static fn (LegalEntity $one): bool => (int) $one->id === $id);
    }
}
