<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Navigation\PageRegistry;
use App\Domain\Strategy\Presence\Places;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\LegalEntity;
use App\Models\StrategyPresencePlace;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What every address about the public presence begins with: who asks, what the company says of itself, and which place it is about. */
final readonly class PresenceDesk
{
    public const WORDS = 'strategy_presence';

    public function __construct(private CompanyKnowledge $knowledge) {}

    public function knows(LegalEntity $company): Knowledge
    {
        return $this->knowledge->of($company);
    }

    /** One of ours or of a confirmed competitor. */
    public function place(int $id): StrategyPresencePlace
    {
        return Places::all()->findOrFail($id);
    }

    public function ourSite(int $id): StrategyPresencePlace
    {
        return Places::ours()->where('kind', StrategyPresencePlace::SITE)->findOrFail($id);
    }

    public function ourChannel(int $id): StrategyPresencePlace
    {
        return Places::ours()->whereIn('kind', StrategyPresencePlace::CHANNELS)->findOrFail($id);
    }

    public static function reader(Request $request): User
    {
        $reader = $request->user();
        abort_unless($reader instanceof User, 401);

        return $reader;
    }

    /** @param  Closure(mixed): array<string, mixed>  $told  @param  array<string, mixed>  $meta */
    public static function list(LengthAwarePaginator $page, Closure $told, array $meta = []): JsonResponse
    {
        return response()->json(['data' => array_map($told, $page->items()), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), ...$meta]]);
    }

    /** The compliance center answers what the law asks, so what is written down here is where it does. @return list<mixed> */
    public static function lawLink(): array
    {
        return ['present', 'nullable', 'string', 'max:500', static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || preg_match('#^/legal/[A-Za-z0-9/_?=&.-]+$#', $value) !== 1 || PageRegistry::at($value) === null) {
                $fail('strategy_presence.not_a_page_of_the_law')->translate();
            }
        }];
    }
}
