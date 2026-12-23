<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules;

use App\Domain\Legal\Modules\Adapters\ExternalSourceRegistry;
use App\Domain\Legal\Modules\Records\RecordKind;
use App\Domain\Legal\Modules\Records\RecordKindRegistry;

/**
 * One compliance module, as the server declares it.
 *
 * A module is a declaration plus records. What it is called, who may read it, which approved rules
 * are its own, which registers it keeps and which outside source it cannot conclude without are all
 * here, so both clients draw every module on one screen from one answer.
 *
 * `recordModel` is null where a module keeps nothing of its own, and then `absentBecause` says why.
 * Naming a neighbouring table instead would put a heading over a list that can never fill.
 */
final readonly class ComplianceModule
{
    /** The legal centre's controls workspace: the nineteen general compliance modules. */
    public const CONTROLS = 'controls';

    /** The legal centre's digital and technology workspace. */
    public const TECHNOLOGY = 'technology';

    /** @var list<string> */
    public const WORKSPACES = [self::CONTROLS, self::TECHNOLOGY];

    /**
     * @param  string  $key  Travels on the wire and in links; never renamed.
     * @param  string  $permission  What a reader needs for this module's records.
     * @param  class-string|null  $recordModel
     * @param  list<string>  $applicabilityInputs  The dated facts that bear on whether it applies.
     * @param  string|null  $externalSource  The outside source it cannot conclude without.
     * @param  list<string>  $workspaces
     * @param  list<string>  $topics  Rule pack topics that are wholly this module's.
     * @param  list<string>  $rulePrefixes  First segments of the rule keys that are this module's.
     * @param  list<string>  $panels  What it shows beside requirements and records.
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
        public string $about = '',
        public string $aboutAr = '',
        public array $workspaces = [self::CONTROLS],
        public array $topics = [],
        public array $rulePrefixes = [],
        public array $panels = [],
        /** Its duties are owed to the people of a market, so a country it only sells in is asked about too. */
        public bool $followsTheMarket = false,
    ) {}

    /** Whether a record of this module can be stored at all. */
    public function hasRecordStore(): bool
    {
        return $this->recordModel !== null;
    }

    /**
     * Whether a conclusion from this module depends on a source outside this platform, configured
     * or not: {@see ExternalSourceRegistry} answers for that.
     */
    public function needsAnExternalSource(): bool
    {
        return $this->externalSource !== null;
    }

    /**
     * Whether it is there for every legal entity because no rule could say otherwise: a search or
     * a report is a tool, and asking whether it applies would be asking nothing.
     */
    public function servesEveryEntity(): bool
    {
        return $this->topics === [] && $this->rulePrefixes === [];
    }

    /** The same module with one more part on its page, before those it declares. */
    public function opening(string $panel): self
    {
        return new self(...[...get_object_vars($this), 'panels' => [$panel, ...$this->panels]]);
    }

    public function isIn(string $workspace): bool
    {
        return in_array($workspace, $this->workspaces, true);
    }

    /** @return array<string, RecordKind> The registers this module keeps. */
    public function kinds(): array
    {
        return RecordKindRegistry::forModule($this->key);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'label_ar' => $this->labelAr,
            'about' => $this->about,
            'about_ar' => $this->aboutAr,
            'permission' => $this->permission,
            'workspaces' => $this->workspaces,
            'record_model' => $this->recordModel === null
                ? null
                : substr((string) strrchr($this->recordModel, '\\'), 1),
            'has_record_store' => $this->hasRecordStore(),
            'absent_because' => $this->absentBecause,
            'absent_because_ar' => $this->absentBecauseAr,
            'applicability_inputs' => $this->applicabilityInputs,
            'serves_every_entity' => $this->servesEveryEntity(),
            'external_source' => $this->externalSource,
            'record_kinds' => array_keys($this->kinds()),
            'rule_topics' => $this->topics,
            'rule_prefixes' => $this->rulePrefixes,
            'panels' => $this->panels,
            'follows_the_market' => $this->followsTheMarket,
        ];
    }
}
