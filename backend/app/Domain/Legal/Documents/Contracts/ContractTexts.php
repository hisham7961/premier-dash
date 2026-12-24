<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Contracts;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Documents\Contracts\ContractVocabulary as Words;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Models\Approval;
use App\Models\ComplianceRecord;
use App\Models\LegalContractText;
use App\Models\LegalContractTextVersion;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writing contracts: the templates the business keeps, and the drafts made from them.
 *
 * A draft begins as an approved template with its places filled from what is on record. What is not on
 * record stays open under its name, and a draft with an open place is approved by nobody. Every change
 * is a new version, and an approval is of one version and no other.
 *
 * Nothing here sends a contract or signs one, and there is no setting that adds it. Approved means that
 * a person may take the words outside; signing is an act of its own on the paper that comes back.
 */
final readonly class ContractTexts
{
    public const OPERATION = ApprovalOperation::CONTRACT_TEXT_APPROVE;

    /** A draft names the other side, so nobody writes one they could not read back. */
    private const NEEDED = [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES];

    public function __construct(
        private LegalEntityContext $entities,
        private ContractClauses $clauses,
        private PlacesOnRecord $record,
        private WordsAClause $model,
        private KeepsDraftPapers $papers,
        private DocumentRegister $documents,
        private ApprovalGate $approvals,
        private AuditLogger $audit,
    ) {}

    /**
     * A template in the business's own words.
     *
     * @param  array<string, mixed>  $said  contract_type, language, title, title_ar, clauses
     * @return array{0: LegalContractText|null, 1: list<string>}
     */
    public function write(LegalEntity $entity, array $said, User $by): array
    {
        if (! $this->entities->isGranted((int) $entity->id)) {
            return [null, ['unknown:legal_entity']];
        }

        [$clauses, $problems] = $this->clauses->shaped($entity, array_values((array) ($said['clauses'] ?? [])), [], $by);
        [$titles, $unnamed] = self::titles($said['title'] ?? null, $said['title_ar'] ?? null);
        $problems = [...$problems, ...$unnamed];

        return $problems !== [] ? [null, $problems] : self::together(function () use ($entity, $said, $titles, $clauses, $by): array {
            $text = LegalContractText::query()->create([
                'legal_entity_id' => (int) $entity->id,
                'kind' => Words::TEMPLATE,
                'contract_type' => $said['contract_type'],
                'language' => $said['language'],
                ...$titles,
                'created_by' => $by->id,
            ]);
            $this->keep($text, $clauses, [], Words::WRITTEN, $by);

            return [$text->refresh(), []];
        });
    }

    /**
     * A draft of one contract, from the version of a template that is in use.
     *
     * @param  array<string, mixed>  $said  language, title, title_ar, places
     * @return array{0: LegalContractText|null, 1: list<string>}
     */
    public function begin(LegalContractText $template, ?ComplianceRecord $entry, array $said, User $by): array
    {
        $entity = $template->legalEntity;
        $from = ContractStanding::inUse($template);
        $language = (string) ($said['language'] ?? $template->language);

        $problems = array_values(array_filter([
            $this->entities->isGranted((int) $template->legal_entity_id) ? null : 'unknown:legal_entity',
            ! $template->isTemplate() || $from === null ? 'template_not_in_use' : null,
            in_array($language, Words::LANGUAGES, true) && in_array($template->language, [$language, Words::BOTH], true) ? null : 'template_not_in_that_language',
            $entry === null ? null : self::whyNotFor($entry, $template),
            $entry !== null && $this->isBeingDrafted($entry) ? 'already_being_drafted' : null,
            ($lack = $by->firstMissing(self::NEEDED)) === null ? null : 'needs:'.$lack,
        ]));

        if ($problems !== [] || $from === null) {
            return [null, $problems];
        }

        $clauses = array_map(static fn (array $clause): array => [
            ...$clause,
            // A paper in one language has the other nowhere, not even where nobody looks.
            ...($language === Words::ENGLISH ? ['heading_ar' => null, 'text_ar' => null] : []),
            ...($language === Words::ARABIC ? ['heading' => null, 'text' => null] : []),
            'by' => Words::BY_TEMPLATE, 'model' => null, 'taken_over' => null,
        ], (array) $from->clauses);

        [$clauses, $filled] = $this->fillIn($clauses, $entity, $entry, (array) ($said['places'] ?? []), $by);
        [$titles, $unnamed] = self::titles($said['title'] ?? null, $said['title_ar'] ?? null);
        // Named as its entry is in the register, which names nobody, until somebody writes a better one.
        $titles = $unnamed === [] ? $titles : [
            'title' => mb_substr((string) ($entry->label ?? $template->title), 0, 255),
            'title_ar' => mb_substr((string) ($entry?->label_ar ?? $entry->label ?? $template->title_ar), 0, 255),
        ];

        try {
            return self::together(function () use ($template, $entry, $from, $language, $titles, $clauses, $filled, $by): array {
                $text = LegalContractText::query()->create([
                    'legal_entity_id' => (int) $template->legal_entity_id,
                    'kind' => Words::DRAFT,
                    'contract_type' => $template->contract_type,
                    'language' => $language,
                    ...$titles,
                    'template_version_id' => $from->id,
                    'compliance_record_id' => $entry?->id,
                    'created_by' => $by->id,
                ]);
                $this->keep($text, $clauses, $filled, Words::COMPOSED, $by);

                return [$text->refresh(), []];
            });
        } catch (UniqueConstraintViolationException) {
            // Somebody else began it while this was being put together.
            return [null, ['already_being_drafted']];
        }
    }

    /**
     * The next version, as a person wrote it.
     *
     * @param  list<array<string, mixed>>  $given
     * @return array{0: LegalContractTextVersion|null, 1: list<string>}
     */
    public function save(LegalContractText $text, array $given, int $basedOn, User $by): array
    {
        return $this->change($text, $basedOn, $by, function (LegalContractTextVersion $latest) use ($text, $given, $by): array {
            [$clauses, $problems] = $this->clauses->shaped($text->legalEntity, $given, (array) $latest->clauses, $by, self::everClauses($text));

            return $problems !== [] ? [null, $problems] : [[$clauses, (array) $latest->filled, Words::WRITTEN], []];
        });
    }

    /**
     * Fill open places: those a person typed, and every one that is on record by now.
     *
     * @param  list<array<string, mixed>>  $typed  name, value, value_ar
     * @return array{0: LegalContractTextVersion|null, 1: list<string>}
     */
    public function fill(LegalContractText $text, array $typed, int $basedOn, User $by): array
    {
        return $this->change($text, $basedOn, $by, function (LegalContractTextVersion $latest) use ($text, $typed, $by): array {
            if (! $text->isDraft()) {
                return [null, ['a_template_keeps_its_places']];
            }

            [$clauses, $filled] = $this->fillIn((array) $latest->clauses, $text->legalEntity, $text->record, $typed, $by, (array) $latest->filled);

            return [[$clauses, $filled, Words::FILLED], []];
        });
    }

    /**
     * Put one clause in the words of a model, marked as such.
     *
     * @return array{0: LegalContractTextVersion|null, 1: list<string>}
     */
    public function word(LegalContractText $text, string $key, string $says, int $basedOn, User $by): array
    {
        $clause = array_column((array) $text->latestVersion?->clauses, null, 'key')[$key] ?? null;
        $says = trim((string) preg_replace('/\s+/u', ' ', $says));
        // Whoever may not read the names is told that and nothing more, or a guess at one would be answered.
        $problems = $this->whyNot($text, $basedOn, $by) ?: ($clause === null
            ? ['unknown_clause']
            : $this->whyNotToldTo($text, [(string) $clause['heading'], (string) $clause['heading_ar'], $says], $by));

        if ($clause === null || $problems !== []) {
            return [null, $problems];
        }

        // Asked before anything is held: a model takes as long as it takes.
        $said = $this->model->word(new ClauseAsked(
            contract: self::typeInWords((string) $text->contract_type),
            heading: (string) ($clause['heading'] ?? $clause['heading_ar']),
            says: $says,
            languages: Words::writtenIn((string) $text->language),
        ), $by);

        $problem = $said->problem ?? ClauseReading::problemWith($said, Words::writtenIn((string) $text->language));

        return $problem !== null ? [null, [$problem]] : $this->change($text, $basedOn, $by, static function (LegalContractTextVersion $latest) use ($key, $said): array {
            $clauses = array_map(static fn (array $one): array => $one['key'] !== $key ? $one : [
                ...$one, 'text' => $said->text, 'text_ar' => $said->textAr,
                'by' => Words::BY_MODEL, 'model' => $said->model, 'taken_over' => null,
            ], (array) $latest->clauses);

            return [[$clauses, (array) $latest->filled, Words::WORDED], []];
        });
    }

    /**
     * Somebody read what a model wrote and makes it the business's own.
     *
     * @return array{0: LegalContractTextVersion|null, 1: list<string>}
     */
    public function takeOver(LegalContractText $text, string $key, int $basedOn, User $by): array
    {
        return $this->change($text, $basedOn, $by, static function (LegalContractTextVersion $latest) use ($key, $by): array {
            if (! in_array($key, ContractClauses::byModel((array) $latest->clauses), true)) {
                return [null, ['not_in_the_words_of_a_model']];
            }

            $clauses = array_map(static fn (array $one): array => $one['key'] !== $key ? $one : [
                ...$one, 'by' => Words::BY_PERSON, 'taken_over' => ContractClauses::takenOverBy($by),
            ], (array) $latest->clauses);

            return [[$clauses, (array) $latest->filled, Words::TAKEN_OVER], []];
        });
    }

    /**
     * Why the words as they stand could not be put up for approval, or nothing.
     *
     * @return list<string>
     */
    public function unfinished(LegalContractText $text): array
    {
        $latest = $text->latestVersion;
        $clauses = (array) $latest?->clauses;
        $open = ContractClauses::open($clauses, (string) $text->language);

        return array_keys(array_filter([
            'open_places' => $text->isDraft() && $open['places'] !== [],
            'unwritten' => $open['unwritten'] !== [],
            'by_a_model' => ContractClauses::byModel($clauses) !== [],
            'rule_not_in_force' => $this->clauses->onRulesNoLongerInForce($text->legalEntity, $clauses) !== [],
        ]));
    }

    /** @return array{0: Approval|null, 1: list<string>} */
    public function askForApproval(LegalContractText $text, User $by, ?string $note = null): array
    {
        $latest = $text->latestVersion;
        $problems = $this->whyNot($text, (int) $latest?->version, $by) ?: $this->unfinished($text);
        $stands = ContractStanding::of($text);

        if ($problems !== [] || $latest === null) {
            return [null, $problems];
        }

        // Approved by somebody who may not any more, a draft cannot go to be signed on it and is asked about again.
        if ($stands === Words::AWAITING_APPROVAL || ($stands === Words::APPROVED && $latest->approval !== null && $this->approvals->stillGivenBy($latest->approval))) {
            return [null, [$stands === Words::APPROVED ? 'already_approved' : 'already_asked']];
        }

        return self::together(function () use ($text, $latest, $by, $note): array {
            [$approval, $refused] = $this->approvals->request(
                self::OPERATION, $by, ContractStanding::payloadFor($text, $latest),
                legalEntityId: (int) $text->legal_entity_id,
                subjectType: LegalContractText::class,
                subjectId: (int) $text->id,
                subjectVersion: 'version '.$latest->version,
                note: $note,
                idempotencyKey: 'contract-text:'.$text->id.':'.$latest->version,
            );

            if ($approval !== null) {
                $text->forceFill(['approval_id' => $approval->id])->save();
                $this->note('approval_requested', $text, $by, ['version' => (int) $latest->version, 'approval_id' => (int) $approval->id]);
            }

            return [$approval, $refused];
        });
    }

    /**
     * End it without a contract: a template that is no longer used, a draft that came to nothing.
     *
     * @return array{0: LegalContractText|null, 1: list<string>}
     */
    public function putAside(LegalContractText $text, string $because, User $by): array
    {
        $because = trim($because);
        $problems = $because === '' ? ['why_missing'] : $this->whyNot($text, (int) $text->latestVersion?->version, $by);

        return $problems !== [] ? [null, $problems] : $this->end($text, ['ended_because' => mb_substr($because, 0, 500)], 'put_aside', $because, $by);
    }

    /**
     * The contract came back signed and is on file. The draft has done its work.
     *
     * @return array{0: LegalContractText|null, 1: list<string>}
     */
    public function signedAs(LegalContractText $text, int $paperId, User $by): array
    {
        $paper = LegalDocument::query()->openToWhoeverAsks()
            ->where('legal_entity_id', $text->legal_entity_id)
            ->where('state', LegalDocument::ACTIVE)->where('classification', 'contract')
            // What has passages taken out of it is not what was signed.
            ->whereNull('redacted_from_id')
            ->find($paperId);

        $problems = array_values(array_filter([
            $text->isDraft() ? null : 'not_a_draft',
            ContractStanding::of($text) === Words::APPROVED ? null : 'not_approved',
            $paper === null ? 'unknown_paper' : null,
        ]));
        $problems = $problems !== [] ? $problems : $this->whyNot($text, (int) $text->latestVersion?->version, $by);

        return $problems !== [] ? [null, $problems] : $this->end(
            $text, ['signed_document_id' => $paper?->id], 'signed_paper_named', (string) __('legal_contracts.paper.signed_since', locale: 'en'), $by,
        );
    }

    /**
     * The paper of the version as it stands. One is made where there is none yet.
     *
     * Asked for after the words are saved, because a page takes its time to print and may not come at
     * all: the version stands without it.
     *
     * @return array{0: LegalDocument|null, 1: list<string>}
     */
    public function paperOf(LegalContractText $text, User $by): array
    {
        $latest = $text->load('latestVersion')->latestVersion;

        return match (true) {
            $latest === null, ! $text->isDraft(), $latest->erased_at !== null, $text->ended_at !== null => [null, ['no_paper_of_it']],
            $latest->legal_document_id !== null => [$latest->loadMissing('paper')->paper, []],
            ($problems = $this->whyNot($text, (int) $latest->version, $by)) !== [] => [null, $problems],
            default => $this->papers->keep($latest->setRelation('text', $text), $by),
        };
    }

    /**
     * Every clause of every version, the newest version first.
     *
     * @return list<array<string, mixed>>
     */
    private static function everClauses(LegalContractText $text): array
    {
        return array_merge(...$text->versions()->orderByDesc('version')->get(['id', 'clauses'])
            ->map(static fn (LegalContractTextVersion $one): array => array_values((array) $one->clauses))->all());
    }

    /**
     * @param  Closure(LegalContractTextVersion): array{0: array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: string}|null, 1: list<string>}  $next
     * @return array{0: LegalContractTextVersion|null, 1: list<string>}
     */
    private function change(LegalContractText $text, int $basedOn, User $by, Closure $next): array
    {
        return self::together(function () use ($text, $basedOn, $by, $next): array {
            // One at a time, so that two people saving at once cannot both be version 4.
            LegalContractText::query()->whereKey($text->id)->lockForUpdate()->first();
            $text->refresh();
            $latest = $text->latestVersion()->first();
            $text->setRelation('latestVersion', $latest);
            $problems = $this->whyNot($text, $basedOn, $by);

            if ($problems !== [] || $latest === null) {
                return [null, $problems];
            }

            [$content, $problems] = $next($latest);

            if ($content === null || $problems !== []) {
                return [null, $problems];
            }

            [$clauses, $filled, $how] = $content;

            return ContractClauses::hashOf($clauses) === $latest->text_sha256 && $how !== Words::TAKEN_OVER
                ? [null, ['nothing_changed']]
                : [$this->keep($text, $clauses, $filled, $how, $by), []];
        });
    }

    /** @return list<string> why this person cannot change it as they see it */
    private function whyNot(LegalContractText $text, int $basedOn, User $by): array
    {
        $latest = $text->latestVersion;

        return array_values(array_filter([
            $this->entities->isGranted((int) $text->legal_entity_id) ? null : 'unknown:legal_entity',
            $text->ended_at === null ? null : 'ended',
            $latest?->erased_at === null ? null : 'erased',
            (int) $latest?->version === $basedOn ? null : 'changed_meanwhile',
            ($lack = ContractStanding::lackedBy($by, $text, $latest)) === null ? null : 'needs:'.$lack,
        ]));
    }

    /**
     * @param  list<array<string, mixed>>  $clauses
     * @param  list<array<string, mixed>>  $filled
     */
    private function keep(LegalContractText $text, array $clauses, array $filled, string $how, User $by): LegalContractTextVersion
    {
        $open = ContractClauses::open($clauses, (string) $text->language);
        $version = LegalContractTextVersion::query()->create([
            'legal_entity_id' => (int) $text->legal_entity_id,
            'legal_contract_text_id' => (int) $text->id,
            'version' => 1 + (int) LegalContractTextVersion::query()->where('legal_contract_text_id', $text->id)->max('version'),
            'how' => $how,
            'clauses' => $clauses,
            'filled' => $filled,
            'text_sha256' => ContractClauses::hashOf($clauses),
            'open_places' => count($open['places']) + count($open['unwritten']),
            'by_model' => count(ContractClauses::byModel($clauses)),
            'gives_an_amount' => in_array(ContractPlaces::VALUE, array_column($filled, 'place'), true),
            'written_by' => $by->id,
            'written_at' => CarbonImmutable::now(),
        ]);

        // Whoever was asked to approve the earlier words is not left deciding on them.
        if ($text->approval?->isPending() === true) {
            $this->approvals->supersede((int) $text->approval->id, $by, 'the_text_changed');
        }

        // What was done to it and how it stands. Never the words, and never whose names are in them.
        $this->note($how, $text, $by, [
            'version' => (int) $version->version,
            'clauses' => count($clauses),
            'open_places' => (int) $version->open_places,
            'by_model' => (int) $version->by_model,
        ]);

        return $version;
    }

    /**
     * @param  list<array<string, mixed>>  $clauses
     * @param  list<array<string, mixed>>  $typed
     * @param  list<array<string, mixed>>  $before
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function fillIn(array $clauses, LegalEntity $entity, ?ComplianceRecord $entry, array $typed, User $by, array $before = []): array
    {
        $known = array_filter($this->record->about($entity, $entry, $by), static fn (array $one): bool => $one['withheld'] === null);
        $values = ['en' => [], 'ar' => []];
        $given = [];

        foreach ($typed as $one) {
            $name = trim((string) ($one['name'] ?? ''));
            $value = ContractPlaces::value((string) ($one['value'] ?? ''));
            $arabic = ContractPlaces::value((string) ($one['value_ar'] ?? ''));

            if ($name !== '' && $value.$arabic !== '') {
                $key = ContractPlaces::keyOf($name);
                $given[$key ?? ContractPlaces::plain($name)] = [
                    'place' => $key, 'name' => $name,
                    'en' => $value === '' ? $arabic : $value, 'ar' => $arabic === '' ? $value : $arabic,
                    'from' => ['kind' => PlacesOnRecord::TYPED, 'id' => (int) $by->id],
                ];
            }
        }

        foreach ($known as $key => $one) {
            // What a person typed for this contract is what they want it to say.
            $given[$key] ??= ['place' => $key, 'name' => ContractPlaces::called($key)['en'], 'en' => $one['en'], 'ar' => $one['ar'], 'from' => $one['from']];
        }

        $open = array_map(
            static fn (array $place): string => $place['key'] ?? ContractPlaces::plain($place['name']),
            ContractClauses::open($clauses, Words::BOTH)['places'],
        );
        $given = array_intersect_key($given, array_flip($open));

        foreach ($given as $one) {
            $names = $one['place'] === null ? [$one['name']] : array_values(ContractPlaces::called($one['place']));

            foreach ($names as $name) {
                $values['en'][ContractPlaces::plain($name)] = $one['en'];
                $values['ar'][ContractPlaces::plain($name)] = $one['ar'];
            }
        }

        $at = CarbonImmutable::now()->toIso8601String();

        return [
            array_map(static fn (array $clause): array => [
                ...$clause,
                'heading' => ContractPlaces::put($clause['heading'], $values['en']),
                'text' => ContractPlaces::put($clause['text'], $values['en']),
                'heading_ar' => ContractPlaces::put($clause['heading_ar'], $values['ar']),
                'text_ar' => ContractPlaces::put($clause['text_ar'], $values['ar']),
            ], $clauses),
            [...$before, ...array_map(static fn (array $one): array => [...$one, 'at' => $at], array_values($given))],
        ];
    }

    /**
     * Why these words may not go to a model, or nothing.
     *
     * It is told what a clause is about and never whose contract it is. A figure is refused whatever it
     * is: a price, a day and a number of a licence all look the same from here.
     *
     * @param  list<string>  $words
     * @return list<string>
     */
    private function whyNotToldTo(LegalContractText $text, array $words, User $by): array
    {
        $said = ContractPlaces::plain(implode("\n", $words));
        $entity = $text->legalEntity;
        $names = [$entity->name, $entity->name_ar, $entity->short_name];

        foreach ([...array_values($this->record->about($entity, $text->record, $by)), ...(array) $text->latestVersion?->filled] as $one) {
            array_push($names, $one['en'], $one['ar']);
        }

        foreach ((array) $text->record?->fieldValue('parties') as $party) {
            $names[] = is_string($party) ? $party : null;
        }

        $told = array_filter(
            array_map(static fn (?string $name): string => ContractPlaces::plain((string) $name), $names),
            static fn (string $name): bool => mb_strlen($name) > 2 && str_contains($said, $name),
        );

        return array_keys(array_filter([
            'nothing_asked' => trim(end($words) ?: '') === '',
            'names_somebody' => $told !== [] || str_contains($said, '@'),
            'gives_a_figure' => preg_match('/\p{N}/u', $said) === 1,
        ]));
    }

    /**
     * @param  array<string, mixed>  $how
     * @return array{0: LegalContractText|null, 1: list<string>}
     */
    private function end(LegalContractText $text, array $how, string $act, string $because, User $by): array
    {
        return self::together(function () use ($text, $how, $act, $because, $by): array {
            if ($text->approval?->isPending() === true) {
                $this->approvals->supersede((int) $text->approval->id, $by, 'the_text_was_put_aside');
            }

            $text->forceFill(['ended_at' => CarbonImmutable::now(), 'ended_by' => $by->id, ...$how])->save();

            $paper = LegalDocument::query()
                ->where('legal_entity_id', $text->legal_entity_id)->where('state', LegalDocument::DRAFT)
                ->whereIn('id', $text->versions()->whereNotNull('legal_document_id')->select('legal_document_id'))
                ->first();

            // Its paper says "draft" and is in nobody's way any more. It stays readable as it was.
            $problems = $paper === null ? [] : $this->documents->retire($paper, $because, $by, withItsDraft: true)[1];
            $this->note($act, $text, $by, isset($how['signed_document_id']) ? ['document_id' => (int) $how['signed_document_id']] : []);

            return [$text->refresh(), $problems];
        });
    }

    /** One contract is written in one place. Whoever wants to start again puts the first draft aside. */
    private function isBeingDrafted(ComplianceRecord $entry): bool
    {
        return LegalContractText::query()->drafts()->open()
            ->where('legal_entity_id', $entry->legal_entity_id)->where('compliance_record_id', $entry->id)->exists();
    }

    private static function whyNotFor(ComplianceRecord $entry, LegalContractText $template): ?string
    {
        return match (true) {
            $entry->kind !== 'contract', (int) $entry->legal_entity_id !== (int) $template->legal_entity_id => 'unknown_contract',
            ! $entry->isLive() => 'contract_not_live',
            $template->contract_type !== 'other' && $entry->fieldValue('contract_type') !== $template->contract_type => 'template_is_for_another_kind',
            default => null,
        };
    }

    /** What kind of contract it is, as a model is told. */
    private static function typeInWords(string $type): string
    {
        return (string) __('legal_contracts.types.'.$type, locale: 'en');
    }

    /**
     * A text called one thing is called that in both languages until somebody says otherwise.
     *
     * @return array{0: array{title: string, title_ar: string}, 1: list<string>}
     */
    private static function titles(mixed $title, mixed $titleAr): array
    {
        $title = is_string($title) ? trim($title) : '';
        $titleAr = is_string($titleAr) ? trim($titleAr) : '';

        return [
            ['title' => mb_substr($title === '' ? $titleAr : $title, 0, 255), 'title_ar' => mb_substr($titleAr === '' ? $title : $titleAr, 0, 255)],
            $title.$titleAr === '' ? ['name_missing'] : [],
        ];
    }

    /**
     * Several steps or none of them: a problem in a later one undoes the ones before it.
     *
     * @template T
     *
     * @param  Closure(): array{0: T|null, 1: list<string>}  $steps
     * @return array{0: T|null, 1: list<string>}
     */
    private static function together(Closure $steps): array
    {
        DB::beginTransaction();

        try {
            $answer = $steps();
        } catch (Throwable $broken) {
            DB::rollBack();

            throw $broken;
        }

        if ($answer[1] !== []) {
            DB::rollBack();

            return [null, $answer[1]];
        }

        DB::commit();

        return $answer;
    }

    /** @param  array<string, mixed>  $context */
    private function note(string $act, LegalContractText $text, User $by, array $context = []): void
    {
        $this->audit->log('legal.contract_text.'.$act, $text, [], [
            'legal_entity_id' => (int) $text->legal_entity_id,
            'kind' => (string) $text->kind,
            ...$context,
        ], $by);
    }
}
