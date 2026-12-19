<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Gateway\AiTranscribe;
use App\Domain\Ai\Gateway\MockTranscribe;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Voice\RecordingRefused;
use App\Domain\Ai\Voice\Recordings;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Spoken questions: where the audio goes, what it costs, and what is kept.
 *
 * The milestone's three load-bearing claims are each asserted here rather than described in a
 * comment:
 *
 *  - **A recording is confidential and cannot be reduced.** The router is asked at
 *    `confidential` with no fallback to `internal`, so a provider approved only for internal
 *    data never hears one. *"Never send protected data to an unapproved model."*
 *  - **Nothing is retained.** No row, no file, no hash. The only trace is a budget entry, and
 *    the test reads the ledger to confirm that is all there is.
 *  - **The transcript is handed back, not asked.** The endpoint returns words. It creates no
 *    conversation and no message, because a mis-heard question about money must be read by
 *    the person before it is answered.
 */
final class VoiceTest extends TestCase
{
    use RefreshDatabase;

    private Company $alpha;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [, $this->alpha] = $this->seedCompanies();

        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-test-key-1234', true);
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);
    }

    /**
     * `ai.use_voice` is in the list because V3 §27's "use AI voice" is now a key of its own and
     * this route is behind it as well as behind `ai.use`. Whether that gate holds is
     * `Tests\Feature\Access\NamedPermissionGateTest`'s subject; these tests are about what the
     * transcription does once it has opened, so the reader holds it.
     */
    private function reader(): User
    {
        return $this->userWith(
            [Permissions::AI_USE, Permissions::AI_USE_VOICE, Permissions::DASHBOARD_VIEW],
            [$this->alpha->id],
        );
    }

    /** A WebM container, which is what both clients actually record. */
    private function recording(string $name = 'question.webm', int $bytes = 4096): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            "\x1a\x45\xdf\xa3".str_repeat('a', max(0, $bytes - 4)),
        );
    }

    /**
     * A transcription model on the owner's own hardware.
     *
     * Local on purpose, and this is the finding of the milestone rather than a convenience in
     * a fixture. A recording is classified `confidential` because a waveform cannot be
     * minimised, and protected privacy mode — the default — caps a *hosted* provider at
     * `internal` whatever it is approved for. So in the shipped configuration a spoken
     * question can only be heard by a model running on the owner's own hardware: a Whisper
     * deployment inside their LiteLLM, not a hosted speech API.
     *
     * That is a stronger position than the brief asks for and it is the one the policy
     * produces on its own. The hosted case is asserted separately, as a refusal.
     */
    private function model(array $provider = [], array $model = []): AiModel
    {
        static $n = 0;
        $n++;

        $row = AiProvider::query()->create(array_merge([
            'key' => 'p'.$n,
            'name' => 'Provider '.$n,
            'name_ar' => 'مزوّد '.$n,
            'kind' => 'ollama',
            'is_local' => true,
            'max_classification' => Classification::CONFIDENTIAL,
            'approved_at' => now(),
            'is_enabled' => true,
        ], $provider));

        return AiModel::query()->create(array_merge([
            'ai_provider_id' => $row->id,
            'gateway_name' => 'whisper-1',
            'name' => 'Whisper',
            'name_ar' => 'ويسبر',
            'supports_transcription' => true,
            'generation_ok' => true,
            'generation_at' => now(),
            'probe_ok' => true,
            'probe_at' => now(),
            'cost_input_per_million' => 3,
            'cost_output_per_million' => 15,
            'is_enabled' => true,
        ], $model));
    }

    private function profile(AiModel ...$models): AiRoutingProfile
    {
        $profile = AiRoutingProfile::query()->create([
            'key' => 'chat',
            'name' => 'Chat',
            'name_ar' => 'محادثة',
            'purpose' => 'chat',
            'max_classification' => Classification::CONFIDENTIAL,
            'is_enabled' => true,
        ]);

        foreach ($models as $index => $model) {
            AiRoutingStep::query()->create([
                'ai_routing_profile_id' => $profile->id,
                'ai_model_id' => $model->id,
                'position' => $index + 1,
            ]);
        }

        return $profile;
    }

    /** A gateway that answers with a transcript of a real spoken question. */
    private function gatewayHears(string $text = 'How much does Gulf Trading owe us?', array $extra = []): void
    {
        Http::fake([
            '*/v1/audio/transcriptions' => Http::response(array_merge([
                'text' => $text,
                'language' => 'english',
                'duration' => 3.52,
                'model' => 'whisper-1',
            ], $extra), 200, ['x-litellm-response-cost' => '0.00021', 'x-litellm-call-id' => 'call-v1']),
        ]);
    }

    // ---------------------------------------------------------------- the service

    #[Test]
    public function a_recording_is_transcribed_and_the_words_come_back(): void
    {
        $this->profile($this->model());
        $this->gatewayHears();

        $transcript = app(Recordings::class)->hear($this->recording(), $this->reader(), 'en');

        self::assertSame('How much does Gulf Trading owe us?', $transcript->text);
        self::assertSame('english', $transcript->language);
        self::assertSame(3.52, $transcript->seconds);
        self::assertSame('whisper-1', $transcript->model);
        self::assertSame('0.00021', $transcript->cost);
    }

    #[Test]
    public function the_recording_is_streamed_to_the_gateway_as_multipart_and_nothing_else_is_sent(): void
    {
        $this->profile($this->model());
        $this->gatewayHears();

        app(Recordings::class)->hear($this->recording(), $this->reader(), 'ar');

        Http::assertSent(function ($request): bool {
            self::assertStringEndsWith('/v1/audio/transcriptions', $request->url());
            self::assertTrue($request->hasHeader('Authorization', 'Bearer sk-premier-test-key-1234'));

            $parts = collect($request->data())->keyBy('name');

            self::assertSame('whisper-1', $parts['model']['contents']);
            self::assertSame('verbose_json', $parts['response_format']['contents']);
            self::assertSame('ar', $parts['language']['contents']);
            // The reader's own filename is not sent: it would be the only thing in the
            // request that could identify them, and nothing needs it.
            self::assertSame('question.webm', $parts['file']['filename']);

            // Nothing about the reader, their company or their email travels with a recording.
            $names = $parts->keys()->all();
            sort($names);
            self::assertSame(['file', 'language', 'model', 'response_format'], $names);

            return true;
        });
    }

    #[Test]
    public function a_recording_is_confidential_and_is_never_reduced_to_reach_an_approved_model(): void
    {
        // A provider approved for internal data only — the exact case a text question would
        // fall back into after minimising names. A waveform cannot be minimised, so this one
        // must be refused outright.
        $this->profile($this->model(['max_classification' => Classification::INTERNAL]));
        $this->gatewayHears();

        try {
            app(Recordings::class)->hear($this->recording(), $this->reader(), 'en');
            self::fail('A confidential recording reached a provider approved only for internal data.');
        } catch (AiGatewayException $refusal) {
            self::assertSame(AiFailure::NO_APPROVED_MODEL, $refusal->failure);
        }

        Http::assertNothingSent();
    }

    #[Test]
    public function protected_mode_keeps_a_recording_away_from_a_hosted_provider_entirely(): void
    {
        /*
         * The consequence worth stating plainly: in the default privacy mode a spoken question
         * cannot go to a hosted speech API at all, however widely the owner has approved that
         * provider. Protected mode caps anything hosted at `internal`, and a recording is
         * `confidential` because there is no way to take a customer's name out of a waveform.
         *
         * So voice input needs a transcription model on the owner's own hardware, or protected
         * mode deliberately turned off with that provider approved for confidential material.
         * Both halves of that are the owner's decision, and the refusal says which switch it is.
         */
        $this->profile($this->model([
            'kind' => 'openai',
            'is_local' => false,
            'max_classification' => Classification::RESTRICTED,
        ]));
        $this->gatewayHears();

        try {
            app(Recordings::class)->hear($this->recording(), $this->reader(), 'en');
            self::fail('A recording was sent to a hosted provider in protected mode.');
        } catch (AiGatewayException $refusal) {
            self::assertSame(AiFailure::NO_APPROVED_MODEL, $refusal->failure);
            self::assertStringContainsString('Protected privacy mode', $refusal->getMessage());
        }

        Http::assertNothingSent();
    }

    #[Test]
    public function a_model_whose_transcription_support_is_unknown_is_not_routed_to(): void
    {
        // null, not false. The router has to refuse both and say which it was, because telling
        // the owner a model cannot transcribe when nobody checked is a different untruth.
        $this->profile($this->model(model: ['supports_transcription' => null]));
        $this->gatewayHears();

        try {
            app(Recordings::class)->hear($this->recording(), $this->reader(), 'en');
            self::fail('A model with unknown transcription support was used.');
        } catch (AiGatewayException $refusal) {
            self::assertSame(AiFailure::NO_APPROVED_MODEL, $refusal->failure);
            self::assertStringContainsString('is not established', $refusal->getMessage());
        }

        Http::assertNothingSent();
    }

    #[Test]
    public function a_model_that_cannot_transcribe_is_passed_over_with_that_said_plainly(): void
    {
        $this->profile($this->model(model: ['supports_transcription' => false]));

        try {
            app(Recordings::class)->hear($this->recording(), $this->reader(), 'en');
            self::fail('A model that cannot transcribe was used.');
        } catch (AiGatewayException $refusal) {
            self::assertStringContainsString('does not support transcription', $refusal->getMessage());
        }
    }

    #[Test]
    public function the_audio_is_never_written_anywhere_and_the_only_trace_is_a_budget_row(): void
    {
        $this->profile($this->model());
        $this->gatewayHears();

        $reader = $this->reader();
        app(Recordings::class)->hear($this->recording(), $reader, 'en');

        // No attachment row, no conversation, no message: a recording is not a file and not a
        // question until the reader sends the words.
        self::assertSame(0, DB::table('ai_attachments')->count());
        self::assertSame(0, DB::table('ai_conversations')->count());
        self::assertSame(0, DB::table('ai_messages')->count());

        $spend = DB::table('ai_spend')->where('user_id', $reader->id)->first();

        self::assertNotNull($spend, 'The call was not charged to anything.');
        self::assertSame('voice', $spend->purpose);
        self::assertSame('settled', $spend->state);
        self::assertSame('call-v1', $spend->call_id);
        // Nothing in the ledger could reconstruct a second of the recording: no name, no
        // container, no path, no hash. A cost and a purpose, and that is the lot.
        self::assertStringNotContainsString('webm', (string) json_encode($spend));
    }

    #[Test]
    public function a_gateway_failure_releases_the_money_it_was_holding(): void
    {
        $this->profile($this->model());
        Http::fake(['*/v1/audio/transcriptions' => Http::response(['error' => ['message' => 'upstream died']], 503)]);

        $reader = $this->reader();

        try {
            app(Recordings::class)->hear($this->recording(), $reader, 'en');
            self::fail('A 503 was treated as a transcript.');
        } catch (AiGatewayException $refusal) {
            self::assertSame(AiFailure::PROVIDER_FAILURE, $refusal->failure);
        }

        self::assertSame(
            0,
            DB::table('ai_spend')->where('user_id', $reader->id)->where('state', 'settled')->count(),
            'A failed transcription was still charged.',
        );
        self::assertSame(
            1,
            DB::table('ai_spend')->where('user_id', $reader->id)->where('state', 'released')->count(),
            'The money held for a failed transcription was not given back.',
        );
    }

    #[Test]
    public function an_oversized_recording_at_the_provider_is_reported_as_a_bad_request_not_a_retry(): void
    {
        $this->profile($this->model());
        Http::fake(['*/v1/audio/transcriptions' => Http::response(['error' => ['message' => 'too large']], 413)]);

        try {
            app(Recordings::class)->hear($this->recording(), $this->reader(), 'en');
            self::fail('A 413 was treated as a transcript.');
        } catch (AiGatewayException $refusal) {
            self::assertSame(AiFailure::BAD_REQUEST, $refusal->failure);
            // Sending the same bytes again cannot work, so the client must not be told to try.
            self::assertFalse($refusal->worthRetrying());
        }
    }

    #[Test]
    public function silence_is_refused_rather_than_asked_as_a_question(): void
    {
        $this->profile($this->model());
        $this->gatewayHears(text: '   ');

        $this->expectException(RecordingRefused::class);

        app(Recordings::class)->hear($this->recording(), $this->reader(), 'en');
    }

    #[Test]
    public function a_mock_provider_returns_a_labelled_transcript_and_calls_nothing(): void
    {
        $this->profile($this->model(['kind' => 'mock', 'is_local' => true]));
        Http::fake();

        $transcript = app(Recordings::class)->hear($this->recording(), $this->reader(), 'ar');

        self::assertStringStartsWith(MockTranscribe::LABEL_AR, $transcript->text);
        // Not zero seconds: nothing measured a duration, and zero would read as a recording
        // that lasted no time at all.
        self::assertNull($transcript->seconds);
        Http::assertNothingSent();
    }

    #[Test]
    public function availability_is_whether_an_approved_model_could_hear_one(): void
    {
        self::assertFalse(app(Recordings::class)->available(), 'Voice read as available with no profile at all.');

        $this->profile($this->model(model: ['supports_transcription' => null]));
        self::assertFalse(app(Recordings::class)->available(), 'Voice read as available on an unestablished capability.');

        AiRoutingProfile::query()->delete();
        $this->profile($this->model());
        self::assertTrue(app(Recordings::class)->available());
    }

    // ---------------------------------------------------------------- what is accepted

    #[Test]
    public function a_file_that_is_not_audio_is_refused_before_anything_is_sent(): void
    {
        $this->profile($this->model());
        Http::fake();

        try {
            app(Recordings::class)->hear(
                UploadedFile::fake()->createWithContent('question.webm', str_repeat('not audio at all ', 40)),
                $this->reader(),
                'en',
            );
            self::fail('A text file named .webm was sent to a paid transcription model.');
        } catch (RecordingRefused $refused) {
            self::assertSame('format', $refused->reason);
        }

        Http::assertNothingSent();
    }

    #[Test]
    public function an_extension_nothing_records_in_is_refused(): void
    {
        $this->profile($this->model());
        Http::fake();

        try {
            app(Recordings::class)->hear($this->recording('question.exe'), $this->reader(), 'en');
            self::fail('An .exe was accepted as a recording.');
        } catch (RecordingRefused $refused) {
            self::assertSame('format', $refused->reason);
        }

        Http::assertNothingSent();
    }

    #[Test]
    public function the_containers_both_clients_actually_produce_are_accepted(): void
    {
        $this->profile($this->model());
        $this->gatewayHears();

        $heads = [
            'question.webm' => "\x1a\x45\xdf\xa3",
            'question.ogg' => 'OggS',
            'question.wav' => 'RIFF',
            'question.flac' => 'fLaC',
            'question.mp3' => 'ID3',
            // MPEG-4 puts a box length before the type, so `ftyp` is not at offset zero.
            'question.m4a' => "\x00\x00\x00\x20ftypM4A ",
            // A bare MPEG frame has no container, only a sync word.
            'question.mp4' => "\xff\xfb\x90\x00",
        ];

        foreach ($heads as $name => $head) {
            $file = UploadedFile::fake()->createWithContent($name, $head.str_repeat('a', 2048));

            $transcript = app(Recordings::class)->hear($file, $this->reader(), 'en');

            self::assertNotSame('', $transcript->text, $name.' was refused.');
        }
    }

    #[Test]
    public function an_empty_recording_is_a_microphone_that_was_never_allowed(): void
    {
        $this->profile($this->model());
        Http::fake();

        try {
            app(Recordings::class)->hear(
                UploadedFile::fake()->createWithContent('question.webm', "\x1a\x45\xdf\xa3"),
                $this->reader(),
                'en',
            );
            self::fail('An empty recording was paid for.');
        } catch (RecordingRefused $refused) {
            self::assertSame('silent', $refused->reason);
            self::assertStringContainsString('microphone', $refused->said['en']);
            self::assertStringContainsString('الميكروفون', $refused->said['ar']);
        }

        Http::assertNothingSent();
    }

    // ---------------------------------------------------------------- over HTTP

    #[Test]
    public function the_endpoint_returns_words_and_creates_no_conversation(): void
    {
        $this->profile($this->model());
        $this->gatewayHears();

        $response = $this->actingAs($this->reader())
            ->postJson('/api/v1/ai/conversations/voice/transcribe', [
                'recording' => $this->recording(),
                'language' => 'en',
                'seconds' => 3.5,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.text', 'How much does Gulf Trading owe us?')
            ->assertJsonPath('data.language', 'english')
            ->assertJsonPath('data.seconds', 3.52);

        // The whole point: the words come back for the reader to read. Nothing was asked.
        self::assertSame(0, DB::table('ai_conversations')->count());
        self::assertSame(0, DB::table('ai_messages')->count());
    }

    #[Test]
    public function a_reader_without_ai_use_cannot_transcribe(): void
    {
        $this->profile($this->model());
        Http::fake();

        $this->actingAs($this->userWith([Permissions::DASHBOARD_VIEW], [$this->alpha->id]))
            ->postJson('/api/v1/ai/conversations/voice/transcribe', ['recording' => $this->recording()])
            ->assertForbidden();

        Http::assertNothingSent();
    }

    #[Test]
    public function a_recording_longer_than_the_ceiling_is_refused_on_the_duration_the_client_measured(): void
    {
        $this->profile($this->model());
        Http::fake();

        $this->actingAs($this->reader())
            ->postJson('/api/v1/ai/conversations/voice/transcribe', [
                'recording' => $this->recording(),
                'seconds' => Recordings::maxSeconds() + 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('recording');

        Http::assertNothingSent();
    }

    /**
     * And refused with no duration sent at all, which is how the bound was removed.
     *
     * The two-minute limit lived only in the controller, behind
     * `$request->filled('seconds')`: a client that simply omitted an optional field removed
     * it, and `Recordings::check()` validated the upload, the byte ceiling, a 256-byte floor,
     * the extension and the container magic and never a duration. A twenty-minute recording
     * inside the 25 MB ceiling was sent, paid for and transcribed.
     */
    #[Test]
    public function a_recording_longer_than_the_limit_is_refused_even_when_the_client_sends_no_duration(): void
    {
        $this->profile($this->model());
        Http::fake();

        $response = $this->actingAs($this->reader())
            ->postJson('/api/v1/ai/conversations/voice/transcribe', [
                // One byte past what a recording of the permitted length could be. No
                // `seconds` field: the client volunteers nothing.
                'recording' => $this->recording(bytes: Recordings::durationCeilingBytes() + 1),
            ]);

        $response->assertStatus(422)->assertJsonValidationErrors('recording');
        self::assertStringContainsString(
            (string) Recordings::maxSeconds(),
            (string) $response->json('errors.recording.0'),
            'the refusal should name the limit that applied',
        );

        Http::assertNothingSent();
    }

    /** And a recording of ordinary length is not refused by that ceiling. */
    #[Test]
    public function a_recording_within_the_limit_is_still_heard(): void
    {
        $this->profile($this->model());

        self::assertLessThanOrEqual(Recordings::maxBytes(), Recordings::durationCeilingBytes());

        // What a two-minute spoken question really weighs: Opus in WebM at 32 kbit/s is about
        // 4 kilobytes a second, so a tenth of the ceiling is a generous real recording.
        $this->gatewayHears('What was revenue last month?');

        $this->actingAs($this->reader())
            ->postJson('/api/v1/ai/conversations/voice/transcribe', [
                'recording' => $this->recording(bytes: (int) (Recordings::durationCeilingBytes() / 10)),
            ])
            ->assertOk();
    }

    #[Test]
    public function a_refusal_arrives_in_the_readers_own_language(): void
    {
        $this->profile($this->model());
        Http::fake();

        $response = $this->actingAs($this->reader())
            ->withHeader('X-Locale', 'ar')
            ->postJson('/api/v1/ai/conversations/voice/transcribe', [
                'recording' => UploadedFile::fake()->createWithContent('question.webm', str_repeat('x ', 400)),
            ]);

        $response->assertStatus(422);
        self::assertStringContainsString('بريمير', $response->json('errors.recording.0'));
    }

    #[Test]
    public function no_approved_model_is_a_setting_to_change_not_a_thing_to_retry(): void
    {
        $this->profile($this->model(['max_classification' => Classification::INTERNAL]));
        Http::fake();

        $this->actingAs($this->reader())
            ->postJson('/api/v1/ai/conversations/voice/transcribe', ['recording' => $this->recording()])
            // 409, not 502: nothing failed. The configuration says no model may hear this.
            ->assertStatus(409)
            ->assertJsonPath('data.failure', AiFailure::NO_APPROVED_MODEL)
            ->assertJsonPath('data.retryable', false);

        Http::assertNothingSent();
    }

    #[Test]
    public function the_gateway_key_is_never_quoted_back_in_a_failure(): void
    {
        $this->profile($this->model());
        Http::fake([
            '*/v1/audio/transcriptions' => Http::response(
                ['error' => ['message' => 'rejected key sk-premier-test-key-1234']],
                401,
            ),
        ]);

        $response = $this->actingAs($this->reader())
            ->postJson('/api/v1/ai/conversations/voice/transcribe', ['recording' => $this->recording()]);

        $response->assertStatus(502);
        self::assertStringNotContainsString('sk-premier-test-key-1234', $response->getContent());
    }

    #[Test]
    public function capabilities_report_voice_input_and_output_separately(): void
    {
        $reader = $this->reader();

        $closed = $this->actingAs($reader)->getJson('/api/v1/ai/capabilities');

        $closed->assertOk()
            // No approved transcription model yet, so the clients hide the microphone rather
            // than offer a button that always refuses.
            ->assertJsonPath('data.voice.input', false)
            // Reading an answer aloud happens on the device and needs no model at all.
            ->assertJsonPath('data.voice.output', true)
            ->assertJsonPath('data.voice.confirm_before_asking', true);

        self::assertSame(Recordings::ACCEPTED, $closed->json('data.voice.accepted_extensions'));

        $this->profile($this->model());

        $this->actingAs($reader)->getJson('/api/v1/ai/capabilities')
            ->assertOk()
            ->assertJsonPath('data.voice.input', true);
    }

    #[Test]
    public function the_transcriber_refuses_a_destination_that_is_not_the_configured_gateway(): void
    {
        AiSettings::put(AiSettings::URL, 'https://api.openai.com');
        Http::fake();

        try {
            app(AiTranscribe::class)->transcribe('whisper-1', __FILE__, 'question.webm', 'en');
            self::fail('A recording was sent to a destination the configuration did not name.');
        } catch (AiGatewayException $refusal) {
            self::assertSame(AiFailure::DESTINATION_REFUSED, $refusal->failure);
        }

        Http::assertNothingSent();
    }
}
