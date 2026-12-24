<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Strategy\Presence\PresencePlaces;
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
        return PresencePlaces::ours()->find($id) ?? PresencePlaces::ofPeers()->findOrFail($id);
    }

    public function ourSite(int $id): StrategyPresencePlace
    {
        return PresencePlaces::ours()->where('kind', StrategyPresencePlace::SITE)->findOrFail($id);
    }

    public function ourChannel(int $id): StrategyPresencePlace
    {
        return PresencePlaces::ours()->whereIn('kind', StrategyPresencePlace::CHANNELS)->findOrFail($id);
    }

    /**
     * What the brands and articles are called that an answer names by their keys. One this reader may not see is left out.
     *
     * @param  iterable<string>  $keys
     * @return array<string, array{name: string|null, name_ar: string|null}>|\stdClass
     */
    public function called(LegalEntity $company, iterable $keys, User $reader): array|\stdClass
    {
        $keys = array_flip(is_array($keys) ? $keys : iterator_to_array($keys, false));
        $names = [];

        if ($keys !== []) {
            $who = $this->knows($company);

            foreach ([...$who->brands(), ...$who->offers()] as $one) {
                if (isset($keys[$one->key]) && $one->saysSomething() && array_all($one->needs, static fn (string $right): bool => $reader->hasPermission($right))) {
                    $names[$one->key] = ['name' => $one->name('en'), 'name_ar' => $one->name('ar')];
                }
            }
        }

        return $names === [] ? new \stdClass : $names;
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
            if (! is_string($value) || preg_match('#^/legal/[A-Za-z0-9/_?=&.-]+$#', $value) !== 1) {
                $fail('strategy_presence.not_a_page_of_the_law')->translate();
            }
        }];
    }
}
