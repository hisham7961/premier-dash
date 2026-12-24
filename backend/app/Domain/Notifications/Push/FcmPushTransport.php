<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

use App\Domain\Support\PublicRequest;
use App\Domain\Support\Redactor;
use App\Models\DeviceToken;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Firebase Cloud Messaging, HTTP v1.
 *
 * One transport for both platforms: Firebase delivers to Android directly and to iOS through
 * APNs, using an APNs key the owner uploads to the Firebase console. That is why there is no
 * separate APNs transport here — adding one would mean a second credential to rotate for no
 * additional reach.
 *
 * ⚠ This class has never executed a real send. There is no Firebase project for this
 * application yet, so the request shape follows Google's published HTTP v1 specification and
 * the error handling follows its documented error codes, but neither has been confirmed
 * against the live service. Treat the first real send as a test, and see docs/RELEASE.md.
 *
 * Nothing about the credential reaches a log: failures are recorded with a status code and
 * an error code, never with the request body or the token.
 */
final class FcmPushTransport implements PushTransport
{
    /**
     * The errors that are genuinely about the token and nothing else.
     *
     * UNREGISTERED (404) means the app was uninstalled or its registration replaced;
     * SENDER_ID_MISMATCH (403) means the token belongs to a different Firebase project.
     * Both are terminal for that one device, so its row is revoked rather than retried.
     *
     * INVALID_ARGUMENT is deliberately NOT here, although Google lists it among the token
     * errors. It is the generic 400 for a malformed request: a title that is too long, a
     * data value that is not a string, a bad android block. Every device gets the same
     * answer to a bad payload, so treating it as a token verdict revoked every device the
     * owner had, on every send, over a bug in this codebase — and left them with no
     * notifications and nothing saying why. A payload this service will not accept is a
     * failure here, and it is not retryable, because a retry sends the same payload.
     *
     * Anything else is transient and left for the queue: silently discarding a device over
     * a 500 would stop the alerts just as effectively.
     */
    private const DEAD_TOKEN_ERRORS = [
        'UNREGISTERED',
        'SENDER_ID_MISMATCH',
    ];

    /** A request this service rejected outright. Retrying sends the same bytes. */
    private const BAD_REQUEST_ERRORS = [
        'INVALID_ARGUMENT',
        'THIRD_PARTY_AUTH_ERROR',
    ];

    public function __construct(
        private readonly GoogleServiceAccount $account,
        private readonly ?string $projectId = null,
    ) {}

    public function isConfigured(): bool
    {
        if (! (bool) config('premier.notifications.fcm_enabled', false)) {
            return false;
        }

        try {
            $this->resolveProjectId();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public function name(): string
    {
        return 'fcm';
    }

    public function send(DeviceToken $device, PushMessage $message): PushResult
    {
        if (! $this->isConfigured()) {
            return PushResult::notConfigured('FCM is not enabled or its service account is unreadable.');
        }

        try {
            $projectId = $this->resolveProjectId();
            $accessToken = $this->account->accessToken();
        } catch (Throwable $e) {
            // A credential problem is the server's fault, not the device's: retryable, so
            // alerts resume by themselves once the key is fixed.
            return PushResult::failed(Redactor::string($e->getMessage()), retryable: true);
        }

        try {
            $address = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

            $response = Http::withToken($accessToken)
                ->withOptions(app(PublicRequest::class)->optionsFor($address))
                ->timeout(15)
                ->post($address, ['message' => $this->payload($device, $message)]);
        } catch (Throwable $e) {
            return PushResult::failed(
                'The request to FCM did not complete: '.Redactor::string($e->getMessage()),
                retryable: true,
            );
        }

        if ($response->successful()) {
            return PushResult::sent((string) $response->json('name'));
        }

        $errorCode = (string) ($response->json('error.details.0.errorCode')
            ?? $response->json('error.status')
            ?? 'UNKNOWN');

        if (in_array($errorCode, self::DEAD_TOKEN_ERRORS, true)) {
            return PushResult::deadToken($errorCode);
        }

        if (in_array($errorCode, self::BAD_REQUEST_ERRORS, true)) {
            // Loud, because this is a defect here rather than anything about the device, and
            // the symptom — no notifications arriving — looks nothing like its cause.
            Log::error('notifications.push_rejected', [
                'transport' => 'fcm',
                'status' => $response->status(),
                'error_code' => $errorCode,
                'device_platform' => $device->platform,
            ]);

            return PushResult::failed(
                "FCM rejected the message as invalid ({$errorCode}); this is a payload fault, not a dead device.",
            );
        }

        return PushResult::failed(
            "FCM returned HTTP {$response->status()} ({$errorCode}).",
            retryable: $response->serverError() || $response->status() === 429,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(DeviceToken $device, PushMessage $message): array
    {
        $payload = [
            'token' => (string) $device->token,
            'notification' => [
                'title' => $message->title,
                'body' => $message->body,
            ],
            'data' => $message->data,
            'android' => [
                // The alert matters now or not at all; FCM's "high" is what wakes a sleeping
                // handset, and these are exceptions by definition, not a news feed.
                'priority' => 'high',
                'notification' => array_filter([
                    'channel_id' => 'premier_alerts',
                    'tag' => $message->collapseKey,
                ]),
            ],
            'apns' => [
                'headers' => array_filter([
                    'apns-priority' => '10',
                    'apns-collapse-id' => $message->collapseKey,
                ]),
                'payload' => [
                    'aps' => [
                        'sound' => 'default',
                        // The badge is the app's own unread count, which the app sets when it
                        // next reads the list. Guessing it here would race with the device.
                        'mutable-content' => 1,
                    ],
                ],
            ],
        ];

        if ($message->collapseKey !== null) {
            $payload['android']['collapse_key'] = $message->collapseKey;
        }

        return $payload;
    }

    private function resolveProjectId(): string
    {
        $configured = $this->projectId ?? config('premier.notifications.fcm_project_id');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        $projectId = $this->account->credentials()['project_id'];

        if ($projectId === '') {
            throw new RuntimeException('No Firebase project id is configured.');
        }

        return $projectId;
    }
}
