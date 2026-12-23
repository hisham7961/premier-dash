<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Capabilities\Capability;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Models\CalculationArtifact;
use App\Models\ClosingDocument;
use App\Models\ExpansionStudy;
use App\Models\IntercompanyRelationship;
use App\Models\LegalEntity;
use App\Models\WhatIfScenario;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Says that a part of the compliance centre is not turned on, in front of every address under `legal/`.
 *
 * Which part an address belongs to is in the register and not on the route, so an address cannot be
 * added outside it. Where the request is about one legal entity, what holds for that entity holds.
 * Where it is about several, those the part is off for are left out of it, as if they had not been
 * chosen.
 *
 * A register of what is owed, filed or registered is the exception. Turned off, it begins nothing new,
 * and everything on it is read as before.
 *
 * A record of a company the reader cannot open goes on to the controller, which says that it does
 * not exist. Saying that something is off for that company would say that the company is there.
 */
final readonly class CapabilityIsOn
{
    public const NOT_TURNED_ON = 'not_turned_on';

    /** The records a controller looks up by hand, so that whose they are is asked here as well. */
    private const BY_HAND = [
        'closing/documents/{document}' => ClosingDocument::class,
        'expansion-studies/{study}' => ExpansionStudy::class,
        'intercompany-links/{relationship}' => IntercompanyRelationship::class,
        'simulations/{scenario}' => WhatIfScenario::class,
        'tax-workings/{working}' => CalculationArtifact::class,
    ];

    public function __construct(
        private CapabilityStates $states,
        private LegalEntityContext $entities,
        private CompanyContext $companies,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $address = explode('legal/', (string) $request->route()?->uri(), 2)[1] ?? '';
        $owners = self::narrowed(CapabilityRegister::owners($address), $request);

        // What is on record is read whatever this platform is set to, and what ends it can be written.
        if (array_filter($owners, static fn (Capability $one): bool => $one->answersWhileOff($request->method(), $address)) !== []) {
            return $next($request);
        }

        // Mostly nothing was ever turned off, and then there is nothing to look up.
        if ($owners === [] || array_filter($owners, fn (Capability $one): bool => ! $this->states->isDecidedAnywhere($one->key)) !== []) {
            return $next($request);
        }

        $about = $this->entityOf($request, $address);

        if ($about !== null) {
            return $this->entities->allows($about) && $this->awakeAmong($owners, [$about]) === []
                ? self::refused($owners[0], LegalEntity::query()->find($about))
                : $next($request);
        }

        $chosen = $this->entities->ids();
        $awake = $this->awakeAmong($owners, $chosen);

        if ($chosen === [] ? ! $this->isOnAnywhere($owners) : $awake === []) {
            return self::refused($owners[0]);
        }

        $books = $this->companies->ids();
        $open = array_unique(array_merge(...array_map(fn (Capability $one): array => $this->states->awakeCompanies($one->key, $books), $owners)));

        return $this->entities->runWithout(
            array_values(array_diff($chosen, $awake)),
            fn (): Response => $this->companies->runWithout(array_values(array_diff($books, $open)), static fn (): Response => $next($request)),
        );
    }

    /**
     * Two pages share the compliance registers, and a request may say which of the two it is about.
     *
     * @param  list<Capability>  $owners
     * @return list<Capability>
     */
    private static function narrowed(array $owners, Request $request): array
    {
        $module = ComplianceModuleRegistry::all()[(string) $request->route('module')] ?? null;
        $asked = $request->input('workspace');
        $pages = $module?->workspaces ?? (in_array($asked, ComplianceModule::WORKSPACES, true) ? [$asked] : null);
        $left = $pages === null
            ? $owners
            : array_values(array_filter($owners, static fn (Capability $one): bool => in_array($one->key, $pages, true)));

        return $left === [] ? $owners : $left;
    }

    /**
     * @param  list<Capability>  $owners
     * @param  list<int>  $entityIds
     * @return list<int>
     */
    private function awakeAmong(array $owners, array $entityIds): array
    {
        return array_values(array_unique(array_merge(...array_map(
            fn (Capability $one): array => $this->states->awake($one->key, $entityIds),
            $owners,
        ))));
    }

    /** @param  list<Capability>  $owners */
    private function isOnAnywhere(array $owners): bool
    {
        return array_filter($owners, fn (Capability $one): bool => $this->states->isOnEverywhere($one->key)) !== [];
    }

    /** The one legal entity a request is about: by its address, by the record in it, or by what was sent. */
    private function entityOf(Request $request, string $address): ?int
    {
        foreach ($request->route()?->parameters() ?? [] as $name => $value) {
            if (in_array($name, ['entity', 'legalEntity'], true)) {
                return (int) ($value instanceof LegalEntity ? $value->getKey() : $value);
            }

            $record = $value instanceof Model ? $value : $this->byHand($address, $value);

            if ($record !== null && ($whose = $this->whose($record)) !== null) {
                return $whose;
            }
        }

        $sent = $request->input('legal_entity_id');

        return is_numeric($sent) && (int) $sent > 0 ? (int) $sent : null;
    }

    private function byHand(string $address, mixed $number): ?Model
    {
        foreach (self::BY_HAND as $under => $model) {
            if (str_starts_with($address, $under)) {
                return is_numeric($number) ? $model::query()->find((int) $number) : null;
            }
        }

        return null;
    }

    /** Its own entity, or the one that answers for the company whose books it is about. */
    private function whose(Model $record): ?int
    {
        $held = $record->getAttributes();

        return match (true) {
            isset($held['legal_entity_id']) => (int) $held['legal_entity_id'],
            isset($held['company_id']) => $this->entities->entityIdsForCompanies([(int) $held['company_id']])[0] ?? null,
            default => null,
        };
    }

    private static function refused(Capability $part, ?LegalEntity $for = null): JsonResponse
    {
        $called = $part->called();
        $sentence = 'legal_modules.'.($part->keepsRecords ? 'takes_nothing_new' : 'not_turned_on').($for === null ? '' : '_for');

        return response()->json([
            'error' => self::NOT_TURNED_ON,
            'message' => (string) __($sentence, ['part' => $called['en'], 'name' => (string) $for?->name], 'en'),
            'message_ar' => (string) __($sentence, ['part' => $called['ar'], 'name' => (string) ($for?->name_ar ?? $for?->name)], 'ar'),
            'module' => $part->key,
        ], 403);
    }
}
