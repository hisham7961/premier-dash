<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\Capability;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Capabilities\CapabilitySwitches;
use App\Domain\Legal\Capabilities\Prerequisite;
use App\Domain\Legal\Capabilities\RegisterSwitches;
use App\Domain\Legal\Capabilities\TellsWhatIsThere;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Http\Support\WaitingChanges;
use App\Http\Support\Words;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\User;
use App\Providers\Legal\WhatStaysOwed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The parts of the compliance centre: which are on, for whom, and what each stands on. */
final class LegalModuleController extends Controller
{
    private const CATALOGUE = 'legal_modules';

    /** Each company takes reading its tax of every year, and nobody reads more of them than this before a decision. */
    private const LISTED = 20;

    public function __construct(
        private readonly CapabilityStates $states,
        private readonly CapabilitySwitches $switches,
        private readonly TellsWhatIsThere $there,
        private readonly RegisterSwitches $registers,
        private readonly WaitingChanges $waiting,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();

        return response()->json(['data' => $this->parts($reader)]);
    }

    /**
     * What stays owed, filed and registered where a register is turned off, company by company, for
     * whoever is about to do that. Each company answers for itself and they are never added up.
     */
    public function stays(Request $request, string $module, WhatStaysOwed $owed, LegalEntityContext $scope): JsonResponse
    {
        $asked = $request->validate([
            'legal_entity_id' => ['sometimes', 'nullable', 'integer'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
        ]);
        $part = CapabilityRegister::find($module);
        [$entityId, $place] = [self::number($asked, 'legal_entity_id'), self::number($asked, 'jurisdiction_id')];

        if ($part === null || ! $part->keepsRecords) {
            return Refusal::because(['unknown_part'], self::CATALOGUE);
        }
        if ($entityId !== null && ! $scope->allows($entityId)) {
            return Refusal::notFound(self::CATALOGUE);
        }

        /** @var User $reader */
        $reader = $request->user();
        $reached = LegalEntity::query()
            ->whereKey($this->states->wouldBeOffFor($module, $entityId === null ? $scope->ids() : [$entityId], $entityId, $place))
            ->orderBy('name')->orderBy('id')->get();
        $said = fn (string $word): array => Words::text('legal_modules.stays.'.$word);

        return response()->json(['data' => [
            'part' => ['key' => $part->key, 'name' => $part->called()['en'], 'name_ar' => $part->called()['ar']],
            'entities' => $reached->take(self::LISTED)->map(static fn (LegalEntity $entity): array => $owed->of($entity, $reader))->values()->all(),
            'not_listed' => max(0, $reached->count() - self::LISTED),
            // Only the ledger works taxes out, so only turning it off can stop an estimate.
            'may_stop_estimates' => $part->key === CapabilityRegister::TAX_LEDGER,
            'notes' => [
                $reached->isEmpty() ? $said('nobody') : $said('kept'),
                $said('law'),
                $said($entityId === null ? 'whom' : 'one'),
                ...($part->key === CapabilityRegister::TAX_LEDGER ? [$said('estimates')] : []),
            ],
        ]]);
    }

    /**
     * Turn one on or off: for the installation, a place or a company. Null takes a decision back.
     *
     * A register whose records stay asks for the reason, which whoever opens it afterwards reads, and
     * is turned off or on once somebody else who may approve tax settings agrees.
     */
    public function update(Request $request, string $module): JsonResponse
    {
        $asked = $request->validate([
            'on' => ['present', 'nullable', 'boolean'],
            'legal_entity_id' => ['sometimes', 'nullable', 'integer'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'stops_estimates' => ['sometimes', 'boolean'],
        ]);

        /** @var User $by */
        $by = $request->user();
        $decision = [
            $module,
            $asked['on'] === null ? null : $request->boolean('on'),
            $by,
            self::number($asked, 'legal_entity_id'),
            self::number($asked, 'jurisdiction_id'),
            $asked['reason'] ?? null,
            $request->boolean('stops_estimates'),
        ];
        [$waits, $problems] = RegisterSwitches::waits($module) ? $this->registers->ask(...$decision) : [null, $this->switches->decide(...$decision)];

        return match (true) {
            $problems === ['unknown:legal_entity'] => Refusal::notFound(self::CATALOGUE),
            $problems !== [] => Refusal::because($problems, self::CATALOGUE),
            $waits !== null => response()->json(['data' => $this->parts($by), 'meta' => ['waits' => Words::text('company_tax.waits')]], 202),
            default => response()->json(['data' => $this->parts($by)]),
        };
    }

    /** @param  array<string, mixed>  $asked */
    private static function number(array $asked, string $field): ?int
    {
        return isset($asked[$field]) ? (int) $asked[$field] : null;
    }

    /**
     * What was decided, and by whom, is for whoever may decide it, and what waits for whoever may agree to
     * it as well. What a part needs is for everybody who reads its page.
     *
     * @return list<array<string, mixed>>
     */
    private function parts(User $reader): array
    {
        $decided = $reader->hasPermission(Permissions::LEGAL_MANAGE_SETTINGS) ? $this->switches->decisions() : null;
        $waiting = $decided === null && ! $reader->hasPermission(Permissions::TAX_APPROVE_SETTINGS)
            ? null
            : RegisterSwitches::waiting()->groupBy(static fn (Approval $one): string => (string) ($one->payload['module'] ?? ''));

        return array_values(array_map(fn (Capability $one): array => [
            'key' => $one->key,
            'name' => $one->called()['en'],
            'name_ar' => $one->called()['ar'],
            'may_be_turned_off' => $one->mayRest,
            // Turned off, what is on it is still read, and turning it off asks for a reason.
            'keeps_its_records' => $one->keepsRecords,
            'on' => $this->states->isOnEverywhere($one->key),
            'decided' => $decided === null ? null : ($decided[$one->key] ?? ['everywhere' => null, 'everywhere_because' => null, 'places' => [], 'entities' => []]),
            // Asked for and not so yet: turned off or on once somebody else agrees.
            'waiting' => $waiting === null ? null : $this->waiting->of($waiting->get($one->key) ?? [], $reader),
            'works_by_itself' => $one->worksByItself(),
            'needs' => array_map(fn (string $need): array => $this->need($need, in_array($need, $one->waitsFor, true)), [...$one->waitsFor, ...$one->betterWith]),
        ], CapabilityRegister::all()));
    }

    /** @return array<string, mixed> */
    private function need(string $key, bool $nothingWithoutIt): array
    {
        $standing = match (true) {
            Prerequisite::isGivenEachTime($key) => Prerequisite::EACH_TIME,
            $this->there->has($key) => Prerequisite::THERE,
            default => Prerequisite::MISSING,
        };

        return [
            'key' => $key,
            ...Prerequisite::worded($key),
            'nothing_without_it' => $nothingWithoutIt,
            'standing' => [
                'code' => $standing,
                'en' => (string) __('legal_modules.standing.'.$standing, locale: 'en'),
                'ar' => (string) __('legal_modules.standing.'.$standing, locale: 'ar'),
            ],
        ];
    }
}
