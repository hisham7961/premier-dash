<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\WhatIf;

use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\WhatIf\Desk;
use App\Domain\Enterprise\WhatIf\Grounds;
use App\Domain\Enterprise\WhatIf\Page;
use App\Domain\Enterprise\WhatIf\Present;
use App\Domain\Enterprise\WhatIf\TellsAGround;
use App\Domain\Intelligence\WhatIf\Models\ModelLever;
use App\Domain\Intelligence\WhatIf\Models\ModelLine;
use App\Domain\Intelligence\WhatIf\Models\ScenarioModel;
use App\Domain\Intelligence\WhatIf\Models\ScenarioModels;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\WhatIf\AskAModelRequest;
use App\Http\Resources\Enterprise\ScenarioResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The questions a model answers, the values each begins with, and what comes of others. Nothing is written here. */
final class ModelsController extends Controller
{
    public function __construct(private readonly EnterpriseScope $scope, private readonly Grounds $grounds, private readonly Desk $desk) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => [
            'models' => array_values(array_map(static fn (TellsAGround $one): array => self::told(ScenarioModels::find($one->model()), $one), $this->grounds->openTo($request->user()))),
            'scenarios' => ScenarioResource::collection($this->desk->all($request->user())), ...$this->scope->told(),
        ]]);
    }

    public function show(AskAModelRequest $request, string $model): JsonResponse
    {
        $ask = $request->asked($this->scope);
        [$its, $ground] = $this->desk->question($model, $ask);
        $told = $ground->of($ask);

        return response()->json(['data' => [
            ...self::told($its, $ground), 'currency' => $ask->currency, 'days' => ($told->days ?? $ask->days)->jsonSerialize(), 'ground' => $told->digest(),
            'levers' => self::levers($its->levers(), $its, $told->whole), 'levers_of_a_part' => self::levers($its->leversOfAPart(), $its, []), 'lines' => array_map(static fn (ModelLine $one): array => ['key' => $one->key, 'title' => Page::word('lines.'.$its->key().'.'.$one->key)], $its->lines()),
            'parts' => array_map(static fn (int|string $key, array $part): array => ['key' => (string) $key, 'name' => $part['name'], 'values' => (object) $part['values']], array_keys($told->parts), $told->parts),
            'choices' => array_map(static fn (array $one): array => [...$one, 'title' => Page::word('choices.'.$one['key'])], $told->choices), 'notes' => $told->notes, ...$this->scope->told(),
        ]]);
    }

    public function run(AskAModelRequest $request, string $model): JsonResponse
    {
        $tried = $this->desk->try($model, $request->asked($this->scope), $request->said());

        return response()->json(['data' => [
            'model' => $tried->model->key(), 'version' => $tried->version, 'currency' => $tried->ask->currency, 'ground' => $tried->groundDigest, 'digest' => $tried->digest,
            'starts_on' => $tried->startsOn->toDateString(), 'ends_on' => $tried->endsOn->toDateString(), 'blocks' => $tried->page()->blocks(), 'method' => ScenarioResource::method($tried->model->key(), $tried->version, $tried->ask->days->startDate(), $tried->ask->days->endDate()),
        ]]);
    }

    /** @return array<string, mixed> */
    private static function told(ScenarioModel $model, TellsAGround $ground): array
    {
        return [
            'key' => $model->key(), 'version' => $model->version(), 'title' => Page::word('questions.'.$model->key()), 'about' => Page::word('about.'.$model->key()), 'takes_several' => $ground->takesSeveral(),
            'part' => $model->leversOfAPart() === [] ? null : Page::word('parts.'.$model->key()), 'adds_parts' => ! in_array($model->key(), ['treasury', 'group'], true) && $model->leversOfAPart() !== [], 'takes_scenarios' => $model->key() === 'group',
        ];
    }

    /**
     * @param  list<ModelLever>  $levers
     * @param  array<string, Present>  $told
     * @return list<array<string, mixed>>
     */
    private static function levers(array $levers, ScenarioModel $model, array $told): array
    {
        return array_map(static fn (ModelLever $one): array => [
            'key' => $one->key, 'title' => Page::word('levers.'.$model->key().'.'.$one->key), 'unit' => $one->unit, 'least' => $one->least, 'most' => $one->most, 'usual' => $one->usual, 'is_needed' => $one->isNeeded, 'now' => $told[$one->key] ?? null,
        ], $levers);
    }
}
