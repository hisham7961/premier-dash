<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Platform\LocaleLibrary;
use App\Http\Controllers\Controller;
use App\Models\Locale;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Languages, for the clients and for the owner who adds them — V4-OPS.
 *
 * ## Two audiences, two permissions
 *
 * `offered` and `bundle` are read by every client on boot and need no permission beyond being
 * signed in: a reader cannot be asked for a grant to know what language the interface is in. The
 * rest — adding a language, writing its messages, offering it — is `admin.manage_settings`, because
 * it changes what every reader on the platform sees.
 *
 * ## The bundle is a layer, never a replacement
 *
 * A client merges what it gets here over its own compiled dictionary and keeps its own as the floor.
 * So a built-in language's bundle is EMPTY by design — the client already has every word of it, and
 * sending them again would be sending the largest payload on the platform to say what the client
 * already knew.
 *
 * ## And coverage travels with it
 *
 * A language at 60% is useful, and a screen that silently falls back to English under an Arabic
 * heading is not — the reader cannot tell a translated label from an untranslated one. The coverage
 * figure is on the response so a client can say so, and it is rounded DOWN: 99.6% is not 100%, and
 * a screen claiming 100% while one label is still English has told the owner the work is finished.
 */
final class LocaleController extends Controller
{
    public function __construct(private readonly LocaleLibrary $library) {}

    /**
     * The languages a client may offer, with their direction and their coverage.
     *
     * Read on boot by both clients, so it stays small: codes, names, direction, coverage. No
     * messages — those are a separate request per language, which a client makes only for the
     * language it is actually showing.
     */
    public function offered(): JsonResponse
    {
        $locales = Locale::query()->offered()->orderBy('code')->get();

        return response()->json([
            'data' => $locales->map(fn (Locale $l): array => [
                'code' => (string) $l->code,
                'name' => (string) $l->name,
                'native_name' => (string) $l->native_name,
                'direction' => (string) $l->direction,

                // Whether its words are compiled into the client. A client with no network still
                // offers these, and must not offer the others.
                'is_built_in' => $l->isBuiltIn(),

                'coverage' => $this->coverageFor($l),
            ])->all(),
            'meta' => [
                'built_in' => Locale::BUILT_IN,
                'note' => 'A language added here layers over the text built into each client. The '
                    .'built-in text stays underneath, so nothing can empty a screen and every '
                    .'client works before it has reached this server.',
                'note_ar' => 'تُضاف اللغة هنا فوق النصوص المدمجة في كل تطبيق. ويبقى النص المدمج '
                    .'تحتها، فلا يُفرَّغ أي شاشة، ويعمل كل تطبيق قبل أن يصل إلى هذا الخادم.',
            ],
        ]);
    }

    /**
     * One language's messages.
     *
     * Served with an ETag so a client that already holds this dictionary spends one 304 rather than
     * a megabyte. The dictionary is the largest thing either client fetches, and a locale correction
     * on one key would otherwise cost every handset the whole file.
     */
    public function bundle(Request $request, string $code): JsonResponse
    {
        /** @var Locale|null $locale */
        $locale = Locale::query()->offered()->where('code', mb_strtolower($code))->first();

        abort_unless($locale instanceof Locale, 404);

        $messages = $this->library->bundleFor($locale);
        $etag = '"'.mb_substr(hash('sha256', json_encode($messages) ?: ''), 0, 24).'"';

        if ($request->header('If-None-Match') === $etag) {
            return response()->json([], 304)->setEtag(trim($etag, '"'));
        }

        return response()->json([
            'data' => [
                'code' => (string) $locale->code,
                'direction' => (string) $locale->direction,
                'messages' => $messages,
                'coverage' => $this->coverageFor($locale),
            ],
        ])->setEtag(trim($etag, '"'));
    }

    /** Every language, offered or not, for the owner's screen. */
    public function index(): JsonResponse
    {
        $locales = Locale::query()->with('addedBy:id,name')->orderBy('code')->get();

        return response()->json([
            'data' => $locales->map(fn (Locale $l): array => [
                'id' => (int) $l->id,
                'code' => (string) $l->code,
                'name' => (string) $l->name,
                'native_name' => (string) $l->native_name,
                'direction' => (string) $l->direction,
                'is_enabled' => $l->is_enabled,
                'is_built_in' => $l->isBuiltIn(),
                'added_by' => $l->addedBy?->name,
                'coverage' => $this->library->coverageOf($l),
            ])->all(),
            'meta' => [
                'directions' => Locale::DIRECTIONS,
                'note' => 'The keys come from the clients and the words come from here. Adding a '
                    .'key is a release, because a new key means new interface; adding a language '
                    .'is not.',
                'note_ar' => 'المفاتيح من التطبيقات والكلمات من هنا. وإضافة مفتاح تتطلب إصداراً، '
                    .'لأن المفتاح الجديد يعني واجهة جديدة؛ أما إضافة لغة فلا.',
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'code' => ['required', 'string', 'max:16'],
            'name' => ['required', 'string', 'max:64'],
            'native_name' => ['required', 'string', 'max:64'],
            'direction' => ['required', 'string', 'in:'.implode(',', Locale::DIRECTIONS)],
        ]);

        [$locale, $problems] = $this->library->add(
            (string) $input['code'],
            (string) $input['name'],
            (string) $input['native_name'],
            (string) $input['direction'],
            $this->user($request),
        );

        if ($problems !== [] || $locale === null) {
            return response()->json(['error' => 'unprocessable', 'problems' => $problems], 422);
        }

        return $this->index();
    }

    /**
     * Write messages into a language.
     *
     * A key the clients do not know is refused BY NAME, so the owner learns they are translating
     * something that no longer exists — rather than discovering it as a label that never changes
     * however many times they correct it.
     */
    public function write(Request $request, int $locale): JsonResponse
    {
        $input = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:500'],
            'messages.*' => ['nullable', 'string', 'max:2000'],
        ]);

        /** @var Locale $row */
        $row = Locale::query()->findOrFail($locale);

        [$written, $problems] = $this->library->write($row, $input['messages'], $this->user($request));

        if ($problems !== []) {
            return response()->json(['error' => 'unprocessable', 'problems' => $problems], 422);
        }

        return response()->json([
            'data' => [
                'written' => $written,
                'coverage' => $this->library->coverageOf($row->fresh()),
            ],
        ]);
    }

    /** Offer a language to readers, or withdraw it. */
    public function setOffered(Request $request, int $locale): JsonResponse
    {
        $input = $request->validate(['is_enabled' => ['required', 'boolean']]);

        /** @var Locale $row */
        $row = Locale::query()->findOrFail($locale);

        [, $problems] = $this->library->setOffered($row, (bool) $input['is_enabled'], $this->user($request));

        if ($problems !== []) {
            return response()->json(['error' => 'unprocessable', 'problems' => $problems], 422);
        }

        return $this->index();
    }

    /**
     * Coverage as a client needs it.
     *
     * A built-in language reports no figure at all rather than 100%: its words are compiled into
     * the client, and this server cannot see them. Claiming completeness would be claiming
     * something it has no way to check.
     *
     * @return array<string, mixed>|null
     */
    private function coverageFor(Locale $locale): ?array
    {
        if ($locale->isBuiltIn()) {
            return null;
        }

        $coverage = $this->library->coverageOf($locale);

        return [
            'translated' => $coverage['translated'],
            'expected' => $coverage['expected'],
            'percent' => $coverage['percent'],
        ];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
