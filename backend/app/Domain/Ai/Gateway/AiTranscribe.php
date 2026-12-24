<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

use App\Domain\Support\Redactor;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;

/**
 * Speech to text, through Premier's own gateway and nowhere else.
 *
 * The one thing worth saying about this class is where the recording does **not** go. A
 * handset and a browser both have a speech recogniser built in, and using it would have been
 * less work. On Android, and in Chrome, that recogniser ships the audio to Google. A spoken
 * question in this application is "how much does Gulf Medical owe us" — a customer's name and
 * a figure — so a device recogniser would send business speech to a provider the owner never
 * approved, past the outbound policy, with nothing in Premier able to see it happen. The
 * brief's rule is *"Never send protected data to an unapproved model"*, and a recogniser the
 * application cannot route is unapprovable by construction.
 *
 * So recordings go the same way questions do: to the loopback gateway, to a model the owner
 * approved for confidential material, under the same budget. If no such model exists, voice
 * is refused and the refusal says so. That is the whole design decision.
 *
 * **The audio is not kept.** It is streamed from the request's own temporary file straight
 * into the request body; nothing in this path writes it anywhere, and `Transcript` has no
 * field that could carry it. §33 asks for minimal retention and none is smaller than that.
 */
final class AiTranscribe implements TranscribeClient
{
    use SpeaksToGateway;

    public function __construct(private readonly Factory $http) {}

    /**
     * @throws AiGatewayException
     */
    public function transcribe(string $model, string $path, string $filename, ?string $language = null): Transcript
    {
        $url = $this->destination('/v1/audio/transcriptions');
        $timeouts = AiGateway::timeouts();

        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            throw new AiGatewayException(
                AiFailure::BAD_REQUEST,
                'The recording could not be opened.',
            );
        }

        try {
            $response = $this->http
                // A stream, not a string: a minute of audio is megabytes, and reading it whole
                // only to hand it to the socket doubles the memory for no gain.
                ->attach('file', $handle, $filename)
                ->withHeaders($this->headers())
                // Longer than a chat call. A provider transcribes in roughly real time, so a
                // two-minute recording legitimately takes longer than any completion does.
                ->timeout(max($timeouts['read'], 120))
                ->connectTimeout($timeouts['connect'])
                ->withOptions(['allow_redirects' => false])
                ->post($url, [
                    'model' => $model,
                    // Asked for by name, because the plain response is a bare string and
                    // the language and the duration are worth having.
                    'response_format' => 'verbose_json',
                    ...($language === null ? [] : ['language' => $language]),
                ]);
        } catch (ConnectionException $e) {
            throw $this->sawFailure($this->cutOff($e, new AiGatewayException(
                AiFailure::UNREACHABLE,
                'Could not reach the AI gateway: '.Redactor::string($this->withoutKey($e->getMessage())),
            )));
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        if (! $response->successful()) {
            throw $this->sawFailure($this->classify($response));
        }

        Breaker::recordSuccess();

        try {
            return $this->read($response);
        } catch (AiGatewayException $e) {
            throw $e->afterItWasSent(new Charged($this->cost($response), callId: $response->header('x-litellm-call-id') ?: null));
        }
    }

    /**
     * @throws AiGatewayException
     */
    private function read(Response $response): Transcript
    {
        $body = $response->json();

        // `verbose_json` is an object with `text`. A provider that ignored the format asked
        // for answers with the bare string instead, which is still usable and is accepted.
        $text = match (true) {
            is_array($body) && is_string($body['text'] ?? null) => $body['text'],
            is_string($body) => $body,
            default => null,
        };

        if ($text === null) {
            throw new AiGatewayException(
                AiFailure::MALFORMED_RESPONSE,
                'The AI gateway answered without a transcript.',
                $response->status(),
            );
        }

        $meta = is_array($body) ? $body : [];

        return new Transcript(
            text: trim($text),
            language: is_string($meta['language'] ?? null) ? mb_substr($meta['language'], 0, 32) : null,
            // Absent is unknown, never zero: a duration nobody reported must not read as a
            // recording that lasted no time at all.
            seconds: isset($meta['duration']) && is_numeric($meta['duration']) ? (float) $meta['duration'] : null,
            cost: $this->cost($response),
            model: is_string($meta['model'] ?? null) && $meta['model'] !== ''
                ? $meta['model']
                : ($response->header('x-litellm-model-name') ?: null),
            callId: $response->header('x-litellm-call-id') ?: null,
        );
    }
}
