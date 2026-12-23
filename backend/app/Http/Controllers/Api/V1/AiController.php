<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Attachments\AcceptedTypes;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Ai\Attachments\Limits;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Chat\Intents;
use App\Domain\Ai\Chat\Subjects;
use App\Domain\Ai\Control\AiStatus;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Ai\Voice\Recordings;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The AI Core, over HTTP.
 *
 * Two endpoints in this phase, both read-only. `status` is what the Control Center draws, and
 * `capabilities` is what a client shows a reader who wants to know what the assistant can
 * actually look up.
 *
 * Note what is *not* here: nothing that configures the gateway, approves a provider or sets a
 * budget. Those come next, behind `ai.manage`, and they stay web-only — the one exception the
 * brief grants to full mobile parity is administrative secrets, and a gateway key is exactly
 * that.
 */
class AiController extends Controller
{
    public function __construct(private readonly AiStatus $status) {}

    /**
     * What state the AI is in.
     *
     * Answers without touching the gateway. A status screen that hangs because the thing it
     * reports on is down is useless at the only moment it matters.
     *
     * Two audiences, one route. A reader who may only *use* the AI gets whether it is ready and
     * why not; a reader who may *configure* it gets the providers, the models, the routing and
     * the budgets as well. The masked key is the only form of it that exists on this side of
     * the application at all.
     */
    public function status(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $locale = $request->header('X-Locale') === 'ar' ? 'ar' : 'en';
        $full = $user->hasPermission(Permissions::AI_MANAGE);

        $described = $this->status->describe($user, $locale);

        if (! $full) {
            // A reader who cannot configure the AI does not need — and does not get — the list
            // of providers, their approvals or what has been spent.
            $described = [
                'gateway' => [
                    'enabled' => $described['gateway']['enabled'],
                    'why_not_ready' => $described['gateway']['why_not_ready'],
                ],
                'privacy' => [
                    'protected' => $described['privacy']['protected'],
                    'explained' => $described['privacy']['explained'],
                ],
                'ready' => $described['ready'],
                'blockers' => $described['blockers'],
            ];
        }

        return response()->json([
            'data' => $described,
            'meta' => ['scope' => $full ? 'manage' : 'use', 'locale' => $locale],
        ]);
    }

    /**
     * What the assistant can look up on this reader's behalf.
     *
     * The same list the model is given, filtered by the same permissions, so what a screen
     * promises and what the model can actually do cannot drift apart.
     */
    public function capabilities(Request $request, ToolRegistry $registry, Recordings $recordings, Attachments $files): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $locale = $request->header('X-Locale') === 'ar' ? 'ar' : 'en';
        $picturesAreRead = $files->readsPictures();

        $context = new ToolContext(
            $user,
            app(CompanyContext::class),
            $locale,
        );

        return response()->json([
            'data' => [
                'tools' => array_map(
                    static fn (array $definition): array => [
                        'name' => $definition['function']['name'],
                        'purpose' => $definition['function']['description'],
                    ],
                    $registry->definitions($context),
                ),
                'call_ceiling' => ToolRegistry::CALL_CEILING,
                /*
                | What a file may be, so the clients' own file dialogues offer exactly what
                | this server will accept rather than a list each of them keeps its own copy
                | of. `refused` is sent too: the phone can then explain a `.xlsm` before the
                | upload rather than after the 422.
                */
                'attachments' => [
                    'accepted_extensions' => AcceptedTypes::extensions(picturesAreRead: $picturesAreRead),
                    'refused_extensions' => AcceptedTypes::refused(picturesAreRead: $picturesAreRead),
                    'max_bytes' => Limits::bytes(),
                    'max_per_conversation' => Limits::perConversation(),
                    'max_per_question' => Limits::perQuestion(),
                    // Said plainly, because it is the one capability readers assume is there.
                    'text_recognition' => $picturesAreRead,
                ],
                /*
                | Voice, with the two halves reported separately because they are not the same
                | kind of thing.
                |
                | `input` is false until the owner has approved a model that may hear
                | confidential audio: a recording cannot be minimised, so it is classified
                | confidential outright and the router refuses it where nothing is approved
                | for that. The clients hide the microphone rather than offer a button that
                | always refuses.
                |
                | `output` is always true, and needs no model at all: reading text already on
                | the reader's screen aloud happens on the device, and nothing leaves it.
                */
                'voice' => [
                    'input' => $recordings->available(),
                    'output' => true,
                    'max_bytes' => Recordings::maxBytes(),
                    'max_seconds' => Recordings::maxSeconds(),
                    'accepted_extensions' => Recordings::ACCEPTED,
                    // What the transcript is for. The clients put it in the composer; nothing
                    // here asks the question on the reader's behalf.
                    'confirm_before_asking' => true,
                ],
                /*
                | The questions each module offers, and the words on each button.
                |
                | Sent rather than held in each client's own catalogue so the two clients
                | cannot drift: §41 asks for the same behaviour on web and on both handsets,
                | and a button whose wording differs is a question that differs. The clients
                | draw whatever is here and send back the key, never the sentence.
                |
                | Filtered to what this reader may actually open, so a module they cannot
                | reach never offers them a question about it.
                */
                'ask_about' => [
                    'kinds' => array_values(array_filter(
                        AskedAbout::kinds(),
                        static fn (string $kind): bool => Subjects::readableBy($user, $kind),
                    )),
                    'intents' => Intents::byKind(),
                    'labels' => array_map(
                        static fn (array $pair): string => $pair[$locale === 'ar' ? 'ar' : 'en'],
                        Intents::labels(),
                    ),
                    'nouns' => array_map(
                        static fn (array $pair): string => $pair[$locale === 'ar' ? 'ar' : 'en'],
                        AskedAbout::nouns(),
                    ),
                ],
            ],
            'meta' => ['ready' => AiGateway::enabled() && AiGateway::probePassed()],
        ]);
    }
}
