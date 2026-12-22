<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Requirements;

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\Records\RecordKind;
use App\Models\ComplianceRecord;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use Carbon\CarbonImmutable;

/**
 * The countries a business sells in, as its own file says, beside those it is set up in.
 *
 * What a seller owes the people of a market is that market's to say, whether or not the seller has
 * an office there. Its rules are asked only once somebody has verified that the business sells
 * there. A market nobody has verified is still listed, because leaving it out would read as nothing
 * being owed in it.
 */
final class Markets
{
    /**
     * @return list<array{code: string, jurisdiction: Jurisdiction|null, verified: bool}> Each country once, by its code.
     */
    public static function of(LegalEntity $entity, CarbonImmutable $asOf): array
    {
        $verified = [];

        $facts = LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->ofKind(LegalFactKey::MARKET)
            ->authoritative()
            ->current()
            ->effectiveOn($asOf)
            ->get();

        foreach ($facts as $fact) {
            $code = is_array($fact->value) ? ($fact->value['country'] ?? null) : null;

            if (is_string($code) && $code !== '') {
                $verified[$code] = ($verified[$code] ?? false) || $fact->provenance === LegalFactKey::VERIFIED;
            }
        }

        if ($verified === []) {
            return [];
        }

        ksort($verified);
        $known = Jurisdiction::query()->where('level', 'country')->whereIn('country_code', array_keys($verified))->get()->keyBy('country_code');

        return array_map(
            static fn (string $code): array => ['code' => $code, 'jurisdiction' => $known->get($code), 'verified' => $verified[$code]],
            array_map(strval(...), array_keys($verified)),
        );
    }

    /**
     * The countries whose rules a module that follows the market is asked about: the verified
     * markets, and every country one of its own entries is recorded in.
     *
     * @param  list<array{code: string, jurisdiction: Jurisdiction|null, verified: bool}>  $markets
     * @return list<int> Each with the bloc or federation above it.
     */
    public static function reaching(LegalEntity $entity, ComplianceModule $module, array $markets): array
    {
        $places = array_map(
            static fn (array $market): ?int => $market['verified'] ? $market['jurisdiction']?->id : null,
            $markets,
        );
        $kinds = array_keys(array_filter($module->kinds(), static fn (RecordKind $kind): bool => $kind->inOneCountry));

        if ($kinds !== []) {
            array_push($places, ...ComplianceRecord::query()
                ->where('legal_entity_id', $entity->id)
                ->whereIn('kind', $kinds)
                ->live()
                ->orderBy('jurisdiction_id')
                ->pluck('jurisdiction_id')->all());
        }

        $ids = [];

        foreach (array_unique(array_filter($places)) as $place) {
            // One at a time, because each is asked for the countries above it.
            foreach (Jurisdiction::query()->findOrFail($place)->lineage() as $node) {
                $ids[] = (int) $node->id;
            }
        }

        return array_values(array_unique($ids));
    }
}
