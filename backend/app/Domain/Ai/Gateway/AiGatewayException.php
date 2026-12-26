<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

use App\Domain\Ai\Budget\Bound;
use App\Domain\Research\Limits\UsedUp;
use App\Models\AiBudget;

/**
 * An AI request that did not produce an answer, carrying which failure it was.
 *
 * The message is for a log; `failure` is what the application acts on and what a screen
 * translates. The gateway's own message is kept only after redaction, because it can quote
 * the request — and the request can quote the owner's business.
 *
 * It also says whether the request had gone out. A provider that was still writing when we
 * stopped waiting, or whose answer could not be read, has been paid or will be, and only the
 * place that made the call knows that. {@see self::afterItWasSent()}
 */
final class AiGatewayException extends \RuntimeException
{
    private ?Charged $charged = null;

    /**
     * @param  array{en: string, ar: string}|null  $said  in place of the sentence every failure of this kind has
     * @param  UsedUp|null  $usedUp  what a person said should follow, where a budget of research is what refused
     */
    public function __construct(
        public readonly string $failure,
        string $message,
        public readonly ?int $status = null,
        public readonly ?int $retryAfter = null,
        private readonly ?array $said = null,
        public readonly ?UsedUp $usedUp = null,
        /** The limit over work of an office that had no room for it. */
        public readonly AiBudget|Bound|null $full = null,
    ) {
        parent::__construct($message);
    }

    /** The same failure, of a request that had left. */
    public function afterItWasSent(Charged $charged = new Charged): self
    {
        $this->charged = $charged;

        return $this;
    }

    /** What the request may cost, or null where a provider never came to work on it. */
    public function charged(): ?Charged
    {
        return $this->charged;
    }

    /** @return array{en: string, ar: string} */
    public function describe(): array
    {
        return $this->said ?? AiFailure::describe($this->failure);
    }

    public function worthRetrying(): bool
    {
        return AiFailure::worthRetrying($this->failure);
    }
}
