<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalRuleRegistry;
use App\Models\Approval;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\LegalRuleVersion;

/**
 * Withdrawing an approved rule by replacing it, the way the registry actually does.
 *
 * `BuildsAnApprovedRule` gets a rule into force. This gets it back out — and the point of doing it
 * the long way, rather than updating `status` on the row, is that the long way is the only way the
 * product allows. `LegalRuleRegistry::activate()` refuses a second live version that does not name
 * what it supersedes, `CountryPackRegistry::publish()` refuses a second live pack version, and
 * `markVersion()` cannot reach `active` at all. A test that wrote `status = 'superseded'` directly
 * would be asserting against a state the application cannot produce, and would keep passing if those
 * three refusals were removed tomorrow.
 *
 * So a withdrawal here is a chain of named replacements: a new pack version superseding the live
 * one, a successor rule version superseding the live rule, reviewed, cited to accepted source text,
 * activated through a real approval, and published. What comes back is the successor, and the
 * original is left in the state the registry put it in.
 *
 * Used by the §20 simulator's tests, where "a rule has been withdrawn since this answer was
 * computed" is the condition the whole replay discipline exists for.
 */
trait SupersedesAnApprovedRule
{
    use BuildsAnApprovedRule;

    /**
     * Replace a live rule version with a successor stating a different outcome.
     *
     * @param  array<string, mixed>  $outcome
     */
    private function supersedeApprovedRule(
        LegalRuleVersion $original,
        array $outcome,
        string $packVersionLabel = '2026.12',
        string $ruleVersionLabel = '2026.12.1',
        string $effectiveFrom = '2026-12-01',
        /*
         * When the pack version carrying it starts, where that is not the same day. A curator who
         * republishes a pack over its whole history dates the pack from the beginning and the one
         * rule that changed from the day it changed.
         */
        ?string $packEffectiveFrom = null,
        /*
         * As in `BuildsAnApprovedRule`: publishing closes the pack version, so several rules replaced
         * in one are recorded with `publish: false` until the last.
         */
        bool $publish = true,
    ): LegalRuleVersion {
        $rules = app(LegalRuleRegistry::class);
        $packs = app(CountryPackRegistry::class);

        /** @var CountryPack $pack */
        $pack = CountryPack::query()->whereKey($original->packVersion?->country_pack_id)->sole();

        $packVersion = CountryPackVersion::query()
            ->where('country_pack_id', $pack->id)
            ->where('version_label', $packVersionLabel)
            ->first();

        if (! $packVersion instanceof CountryPackVersion) {
            [$packVersion, $problems] = $packs->recordVersion($pack, [
                'version_label' => $packVersionLabel,
                'effective_from' => $packEffectiveFrom ?? $effectiveFrom,
                'supersedes_id' => (int) ($original->packVersion?->id ?? 0),
            ], $this->ruleCurator());

            self::assertSame([], $problems, var_export($problems, true));
        }

        /** @var CountryPackVersion $packVersion */
        [$successor, $problems] = $rules->recordVersion($original->rule, $packVersion, [
            'version_label' => $ruleVersionLabel,
            'expression' => ['always' => true],
            'inputs' => [],
            'outcome' => $outcome,
            'cases' => RuleCase::withNothingOnRecord(),
            'effective_from' => $effectiveFrom,
            'supersedes_id' => (int) $original->id,
        ], $this->ruleCurator());

        self::assertSame([], $problems, var_export($problems, true));

        /** @var LegalRuleVersion $successor */
        $rules->markVersion($successor, LegalRuleVersion::REVIEWED, $this->ruleCurator());
        $successor = $successor->fresh() ?? $successor;

        $rules->cite($successor, (int) $this->acceptedSourceText()->id, 'Article 2');
        $successor = $successor->fresh() ?? $successor;

        [$approval] = $rules->requestActivation($successor, $this->ruleCurator());

        /** @var Approval $approval */
        [$active, $problems] = $rules->activate(
            $successor,
            $this->ruleApprover(),
            (int) $this->decideApproval($approval)->id,
        );

        self::assertSame([], $problems, var_export($problems, true));

        if ($publish) {
            $this->publishPackVersion($packVersion);
        }

        /** @var LegalRuleVersion $active */
        return $active->fresh() ?? $active;
    }

    /**
     * A second approved version of a rule claiming the same dates, neither having replaced the other.
     *
     * The registry refuses to make this: it records the link as it activates the successor. A data
     * repair could still leave it behind, and that is what this does, by hand and in one place.
     *
     * @param  array<string, mixed>  $outcome
     */
    private function contestedBy(LegalRuleVersion $original, array $outcome, bool $publish = true): LegalRuleVersion
    {
        $second = $this->supersedeApprovedRule(
            $original,
            $outcome,
            effectiveFrom: (string) $original->effective_from?->toDateString(),
            publish: $publish,
        );

        LegalRuleVersion::query()->whereKey($original->id)->update(['superseded_by_id' => null]);

        return $second;
    }
}
