<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Knowledge;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Modules\Records\RecordDisclosure;
use App\Domain\Legal\Monitoring\TextComparisons;
use App\Domain\Legal\Monitoring\UncomparedTexts;
use App\Domain\Legal\Worded;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceVersion;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finding a passage of the law this platform holds, and a document of one entity.
 *
 * The two are searched and answered apart. The law is the same text for every reader; what an
 * entity keeps is its own, and a word found there never appears beside the law as if the law had
 * said it. Every passage is cut from the text as it was accepted, with the version it stands in.
 * What was not searched is said, because an empty answer otherwise reads as "there is no such law".
 */
final readonly class KnowledgeSearch
{
    public const MOST_RESULTS = 30;

    /** Letters Arabic writes more than one way, and digits it writes two ways. */
    private const SAME = [
        'ا' => 'اأإآٱ', 'أ' => 'اأإآٱ', 'إ' => 'اأإآٱ', 'آ' => 'اأإآٱ', 'ي' => 'يىئ', 'ى' => 'يىئ', 'ه' => 'هة', 'ة' => 'هة', 'و' => 'وؤ',
        '0' => '0٠', '1' => '1١', '2' => '2٢', '3' => '3٣', '4' => '4٤', '5' => '5٥', '6' => '6٦', '7' => '7٧', '8' => '8٨', '9' => '9٩',
    ];

    /** A passage longer than this is cut around the words that were found. */
    private const LONGEST = 600;

    /**
     * @return array{law: list<array<string, mixed>>, rules: list<array<string, mixed>>, documents: list<array<string, mixed>>, not_searched: list<array{what: string, count: int, en: string, ar: string}>}
     */
    public function find(LegalEntity $entity, string $asked, DocumentDisclosure $disclosure): array
    {
        $words = self::words($asked);

        if ($words === []) {
            return ['law' => [], 'rules' => [], 'documents' => [], 'not_searched' => []];
        }

        [$documents, $masked, $lost] = $this->documents($entity, $words, $disclosure);

        return [
            'law' => $this->law($words, (new EntityClock)->today($entity)->toDateString()),
            'rules' => $this->rules($words),
            'documents' => $documents,
            'not_searched' => $this->notSearched($masked, $lost),
        ];
    }

    /**
     * The words asked for, each as a pattern that finds it however it was written.
     *
     * Every one of them has to be in a text for it to answer. A one-letter word is left out unless
     * it is a number: it is in every text there is.
     *
     * @return list<string>
     */
    public static function words(string $asked): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', trim($asked), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $kept = array_filter($words, static fn (string $word): bool => mb_strlen($word) > 1 || ctype_digit($word));

        return array_values(array_unique(array_map(static fn (string $word): string => implode('', array_map(
            static fn (string $letter): string => isset(self::SAME[$letter]) ? '['.self::SAME[$letter].']' : $letter,
            mb_str_split($word),
        )), array_slice($kept, 0, 8))));
    }

    /**
     * @param  list<string>  $words
     * @param  string  $today  the day it is where the entity is
     * @return list<array<string, mixed>>
     */
    private function law(array $words, string $today): array
    {
        $found = LegalSourceVersion::query()
            ->select('legal_source_versions.*')
            ->selectRaw('premier_text_is_verified(legal_source_versions.id) as is_verified')
            ->where('status', LegalSourceVersion::ACCEPTED)
            ->with(['source.jurisdiction', 'source.authority', 'lastComparison.comparer'])
            ->where(static function (Builder $query) use ($words): void {
                foreach ($words as $word) {
                    $query->whereRaw("(coalesce(original_text, '') || ' ' || coalesce(translation, '') || ' ' || coalesce(article_section, '')) ~* ?", [$word]);
                }
            })
            // The text in force today before one that has been replaced.
            ->orderByRaw('(effective_to is null or effective_to >= ?) desc', [$today])
            ->orderByDesc('effective_from')->orderByDesc('id')
            ->limit(self::MOST_RESULTS)
            ->get();

        return $found->map(static function (LegalSourceVersion $version) use ($words, $today): array {
            $source = $version->source;
            $passage = self::passage((string) $version->original_text, $words);
            $inTranslation = $passage === null;
            $ends = $version->effective_to?->toDateString();

            return [
                'source_id' => (int) $version->legal_source_id,
                'source_version_id' => (int) $version->id,
                'source' => $source?->name,
                'source_ar' => $source?->name_ar ?? $source?->name,
                'authority' => $source?->authority?->name,
                'authority_ar' => $source?->authority?->name_ar ?? $source?->authority?->name,
                'jurisdiction' => RecordDisclosure::place($source?->jurisdiction),
                'version' => $version->version_label,
                'document' => $version->document_identifier ?? $source?->document_identifier,
                'section' => $version->article_section,
                'url' => $source?->url,
                'published_on' => $version->published_on?->toDateString(),
                'effective_from' => $version->effective_from?->toDateString(),
                'effective_to' => $ends,
                'in_force' => ($version->effective_from === null || $version->effective_from->toDateString() <= $today) && ($ends === null || $ends >= $today),
                'passage' => $inTranslation ? self::passage((string) $version->translation, $words) : $passage,
                'language' => $inTranslation ? $version->translation_language : $version->original_language,
                // The words of the law, or somebody's rendering of them. Only one of the two binds.
                'is_a_translation' => $inTranslation && $version->translation !== null,
                'checked_by_a_person' => (bool) $version->is_verified,
                // The same fields under the same names as on the page of its source.
                'is_verified' => (bool) $version->is_verified,
                'comparison' => TextComparisons::told($version->lastComparison),
                'worded' => ['verification_state' => Worded::of('verification', $version->is_verified ? $version->verification_state : UncomparedTexts::saidOf($version))],
                'applicability_note' => $version->applicability_note,
                'exceptions_note' => $version->exceptions_note,
                'interpretation' => $version->interpretation,
            ];
        })->all();
    }

    /**
     * Approved rules whose name or note holds the words, with what each rests on.
     *
     * @param  list<string>  $words
     * @return list<array<string, mixed>>
     */
    private function rules(array $words): array
    {
        return LegalRuleVersion::query()
            ->real()
            ->where('status', LegalRuleVersion::ACTIVE)
            ->whereHas('rule', static function (Builder $rule) use ($words): void {
                foreach ($words as $word) {
                    $rule->whereRaw("(title || ' ' || title_ar || ' ' || coalesce(notes, '')) ~* ?", [$word]);
                }
            })
            ->with(['rule.pack.jurisdiction', 'sourceVersions.source'])
            ->orderByDesc('effective_from')->orderByDesc('id')
            ->limit(self::MOST_RESULTS)
            ->get()
            ->map(static fn (LegalRuleVersion $version): array => [
                'rule_id' => (int) $version->legal_rule_id,
                'rule_version_id' => (int) $version->id,
                'title' => $version->rule?->title,
                'title_ar' => $version->rule?->title_ar,
                'version' => $version->version_label,
                'effective_from' => $version->effective_from?->toDateString(),
                'effective_to' => $version->effective_to?->toDateString(),
                'jurisdiction' => RecordDisclosure::place($version->rule?->pack?->jurisdiction),
                'cites' => $version->sourceVersions->map(static fn (LegalSourceVersion $source): array => [
                    'source_version_id' => (int) $source->id,
                    'source' => $source->source?->name,
                    'source_ar' => $source->source?->name_ar ?? $source->source?->name,
                    'section' => $source->article_section,
                ])->values()->all(),
            ])->all();
    }

    /**
     * This entity's own documents, by what they are called and the reference on them.
     *
     * One whose words the reader may not see is not matched at all: finding it by a name would have
     * given the name away. It is counted instead, and apart from those of a company they do not reach.
     *
     * @param  list<string>  $words
     * @return array{0: list<array<string, mixed>>, 1: int, 2: int}
     */
    private function documents(LegalEntity $entity, array $words, DocumentDisclosure $disclosure): array
    {
        $all = LegalDocument::query()->where('legal_entity_id', $entity->id)->where('state', LegalDocument::ACTIVE);
        $mine = $disclosure->onlyReached(clone $all);
        $lost = $all->count() - (clone $mine)->count();
        $masked = 0;

        if (! $disclosure->parties) {
            $mayNameSomebody = static fn (Builder $query) => $query
                ->whereIn('classification', [...DocumentCategory::NAMES_A_PARTY, DocumentCategory::UNCLASSIFIED])
                ->orWhereNotNull('classification_method');
            $masked = (clone $mine)->where($mayNameSomebody)->count();
            $mine->whereNot($mayNameSomebody);
        }

        foreach ($words as $word) {
            $mine->whereRaw("(title || ' ' || title_ar || ' ' || coalesce(reference, '')) ~* ?", [$word]);
        }

        return [$mine->orderByDesc('id')->limit(self::MOST_RESULTS)->get()->map(static fn (LegalDocument $document): array => [
            'id' => (int) $document->id,
            'title' => (string) $document->title,
            'title_ar' => (string) $document->title_ar,
            'reference' => $document->reference,
            'category' => $document->classification,
            'version' => (int) $document->version,
            'expires_on' => $document->expires_on?->toDateString(),
        ])->all(), $masked, $lost];
    }

    /** @return list<array{what: string, count: int, en: string, ar: string}> */
    private function notSearched(int $masked, int $lost): array
    {
        $accepted = LegalSourceVersion::query()->where('status', LegalSourceVersion::ACCEPTED);
        $lines = [];

        if (! (clone $accepted)->whereNotNull('original_text')->exists()) {
            $lines[] = ['what' => 'no_law_on_file', 'count' => 0,
                'en' => 'No legal text has been accepted here yet, so there is no law to search.',
                'ar' => 'لم يُعتمد هنا أي نص قانوني بعد، فلا يوجد قانون يُبحث فيه.'];
        }

        if (($pointers = (clone $accepted)->whereNull('original_text')->count()) > 0) {
            $lines[] = ['what' => 'text_not_held', 'count' => $pointers,
                'en' => 'Some sources only point to a document. Their words are not held here, so they were not searched.',
                'ar' => 'بعض المصادر تشير إلى مستند فقط. نصوصها غير محفوظة هنا، فلم يشملها البحث.'];
        }

        if ($masked > 0) {
            $lines[] = ['what' => 'documents_withheld', 'count' => $masked,
                'en' => 'Some documents can name people you may not see, so they were not searched.',
                'ar' => 'قد تذكر بعض المستندات أشخاصاً لا تملك صلاحية الاطلاع عليهم، فلم يشملها البحث.'];
        }

        if ($lost > 0) {
            $lines[] = ['what' => 'documents_of_another_company', 'count' => $lost,
                'en' => 'Some documents belong to a company you no longer reach, so they were not searched.',
                'ar' => 'تنتمي بعض المستندات إلى شركة لم تعد تصل إليها، فلم يشملها البحث.'];
        }

        // A file is found by its title and its reference. What is written inside it is not looked at.
        $lines[] = ['what' => 'inside_files', 'count' => 0,
            'en' => 'Documents were searched by title and reference, not by what is written inside them.',
            'ar' => 'جرى البحث في المستندات بالعنوان والمرجع، لا بما هو مكتوب داخلها.'];

        return $lines;
    }

    /**
     * The paragraph that holds the most of the words, cut from the text and never rewritten.
     *
     * @param  list<string>  $words
     */
    private static function passage(string $text, array $words): ?string
    {
        $best = null;
        $most = 0;

        foreach (preg_split('/\R{1,}/u', $text) ?: [] as $paragraph) {
            $held = count(array_filter($words, static fn (string $word): bool => preg_match('/'.$word.'/iu', $paragraph) === 1));

            if ($held > $most) {
                [$best, $most] = [trim($paragraph), $held];
            }
        }

        if ($best === null || mb_strlen($best) <= self::LONGEST) {
            return $best;
        }

        // Found in bytes, cut in characters, and marked as cut at whichever end it was.
        preg_match('/'.implode('|', $words).'/iu', $best, $at, PREG_OFFSET_CAPTURE);
        $from = max(0, mb_strlen(substr($best, 0, (int) ($at[0][1] ?? 0))) - 120);

        return ($from > 0 ? '… ' : '').trim(mb_substr($best, $from, self::LONGEST)).($from + self::LONGEST < mb_strlen($best) ? ' …' : '');
    }
}
