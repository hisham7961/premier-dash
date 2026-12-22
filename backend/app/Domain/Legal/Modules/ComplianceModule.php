<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules;

use App\Domain\Legal\Modules\Adapters\ExternalSourceRegistry;

/**
 * One of §24's nineteen compliance modules, as the server declares it.
 *
 * ## Why a value object and not nineteen controllers
 *
 * §24's own prohibition is that a module may not ship as "a placeholder menu entry". The opposite
 * failure is just as real and much harder to see: nineteen modules each declaring their own
 * permission, their own record table and their own applicability inputs in nineteen different
 * files, where nobody can answer "which compliance modules exist and what switches each one on"
 * without reading all of them. This object is that answer in one shape.
 *
 * ## `recordModel` may be null, and that is the honest state rather than a gap to paper over
 *
 * A module whose record store has not been built yet carries `recordModel = null` and
 * `absentBecause` saying so in both languages. The alternative — naming a class that does not
 * exist, or pointing every unbuilt module at some generic table — is the shape of a menu entry
 * with nothing behind it, which is the exact thing §24 forbids. `ComplianceModuleRegistryTest`
 * asserts that every non-null `recordModel` is a class that really exists and that every null one
 * gives a reason, so the registry can never quietly drift into claiming more than the tree holds.
 *
 * ## `externalSource` is a prerequisite, not a feature
 *
 * Where a module cannot reach a conclusion without a credentialed outside source — an official
 * sanctions list, a commercial register, a clearance network, an insurer's or a payroll system's
 * records — it names that source here. §35 forbids simulating the call, so the registry's job is
 * to make the dependency visible before a screen is built on top of it, and
 * {@see ExternalSourceRegistry} answers for whether any of them
 * is configured (none is).
 */
final readonly class ComplianceModule
{
    /**
     * @param  string  $key  Stable identifier. Appears on the wire and in route names; never renamed.
     * @param  string  $label  English label.
     * @param  string  $labelAr  Arabic label. Both, always — §35's bilingual rule.
     * @param  string  $permission  The permission a reader needs for this module's records.
     * @param  class-string|null  $recordModel  The Eloquent model behind it, or null where none exists yet.
     * @param  string|null  $absentBecause  Why there is no record model. Required when there is none.
     * @param  string|null  $absentBecauseAr  The same sentence in Arabic.
     * @param  list<string>  $applicabilityInputs  The dated facts and registrations that switch it on.
     * @param  string|null  $externalSource  The outside source it cannot conclude without, if any.
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $labelAr,
        public string $permission,
        public ?string $recordModel,
        public ?string $absentBecause,
        public ?string $absentBecauseAr,
        public array $applicabilityInputs,
        public ?string $externalSource = null,
    ) {}

    /** Whether a record of this module can be stored at all today. */
    public function hasRecordStore(): bool
    {
        return $this->recordModel !== null;
    }

    /**
     * Whether a conclusion from this module depends on a source outside this platform.
     *
     * Published beside the module rather than discovered when a screen returns nothing: a reader
     * is owed the difference between "nobody has recorded anything" and "nothing can be concluded
     * here without a list this installation does not hold".
     */
    public function needsAnExternalSource(): bool
    {
        return $this->externalSource !== null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'label_ar' => $this->labelAr,
            'permission' => $this->permission,
            'record_model' => $this->recordModel === null
                ? null
                : substr((string) strrchr($this->recordModel, '\\'), 1),
            'has_record_store' => $this->hasRecordStore(),
            'absent_because' => $this->absentBecause,
            'absent_because_ar' => $this->absentBecauseAr,
            'applicability_inputs' => $this->applicabilityInputs,
            'external_source' => $this->externalSource,
        ];
    }
}
