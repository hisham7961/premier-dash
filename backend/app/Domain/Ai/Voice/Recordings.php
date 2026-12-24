<?php

declare(strict_types=1);

namespace App\Domain\Ai\Voice;

use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Gateway\AiTranscribe;
use App\Domain\Ai\Gateway\MockTranscribe;
use App\Domain\Ai\Gateway\Transcript;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Routing\Router;
use App\Domain\Support\Redactor;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A spoken question, turned into words the reader can check before asking it.
 *
 * Three decisions are worth stating, because each of them cost something and each was taken
 * on purpose.
 *
 * **The recording is confidential, and cannot be made less so.** A spoken question in this
 * application is "what does Gulf Medical owe us" — a customer named out loud. The minimiser
 * rewrites names in text; it cannot rewrite a waveform, and nothing in this application knows
 * which seconds of a recording are a name. So a recording is classified `confidential`
 * outright, with no reduction path, exactly as an uploaded document is. Where no approved
 * model exists for that, voice is refused and the refusal says why — it does not quietly fall
 * back to something approved for less. *"If no approved model can process the requested data
 * under the configured privacy policy, refuse that AI operation safely."*
 *
 * **Nothing is kept.** The audio is read from the request's own temporary file and streamed
 * to the gateway; no disk is written, no hash is taken, and `Transcript` has no field that
 * could carry it back. What is recorded afterwards is a budget row — a model, a cost, a
 * purpose of `voice` — and nothing that could reconstruct a second of it. §33 asks for
 * minimal retention; none is the minimum.
 *
 * **The words are handed back, not asked.** This class returns a transcript. It does not ask
 * the question. A recogniser that hears "Gulf" as "Gold" would otherwise produce a confident
 * answer about a different customer, and the reader would have no moment at which to notice.
 * The composer is filled in and the reader presses Ask.
 */
final class Recordings
{
    /** The formats a browser and a handset actually produce, and that providers accept. */
    public const ACCEPTED = ['webm', 'ogg', 'oga', 'opus', 'mp3', 'mp4', 'm4a', 'wav', 'aac', 'flac'];

    /** Leading bytes that identify a real recording, keyed by what they are. */
    private const SIGNATURES = [
        "\x1a\x45\xdf\xa3" => 'webm',   // Matroska/WebM
        'OggS' => 'ogg',
        'RIFF' => 'wav',
        'fLaC' => 'flac',
        'ID3' => 'mp3',
    ];

    public function __construct(
        private readonly Router $router,
        private readonly BudgetKeeper $budgets,
        private readonly AiTranscribe $transcriber,
    ) {}

    public static function maxBytes(): int
    {
        return (int) config('premier.ai.voice.max_bytes', 25 * 1024 * 1024);
    }

    public static function maxSeconds(): int
    {
        return (int) config('premier.ai.voice.max_seconds', 120);
    }

    /**
     * The most bytes a recording of the permitted length could plausibly be.
     *
     * 320 kbit/s — 40 kilobytes a second — which is several times what any browser records
     * speech at: Opus in WebM runs at 24–48 kbit/s and a phone's AAC at 64–128. The margin is
     * the point. This is not a duration measurement and does not pretend to be one; it is the
     * bound that holds when the client volunteers no duration at all, and it has to refuse the
     * twenty-minute recording without ever refusing a two-minute one.
     *
     * Never above `maxBytes()`, so the two ceilings cannot contradict each other and the
     * refusal the reader is given is the one that really applied.
     */
    public static function durationCeilingBytes(): int
    {
        return min(self::maxBytes(), self::maxSeconds() * 40 * 1024);
    }

    /** Whether a model the owner approved could hear a recording at all. */
    public function available(): bool
    {
        try {
            $this->router->choose('chat', Classification::CONFIDENTIAL, ['supports_transcription']);

            return true;
        } catch (AiGatewayException) {
            return false;
        }
    }

    /**
     * Turn a recording into words.
     *
     * @param  string|null  $language  'ar' or 'en' — a hint, not an instruction. A model that
     *                                 hears the other language says so in the transcript's own
     *                                 `language`, and the caller is told.
     *
     * @throws RecordingRefused when the file is not usable, before anything is sent anywhere
     * @throws AiGatewayException when no model may hear it, or the gateway failed
     */
    public function hear(UploadedFile $file, User $user, ?string $language = null): Transcript
    {
        $this->check($file);

        // Chosen before the budget is touched and before a byte is sent: a refusal here is
        // free, and it is the refusal that matters most.
        $choice = $this->router->choose('chat', Classification::CONFIDENTIAL, ['supports_transcription']);

        $client = ($choice->model->provider?->isMock() ?? false)
            ? new MockTranscribe
            : $this->transcriber;

        // Audio is not priced in tokens, and this application does not pretend otherwise. The
        // reservation is a ceiling in the one unit the keeper speaks, generous enough that a
        // two-minute recording cannot overrun it, and it settles against whatever the gateway
        // says the call really cost — or against nothing, recorded as unknown.
        $reservation = $this->budgets->reserve($choice->model, $user, 0, 2000, 'voice', ceiling: $choice->profile->per_request_ceiling);

        try {
            $transcript = $client->transcribe(
                $choice->model->gateway_name,
                $file->getRealPath() ?: '',
                $this->name($file),
                $language,
            );
        } catch (AiGatewayException $e) {
            $this->budgets->closeAfter($reservation, $e);

            throw $e;
        } catch (Throwable $e) {
            $this->budgets->closeAfter($reservation, $e);

            report($e);

            throw new AiGatewayException(
                AiFailure::GATEWAY_ERROR,
                'The recording could not be transcribed: '.Redactor::string($e->getMessage()),
            );
        }

        $this->budgets->settle($reservation, $transcript->cost, null, null, $transcript->callId);

        if ($transcript->empty()) {
            throw RecordingRefused::silent();
        }

        if ($transcript->seconds !== null && $transcript->seconds > self::maxSeconds()) {
            /*
             * The byte ceiling above let something through that was longer than the limit after
             * all — a very efficiently encoded recording, say. The money is already spent, so
             * refusing now would cost the reader their question as well as the owner the call;
             * what is owed instead is a record that the bound did not hold, so the ceiling can
             * be tightened against real recordings rather than against a guess.
             */
            Log::warning('A recording ran past the spoken-question limit.', [
                'seconds' => $transcript->seconds,
                'limit' => self::maxSeconds(),
                'bytes' => $file->getSize(),
            ]);
        }

        return $transcript;
    }

    /**
     * Everything that can be decided without sending the recording anywhere.
     *
     * @throws RecordingRefused
     */
    private function check(UploadedFile $file): void
    {
        if (! $file->isValid()) {
            throw RecordingRefused::upload();
        }

        if ($file->getSize() > self::maxBytes()) {
            throw RecordingRefused::tooLarge();
        }

        /*
         * The duration bound, enforced on the server rather than volunteered by the client.
         *
         * The two-minute limit lived in one place — `AiChatController`, behind
         * `$request->filled('seconds')` — so a client that simply omitted an optional field
         * removed it. Nothing here validated a duration at all: the upload, the byte ceiling,
         * a 256-byte floor, the extension and the container magic, and never how long the
         * recording runs. A twenty-minute recording inside the 25 MB ceiling was sent, paid
         * for and transcribed.
         *
         * Bounded by bytes, because learning the real duration means decoding the audio and
         * this check exists to be free. The rate is deliberately generous — far above any
         * speech codec a browser records with — so it refuses the pathological case and never
         * a real spoken question. The controller's `seconds` check stays as a cheap pre-check
         * that refuses before the body is even read.
         */
        if ($file->getSize() > self::durationCeilingBytes()) {
            throw RecordingRefused::tooLong();
        }

        // An empty recording is a microphone that was never permitted, or a tap that caught
        // nothing. Sending it would cost money to be told there were no words in it.
        if ($file->getSize() < 256) {
            throw RecordingRefused::silent();
        }

        $extension = mb_strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: '');

        if (! in_array($extension, self::ACCEPTED, true)) {
            throw RecordingRefused::format();
        }

        // And then the bytes, because an extension is whatever the client wrote. A container
        // nothing recognises is refused here rather than paid for and refused by a provider.
        $head = (string) file_get_contents($file->getRealPath() ?: '', false, null, 0, 16);

        foreach (self::SIGNATURES as $magic => $_) {
            if (str_starts_with($head, $magic)) {
                return;
            }
        }

        // MPEG-4 audio puts a box length before the type, so its marker is not at offset zero.
        if (str_contains(mb_substr($head, 0, 12, '8bit'), 'ftyp')) {
            return;
        }

        // A bare MPEG frame has no container and starts with a sync word.
        if (strlen($head) >= 2 && (ord($head[0]) === 0xFF) && (ord($head[1]) & 0xE0) === 0xE0) {
            return;
        }

        throw RecordingRefused::format();
    }

    /** A name for the multipart part. The reader's own name is not used and not needed. */
    private function name(UploadedFile $file): string
    {
        $extension = mb_strtolower($file->getClientOriginalExtension() ?: 'webm');

        return 'question.'.preg_replace('/[^a-z0-9]/', '', $extension);
    }
}
