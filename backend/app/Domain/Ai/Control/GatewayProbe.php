<?php

declare(strict_types=1);

namespace App\Domain\Ai\Control;

use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Gateway\Breaker;
use App\Domain\Support\Redactor;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;

/**
 * The two calls the Control Center makes to the gateway itself, rather than through it.
 *
 * Both are free. `health` asks LiteLLM whether it is alive; `catalogue` asks which models it
 * has been configured with. Neither reaches a provider, so neither can cost the owner money —
 * which is the whole reason they are separated from generation. *"Provider testing must not
 * silently incur paid charges."*
 *
 * And neither proves a model works. A name in a catalogue is a name in a catalogue: the brief
 * is explicit that *"a model is not verified simply because it appears in a provider
 * catalog"*, so discovery records a model as **listed** and nothing more. The tick that says
 * a model can actually answer is earned only by an authorised generation, once, with the
 * owner's say-so.
 */
final class GatewayProbe
{
    public function __construct(private readonly Factory $http) {}

    /**
     * Is the gateway up?
     *
     * The answer is recorded against a fingerprint of the configuration it was obtained with,
     * so a tick earned against one address and key is not displayed for another.
     *
     * @return array{ok: bool, status: int|null, version: string|null, why: string|null}
     */
    public function health(): array
    {
        $answer = $this->get('/health/liveliness');

        AiGateway::rememberProbe($answer['ok']);

        // A health check is never refused by the circuit breaker — it is the one call whose
        // whole purpose is to find out whether a paused gateway has come back — and when it
        // answers, the pause has no grounds left to stand on.
        if ($answer['ok']) {
            Breaker::reset();
        }

        return $answer;
    }

    /**
     * Which models the gateway has been configured with.
     *
     * @return list<string>
     *
     * @throws AiGatewayException
     */
    public function catalogue(): array
    {
        $answer = $this->get('/v1/models');

        if (! $answer['ok']) {
            throw new AiGatewayException(
                $answer['failure'] ?? AiFailure::GATEWAY_ERROR,
                (string) $answer['why'],
                $answer['status'],
            );
        }

        $names = [];

        foreach ($answer['body']['data'] ?? [] as $entry) {
            $id = is_array($entry) ? ($entry['id'] ?? null) : null;

            if (is_string($id) && trim($id) !== '') {
                $names[] = trim($id);
            }
        }

        // A gateway that answers with an empty catalogue has told us something true: nothing is
        // configured in it yet. That is not an error and must not be reported as one.
        return array_values(array_unique($names));
    }

    /**
     * @return array{ok: bool, status: int|null, version: string|null, why: string|null, failure?: string, body?: array<mixed>}
     */
    private function get(string $path): array
    {
        if (! AiGateway::configured()) {
            return [
                'ok' => false,
                'status' => null,
                'version' => null,
                'why' => AiFailure::describe(AiFailure::NOT_CONFIGURED)['en'],
                'failure' => AiFailure::NOT_CONFIGURED,
            ];
        }

        $url = AiGateway::url($path);
        $permitted = AiGateway::mayCall($url);

        if (! $permitted['ok']) {
            return [
                'ok' => false,
                'status' => null,
                'version' => null,
                'why' => 'The gateway was not called: '.$permitted['why'].'.',
                'failure' => AiFailure::DESTINATION_REFUSED,
            ];
        }

        $timeouts = AiGateway::timeouts();

        try {
            $response = $this->http
                ->withToken(AiGateway::key())
                ->withHeaders(['User-Agent' => 'PremierDashboard/1.0 (+ai-gateway)'])
                ->withOptions(['allow_redirects' => false])
                ->connectTimeout($timeouts['connect'])
                // A health check waits a few seconds, not a minute. Somebody is watching it.
                ->timeout(min($timeouts['read'], 15))
                ->get($url);
        } catch (ConnectionException $e) {
            return [
                'ok' => false,
                'status' => null,
                'version' => null,
                'why' => 'Could not reach the gateway: '.Redactor::string($e->getMessage()),
                'failure' => AiFailure::UNREACHABLE,
            ];
        }

        $version = $response->header('x-litellm-version');

        return [
            'ok' => $response->successful(),
            'status' => $response->status(),
            'version' => $version === '' ? null : $version,
            'why' => $response->successful()
                ? null
                : 'The gateway answered '.$response->status().'.',
            'failure' => $response->status() === 401 || $response->status() === 403
                ? AiFailure::UNAUTHORIZED
                : AiFailure::GATEWAY_ERROR,
            'body' => is_array($response->json()) ? $response->json() : [],
        ];
    }
}
