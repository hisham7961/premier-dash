<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Treasury;

use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Treasury\AccountDesk;
use App\Domain\Enterprise\Treasury\SaidOfMoney;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Treasury\RestrictRequest;
use App\Http\Support\Refusal;
use App\Models\EnterpriseMovementWord;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The accounts of a company at its banks, and what a person says of the money on them. Nothing here moves any. */
final class AccountsController extends Controller
{
    public function __construct(private readonly EnterpriseScope $scope, private readonly AccountDesk $desk, private readonly SaidOfMoney $says) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->desk->accounts($this->scope->company(), $request->user())]);
    }

    public function movements(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'account' => ['sometimes', 'nullable', 'integer', 'min:1'], 'movement' => ['sometimes', 'nullable', 'integer', 'min:1'], 'said' => ['sometimes', 'boolean'], 'page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
        ]);
        $of = static fn (string $key): ?int => isset($asked[$key]) ? (int) $asked[$key] : null;

        $told = $this->desk->movements($this->scope->company(), $request->user(), $of('account'), $request->boolean('said'), $of('movement'), $of('page') ?? 1);

        return response()->json(['data' => $told['rows'], 'meta' => ['page' => $told['page'], 'last_page' => $told['pages'], 'total' => $told['all'], 'words_are_closed' => $told['words_are_closed']]]);
    }

    public function restrict(RestrictRequest $request, int $entity, int $account): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $account): array {
            $this->mustBeHere($account);

            return AccountDesk::restriction($this->says->restrict($this->scope->company(), $account, $request->said(), $request->user()));
        }, 201);
    }

    public function release(Request $request, int $entity, int $restriction): JsonResponse
    {
        $asked = $request->validate(['lock_version' => ['required', 'integer', 'min:1'], 'why' => ['required', 'string', 'max:300']]);

        return $this->unlessRefused(fn (): array => AccountDesk::restriction($this->says->release($this->scope->company(), $restriction, (int) $asked['lock_version'], $asked['why'], $request->user())));
    }

    public function say(Request $request, int $entity, int $movement): JsonResponse
    {
        $asked = $request->validate(['is_a' => ['required', 'string', Rule::in(EnterpriseMovementWord::KINDS)], 'about' => ['nullable', 'string', 'max:300'], 'other_side' => ['nullable', 'integer', 'min:1']]);

        return $this->unlessRefused(function () use ($request, $movement, $asked): array {
            $said = $this->says->movementWas($this->scope->company(), $movement, $asked['is_a'], $asked['about'] ?? null, isset($asked['other_side']) ? (int) $asked['other_side'] : null, $request->user(), ! array_key_exists('other_side', $asked));

            return ['id' => $movement, 'is_a' => $said->is_a, 'has_other_side' => $said->other_key !== null];
        });
    }

    public function takeBack(Request $request, int $entity, int $movement): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $movement): array {
            $this->says->takeBack($this->scope->company(), $movement, $request->user());

            return ['id' => $movement, 'is_a' => null, 'has_other_side' => false];
        });
    }

    public function journal(Request $request, int $entity, int $account): JsonResponse
    {
        $asked = $request->validate(['journal' => ['present', 'nullable', 'string', 'regex:/^\d{1,18}-\d{1,18}-\d{1,18}$/D']]);

        return $this->unlessRefused(function () use ($request, $account, $asked): array {
            $this->mustBeHere($account);
            $this->says->isJournal($this->scope->company(), $account, $asked['journal'], $request->user());

            return ['id' => $account, 'journal' => $asked['journal']];
        });
    }

    /** @throws DecisionRefused */
    private function mustBeHere(int $account): void
    {
        $this->desk->holds($this->scope->company(), $account) || throw new DecisionRefused('no_such_account', 404);
    }

    /** @param  Closure(): array<string, mixed>  $does */
    private function unlessRefused(Closure $does, int $status = 200): JsonResponse
    {
        try {
            return response()->json(['data' => $does()], $status);
        } catch (DecisionRefused $not) {
            return $not->status === 404 ? Refusal::notFound('enterprise_treasury', 'problems.'.$not->why) : Refusal::because([$not->why], 'enterprise_treasury', $not->status);
        }
    }
}
