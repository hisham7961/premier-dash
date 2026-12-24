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
}
