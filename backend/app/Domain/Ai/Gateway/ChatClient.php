<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

/**
 * Anything that can answer a chat completion: the real gateway, or the deterministic mock.
 *
 * The interface exists so that the mock is a *provider*, chosen by routing like any other,
 * rather than a branch inside the orchestration. A branch gets forgotten; a provider has to be
 * approved, enabled and routed to, and everything it returns is labelled.
 */
interface ChatClient
{
    /**
     * @param  list<array<string, mixed>>  $messages
     * @param  array<string, mixed>  $options
     *
     * @throws AiGatewayException
     */
    public function complete(string $model, array $messages, array $options = []): AiAnswer;
}
