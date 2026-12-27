<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Wire;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Connect\Life\NotSo;
use App\Domain\Connect\Life\SourceDesk;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Wire\GiveSourceRequest;
use App\Http\Resources\Enterprise\ConnectSourceResource;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\StrategyBrand;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** The stores, ad accounts and bank accounts a company has, and those found in its accounts that belong to nobody yet. */
final class SourcesController extends Controller
{
    use SaysWhyNot;

    public function __construct(private readonly SourceDesk $desk, private readonly LegalEntityContext $entities) {}

    public function index(): AnonymousResourceCollection
    {
        return ConnectSourceResource::collection(ConnectSource::query()->with(ConnectSourceResource::WITH)->where('state', '<>', ConnectSource::ENDED)->orderBy('kind')->orderBy('name')->orderBy('id')->paginate(100));
    }

    public function show(int $entity, ConnectSource $source): JsonResponse
    {
        return self::told($source);
    }

    public function give(GiveSourceRequest $request, int $entity, ConnectSource $source): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $source): JsonResponse {
            $to = $this->company($request->user(), $request->integer('company_id'));
            $brand = $request->validated('brand_id');

            if ($brand !== null && ! $this->entities->runOnly((int) $to->id, static fn (): bool => StrategyBrand::query()->whereKey($brand)->exists())) {
                throw NotSo::because('brand_of_another');
            }

            return self::told($this->desk->give($source, $to, $request->validated('zone'), $request->validated('currency'), $request->user(), $brand === null ? null : (int) $brand, $request->boolean('is_another'), $request->validated('goes_on_from') === null ? null : $request->integer('goes_on_from')), $to);
        });
    }

    public function takeBack(Request $request, int $entity, ConnectSource $source): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => self::told($this->desk->takeBack($source, $request->user())));
    }

    /** One they may not know of and one they may not give anything to are refused with the same word. */
    private function company(User $person, int $id): LegalEntity
    {
        OpenCompanies::whyNot($person, $id, Permissions::ENTERPRISE_ASSIGN_SOURCES) === null || throw NotSo::because('company_out_of_reach');

        return $this->entities->runOnly($id, static fn (): LegalEntity => LegalEntity::query()->findOrFail($id));
    }

    private static function told(ConnectSource $source, ?LegalEntity $of = null): JsonResponse
    {
        $of === null || $source->setRelation('legalEntity', $of);

        return (new ConnectSourceResource($source->loadMissing(ConnectSourceResource::WITH)))->response()->setStatusCode(200);
    }
}
