<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Correspondence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Legal\Documents\Reading\Passages;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Products\ProductCaseInTheOpen;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalEntityFact;
use App\Models\LegalRuleVersion;
use App\Models\Scopes\PrivilegeScope;

/**
 * Whether each paragraph of a reply rests on something, and whether that something says it.
 *
 * A paragraph names what it rests on: a passage of a document, a document as a whole, the record of
 * the letter being answered or of the case the letter is about, or a rule. This looks. The passage has to be in the document, the rule
 * has to be in force, and every figure in the paragraph has to be a figure of what it cites. Where
 * that fails the paragraph is kept and marked, because an owner may well state something no file
 * shows, and whoever approves the letter has to see which sentences those are.
 *
 * What it cannot do is judge whether a sentence is a fair account of its source. That is the
 * approver's reading, and nothing here claims it.
 */
final class StatementSupport
{
    /** Says something about the business, the letter or the law. */
    public const STATEMENT = 'statement';

    /** A greeting, a reference line, a closing. It claims nothing, and is held to that. */
    public const WORDING = 'wording';

    /** A place where somebody still has to write. A letter with one in it cannot be approved. */
    public const GAP = 'gap';

    /** @var list<string> */
    public const KINDS = [self::STATEMENT, self::WORDING, self::GAP];

    public const DOCUMENT = 'document';

    public const LETTER = 'letter';

    public const RULE = 'rule';

    /** The report of harm or the recall the letter is about, as everybody who may open it reads it. */
    public const ABOUT = 'case';

    /** @var list<string> */
    public const SOURCES = [self::DOCUMENT, self::LETTER, self::RULE, self::ABOUT];

    public const NO_SOURCE = 'no_source';

    public const PASSAGE_NOT_FOUND = 'passage_not_found';

    public const FIGURE_NOT_IN_SOURCE = 'figure_not_in_source';

    /** There are no words to check against: a picture nobody could read, or words since removed. */
    public const SOURCE_NOT_READ = 'source_not_read';

    public const RULE_NOT_IN_FORCE = 'rule_not_in_force';

    public const DOCUMENT_NOT_CURRENT = 'document_not_current';

    /** Marked privileged since. Said without that word, which some readers may not be told. */
    public const DOCUMENT_NOT_FOR_SENDING = 'document_not_for_sending';

    /** @var list<string> */
    public const REASONS = [
        self::NO_SOURCE, self::PASSAGE_NOT_FOUND, self::FIGURE_NOT_IN_SOURCE,
        self::SOURCE_NOT_READ, self::RULE_NOT_IN_FORCE, self::DOCUMENT_NOT_CURRENT, self::DOCUMENT_NOT_FOR_SENDING,
    ];

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly RulesInForce $rules = new RulesInForce,
    ) {}

    /**
     * The paragraphs as they are to be kept, each with what was found, and what refuses the saving.
     *
     * A source that is not there to cite refuses the saving. Words carried over from an earlier letter
     * keep their place without it, and are said to rest on nothing.
     *
     * @param  list<array<string, mixed>>  $paragraphs
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    public function check(LegalCorrespondence $reply, array $paragraphs, bool $carriedOver = false): array
    {
        $reply->loadMissing(['authority', 'legalEntity', 'events', 'repliesTo.authority', 'repliesTo.legalEntity', 'repliesTo.events']);
        $kept = [];
        $problems = [];

        foreach (array_values($paragraphs) as $paragraph) {
            $kind = (string) ($paragraph['kind'] ?? self::STATEMENT);
            $text = self::words($paragraph['text'] ?? null);
            $textAr = self::words($paragraph['text_ar'] ?? null);

            if ($kind === self::GAP && ($text !== null || $textAr !== null)) {
                // Somebody wrote in it, so it is a gap no longer.
                $kind = self::STATEMENT;
            }

            if ($kind === self::GAP) {
                $kept[] = ['kind' => $kind, 'text' => null, 'text_ar' => null, 'about' => $paragraph['about'] ?? null, 'rests_on' => [], 'supported' => null, 'unsupported_because' => []];

                continue;
            }

            if ($text === null && $textAr === null) {
                $problems[] = 'required:text';

                continue;
            }

            [$sources, $corpus, $reasons, $refused] = $this->sources($reply, (array) ($paragraph['rests_on'] ?? []));
            $problems = [...$problems, ...($carriedOver ? [] : $refused)];

            if ($kind === self::WORDING) {
                // It cites nothing, so its figures have to be the letter's own.
                $corpus = [...$corpus, $this->recordOf($reply), ...($reply->repliesTo === null ? [] : [$this->recordOf($reply->repliesTo)])];
            } elseif ($sources === []) {
                $reasons[] = ['why' => self::NO_SOURCE];
            }

            if ($kind === self::WORDING || $sources !== []) {
                $strange = array_values(array_unique([
                    ...Figures::in((string) $text)->notIn($corpus),
                    ...Figures::in((string) $textAr)->notIn($corpus),
                ]));

                if ($strange !== []) {
                    $reasons[] = ['why' => self::FIGURE_NOT_IN_SOURCE, 'figures' => $strange];
                }
            }

            $kept[] = [
                'kind' => $kind,
                'text' => $text,
                'text_ar' => $textAr,
                'rests_on' => $sources,
                // A greeting needs no support. One that brings in a figure of its own does.
                'supported' => $reasons === [] ? ($kind === self::WORDING ? null : true) : false,
                'unsupported_because' => $reasons,
            ];
        }

        if ($kept === [] && $problems === []) {
            $problems[] = 'required:paragraphs';
        }

        return [$kept, array_values(array_unique($problems))];
    }

    /**
     * Saved paragraphs, less the support of any paper that was marked privileged since.
     *
     * What such a paper says is not for sending, so a statement that leaned on it leans on nothing until
     * somebody writes it again or lifts the marker. Every reader gets the same answer, because an
     * approval is bound to it.
     *
     * @param  list<array<string, mixed>>  $paragraphs
     * @return list<array<string, mixed>>
     */
    public static function whileItIsHere(array $paragraphs): array
    {
        $cited = collect($paragraphs)->flatMap(static fn (array $paragraph): array => $paragraph['rests_on'] ?? [])->pluck('document_id')->filter()->unique();
        $kept = $cited->isEmpty() ? [] : LegalDocument::query()
            ->withoutGlobalScope(PrivilegeScope::class)
            ->whereKey($cited->all())
            ->whereNotNull('privileged_at')
            ->pluck('id')
            ->all();

        return $kept === [] ? $paragraphs : array_map(
            static fn (array $paragraph): array => array_intersect(array_column($paragraph['rests_on'] ?? [], 'document_id'), $kept) === [] ? $paragraph : [
                'supported' => false,
                'unsupported_because' => [...($paragraph['unsupported_because'] ?? []), ['why' => self::DOCUMENT_NOT_FOR_SENDING]],
            ] + $paragraph,
            $paragraphs,
        );
    }

    /** @param  list<array<string, mixed>>  $paragraphs  as {@see whileItIsHere()} gives them */
    public static function leansOnWhatMayNotGo(array $paragraphs): bool
    {
        return collect($paragraphs)->contains(static fn (array $paragraph): bool => in_array(
            self::DOCUMENT_NOT_FOR_SENDING, array_column($paragraph['unsupported_because'] ?? [], 'why'), true,
        ));
    }

    /** @param  list<array<string, mixed>>  $paragraphs */
    public static function unsupportedAmong(array $paragraphs): int
    {
        return count(array_filter($paragraphs, static fn (array $paragraph): bool => ($paragraph['supported'] ?? null) === false));
    }

    /**
     * @param  list<array<string, mixed>>  $cited
     * @return array{0: list<array<string, mixed>>, 1: list<string>, 2: list<array<string, mixed>>, 3: list<string>}
     *                                                                                                               the sources as kept, what they say, why they fall short, and what is not there to cite at all
     */
    private function sources(LegalCorrespondence $reply, array $cited): array
    {
        $kept = [];
        $corpus = [];
        $reasons = [];
        $refused = [];

        foreach ($cited as $source) {
            $found = match ((string) ($source['kind'] ?? '')) {
                self::DOCUMENT => $this->document($reply, $source),
                self::LETTER => $this->letter($reply),
                self::RULE => $this->rule($reply, (int) ($source['rule_version_id'] ?? 0)),
                self::ABOUT => $this->aboutACase($reply),
                default => 'unknown:source',
            };

            if (is_string($found)) {
                $refused[] = $found;

                continue;
            }

            [$kept[], $says, $why] = $found;
            $corpus = [...$corpus, ...$says];

            if ($why !== null) {
                $reasons[] = ['why' => $why];
            }
        }

        return [$kept, $corpus, $reasons, $refused];
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array{0: array<string, mixed>, 1: list<string>, 2: ?string}|string
     */
    private function document(LegalCorrespondence $reply, array $source): array|string
    {
        $document = LegalDocument::query()
            ->whereKey((int) ($source['document_id'] ?? 0))
            ->where('legal_entity_id', $reply->legal_entity_id)
            ->with('attachment')
            ->first();

        // One the writer cannot open is not there for them to cite, and is not said to exist.
        if ($document === null || ($document->attachment !== null && ! $document->attachment->stillReadableBy($this->companies->grantedIds()))) {
            return 'unknown:document';
        }

        if ($document->privileged_at !== null) {
            return 'privileged:document';
        }

        $reading = LegalDocumentExtraction::query()->where('legal_document_id', $document->id)->orderByDesc('version')->first();
        $words = $reading?->text;
        $quote = self::words($source['quote'] ?? null);
        $passage = $quote === null || $words === null ? null : Passages::find($words, (bool) $reading->paged, $quote);

        $record = array_filter([
            (string) $document->title, (string) $document->title_ar, $document->reference,
            $document->issued_on?->toDateString(), $document->expires_on?->toDateString(),
            ...LegalEntityFact::query()
                ->where('legal_document_id', $document->id)
                ->where('provenance', LegalFactKey::VERIFIED)
                ->whereNull('superseded_by_id')
                ->get()
                ->map(static fn (LegalEntityFact $fact): string => implode(' ', array_filter((array) $fact->value, is_scalar(...))))
                ->all(),
        ]);

        return [
            [
                'kind' => self::DOCUMENT,
                'document_id' => (int) $document->id,
                'version' => (int) $document->version,
                'sha256' => $document->attachment?->sha256,
                'quote' => $quote,
                'page' => $passage?->page,
                'line' => $passage?->line,
            ],
            match (true) {
                $passage !== null => [$passage->words, ...$record],
                $quote !== null => $record,
                default => [...($words === null ? [] : [$words]), ...$record],
            },
            match (true) {
                (string) $document->state !== LegalDocument::ACTIVE => self::DOCUMENT_NOT_CURRENT,
                $quote !== null && $words === null => self::SOURCE_NOT_READ,
                $quote !== null && $passage === null => self::PASSAGE_NOT_FOUND,
                default => null,
            },
        ];
    }

    /** @return array{0: array<string, mixed>, 1: list<string>, 2: ?string}|string */
    private function letter(LegalCorrespondence $reply): array|string
    {
        $answered = $reply->repliesTo;

        return $answered === null
            ? 'unknown:letter'
            : [['kind' => self::LETTER, 'correspondence_id' => (int) $answered->id], [$this->recordOf($answered)], null];
    }

    /** @return array{0: array<string, mixed>, 1: list<string>, 2: ?string}|string */
    private function rule(LegalCorrespondence $reply, int $versionId): array|string
    {
        $version = LegalRuleVersion::query()->with('rule.pack')->find($versionId);
        $rule = $version?->rule;

        // A rule still being written is nobody's law yet, so there is nothing of that number to cite.
        if ($version === null || $rule === null || ! $version->isReadable()) {
            return 'unknown:rule_version';
        }

        $jurisdiction = (int) $rule->pack?->jurisdiction_id;
        $inForce = collect($this->rules->governingOn($jurisdiction, (new EntityClock)->today($reply->loadMissing('legalEntity')->legalEntity)->toDateString(), [(string) $rule->kind])['governing'])
            ->contains(static fn (array $pair): bool => (int) $pair[1]->id === (int) $version->id);

        return [
            [
                'kind' => self::RULE,
                'rule_version_id' => (int) $version->id,
                'rule_key' => (string) $rule->key,
                'title' => (string) $rule->title,
                'title_ar' => (string) $rule->titleIn('ar'),
                'version' => (string) $version->version_label,
            ],
            [(string) $rule->title, (string) $rule->titleIn('ar'), (string) json_encode($version->outcome, JSON_UNESCAPED_UNICODE)],
            $inForce ? null : self::RULE_NOT_IN_FORCE,
        ];
    }

    /** @return array{0: array<string, mixed>, 1: list<string>, 2: ?string}|string */
    private function aboutACase(LegalCorrespondence $letter): array|string
    {
        $case = $letter->recall ?? $letter->adverseEvent;

        return $case === null ? 'unknown:case' : [
            ['kind' => self::ABOUT, 'record_id' => (int) $case->id, 'reference' => (string) $case->reference],
            ProductCaseInTheOpen::saidOf($case),
            null,
        ];
    }

    /** What is recorded about a letter: its number, its dates, what it asked, and the receipts for it. */
    private function recordOf(LegalCorrespondence $letter): string
    {
        return implode("\n", array_filter([
            $letter->authority_reference,
            $letter->issued_on?->toDateString(),
            $letter->received_on?->toDateString(),
            $letter->responseDueOn(),
            $letter->requested_action,
            $letter->requested_action_ar,
            $letter->subject,
            $letter->subject_ar,
            $letter->authority?->name,
            $letter->authority?->name_ar,
            $letter->legalEntity?->name,
            $letter->legalEntity?->name_ar,
            ...$letter->events->flatMap(static fn ($event): array => [$event->proof_reference, $event->proof_received_on?->toDateString()])->all(),
        ]));
    }

    private static function words(mixed $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
