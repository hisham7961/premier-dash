<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Documents\Contracts\ContractBeginnings;
use App\Domain\Legal\Documents\Contracts\ContractClauses;
use App\Domain\Legal\Documents\Contracts\ContractPlaces;
use App\Domain\Legal\Documents\Contracts\ContractStanding;
use App\Domain\Legal\Documents\Contracts\ContractTexts;
use App\Domain\Legal\Documents\Contracts\ContractVocabulary as Vocabulary;
use App\Domain\Legal\Documents\Contracts\PlacesOnRecord;
use App\Domain\Legal\Documents\Contracts\WordsAClause;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\RecordPage;
use App\Models\Approval;
use App\Models\ComplianceRecord;
use App\Models\LegalContractText;
use App\Models\LegalContractTextVersion;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Templates and drafts of contracts as one reader sees them.
 *
 * That there is a draft, how it stands and who worked on it is for whoever may read the centre. What it
 * says is for whoever may read whom it is with, and a price in it for whoever may see prices.
 */
final readonly class ContractTextView
{
    public const WORDS = 'legal_contracts';

    private const ALWAYS_WITH = [...ContractStanding::WITH, 'latestVersion.writer:id,name,deleted_at', 'templateVersion.text:id,legal_entity_id,title,title_ar', 'officerItem'];

    /** What a list has to load with its rows. */
    public const LISTED_WITH = [...self::ALWAYS_WITH, 'record:id,legal_entity_id,module_key,kind,label,label_ar'];

    private const SHOWN_WITH = [
        ...self::ALWAYS_WITH, 'legalEntity', 'record.amounts', 'creator:id,name,deleted_at', 'ender:id,name,deleted_at', 'signedPaper',
        'versions.writer:id,name,deleted_at', 'versions.approval', 'versions.paper',
    ];

    public function __construct(
        private ContractTexts $texts,
        private ContractClauses $clauses,
        private ContractBeginnings $beginnings,
        private PlacesOnRecord $record,
        private WordsAClause $model,
        private ApprovalGate $gate,
    ) {}

    /** A text of another legal person is not found, because that it exists is not theirs to learn. */
    public function admit(LegalEntity $entity, LegalContractText $text): void
    {
        abort_unless((int) $text->legal_entity_id === (int) $entity->id, 404);
    }

    /** @return array<string, mixed> the words both pages need, which are nobody's data */
    public static function vocabulary(): array
    {
        $named = static fn (string $list, array $keys): array => array_map(
            static fn (string $key): array => ['key' => $key, ...Words::name(self::WORDS.'.'.$list.'.'.$key)], $keys,
        );

        return [
            'types' => $named('types', Vocabulary::TYPES),
            'languages' => $named('languages', Vocabulary::LANGUAGES),
            'places' => $named('places', ContractPlaces::KNOWN),
            'headings' => array_map(static fn (array $keys): array => $named('headings', $keys), Vocabulary::HEADINGS),
            'longest_clause' => Vocabulary::LONGEST_CLAUSE,
            'most_clauses' => Vocabulary::MOST_CLAUSES,
        ];
    }

    /** @return array{note: array<string, string>, paper: array<string, string>, one_version: array<string, string>} said on every page of these */
    public static function notes(): array
    {
        return [
            'note' => Words::text(self::WORDS.'.note.nothing_leaves'),
            'paper' => Words::text(self::WORDS.'.note.draft_on_every_page'),
            'one_version' => Words::text(self::WORDS.'.note.approved_is_one_version'),
        ];
    }

    public static function mayWrite(User $reader): bool
    {
        return ! $reader->isFromOutside() && $reader->hasPermission(Permissions::LEGAL_MANAGE_DOCUMENTS);
    }

    /** @return array<string, mixed> */
    public function row(LegalContractText $text, User $reader): array
    {
        $latest = $text->latestVersion;
        $state = ContractStanding::of($text);
        $inUse = $text->isTemplate() ? ContractStanding::inUse($text) : null;
        // What a draft is called says whom it is with, as the title of a contract does.
        $named = $text->isTemplate() || $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);

        return [
            'id' => (int) $text->id,
            'legal_entity_id' => (int) $text->legal_entity_id,
            'kind' => (string) $text->kind,
            'title' => $named ? $text->title : DocumentDisclosure::MASK,
            'title_ar' => $named ? $text->title_ar : DocumentDisclosure::MASK,
            'masked' => ! $named,
            'contract_type' => (string) $text->contract_type,
            'contract_type_label' => Words::name(self::WORDS.'.types.'.$text->contract_type),
            'language' => (string) $text->language,
            'language_label' => Words::name(self::WORDS.'.languages.'.$text->language),
            'state' => $state,
            'state_label' => Words::name(self::WORDS.'.states.'.$state),
            'version' => (int) $latest?->version,
            'version_in_use' => $inUse === null ? null : (int) $inUse->version,
            'open_places' => (int) $latest?->open_places,
            'by_model' => (int) $latest?->by_model,
            ...self::whoWrote($text, $latest),
            'written_at' => $latest?->written_at?->toIso8601String(),
            'template' => $text->templateVersion === null ? null : [
                'id' => (int) $text->templateVersion->legal_contract_text_id,
                'title' => $text->templateVersion->text?->title,
                'title_ar' => $text->templateVersion->text?->title_ar,
                'version' => (int) $text->templateVersion->version,
            ],
            'contract' => self::entry($text->record),
        ];
    }

    /** @return array<string, mixed> one text with everything that can be done about it */
    public function whole(LegalContractText $text, User $reader): array
    {
        $text->load(self::SHOWN_WITH);
        $latest = $text->latestVersion;
        $entity = $text->legalEntity;
        $writes = $latest !== null && $latest->erased_at === null && $text->ended_at === null
            && self::mayWrite($reader) && ContractStanding::lackedBy($reader, $text, $latest) === null;
        // Having a clause worded is a use of the assistant, and is paid for by whoever asks.
        $why = $writes ? MissingPermission::field($reader->firstMissing([Permissions::AI_USE]), $reader) ?? $this->model->whyNot() : null;
        $names = $text->isTemplate() || $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);
        $printed = $text->versions->sortByDesc('version')->first(static fn (LegalContractTextVersion $one): bool => $one->paper !== null);

        return [
            ...$this->row($text, $reader),
            'from_the_officer' => OfficerTrace::of('contract_text', (int) $text->id),
            ...($latest === null ? [] : $this->said($text, $latest, $reader)),
            // What is on record by now for the places that are still open.
            'on_record' => $writes && $text->isDraft() ? $this->onRecord($text, $latest, $reader) : [],
            'in_the_way' => $text->ended_at === null ? Refusal::notes($this->texts->unfinished($text), self::WORDS) : [],
            'approval' => $this->approval($text, $reader),
            'versions' => $text->versions->sortByDesc('version')->map(static fn (LegalContractTextVersion $one): array => self::versionInAList($text, $one))->values()->all(),
            // The newest paper there is, which can be of an earlier version than the words above.
            'paper' => $printed === null ? null : [...(array) self::paperOf($printed->paper), 'of_version' => (int) $printed->version],
            'may_make_its_paper' => $writes && $text->isDraft() && $latest->legal_document_id === null,
            'signed_paper' => self::paperOf($text->signedPaper),
            'ended_at' => $text->ended_at?->toIso8601String(),
            'ended_by' => $text->ender?->name,
            'ended_because' => $names && $latest?->erased_at === null ? $text->ended_because : null,
            'made_by' => $text->isTheOfficers() ? null : $text->creator?->name,
            'may_write' => $writes,
            'rules' => $writes ? array_values($this->clauses->rulesOf($entity)) : [],
            'model' => $writes ? ['can_be_asked' => $why === null, 'why_not' => $why] : null,
        ];
    }

    /** @return array<string, mixed> an earlier version, as it was written */
    public function version(LegalContractText $text, LegalContractTextVersion $version, User $reader): array
    {
        return self::versionInAList($text, $version->loadMissing(['writer:id,name,deleted_at', 'approval']))
            + $this->said($text->loadMissing(['legalEntity', 'record']), $version, $reader);
    }

    /**
     * What can be begun, for the form that begins it. Null for whoever writes nothing here.
     *
     * @return array{templates: list<array<string, mixed>>, contracts: list<array<string, mixed>>, no_draft_because: array{en: string, ar: string}|null}|null
     */
    public function beginnings(LegalEntity $entity, User $reader): ?array
    {
        if (! self::mayWrite($reader)) {
            return null;
        }

        $contracts = $this->beginnings->contracts($entity);
        $begun = $this->beginnings->draftsOf($contracts);

        return [
            'templates' => $this->beginnings->templates($entity)->map(static fn (LegalContractText $one): array => [
                'id' => (int) $one->id,
                'title' => $one->title,
                'title_ar' => $one->title_ar,
                'contract_type' => (string) $one->contract_type,
                'languages' => ContractBeginnings::languagesOf($one),
                'version' => (int) ContractStanding::inUse($one)?->version,
            ])->all(),
            'contracts' => $contracts->map(static fn (ComplianceRecord $one): array => [
                ...(array) self::entry($one),
                'contract_type' => $one->fieldValue('contract_type'),
                'draft_id' => $begun[(int) $one->id] ?? null,
            ])->all(),
            // A template names nobody. A draft does, and is begun by whoever may read whom it is with.
            'no_draft_because' => MissingPermission::field($reader->firstMissing([Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]), $reader),
        ];
    }

    /** @return array<string, mixed> the words of one version, or what a reader lacks for them */
    private function said(LegalContractText $text, LegalContractTextVersion $version, User $reader): array
    {
        $lacks = ContractStanding::lackedBy($reader, $text, $version);
        $clauses = $lacks === null ? (array) $version->clauses : [];
        $open = ContractClauses::open($clauses, (string) $text->language);
        $old = $lacks === null ? array_flip($this->clauses->onRulesNoLongerInForce($text->legalEntity, $clauses)) : [];

        return [
            'withheld_because' => MissingPermission::field($lacks, $reader),
            'erased_at' => $version->erased_at?->toIso8601String(),
            'clauses' => array_map(static fn (array $clause): array => [
                'key' => $clause['key'],
                'heading' => $clause['heading'],
                'heading_ar' => $clause['heading_ar'],
                'text' => $clause['text'],
                'text_ar' => $clause['text_ar'],
                'by' => $clause['by'],
                'by_label' => Words::name(self::WORDS.'.by.'.$clause['by']),
                // It stays said that a model wrote it first, also after somebody made it their own.
                'model' => $clause['model'],
                'taken_over_by' => $clause['taken_over']['name'] ?? null,
                'taken_over_at' => $clause['taken_over']['at'] ?? null,
                'rests_on' => $clause['rests_on'] === null ? null : [
                    ...$clause['rests_on'],
                    'to' => RecordPage::PAGES[LegalRuleVersion::class].$clause['rests_on']['rule_version_id'],
                    'in_force' => ! isset($old[$clause['key']]),
                ],
            ], $clauses),
            'open' => $open,
            'filled' => array_map(fn (array $one): array => [
                'name' => $one['place'] === null ? ['en' => $one['name'], 'ar' => $one['name']] : ContractPlaces::called($one['place']),
                'value' => $one['en'],
                'value_ar' => $one['ar'],
                'from' => Words::name(self::WORDS.'.filled_from.'.$one['from']['kind']),
                'to' => $this->sourceOf($text, (string) $one['from']['kind']),
                'at' => $one['at'],
            ], $lacks === null ? (array) $version->filled : []),
        ];
    }

    /** @return list<array<string, mixed>> for each open place, what is on record for it now, or why it is not said */
    private function onRecord(LegalContractText $text, LegalContractTextVersion $latest, User $reader): array
    {
        $known = $this->record->about($text->legalEntity, $text->record, $reader);
        $said = [];

        foreach (ContractClauses::open((array) $latest->clauses, (string) $text->language)['places'] as $place) {
            $one = $known[$place['key'] ?? ''] ?? null;

            if ($one !== null) {
                $said[] = [
                    'name' => $place['name'],
                    'value' => $one['withheld'] === null ? $one['en'] : null,
                    'value_ar' => $one['withheld'] === null ? $one['ar'] : null,
                    'from' => Words::name(self::WORDS.'.filled_from.'.$one['from']['kind']),
                    'withheld_because' => MissingPermission::field($one['withheld'], $reader),
                ];
            }
        }

        return $said;
    }

    /**
     * Whoever wrote a version. Of a draft the officer drew up the first is its own, and each later one is a person's.
     *
     * @return array{written_by: ?string, by_the_officer: bool}
     */
    private static function whoWrote(LegalContractText $text, ?LegalContractTextVersion $version): array
    {
        $itsOwn = (int) $version?->version === 1 && $text->isTheOfficers();

        return ['written_by' => $itsOwn ? null : $version?->writer?->name, 'by_the_officer' => $itsOwn];
    }

    /** @return array<string, mixed> */
    private static function versionInAList(LegalContractText $text, LegalContractTextVersion $version): array
    {
        return [
            'version' => (int) $version->version,
            'how' => (string) $version->how,
            'how_label' => Words::name(self::WORDS.'.how.'.$version->how),
            ...self::whoWrote($text, $version),
            'written_at' => $version->written_at?->toIso8601String(),
            'open_places' => (int) $version->open_places,
            'by_model' => (int) $version->by_model,
            'approved' => $version->approval?->isApproved() === true,
            'erased_at' => $version->erased_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed>|null the last request about it, whatever became of it */
    private function approval(LegalContractText $text, User $reader): ?array
    {
        $asked = $text->approval?->loadMissing(['requester:id,name', 'decider:id,name']);

        if ($asked === null || $text->latestVersion === null) {
            return null;
        }

        $words = $text->isTemplate() || $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);
        // Nobody says yes to words they may not read.
        $reads = ContractStanding::lackedBy($reader, $text, $text->latestVersion) === null;

        return [
            'id' => (int) $asked->id,
            'operation' => (string) $asked->operation,
            'status' => (string) $asked->status,
            'payload_digest' => (string) $asked->payload_digest,
            'version' => (int) (((array) $asked->payload)['version'] ?? 0),
            'is_of_this_version' => ContractStanding::isAbout($asked, $text->latestVersion),
            'requested_by' => $asked->requester?->name,
            'requested_at' => $asked->requested_at?->toIso8601String(),
            'request_note' => $words ? $asked->request_note : null,
            'decided_by' => $asked->decider?->name,
            'decided_at' => $asked->decided_at?->toIso8601String(),
            // Closed by the platform when the words changed, and the note is then a word for that.
            'decision_note' => $words && $asked->status !== Approval::SUPERSEDED ? $asked->decision_note : null,
            'may_decide' => $reads && $this->gate->mayAnswer($reader, $asked),
            'needs_a_recent_password' => true,
        ];
    }

    private function sourceOf(LegalContractText $text, string $kind): ?string
    {
        return match ($kind) {
            PlacesOnRecord::ENTITY, PlacesOnRecord::FACT => self::pageOf($text->legalEntity, $text),
            PlacesOnRecord::RECORD => self::pageOf($text->record, $text),
            default => null,
        };
    }

    private static function pageOf(?Model $record, LegalContractText $text): ?string
    {
        return $record === null ? null : RecordPage::of(RecordPage::about($record), (int) $text->legal_entity_id);
    }

    /** @return array{id: int, title: string, title_ar: string, to: string|null}|null */
    private static function entry(?ComplianceRecord $record): ?array
    {
        return $record === null ? null : [
            'id' => (int) $record->id,
            'title' => (string) $record->label,
            'title_ar' => (string) ($record->label_ar ?? $record->label),
            'to' => RecordPage::of(RecordPage::about($record), (int) $record->legal_entity_id),
        ];
    }

    /** @return array{id: int, version: int, state: string, to: string|null}|null */
    private static function paperOf(?LegalDocument $paper): ?array
    {
        return $paper === null ? null : [
            'id' => (int) $paper->id,
            'version' => (int) $paper->version,
            'state' => (string) $paper->state,
            'to' => RecordPage::of(RecordPage::about($paper), (int) $paper->legal_entity_id),
        ];
    }
}
