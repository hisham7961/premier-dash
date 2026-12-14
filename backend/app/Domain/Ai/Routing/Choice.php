<?php

declare(strict_types=1);

namespace App\Domain\Ai\Routing;

use App\Domain\Ai\Privacy\OutboundDecision;
use App\Models\AiModel;
use App\Models\AiRoutingProfile;

/**
 * The model a request will actually go to, with the privacy decision that let it.
 *
 * The decision travels with the choice rather than being re-derived later, so the caller
 * cannot build a request for a model that was approved under one set of rules and send it
 * under another.
 */
final class Choice
{
    public function __construct(
        public readonly AiModel $model,
        public readonly AiRoutingProfile $profile,
        public readonly OutboundDecision $decision,
        /** 1 is the primary. Anything higher means a fallback was taken. */
        public readonly int $position,
        /** Why every earlier step was passed over. */
        public readonly array $passedOver = [],
    ) {}

    public function isFallback(): bool
    {
        return $this->position > 1;
    }

    public function mustMinimise(): bool
    {
        return $this->decision->minimise;
    }

    public function isMock(): bool
    {
        return $this->model->provider?->isMock() ?? false;
    }
}
