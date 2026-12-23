<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\Recovery\IdentityCheck;
use App\Domain\Access\Recovery\Recoveries;
use App\Domain\Access\Recovery\RecoveryTerms;
use App\Domain\Access\Recovery\RecoveryTrail;
use App\Http\Controllers\Controller;
use App\Http\Support\BothDigests;
use App\Http\Support\ListQuery;
use App\Http\Support\RecoveryView;
use App\Http\Support\Refusal;
use App\Http\Support\WhoAsked;
use App\Models\AccountRecovery;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Letting a colleague back in who lost their phone and their recovery codes: the side of whoever does it.
 *
 * What may happen and when is `Recoveries`. These routes take a permission that no role has as
 * shipped, and the three that open the way further take the password and a code from the authenticator
 * for each time.
 */
final class AccountRecoveryController extends Controller
{
    private const SORTABLE = ['opened' => 'account_recoveries.created_at'];

    /** Letters of a name before anybody is looked up, and how many people one answer holds. */
    private const LEAST_LETTERS = 2;

    private const PEOPLE_AT_ONCE = 10;

    public function __construct(
        private readonly Recoveries $recoveries,
        private readonly RecoveryView $view,
        private readonly RecoveryTrail $trail,
    ) {}

    /** The ones that are open first, and then the latest. */
    public function index(Request $request): JsonResponse
    {
        $page = ListQuery::apply(
            AccountRecovery::query()->with(['user', 'openedBy', 'endedBy'])->orderByRaw('case when ended_at is null then 0 else 1 end'),
            $request,
            self::SORTABLE,
            'opened',
        );

        return $this->unkept(response()->json([
            'data' => array_map(fn (AccountRecovery $one): array => $this->view->row($one), $page->items()),
            'meta' => ListQuery::meta($page, $request, self::SORTABLE, 'opened') + $this->view->terms($request->user()),
        ]));
    }

    /** Whom it can be opened for, by name or by what they sign in with, or the one a page came from by number. */
    public function people(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'q' => ['required_without:id', 'string', 'min:'.self::LEAST_LETTERS, 'max:120'],
            'id' => ['integer'],
        ]);
        $like = '%'.addcslashes(trim($asked['q'] ?? ''), '%_\\').'%';

        $people = User::query()
            ->when(
                isset($asked['id']),
                static fn ($q) => $q->whereKey((int) $asked['id']),
                static fn ($q) => $q->where(static fn ($or) => $or->where('name', 'ilike', $like)->orWhere('username', 'ilike', $like)->orWhere('email', 'ilike', $like)),
            )
            ->orderBy('name')->orderBy('id')
            ->limit(self::PEOPLE_AT_ONCE)
            ->get();

        return response()->json([
            'data' => $people->map(fn (User $one): array => $this->view->candidate($one, $request->user()))->all(),
        ]);
    }

    public function show(Request $request, AccountRecovery $recovery): JsonResponse
    {
        return $this->answer($recovery, $request);
    }

    /** Open one. The link is in the answer to this and nowhere else, where nobody else has to agree. */
    public function store(Request $request): JsonResponse
    {
        $subject = User::query()->withTrashed()->find((int) $request->validate(['user_id' => ['required', 'integer']])['user_id']);

        if ($subject === null) {
            return Refusal::because(['nobody'], RecoveryView::WORDS, 404);
        }

        $words = ['required', 'string', 'min:'.IdentityCheck::LEAST_WORDS, 'max:'.IdentityCheck::MOST_WORDS];
        $asked = $request->validate([
            'identity_method' => ['required', Rule::in(IdentityCheck::METHODS)],
            'identity_channel' => ['required', Rule::in(IdentityCheck::CHANNELS)],
            'identity_checked' => $words,
            'reason' => $words,
            'password_mode' => ['required', Rule::in([AccountRecovery::CONFIRM, AccountRecovery::SET])],
        ]);

        [$recovery, $word, $problems] = $this->recoveries->open(
            $request->user(),
            $subject,
            new IdentityCheck($asked['identity_method'], $asked['identity_channel'], $asked['identity_checked'], $asked['reason']),
            $asked['password_mode'],
        );

        return $recovery === null
            ? Refusal::because($problems, RecoveryView::WORDS)
            : $this->answer($recovery->refresh(), $request, $word, 201);
    }

    /** The second person agrees to exactly what they were shown. */
    public function approve(Request $request, AccountRecovery $recovery): JsonResponse
    {
        return $this->decide($request, $recovery, true);
    }

    public function refuse(Request $request, AccountRecovery $recovery): JsonResponse
    {
        return $this->decide($request, $recovery, false);
    }

    /** A link, said once. The one before it stops working. */
    public function link(Request $request, AccountRecovery $recovery): JsonResponse
    {
        [$word, $problems] = $this->recoveries->makeLink($recovery, $request->user());

        return $word === null
            ? Refusal::because($problems, RecoveryView::WORDS)
            : $this->answer($recovery->refresh(), $request, $word, 201);
    }

    public function withdraw(Request $request, AccountRecovery $recovery): JsonResponse
    {
        $problems = $this->recoveries->withdraw($recovery, $request->user());

        return $problems === [] ? $this->answer($recovery->refresh(), $request) : Refusal::because($problems, RecoveryView::WORDS);
    }

    /** How long people wait before a link works. The owner's, and never less than what is built in. */
    public function terms(Request $request): JsonResponse
    {
        if (! $request->user()->is_owner) {
            return Refusal::because(['owner_decides'], RecoveryView::WORDS, 403);
        }

        $before = RecoveryTerms::current();
        $after = RecoveryTerms::of($request->validate([
            'wait_minutes' => ['required', 'integer', 'min:'.RecoveryTerms::LEAST_WAIT, 'max:'.RecoveryTerms::LONGEST_WAIT],
            'wait_minutes_privileged' => ['required', 'integer', 'gte:wait_minutes', 'min:'.RecoveryTerms::LEAST_WAIT_PRIVILEGED, 'max:'.RecoveryTerms::LONGEST_WAIT],
        ]));

        if ($after != $before) {
            $after->save((int) $request->user()->id);
            $this->trail->termsChanged($request->user(), $before->toArray(), $after->toArray());
        }

        return response()->json(['data' => $this->view->terms($request->user())['terms']]);
    }

    private function decide(Request $request, AccountRecovery $recovery, bool $agrees): JsonResponse
    {
        $seen = $request->validate(['seen_digest' => ['required', 'string', 'size:64']])['seen_digest'];
        $problems = $this->recoveries->answer($recovery, $request->user(), $agrees, $seen);

        return $problems === []
            ? $this->answer($recovery->refresh(), $request)
            : WhoAsked::beside(
                BothDigests::beside(Refusal::because($problems, RecoveryView::WORDS, in_array('not_permitted', $problems, true) ? 403 : 422), $seen, $this->view->digest($recovery)),
                $recovery->openedBy?->name,
            );
    }

    /** @param  string|null  $word  what is in the link that was just made */
    private function answer(AccountRecovery $recovery, Request $request, ?string $word = null, int $status = 200): JsonResponse
    {
        return $this->unkept(response()->json([
            'data' => $this->view->full($recovery->load(['user', 'openedBy', 'endedBy']), $request->user()),
            ...($word === null ? [] : ['meta' => [
                'link' => url(RecoveryView::PAGE.$word),
                'note' => __(RecoveryView::WORDS.'.link_said_once', locale: 'en'),
                'note_ar' => __(RecoveryView::WORDS.'.link_said_once', locale: 'ar'),
            ]]),
        ], $status));
    }

    /** It says what somebody proved about who they are, and once a link. Nothing in between keeps a copy. */
    private function unkept(JsonResponse $answer): JsonResponse
    {
        return $answer->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }
}
