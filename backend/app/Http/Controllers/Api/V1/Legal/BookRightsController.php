<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Book;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityAuthorityDesk;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Books\AccountsClosed;
use App\Domain\Legal\Books\BooksInTurn;
use App\Http\Support\OwnBooksDoor;
use App\Models\LegalBookRule;
use App\Models\LegalBookSensitiveAccount;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserEntityPermission;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Who may do what in the books one company keeps here, whether one person may review and approve, and
 * which accounts not everybody who reads them sees.
 *
 * Nothing here is given by working in the books. A right is given by somebody else, who has it.
 */
final class BookRightsController extends EntityRecordController
{
    protected const CATALOGUE = 'legal_books';

    public function __construct(AuditLogger $audit, private readonly EntityAuthorityDesk $desk)
    {
        parent::__construct($audit);
    }

    public function show(Request $request, int $entity): JsonResponse
    {
        $owner = $this->reach($entity);

        if ($owner === null) {
            return $this->notFound();
        }

        $reader = $this->actor($request);
        $gives = $this->desk->mayGive($reader, $owner);

        if ($gives === []) {
            throw MissingPermission::of(Permissions::ADMIN_MANAGE_USERS, $reader);
        }

        $book = Book::ofEntity($owner);
        $people = CompanyAuthority::peopleReaching($book);
        $rule = LegalBookRule::query()->with('saidBy')->where('legal_entity_id', $entity)->orderByDesc('id')->first();

        return response()->json([
            'data' => [
                'people' => $people->map(static fn (User $person): array => [
                    'id' => (int) $person->id, 'name' => (string) $person->name, 'is_owner' => (bool) $person->is_owner,
                    'holds' => array_values(array_filter(Permissions::givenByEntity(), static fn (string $one): bool => CompanyAuthority::holdsForEntity($person, $one, $entity))),
                ])->values()->all(),
                'grants' => $this->desk->grants($owner)->map(self::grant(...))->all(),
                'rule' => [
                    'one_person_reviews_and_approves' => $rule?->one_person_reviews_and_approves === true,
                    'because' => $rule?->because, 'said_by' => $rule?->saidBy?->name, 'said_at' => $rule?->said_at?->toIso8601String(),
                ],
                'closed_accounts' => ! OwnBooksDoor::seesTheClosed($reader, $entity) ? null
                    : LegalBookSensitiveAccount::query()->with('markedBy')->where('legal_entity_id', $entity)->whereNull('unmarked_at')->orderBy('name')->get()
                        ->map(static fn (LegalBookSensitiveAccount $one): array => [
                            'id' => (int) $one->id, 'code' => $one->by_code ? $one->account : null, 'name' => $one->name,
                            'marked_by' => $one->markedBy?->name, 'marked_at' => $one->marked_at?->toIso8601String(),
                        ])->all(),
            ],
            'meta' => [
                'permissions' => array_map(static fn (string $one): array => [
                    'key' => $one, 'name' => Permissions::catalogue()[$one][1], 'name_ar' => Permissions::catalogue()[$one][2],
                    'description' => Permissions::catalogue()[$one][4], 'description_ar' => Permissions::catalogue()[$one][5],
                    'by_an_owner_only' => in_array($one, Permissions::givenByAnOwnerOnly(), true),
                ], Permissions::givenByEntity()),
                'may_give' => $gives,
                'may_say_who_answers' => (bool) $reader->is_owner,
                ...EntityEntriesController::accountsFor($reader, $owner),
            ],
        ]);
    }

    public function give(Request $request, int $entity): JsonResponse
    {
        $owner = $this->reach($entity);

        if ($owner === null) {
            return $this->notFound();
        }

        $actor = $this->actor($request);
        $this->demandSomethingToGive($actor, $owner);
        $to = User::query()->find($request->integer('user_id'));
        [$until, $wrong] = self::until($request);

        if ($to === null || $wrong !== []) {
            return $this->refused([...($to === null ? ['unknown:user_id'] : []), ...$wrong]);
        }

        [$grant, $problems] = $this->desk->give($actor, $to, $request->string('permission')->value(), $owner, $request->string('purpose')->value(), $until);

        if ($grant === null) {
            return $this->refused($problems);
        }

        $this->audit->log('legal.books.right_given', $grant, [], [
            'legal_entity_id' => $entity, 'user_id' => (int) $to->id, 'permission' => $request->string('permission')->value(),
            'expires_at' => $grant->expires_at?->toIso8601String(),
        ], $actor);

        return response()->json(['data' => self::grant($grant->load(EntityAuthorityDesk::SHOWN_WITH))], 201);
    }

    public function takeBack(Request $request, int $entity, int $grant): JsonResponse
    {
        $owner = $this->reach($entity);
        $row = $owner === null ? null : UserEntityPermission::query()->where('legal_entity_id', $entity)->find($grant);

        if ($owner === null || $row === null) {
            return $this->notFound();
        }

        $actor = $this->actor($request);
        $this->demandSomethingToGive($actor, $owner);
        [$ended, $problems] = $this->desk->takeBack($actor, $row, $request->string('reason')->value());

        if ($ended === null) {
            return $this->refused($problems);
        }

        $ended->load(EntityAuthorityDesk::SHOWN_WITH);
        $this->audit->log('legal.books.right_taken_back', $ended, [], [
            'legal_entity_id' => $entity, 'user_id' => (int) $ended->user_id, 'permission' => (string) $ended->permission?->key,
        ], $actor);

        return response()->json(['data' => self::grant($ended)]);
    }

    /** Only an owner says that one person may do both of the last two steps. */
    public function rule(Request $request, int $entity): JsonResponse
    {
        $owner = $this->reach($entity);

        if ($owner === null) {
            return $this->notFound();
        }

        $actor = $this->actor($request);

        if (! $actor->is_owner) {
            return response()->json(['message' => __('legal_books.only_an_owner', [], 'en'), 'message_ar' => __('legal_books.only_an_owner', [], 'ar')], 403);
        }

        $one = $request->boolean('one_person_reviews_and_approves');
        $problems = BooksInTurn::sayWhoAnswers($owner, $one, $request->string('because')->value(), $actor);

        if ($problems !== []) {
            return $this->refused($problems);
        }

        $this->audit->log('legal.books.rule_said', $owner, [], ['legal_entity_id' => $entity, 'one_person_reviews_and_approves' => $one], $actor);

        return $this->show($request, $entity);
    }

    /** Mark an account as sensitive, or take the mark off. */
    public function mark(Request $request, int $entity): JsonResponse
    {
        $owner = $this->reach($entity);

        if ($owner === null) {
            return $this->notFound();
        }

        $actor = $this->actor($request);
        // Whoever may not see them could otherwise open one by taking its mark off.
        OwnBooksDoor::demand($actor, Permissions::BOOKS_VIEW_SENSITIVE, $entity);
        $this->demandSomethingToGive($actor, $owner);

        $closed = $request->boolean('sensitive', true);
        $problems = AccountsClosed::mark($owner, $request->string('code')->value(), $request->string('name')->value(), $closed, $actor);

        if ($problems !== []) {
            return $this->refused($problems);
        }

        // The name of the account is what is kept from people, so the trail does not say it.
        $this->audit->log($closed ? 'legal.books.account_closed' : 'legal.books.account_opened', $owner, [], ['legal_entity_id' => $entity], $actor);

        return $this->show($request, $entity);
    }

    private function demandSomethingToGive(User $actor, LegalEntity $owner): void
    {
        if ($this->desk->mayGive($actor, $owner) === []) {
            throw MissingPermission::of(Permissions::ADMIN_MANAGE_USERS, $actor);
        }
    }

    /** @return array{0: ?CarbonImmutable, 1: list<string>} */
    private static function until(Request $request): array
    {
        $said = $request->string('until')->trim()->value();

        return match (true) {
            $said === '' => [null, []],
            preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $said, $part) === 1 && checkdate((int) $part[2], (int) $part[3], (int) $part[1]) => [CarbonImmutable::parse($said)->endOfDay(), []],
            default => [null, ['not_a_date:until']],
        };
    }

    /** @return array<string, mixed> */
    private static function grant(UserEntityPermission $grant): array
    {
        return [
            'id' => (int) $grant->id,
            'user' => ['id' => (int) $grant->user_id, 'name' => $grant->user?->name],
            'permission' => $grant->permission?->key,
            'purpose' => $grant->purpose,
            'stands' => $grant->stands(),
            'given_by' => $grant->grantedBy?->name,
            'given_at' => $grant->starts_at?->toIso8601String(),
            'until' => $grant->expires_at?->toDateString(),
            'ended_at' => $grant->revoked_at?->toIso8601String(),
            'ended_by' => $grant->revokedBy?->name,
            'ended_because' => $grant->revoked_reason,
        ];
    }
}
