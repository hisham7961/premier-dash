<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AdviserInvitations;
use App\Domain\Access\AuditLogger;
use App\Domain\Access\OutsideAdvisers;
use App\Domain\Access\Roles;
use App\Domain\Access\Vouching;
use App\Domain\Legal\Advisers\EngagementTerms;
use App\Domain\Legal\Advisers\Standings;
use App\Http\Controllers\Controller;
use App\Http\Support\EngagementView;
use App\Http\Support\Refusal;
use App\Http\Support\SignInNameIsFree;
use App\Http\Support\Words;
use App\Models\AdvisorInvitation;
use App\Models\AdvisorStanding;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * The people from outside the business: inviting one, the record of what they are licensed to do, and
 * whose word there is that their account is their own.
 *
 * An invitation makes an account and opens nothing. What an adviser reaches is an engagement, given
 * for one legal entity on {@see EngagementController}.
 */
final class AdvisorController extends Controller
{
    private const WORDS = 'legal_advisers';

    public function __construct(
        private readonly AdviserInvitations $invitations,
        private readonly Standings $standings,
        private readonly Vouching $vouching,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();
        $advisers = OutsideAdvisers::visibleTo($reader)->with('role')->orderBy('name')->get();

        return response()->json([
            'data' => $this->rows($advisers, $reader),
            'meta' => [
                'choices' => EngagementView::choices(),
                'invitation_days' => AdviserInvitations::daysItOpens(),
                'today' => EngagementTerms::today(),
            ],
        ]);
    }

    public function show(Request $request, int $advisor): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();
        $adviser = OutsideAdvisers::visibleTo($reader)->with('role')->find($advisor);

        if ($adviser === null) {
            return Refusal::notFound(self::WORDS);
        }

        return response()->json([
            'data' => $this->rows(collect([$adviser]), $reader)[0] + [
                'standings' => AdvisorStanding::query()
                    ->where('user_id', $adviser->id)
                    ->with(['jurisdiction:id,name,name_ar', 'attestedBy:id,name,deleted_at'])
                    ->orderByRaw('withdrawn_at is not null')
                    ->orderByDesc('valid_from')
                    ->get()
                    ->map(static fn (AdvisorStanding $standing): array => EngagementView::standing($standing, EngagementTerms::today()))
                    ->all(),
                'vouching' => EngagementView::vouching($adviser),
            ],
            'meta' => [
                'choices' => EngagementView::choices(),
                'standing_note' => Words::text(self::WORDS.'.note.standing_is_what_we_were_shown'),
                'vouching_note' => Words::text(self::WORDS.'.note.whose_account'),
                // Why it is not this reader's to say, or nothing where it is.
                'cannot_vouch' => Refusal::notes($this->vouching->whyNotVouch($reader, $adviser), self::WORDS),
                'today' => EngagementTerms::today(),
            ],
        ]);
    }

    /**
     * Invite somebody. The link is in this answer and in no other: what is kept cannot make it again.
     */
    public function store(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['nullable', 'required_without:email', 'string', 'min:3', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'email' => ['nullable', 'required_without:username', 'email:rfc', 'max:190'],
            'role' => ['required', Rule::in(Roles::OUTSIDE)],
            'locale' => ['sometimes', Rule::in(config('premier.supported_locales', ['ar', 'en']))],
        ]);

        /** @var User $by */
        $by = $request->user();

        $names = array_filter(['username' => $asked['username'] ?? null, 'email' => $asked['email'] ?? null], filled(...));

        foreach ($names as $field => $name) {
            $holder = SignInNameIsFree::holderOf($field, $name);

            if ($holder !== null) {
                return Refusal::because([$holder->trashed() ? 'name_of_a_closed_account' : 'name_is_taken'], self::WORDS);
            }
        }

        try {
            [$adviser, $invitation, $token] = $this->invitations->invite($by, [
                'name' => $asked['name'],
                'username' => $names['username'] ?? null,
                'email' => $names['email'] ?? null,
                'role' => $asked['role'],
                'locale' => $asked['locale'] ?? null,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Somebody else took it since it was looked for.
            return Refusal::because(['name_is_taken'], self::WORDS);
        }

        $this->audit->log('advisor.invited', $adviser, [], ['role' => $asked['role'], 'until' => $invitation->expires_at?->toIso8601String()], $by);

        return $this->withLink($adviser, $by, $token, 201);
    }

    public function renew(Request $request, int $advisor): JsonResponse
    {
        /** @var User $by */
        $by = $request->user();
        $adviser = OutsideAdvisers::visibleTo($by)->find($advisor);

        if ($adviser === null) {
            return Refusal::notFound(self::WORDS);
        }

        [$invitation, $token, $problems] = $this->invitations->renew($by, $adviser);

        if ($invitation === null || $token === null) {
            return Refusal::because($problems, self::WORDS);
        }

        $this->audit->log('advisor.invitation_renewed', $adviser, [], ['until' => $invitation->expires_at?->toIso8601String()], $by);

        return $this->withLink($adviser, $by, $token, 201);
    }

    public function withdraw(Request $request, int $advisor): JsonResponse
    {
        /** @var User $by */
        $by = $request->user();
        $adviser = OutsideAdvisers::visibleTo($by)->with('role')->find($advisor);

        if ($adviser === null) {
            return Refusal::notFound(self::WORDS);
        }

        $problems = $this->invitations->withdraw($by, $adviser);

        if ($problems !== []) {
            return Refusal::because($problems, self::WORDS);
        }

        $this->audit->log('advisor.invitation_withdrawn', $adviser, [], [], $by);

        return response()->json(['data' => $this->rows(collect([$adviser]), $by)[0]]);
    }

    /** Say, as a second colleague, that the account is in the adviser's own hands, and how that is known. */
    public function vouch(Request $request, int $advisor): JsonResponse
    {
        /** @var User $by */
        $by = $request->user();
        $adviser = OutsideAdvisers::visibleTo($by)->find($advisor);

        if ($adviser === null) {
            return Refusal::notFound(self::WORDS);
        }

        $asked = $request->validate(['how' => ['required', 'string', 'min:10', 'max:500']]);
        $problems = $this->vouching->vouch($by, $adviser, $asked['how']);

        return $problems !== []
            ? Refusal::because($problems, self::WORDS)
            : response()->json(['data' => EngagementView::vouching($adviser)], 201);
    }

    /** Say that this does not hold any longer. No signature is asked of them until somebody confirms it again. */
    public function takeVouchingBack(Request $request, int $advisor): JsonResponse
    {
        /** @var User $by */
        $by = $request->user();
        $adviser = OutsideAdvisers::visibleTo($by)->find($advisor);

        if ($adviser === null) {
            return Refusal::notFound(self::WORDS);
        }

        $asked = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $problems = $this->vouching->takeBack($by, $adviser, $asked['reason']);

        return $problems !== []
            ? Refusal::because($problems, self::WORDS)
            : response()->json(['data' => EngagementView::vouching($adviser)]);
    }

    /** Write down a licence or an admission somebody here has seen. */
    public function recordStanding(Request $request, int $advisor): JsonResponse
    {
        /** @var User $by */
        $by = $request->user();
        $adviser = OutsideAdvisers::visibleTo($by)->find($advisor);

        if ($adviser === null) {
            return Refusal::notFound(self::WORDS);
        }

        $asked = $request->validate([
            'discipline' => ['required', 'string', 'max:16'],
            'body' => ['required', 'string', 'max:200'],
            'body_ar' => ['nullable', 'string', 'max:200'],
            'number' => ['required', 'string', 'max:80'],
            'jurisdiction_id' => ['required', 'integer'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
            'attested_on' => ['required', 'string', 'max:500'],
        ]);

        [$standing, $problems] = $this->standings->record($by, $adviser, $asked);

        return $standing === null
            ? Refusal::because($problems, self::WORDS)
            : response()->json(['data' => EngagementView::standing($standing->load(['jurisdiction', 'attestedBy']), EngagementTerms::today())], 201);
    }

    public function withdrawStanding(Request $request, int $advisor, int $credential): JsonResponse
    {
        /** @var User $by */
        $by = $request->user();
        $adviser = OutsideAdvisers::visibleTo($by)->find($advisor);
        $row = $adviser === null ? null : AdvisorStanding::query()->where('user_id', $adviser->id)->find($credential);

        if ($row === null) {
            return Refusal::notFound(self::WORDS);
        }

        $asked = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $problems = $this->standings->withdraw($by, $row, $asked['reason']);

        return $problems !== []
            ? Refusal::because($problems, self::WORDS)
            : response()->json(['data' => EngagementView::standing($row->load(['jurisdiction', 'attestedBy']), EngagementTerms::today())]);
    }

    /**
     * Each adviser with their latest invitation and the engagements this reader may know of.
     *
     * An engagement for an entity the reader does not reach is not listed and not counted. That the
     * same adviser also works for another of the owner's businesses is not theirs to learn.
     *
     * @param  Collection<int, User>  $advisers
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $advisers, User $reader): array
    {
        $ids = $advisers->pluck('id')->all();
        $invitations = AdvisorInvitation::query()
            ->whereIn('user_id', $ids)
            ->with('invitedBy:id,name,deleted_at')
            ->orderBy('id')
            ->get()
            ->keyBy('user_id');
        $reached = OutsideAdvisers::engagementsReachedBy($reader)
            ->whereIn('user_id', $ids)
            ->with(['user.role', 'grantedBy:id,name,deleted_at', 'revokedBy:id,name,deleted_at'])
            ->orderByDesc('id')
            ->get();
        $shown = EngagementView::each($reached);
        $engagements = $reached->groupBy('user_id');
        $today = EngagementTerms::today();
        $vouched = $this->vouching->among($ids);
        $signs = AdvisorStanding::query()->whereIn('user_id', $vouched)->currentOn($today)->get(['user_id', 'discipline'])->groupBy('user_id');

        return $advisers->map(static function (User $adviser) use ($invitations, $engagements, $shown, $signs, $vouched): array {
            $invitation = $invitations->get($adviser->id);

            return EngagementView::person($adviser) + [
                'invitation' => $invitation === null ? null : EngagementView::invitation($invitation),
                'engagements' => ($engagements->get($adviser->id) ?? collect())
                    ->map(static fn (UserLegalEntityAccess $one): array => $shown[(int) $one->id])
                    ->values()
                    ->all(),
                // Whether somebody says that the account is their own.
                'vouched' => in_array((int) $adviser->id, $vouched, true),
                // In which fields a signature of theirs would rest on something today.
                'may_sign_in' => ($signs->get($adviser->id) ?? collect())->pluck('discipline')->unique()->values()->all(),
            ];
        })->values()->all();
    }

    private function withLink(User $adviser, User $by, string $token, int $status): JsonResponse
    {
        return response()->json([
            'data' => $this->rows(collect([$adviser->load('role')]), $by)[0] + [
                // After the hash, so that no server in between is sent it and none writes it down.
                'link' => url('/invitation').'#'.$token,
            ],
            'meta' => ['note' => Words::text(self::WORDS.'.note.link_is_passed_on_by_you')],
        ], $status);
    }
}
