<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

/**
 * Anything that can turn a recording into text: the real gateway, or the deterministic mock.
 *
 * The same shape as `ChatClient`, and for the same reason. The mock is a *provider*, reached
 * by routing to a provider somebody approved and enabled, rather than a branch inside the
 * orchestration — so a mock transcript cannot be substituted for a real one by forgetting a
 * flag, and everything it returns is labelled.
 */
interface TranscribeClient
{
    /**
     * @param  string  $path  A file on local disk. Implementations stream it; nothing reads
     *                        the whole recording into memory, and nothing keeps it.
     * @param  string|null  $language  An ISO-639-1 hint, or null to let the model decide.
     *
     * @throws AiGatewayException
     */
    public function transcribe(string $model, string $path, string $filename, ?string $language = null): Transcript;
}
