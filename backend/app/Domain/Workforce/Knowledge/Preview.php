<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

use App\Domain\Ai\Privacy\OutboundPolicy;
use App\Domain\Workforce\ActingFor;
use App\Models\WorkforceKnowledgeRead;

/** What an employee would be told before a model puts anything in words, shown to a person first. Nothing is sent. */
final readonly class Preview
{
    public function __construct(private Recalling $recall, private OutboundPolicy $policy) {}

    /** @return array{0: list<Known>, 1: ToldToAModel} */
    public function of(ActingFor $acting, string $about, string $language, RecallLimits $limits = new RecallLimits): array
    {
        $known = $this->recall->told($acting, $about, $limits, WorkforceKnowledgeRead::PREVIEW);

        return [$known, ToldToAModel::of($known, $acting->office, $language, $this->policy)];
    }
}
