<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Officer;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Wording\StrategyWriter;
use App\Domain\Strategy\Officer\Kinds;
use App\Domain\Strategy\Officer\OfficerPages;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What the workspace of a company opens with. Questions are asked, and read again, at the addresses of the one
 * assistant with the subject given here; there is no second place for them.
 */
final class WorkspaceController extends Controller
{
    private const FIRST = ['overview', 'waiting', 'changes', 'competitors', 'markets', 'opportunities', 'plans', 'missing'];

    public function __construct(private readonly StrategyGround $ground, private readonly StrategyWriter $writer) {}

    public function show(Request $request, LegalEntity $entity): JsonResponse
    {
        $reader = $request->user();
        abort_unless($reader instanceof User, Response::HTTP_UNAUTHORIZED);
        $id = (int) $entity->id;
        $books = LegalEntityContext::companiesFor([$id], CompanyContext::givenTo($reader))[$id] ?? [];
        $needs = [Permissions::AI_USE, Permissions::STRATEGY_USE_AI, ...(count($books) > 1 ? [Permissions::REPORTS_VIEW_COMBINED] : [])];
        $lacks = array_values(array_filter($needs, static fn (string $one): bool => ! $reader->hasPermission($one)))[0]
            ?? ($this->ground->whyNot($reader, $id) === null ? null : Permissions::STRATEGY_USE_AI);
        $notSetUp = $this->writer->whyNot();

        return response()->json(['data' => [
            'company' => ['id' => $id, 'name' => $entity->displayName('en'), 'name_ar' => $entity->displayName('ar')],
            'subject' => ['kind' => AskedAbout::STRATEGY_COMPANY, 'id' => (string) $id],
            // Sent with every question, so that the company is in view whatever the reader has chosen elsewhere.
            'in_view' => ['entities' => [$id], 'companies' => $books],
            'may_ask' => $lacks === null && $notSetUp === null,
            'why_not' => match (true) {
                $lacks !== null => ['key' => 'not_permitted', ...array_combine(['en', 'ar'], MissingPermission::said($lacks, $reader))],
                $notSetUp !== null => ['key' => 'not_set_up', 'en' => $notSetUp['en'], 'ar' => $notSetUp['ar']],
                default => null,
            },
            'questions' => array_map(static fn (string $one): array => ['key' => $one, 'en' => Said::of('strategy_cso.ask.'.$one)->in('en'), 'ar' => Said::of('strategy_cso.ask.'.$one)->in('ar')], self::FIRST),
            'kinds' => array_map(static fn (string $one): array => ['key' => $one, 'en' => Said::of('strategy_cso.kinds.'.$one)->in('en'), 'ar' => Said::of('strategy_cso.kinds.'.$one)->in('ar')], Kinds::ALL),
            'asked_at' => '/ai/conversations/ask',
            'conversations_at' => '/ai/conversations?about='.AskedAbout::STRATEGY_COMPANY.':'.$id,
            'officer_page' => OfficerPages::officer($id),
        ]]);
    }
}
