<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Strategy\Planning\LawUnderAPlan;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\LegalEntity;
use App\Models\StrategyAnalysis;
use App\Models\StrategyAnalysisItem;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanVersion;
use App\Models\User;
use Illuminate\Http\Request;

/** Finds what an address about plans names. What is not of this company, or not for this reader, is not there. */
final readonly class PlanFinder
{
    public function __construct(private CompanyKnowledge $knowledge, private LawUnderAPlan $law) {}

    public function knows(LegalEntity $company, Request $request): Knowledge
    {
        return $this->knowledge->of($company)->without(self::reader($request));
    }

    public function plan(int $id): StrategyPlan
    {
        return StrategyPlan::query()->with(['inForce', 'insteadOf', 'startedBy', 'decidedBy'])->findOrFail($id);
    }

    /** One version by its number, and without a number the one in force, or the newest where none is. */
    public function version(StrategyPlan $plan, ?int $number = null): StrategyPlanVersion
    {
        $versions = $plan->versions()->with(['owner', 'madeBy', 'submittedBy', 'decidedBy', 'approval', 'writtenOn']);

        return $number === null
            ? $versions->orderByRaw("case state when 'in_force' then 0 when 'left' then 2 else 1 end")->orderByDesc('version')->firstOrFail()
            : $versions->where('version', $number)->firstOrFail();
    }

    public function analysis(int $id): StrategyAnalysis
    {
        return StrategyAnalysis::query()->with(['madeBy', 'plan'])->findOrFail($id);
    }

    public function point(StrategyAnalysis $analysis, int $id): StrategyAnalysisItem
    {
        return $analysis->items()->findOrFail($id);
    }

    /** @return array<string, LegalStanding> as this reader may see it */
    public function lawOf(Knowledge $who, StrategyPlanVersion $version): array
    {
        return $this->law->under($who, $version);
    }

    public static function reader(Request $request): User
    {
        $reader = $request->user();
        abort_unless($reader instanceof User, 401);

        return $reader;
    }
}
