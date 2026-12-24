<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\Correspondence\CorrespondenceSearch;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Officer\OfficerProposals;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Registry\LegalRecords;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Support\PeriodName;
use App\Models\BooksAuditFinding;
use App\Models\ComplianceRecord;
use App\Models\Jurisdiction;
use App\Models\LegalContractText;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\LegalFiling;
use App\Models\LegalGovernanceAct;
use App\Models\LegalObligation;
use App\Models\LegalOfficerProposal;
use App\Models\LegalRuleResearchRun;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceSearch;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * What the records something is about are called, to one reader.
 *
 * Asked for the records of one kind by their numbers, it answers for those the reader may open and says
 * nothing of the rest, so whoever asked can say how many were kept back. A name its register keeps from
 * the reader is kept from them here: the record is there, by its number.
 */
final class RecordNames
{
    /** Loaded with each kind, for its name. */
    private const NAMED_FROM = [
        'duty' => ['rule:id,title,title_ar'],
        'rule_version' => ['rule:id,title,title_ar'],
        'filing' => ['obligation.rule:id,title,title_ar'],
        'proposal' => OfficerProposals::SAID_FROM,
        'source_change' => ['source:id,name,name_ar'],
        'document' => ['attachment:id,company_ids,legal_entity_id'],
        'finding' => ['how:id,title,title_ar'],
        'rule_drafts' => ['jurisdiction:id,name,name_ar'],
        'source_search' => ['jurisdiction:id,name,name_ar'],
        'law_discovery' => ['jurisdiction:id,name,name_ar'],
    ];

    /** The names of these say who a matter is with, and their own pages ask the same for them. */
    private const NAME_A_PARTY = ['letter', 'risk', 'case', 'recall'];

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly CorrespondenceSearch $letters,
    ) {}

    /**
     * @param  list<int>  $ids
     * @return array<int, array{title: ?string, title_ar: ?string, to: ?string}> by number
     */
    public function of(string $kind, array $ids, User $reader): array
    {
        if ($ids === [] || ! LegalRecords::has($kind)) {
            return [];
        }

        $companies = $this->companies->grantedIds();
        $asked = $kind === 'letter' ? $this->letters->reached(null, $companies) : LegalRecords::get($kind)->model::query();

        /** @var Collection<int, Model> $rows */
        $rows = $asked->with(self::NAMED_FROM[$kind] ?? [])->whereKey(array_values(array_unique($ids)))->get();
        $named = [];

        foreach ($rows as $row) {
            // Not every kind stands under a company or an entity, and asking a record for a column it has not got is an error.
            $company = $row->getAttributes()['company_id'] ?? null;

            // A letter has been asked for with its own rule about companies already.
            if ($company !== null && $kind !== 'letter' && ! in_array((int) $company, $companies, true)) {
                continue;
            }

            // Some registers are open only to whoever may read who is who.
            if ($row instanceof ComplianceRecord && ! $reader->hasPermission(ComplianceModuleRegistry::get((string) $row->module_key)->permission ?? Permissions::LEGAL_VIEW)) {
                continue;
            }

            [$title, $arabic] = $this->nameOf($kind, $row, $reader);
            $entity = $row instanceof LegalEntity ? (int) $row->id : ($row->getAttributes()['legal_entity_id'] ?? null);
            $named[(int) $row->getKey()] = [
                'title' => $title,
                'title_ar' => $arabic ?? $title,
                // Work has no page of its own. It is found on the list of whoever holds it.
                'to' => RecordPage::of($row instanceof Task ? '/legal/inbox?task='.$row->id : RecordPage::about($row), $entity === null ? null : (int) $entity),
            ];
        }

        return $named;
    }

    /** @return array{0: ?string, 1: ?string} */
    private function nameOf(string $kind, Model $row, User $reader): array
    {
        $parties = $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);
        $needed = LegalRecords::get($kind)->permission;

        if ((in_array($kind, self::NAME_A_PARTY, true) && ! $parties) || ($needed !== null && ! $reader->hasPermission($needed))) {
            return [null, null];
        }

        return match (true) {
            // A version is known by the rule it is one of.
            $row instanceof LegalRuleVersion => [$row->rule?->title, $row->rule?->title_ar],
            $row instanceof LegalObligation => self::withPeriod($row->called(), $row->period_key),
            $row instanceof LegalFiling => self::withPeriod(
                $row->obligation?->called() ?? ['en' => (string) $row->form_code, 'ar' => (string) $row->form_code],
                $row->period_to?->toDateString(),
            ),
            $row instanceof LegalOfficerProposal => array_values(OfficerProposals::say($row)['title']),
            $row instanceof BooksAuditFinding => [$row->how?->title, $row->how?->title_ar],
            $row instanceof LegalSourceChange => [$row->source?->name, $row->source?->name_ar],
            // Known by the subject it was asked on and the place whose law it is.
            $row instanceof LegalRuleResearchRun, $row instanceof LegalSourceSearch => self::withPlace(RuleCitation::topics()[$row->topic] ?? ['en' => (string) $row->topic, 'ar' => (string) $row->topic], $row->jurisdiction),
            // Some decisions are about people, and their titles say who.
            $row instanceof LegalGovernanceAct => $row->isSensitive() && ! $parties ? [null, null] : [$row->title, $row->title_ar],
            $row instanceof LegalDocument => DocumentDisclosure::visibleTo($reader)->showsWordsOf($row)
                && ($row->attachment === null || $row->attachment->stillReadableBy($this->companies->grantedIds()))
                ? [$row->title, $row->title_ar] : [null, null],
            // A template names nobody. A draft is of one contract, and is called after it.
            $row instanceof LegalContractText => $row->isDraft() && ! $parties ? [null, null] : [$row->title, $row->title_ar],
            $row instanceof Task => WorkIsAbout::to($reader)->isClosed($row)
                ? [null, null] : [$row->title, $row->title],
            $row instanceof LegalEntity => [$row->displayName('en'), $row->displayName('ar')],
            $row instanceof LegalEntityRegistration => self::registration($row, $reader),
            default => [self::first($row, ['title', 'subject', 'name', 'label']), self::first($row, ['title_ar', 'subject_ar', 'name_ar', 'label_ar'])],
        };
    }

    /**
     * @param  array{en: string, ar: string}  $called
     * @return array{0: string, 1: string}
     */
    private static function withPeriod(array $called, ?string $period): array
    {
        return [
            $period === null ? $called['en'] : $called['en'].', '.PeriodName::dayOrWords($period, 'en'),
            $period === null ? $called['ar'] : $called['ar'].'، '.PeriodName::dayOrWords($period, 'ar'),
        ];
    }

    /**
     * @param  array{en: string, ar: string}  $called
     * @return array{0: string, 1: string}
     */
    private static function withPlace(array $called, ?Jurisdiction $place): array
    {
        return $place === null ? [$called['en'], $called['ar']] : [$called['en'].', '.$place->displayName('en'), $called['ar'].'، '.$place->displayName('ar')];
    }

    /** By its kind. Which tax one is for is told to whoever may see tax registrations. @return array{0: string, 1: string} */
    private static function registration(LegalEntityRegistration $row, User $reader): array
    {
        $kind = RegistrationDisclosure::visibleTo($reader)->shown($row)['kind'];
        $said = static fn (string $in): string => LegalRegistrationKind::isKnown((string) $kind)
            ? (string) __('legal_entities.registration_kinds.'.$kind, [], $in) : (string) $kind;

        return $kind === null ? RegistrationDisclosure::called() : [$said('en'), $said('ar')];
    }

    /** @param  list<string>  $columns */
    private static function first(Model $row, array $columns): ?string
    {
        foreach ($columns as $column) {
            if (is_string($value = $row->getAttributes()[$column] ?? null) && trim($value) !== '') {
                return $value;
            }
        }

        return null;
    }
}
