<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Rivals\RivalBook;
use App\Models\LegalEntity;
use App\Models\StrategyParty;
use App\Models\StrategyRivalItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** What every address about competitors begins with: who asks, what the company says of itself, and whom it is about. */
final readonly class RivalDesk
{
    public function __construct(private CompanyKnowledge $knowledge, private EntityClock $clock) {}

    public function knows(LegalEntity $company): Knowledge
    {
        return $this->knowledge->of($company);
    }

    public function today(LegalEntity $company): string
    {
        return $this->clock->today($company)->toDateString();
    }

    public function party(int $id): StrategyParty
    {
        return RivalBook::all()->findOrFail($id);
    }

    public function item(int $partyId, int $id): StrategyRivalItem
    {
        return StrategyRivalItem::query()->with('party')->where('strategy_party_id', $partyId)->findOrFail($id);
    }

    public static function reader(Request $request): User
    {
        $reader = $request->user();
        abort_unless($reader instanceof User, 401);

        return $reader;
    }

    /** How many rows a page of a list has, where its reader chose. */
    public static function size(Request $request, int $usual): int
    {
        return (int) ($request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']])['per_page'] ?? $usual);
    }

    /**
     * @param  LengthAwarePaginator<int, *>  $page
     * @return array{total: int, page: int, pages: int, last_page: int, per_page: int}
     */
    public static function pages(LengthAwarePaginator $page): array
    {
        return ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage()];
    }
}
