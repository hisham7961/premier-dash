<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Contracts;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Documents\Contracts\ContractVocabulary as Words;
use App\Models\ComplianceRecord;
use App\Models\LegalContractText;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What a draft can be begun from: the templates in use, and the contracts of the register.
 *
 * One answer for whoever asks: the page of drafts, the entry of a contract, the assistant and the officer.
 */
final readonly class ContractBeginnings
{
    /** More than anybody chooses from. The register itself has the rest. */
    private const MOST = 200;

    public function __construct(
        private PlacesOnRecord $record = new PlacesOnRecord,
        private EntityClock $clock = new EntityClock,
    ) {}

    /**
     * Templates with a version somebody approved, by name. One for another kind of contract is not
     * offered for this one, and one for any kind is.
     *
     * @return Collection<int, LegalContractText>
     */
    public function templates(LegalEntity $entity, ?string $type = null): Collection
    {
        return LegalContractText::query()->templates()->open()
            ->where('legal_entity_id', $entity->id)
            ->when($type !== null, static fn (Builder $all): Builder => $all->whereIn('contract_type', [$type, 'other']))
            ->with(['approvedVersion.approval'])
            ->orderBy('title')->orderBy('id')
            ->limit(self::MOST)
            ->get()
            ->filter(static fn (LegalContractText $one): bool => ContractStanding::inUse($one) !== null)
            ->map(static fn (LegalContractText $one): LegalContractText => $one->setRelation('legalEntity', $entity))
            ->values();
    }

    /**
     * Those written for this kind of contract, and the ones for any kind where it has none of its own.
     *
     * @param  Collection<int, LegalContractText>  $templates
     * @return Collection<int, LegalContractText>
     */
    public static function fitting(Collection $templates, mixed $type): Collection
    {
        $its = $templates->where('contract_type', $type);

        return $its->isEmpty() ? $templates->where('contract_type', 'other') : $its;
    }

    /**
     * Contracts of the register nobody has filed a paper for, newest first.
     *
     * @return Collection<int, ComplianceRecord>
     */
    public function contracts(LegalEntity $entity): Collection
    {
        return $this->withoutAPaper($entity)->orderByDesc('id')->limit(self::MOST)->get();
    }

    /**
     * The open draft of each of these contracts, where somebody has begun one.
     *
     * @param  Collection<int, ComplianceRecord>  $contracts
     * @return array<int, int> the contract's number to the draft's
     */
    public function draftsOf(Collection $contracts): array
    {
        return $contracts->isEmpty() ? [] : LegalContractText::query()->drafts()->open()
            ->whereIn('legal_entity_id', $contracts->pluck('legal_entity_id')->unique()->values()->all())
            ->whereIn('compliance_record_id', $contracts->pluck('id')->all())
            ->orderBy('id')
            ->pluck('id', 'compliance_record_id')
            ->map(intval(...))
            ->all();
    }

    /**
     * Those a first draft is missing for: nobody has begun one, nobody has said the contract is in force,
     * and it does not begin before today. One that runs already was signed somewhere, and what is missing
     * there is its paper.
     *
     * @return Collection<int, ComplianceRecord>
     */
    public function notBegun(LegalEntity $entity): Collection
    {
        $today = $this->clock->today($entity)->toDateString();

        return $this->withoutAPaper($entity)
            ->whereNull('approval_id')
            ->where(static fn (Builder $when): Builder => $when->whereNull('starts_on')->orWhereDate('starts_on', '>=', $today))
            ->whereNotIn('id', LegalContractText::query()->drafts()->where('legal_entity_id', $entity->id)->whereNotNull('compliance_record_id')->select('compliance_record_id'))
            ->orderBy('id')
            ->get()
            ->reject(static fn (ComplianceRecord $entry): bool => $entry->awaitsConfirmation())
            ->values();
    }

    /**
     * Which places a draft would have filled and which would stay open, by name and never by value.
     *
     * @return array{filled: list<array{en: string, ar: string}>, open: list<array{en: string, ar: string}>}
     */
    public function places(LegalContractText $template, ?ComplianceRecord $entry, User $reader, ?string $language = null): array
    {
        $version = ContractStanding::inUse($template);
        $known = array_filter($this->record->about($template->legalEntity, $entry, $reader), static fn (array $one): bool => $one['withheld'] === null);
        $places = $version === null ? [] : ContractClauses::open((array) $version->clauses, $language ?? (string) $template->language)['places'];
        $said = ['filled' => [], 'open' => []];

        foreach ($places as $place) {
            $said[isset($known[$place['key'] ?? '']) ? 'filled' : 'open'][] = $place['called'];
        }

        return $said;
    }

    /** @return Builder<ComplianceRecord> */
    private function withoutAPaper(LegalEntity $entity): Builder
    {
        return ComplianceRecord::query()->live()->ofKind('contract')
            ->where('legal_entity_id', $entity->id)
            ->whereNull('legal_document_id');
    }

    /** The language a draft from this template is written in where nobody says: the template's own. */
    public static function languagesOf(LegalContractText $template): array
    {
        return $template->language === Words::BOTH ? Words::LANGUAGES : [(string) $template->language];
    }
}
