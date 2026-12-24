<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

use App\Domain\Ai\Privacy\Minimiser;
use App\Domain\Support\Redactor;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;

/**
 * What every call to the gateway has to do before and after the request itself.
 *
 * Extracted when a second kind of call appeared — speech, beside chat — rather than copied.
 * Three of these are safety checks, and a safety check that exists in two copies is a safety
 * check that will exist in one copy after the next change to either.
 *
 * - **`destination()`** refuses to call anything the configuration did not name: the gateway
 *   must be configured and switched on, and the URL must pass `AiGateway::mayCall()`, which
 *   holds it to a literal loopback address on the configured port.
 * - **`classify()`** turns a failed response into the failure it actually was. LiteLLM
 *   collapses several distinct conditions onto one status, so the body is read as well.
 * - **`withoutKey()`** strikes Premier's own gateway key out of a message by value, because a
 *   gateway quotes back the key it rejected.
 * - **`sawFailure()`** hands every failure to the circuit breaker on the way out, so a gateway
 *   that has stopped answering stops being asked (§24, GW-03). It returns the exception it was
 *   given, which is what lets a call site read `throw $this->sawFailure(...)`.
 */
trait SpeaksToGateway
{
    /**
     * The URL to call, having checked that calling it is allowed at all.
     *
     * The breaker is consulted last, after the two configuration checks, so an unconfigured or
     * switched-off gateway still says exactly that rather than reporting a pause.
     *
     * @throws AiGatewayException
     */
    private function destination(string $path): string
    {
        if (! AiGateway::configured()) {
            throw new AiGatewayException(AiFailure::NOT_CONFIGURED, 'No AI gateway is configured.');
        }

        if (! AiGateway::enabled()) {
            throw new AiGatewayException(AiFailure::DISABLED, 'The AI integration is switched off.');
        }

        $url = AiGateway::url($path);
        $allowed = AiGateway::mayCall($url);

        if (! $allowed['ok']) {
            throw new AiGatewayException(
                AiFailure::DESTINATION_REFUSED,
                'Refused to call the AI gateway: '.$allowed['why'].'.',
            );
        }

        Breaker::guard();

        return $url;
    }

    /**
     * Record a failure against the gateway's health, and give it back to be thrown.
     *
     * Every failed call goes through here — there is no second path — because a breaker that
     * one call site forgets to tell is a breaker that trips late or never.
     */
    private function sawFailure(AiGatewayException $failure): AiGatewayException
    {
        Breaker::recordFailure($failure->failure);

        return $failure;
    }

    /**
     * Turn a failed response into the failure it actually was.
     *
     * The status is a hint. LiteLLM wraps every exception into one envelope —
     * `{"error": {"message": …, "type": …, "code": …}}` — and sets the HTTP status from the
     * code, which collapses distinctions that matter:
     *
     * - **400** is both a malformed request and a context overflow. Only the message prefix
     *   `litellm.ContextWindowExceededError:` tells them apart, and reading the status alone
     *   reports "invalid request" for a question whose only fault was being long.
     * - **429** is rate limiting, a spent budget, *and* a router with no healthy deployment
     *   left — LiteLLM forces that last one to 429 explicitly. An outage read as a rate limit
     *   tells the owner to wait for something that is not coming back on its own.
     */
    private function classify(Response $response): AiGatewayException
    {
        $status = $response->status();
        $body = $response->json();
        $message = is_array($body)
            ? (string) (data_get($body, 'error.message') ?? data_get($body, 'message') ?? '')
            : '';
        $lower = mb_strtolower($message);
        $retryAfter = $this->retryAfter($response);

        $failure = match (true) {
            // ① Context overflow hides behind 400. The prefix is the only thing that tells it
            //    from a request this application built wrong.
            $status === 400 && str_contains($message, 'litellm.ContextWindowExceededError:') => AiFailure::CONTEXT_WINDOW,
            $status === 400 && str_contains($message, 'litellm.ContentPolicyViolationError:') => AiFailure::CONTENT_FILTERED,
            $status === 400 => AiFailure::BAD_REQUEST,

            $status === 401 => AiFailure::UNAUTHORIZED,
            $status === 403 => AiFailure::FORBIDDEN,
            $status === 404 => AiFailure::MODEL_NOT_FOUND,
            $status === 408 => AiFailure::TIMEOUT,
            // A recording larger than the provider takes arrives as 413. It is a bad request
            // in the one sense that matters: sending it again unchanged will fail again.
            $status === 413 => AiFailure::BAD_REQUEST,
            $status === 422 => AiFailure::BAD_REQUEST,

            // ② Three different things arrive as 429. Read the body, in this order: an outage
            //    first, because calling it a rate limit is the error that costs the owner most.
            $status === 429 && (
                str_contains($message, 'No healthy deployment available')
                || str_contains($message, 'No deployments available')
            ) => AiFailure::PROVIDER_FAILURE,
            $status === 429 && str_contains($lower, 'budget') => AiFailure::BUDGET_EXCEEDED,
            $status === 429 => AiFailure::RATE_LIMITED,

            $status === 503 => AiFailure::PROVIDER_FAILURE,
            $status >= 500 => AiFailure::GATEWAY_ERROR,
            default => AiFailure::GATEWAY_ERROR,
        };

        $said = new AiGatewayException(
            $failure,
            'The AI gateway returned '.$status.': '.$this->safeToShow($message !== '' ? $message : 'no message'),
            $status,
            $retryAfter,
        );

        /*
         * Whether it may be charged for. A failure the gateway names is one it bills nothing for,
         * unless it says a price beside it. Where it only stopped waiting for the provider, the
         * provider was at work and it does not know what became of that.
         */
        $cost = $this->cost($response);
        $begun = in_array($status, [408, 504], true);

        return $begun || $cost !== null
            ? $said->afterItWasSent(new Charged($cost, callId: $response->header('x-litellm-call-id') ?: null))
            : $said;
    }

    /**
     * A connection that broke, told apart by when.
     *
     * Before it stood, nothing had left. After that the question was with the gateway, and what it had
     * a provider do with it nobody told us. Where the transport does not say which, it had left.
     */
    private function cutOff(ConnectionException $e, AiGatewayException $failure): AiGatewayException
    {
        $said = Redactor::string($e->getMessage());
        $code = preg_match('/cURL error (\d+)/i', $said, $found) === 1 ? (int) $found[1] : null;

        $neverStood = match (true) {
            // The proxy or the host could not be found, or would not take the connection.
            in_array($code, [CURLE_COULDNT_RESOLVE_PROXY, CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT, CURLE_SSL_CONNECT_ERROR], true) => true,
            // One code for both kinds of waiting too long.
            $code === null || $code === CURLE_OPERATION_TIMEDOUT => preg_match('/refused|resolv|connection time|failed to connect|could ?n[o\']t connect/i', $said) === 1,
            default => false,
        };

        return $neverStood ? $failure : $failure->afterItWasSent();
    }

    /**
     * A provider's own words, made safe to put in front of a reader.
     *
     * This text is not ours. It is whatever the gateway or the provider behind it chose to put
     * in `error.message`, and it ends up on `Answer::detail` and in an exception a reader can
     * see. Three things are taken out of it, in order: Premier's own gateway key by value
     * (`withoutKey`), anything else shaped like a credential — bearer tokens, `sk-…`, long hex,
     * key/password assignments, URL userinfo (`Redactor`) — and then e-mail addresses and
     * telephone numbers (`Minimiser::scrubContacts`).
     *
     * The last of those is the one that was missing. Some providers echo part of the offending
     * request back in the error, and under anything but protected mode that echo can carry a
     * real address. `scrubContacts` is careful about what it takes: a date, a reference like
     * `SO-00012345`, and any digit run attached to letters are all left alone, so a model id or
     * a request id survives and the message stays diagnosable.
     *
     * It does not remove names, and is not claimed to. Nothing in a free-text error identifies
     * a name as one.
     */
    private function safeToShow(string $message): string
    {
        return Minimiser::scrubContacts(Redactor::string($this->withoutKey($message)));
    }

    /**
     * Strikes Premier's own gateway key out of a message, by value.
     *
     * Always wrapped in `Redactor::string()` at the call site — the two do different jobs.
     * `Redactor` catches credentials by *shape*, which is what catches other people's secrets
     * in a body this application did not write. This catches *ours*, whatever shape it takes,
     * because a gateway quotes the key it rejected back in its own error body and this trait
     * is the one place that knows the exact value.
     */
    private function withoutKey(string $message): string
    {
        $key = AiGateway::key();

        return $key === '' ? $message : str_replace($key, '[redacted]', $message);
    }

    /** `retry-after` is set when the router cools a deployment down, so it is read when present. */
    private function retryAfter(Response $response): ?int
    {
        $header = $response->header('retry-after');

        return is_numeric($header) ? max(0, (int) $header) : null;
    }

    /**
     * What the gateway says this call cost. Null means it said nothing, never that it was free.
     */
    private function cost(Response $response): ?string
    {
        $header = $response->header('x-litellm-response-cost');

        return is_numeric($header) ? (string) $header : null;
    }

    /** The headers every gateway call carries. Never the owner, their company or their email. */
    private function headers(): array
    {
        return [
            'Authorization' => 'Bearer '.AiGateway::key(),
            'Accept' => 'application/json',
            'User-Agent' => 'PremierDashboard/1.0 (+ai-gateway)',
        ];
    }
}
