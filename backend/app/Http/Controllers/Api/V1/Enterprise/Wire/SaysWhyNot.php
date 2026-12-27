<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Wire;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Life\NotSo;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Http\Support\Refusal;
use App\Models\ConnectSource;
use Closure;
use Illuminate\Http\JsonResponse;

/** What a desk refuses, in words a person can act on. */
trait SaysWhyNot
{
    /**
     * What stands in the way, for whoever may see its company. That there is another one is all anybody else is told.
     *
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function named(array $ids): array
    {
        $entities = app(LegalEntityContext::class);
        $reader = request()->user();

        return $entities->runUnscoped(static fn () => ConnectSource::query()->whereKey($ids)->with('legalEntity')->get())
            ->filter(static fn (ConnectSource $one): bool => OpenCompanies::whyNot($reader, (int) $one->legal_entity_id) === null && OpenCompanies::whyNot($reader, (int) $one->held_by) === null)
            ->map(static fn (ConnectSource $one): array => ['id' => (int) $one->id, 'name' => $one->name, 'currency' => $one->currency, 'ended_at' => $one->ended_at, 'account_id' => (int) $one->connect_account_id, 'held_by' => (int) $one->held_by, 'company' => ['id' => (int) $one->legal_entity_id, 'name' => $one->legalEntity?->displayName('en'), 'name_ar' => $one->legalEntity?->displayName('ar')]])->values()->all();
    }

    /** @param  Closure(): JsonResponse  $does */
    private function unlessRefused(Closure $does): JsonResponse
    {
        try {
            return $does();
        } catch (NotSo $not) {
            $said = Refusal::because($not->problems, 'enterprise_wire', $not->problems === ['changed_meanwhile'] ? 409 : 422);

            return $not->sources === [] ? $said : $said->setData([...$said->getData(true), 'sources' => $this->named($not->sources)]);
        }
    }
}
