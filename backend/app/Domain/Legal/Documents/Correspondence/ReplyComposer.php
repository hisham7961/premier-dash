<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Correspondence;

use App\Domain\Legal\Documents\Reading\Clause;
use App\Models\LegalAuthority;
use App\Models\LegalCorrespondence;
use App\Models\LegalCorrespondenceRequirement;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalDocumentFinding;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * A first version of a reply, put together from what is on file and from nothing else.
 *
 * It names the letter, repeats each thing it asks for in the letter's own words, and lists what has
 * been found to enclose. It answers nothing. Where an answer belongs it leaves a gap, because the
 * answer is a statement about the business and there is nobody here to make it.
 *
 * Both languages, from the same facts.
 */
final class ReplyComposer
{
    public const VERSION = '1';

    private const MONTHS_AR = [
        1 => 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو',
        'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر',
    ];

    /** @return list<array<string, mixed>> paragraphs, as a person writing one would send them */
    public function compose(LegalCorrespondence $notice): array
    {
        $notice->loadMissing(['authority', 'legalEntity', 'requirements.document.attachment']);

        return [
            self::greeting($notice->authority),
            $this->reference($notice),
            ...$this->answers($notice),
            ...$this->enclosures($notice),
            self::closing($notice->legalEntity),
        ];
    }

    /** @return array<string, mixed> */
    public static function greeting(?LegalAuthority $authority): array
    {
        return $authority === null
            ? self::wording('To whom it may concern,', 'إلى من يهمه الأمر،')
            : self::wording('To: '.$authority->name, 'السادة '.($authority->name_ar ?? $authority->name).' المحترمين،');
    }

    /** @return array<string, mixed> */
    private function reference(LegalCorrespondence $notice): array
    {
        $number = $notice->authority_reference;
        $issued = $notice->issued_on === null ? null : CarbonImmutable::parse($notice->issued_on);
        $received = $notice->received_on === null ? null : CarbonImmutable::parse($notice->received_on);

        return [
            'kind' => StatementSupport::STATEMENT,
            'text' => 'We refer to your letter'
                .($number === null ? '' : ' number '.$number)
                .($issued === null ? '' : ' dated '.$issued->format('j F Y'))
                .($received === null ? '' : ', which we received on '.$received->format('j F Y')).'.',
            'text_ar' => 'بالإشارة إلى كتابكم'
                .($number === null ? '' : ' رقم '.$number)
                .($issued === null ? '' : ' المؤرخ '.self::ar($issued))
                .($received === null ? '' : '، والذي استلمناه بتاريخ '.self::ar($received)).'.',
            'rests_on' => [['kind' => StatementSupport::LETTER]],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function answers(LegalCorrespondence $notice): array
    {
        $asked = $this->asked($notice);

        if ($asked === []) {
            return [self::gap('answer')];
        }

        $out = [];

        foreach ($asked as $source) {
            $words = trim(preg_replace('/\s+/u', ' ', (string) ($source['quote'] ?? $source['words'])) ?? '');

            $out[] = [
                'kind' => StatementSupport::STATEMENT,
                'text' => 'You ask: “'.$words.'”',
                'text_ar' => 'طلبتم ما يلي: «'.$words.'»',
                'rests_on' => [isset($source['quote'])
                    ? ['kind' => StatementSupport::DOCUMENT, 'document_id' => (int) $notice->legal_document_id, 'quote' => $source['quote']]
                    : ['kind' => StatementSupport::LETTER]],
            ];
            $out[] = self::gap('demand');
        }

        return $out;
    }

    /**
     * What the letter asks, from the paper itself where it was read, or as it was recorded.
     *
     * @return list<array{quote?: string, words?: string}>
     */
    private function asked(LegalCorrespondence $notice): array
    {
        $reading = $notice->legal_document_id === null ? null : LegalDocumentExtraction::query()
            ->where('legal_document_id', $notice->legal_document_id)
            ->orderByDesc('version')
            ->first();

        $quotes = $reading === null ? collect() : LegalDocumentFinding::query()
            ->where('legal_document_extraction_id', $reading->id)
            ->where('clause', Clause::DEMAND)
            ->where('found', true)
            ->where('review_state', '<>', LegalDocumentFinding::REJECTED)
            ->orderBy('cited_page')
            ->orderBy('cited_line')
            ->pluck('quote');

        if ($quotes->isNotEmpty()) {
            return $quotes->map(static fn (?string $quote): array => ['quote' => (string) $quote])->all();
        }

        return $notice->requested_action === null ? [] : [['words' => (string) $notice->requested_action]];
    }

    /** @return list<array<string, mixed>> */
    private function enclosures(LegalCorrespondence $notice): array
    {
        $out = [];

        foreach ($notice->requirements as $item) {
            /** @var LegalCorrespondenceRequirement $item */
            if ($item->isAnswered()) {
                $paper = $item->document;
                $dated = $paper->issued_on === null ? null : CarbonImmutable::parse($paper->issued_on);

                $out[] = [
                    'kind' => StatementSupport::STATEMENT,
                    'text' => 'We enclose: '.$paper->title
                        .($paper->reference === null ? '' : ', number '.$paper->reference)
                        .($dated === null ? '' : ', dated '.$dated->format('j F Y')).'.',
                    'text_ar' => 'نرفق لكم: '.($paper->title_ar ?? $paper->title)
                        .($paper->reference === null ? '' : '، رقم '.$paper->reference)
                        .($dated === null ? '' : '، بتاريخ '.self::ar($dated)).'.',
                    'rests_on' => [['kind' => StatementSupport::DOCUMENT, 'document_id' => (int) $paper->id]],
                ];
            } elseif ($item->is_required) {
                // Not said to be missing on the business's behalf. Somebody decides what to tell them.
                $out[] = self::gap('missing_item', $item);
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public static function closing(?LegalEntity $entity): array
    {
        // The registered name and not the short one: this is signed on behalf of the legal person.
        return self::wording(
            "Yours faithfully,\n".$entity?->name,
            "وتفضلوا بقبول فائق الاحترام،\n".($entity?->name_ar ?? $entity?->name),
        );
    }

    /** @return array<string, mixed> */
    private static function wording(string $en, string $ar): array
    {
        return ['kind' => StatementSupport::WORDING, 'text' => $en, 'text_ar' => $ar, 'rests_on' => []];
    }

    /** @return array<string, mixed> */
    public static function gap(string $for, ?LegalCorrespondenceRequirement $item = null): array
    {
        return ['kind' => StatementSupport::GAP, 'about' => ['for' => $for] + ($item === null ? [] : [
            'title' => (string) $item->title,
            'title_ar' => $item->title_ar ?? (string) $item->title,
        ])];
    }

    public static function ar(CarbonImmutable $day): string
    {
        return $day->day.' '.self::MONTHS_AR[$day->month].' '.$day->year;
    }
}
