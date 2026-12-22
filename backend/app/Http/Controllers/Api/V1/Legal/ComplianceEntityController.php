<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Modules\EntityPeople;
use App\Domain\Legal\Modules\Invoices\InvoiceReadiness;
use App\Domain\Legal\Modules\Knowledge\KnowledgeSearch;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForCompliance;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Three questions asked about one entity: what its invoices lack, what the law says, and who can take work on. */
class ComplianceEntityController extends Controller
{
    use AnswersForCompliance;

    public function __construct(private readonly CompanyContext $companies) {}

    public function invoices(Request $request, LegalEntity $entity, InvoiceReadiness $readiness): JsonResponse
    {
        $data = $request->validate([
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $to = isset($data['to']) ? CarbonImmutable::parse($data['to']) : BusinessTime::today();
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from']) : $to->startOfMonth();

        // An invoice belongs to a company as well as to the entity, so reading it costs that too.
        $mayRead = $this->reader($request)->hasPermission(Permissions::FINANCE_VIEW) ? $this->companies->grantedIds() : [];

        return response()->json([
            'data' => $readiness->of($entity, $from, $to, $mayRead),
            'meta' => ['legal_entity_id' => (int) $entity->id, 'most_listed' => InvoiceReadiness::MOST_LISTED],
        ]);
    }

    public function knowledge(Request $request, LegalEntity $entity, KnowledgeSearch $search): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:200']]);
        $found = $search->find($entity, $data['q'], DocumentDisclosure::visibleTo($this->reader($request)));

        return response()->json([
            'data' => $found,
            'meta' => ['legal_entity_id' => (int) $entity->id, 'words' => count(KnowledgeSearch::words($data['q'])), 'most_results' => KnowledgeSearch::MOST_RESULTS],
        ]);
    }

    /** Who can be made responsible for something here: people who may open this entity's pages. */
    public function people(Request $request, LegalEntity $entity): JsonResponse
    {
        return response()->json(['data' => EntityPeople::of((int) $entity->id)
            ->map(static fn (User $user): array => ['id' => (int) $user->id, 'name' => $user->name])->all()]);
    }
}
