<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Reading;

use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Support\Reading\Folded;

/**
 * Which of the twelve kinds a document reads like, or `unclassified`.
 *
 * Counts the words each kind of paper carries in either language and answers only where one kind
 * stands clear of the rest. Nothing matching, too little matching and two kinds matching equally
 * all come out as `unclassified`: a document filed under a guess is harder to find than one filed
 * under nothing.
 */
final class DocumentClassifier
{
    public const METHOD = 'keywords';

    public const VERSION = '1';

    /** Fewer points than this is a coincidence of words. */
    private const ENOUGH = 4;

    /** Lines that make up the head of a paper, where it says what it is. Words there count double. */
    private const HEAD = 12;

    /** @var array<string, array<string, int>> kind => folded pattern => points */
    private const TERMS = [
        DocumentCategory::COMMERCIAL_LICENCE => [
            '(?:trade|commercial|business)\s+licen[cs]e' => 3, 'licensee' => 2, 'licensed\s+activit' => 2,
            '(?:ال)?(?:رخصه|ترخيص)\s+(?:ال)?تجاري' => 3, '(?:ال)?مرخص\s+له' => 2, '(?:ال)?نشاط\s+(?:ال)?مرخص' => 2,
        ],
        DocumentCategory::INCORPORATION_DOCUMENT => [
            'certificate\s+of\s+(?:incorporation|formation)' => 4, '(?:memorandum|articles)\s+of\s+association' => 4,
            'عقد\s+(?:ال)?تاسيس' => 4, 'شهاده\s+(?:ال)?تاسيس' => 4, '(?:ال)?نظام\s+(?:ال)?اساسي' => 3,
        ],
        DocumentCategory::TAX_CERTIFICATE => [
            'tax\s+(?:registration|residency|clearance)\s+certificate' => 4, 'certificate\s+of\s+(?:tax|vat)\s+registration' => 4,
            '(?:ال)?شهاده\s+(?:ال)?(?:تسجيل\s+)?(?:ال)?ضريبي' => 4, 'براءه\s+ذمه\s+ضريبي' => 4, '\btrn\b' => 1,
        ],
        DocumentCategory::CONTRACT => [
            '(?:this|distribution|supply|lease|tenancy|service|employment|agency)\s+(?:agreement|contract)' => 3,
            'hereinafter\s+(?:referred\s+to|called)' => 2, 'the\s+parties\s+(?:agree|have\s+agreed)' => 2, 'first\s+party' => 2,
            'عقد\s+(?:ايجار|توريد|توزيع|خدمات|عمل|وكاله|بيع)' => 3, '(?:ال)?طرف\s+(?:ال)?اول' => 2, 'اتفق\s+(?:ال)?طرفان' => 2,
        ],
        DocumentCategory::BANK_DOCUMENT => [
            'bank\s+(?:statement|guarantee|facility|letter)' => 4, '\biban\b' => 2, 'facility\s+letter' => 3,
            'كشف\s+حساب' => 4, 'خطاب\s+ضمان' => 3, '(?:ال)?ايبان' => 2,
        ],
        DocumentCategory::GOVERNMENT_CORRESPONDENCE => [
            '(?:notice|letter|circular)\s+(?:from|of)\s+the\s+(?:ministry|authority|department|municipality)' => 3,
            '(?:ministry|authority|municipality|department)\s+of\b' => 1, 'you\s+are\s+(?:hereby\s+)?(?:requested|required|notified)' => 3,
            'penalty\s+(?:notice|assessment)' => 4, '(?:السيد|الساده)\s*\/' => 1, 'يرجي\s+(?:تزويدنا|موافاتنا|التكرم|تقديم)' => 3,
            'اشعار\s+(?:ب)?(?:مخالفه|غرامه|ضريبي)' => 4, '(?:وزاره|هييه|بلديه)\s+\p{L}+' => 1, 'نحيطكم\s+علما|نفيدكم' => 2,
        ],
        DocumentCategory::SHAREHOLDER_DOCUMENT => [
            '(?:share|shareholder|members?)\s+(?:register|certificate|agreement)' => 4, 'register\s+of\s+(?:members|shareholders)' => 4,
            'سجل\s+(?:ال)?(?:مساهمين|شركاء)' => 4, 'اتفاقيه\s+(?:ال)?مساهمين' => 4, 'شهاده\s+(?:ال)?(?:اسهم|سهم)' => 4,
        ],
        DocumentCategory::PRODUCT_CERTIFICATE => [
            'certificate\s+of\s+(?:conformity|free\s+sale|analysis|origin)' => 4, 'product\s+registration\s+certificate' => 4,
            'شهاده\s+(?:ال)?(?:مطابقه|منشا|تحليل)' => 4, 'شهاده\s+(?:ال)?بيع\s+(?:ال)?حر' => 4, 'شهاده\s+تسجيل\s+(?:ال)?منتج' => 4,
        ],
        DocumentCategory::FINANCIAL_STATEMENT => [
            '(?:balance\s+sheet|statement\s+of\s+financial\s+position)' => 4, '(?:income\s+statement|profit\s+and\s+loss)' => 3,
            'statement\s+of\s+cash\s+flows' => 3, 'قايمه\s+(?:ال)?(?:مركز\s+(?:ال)?مالي|دخل)' => 4, '(?:ال)?ميزانيه\s+(?:ال)?عموميه' => 4,
        ],
        DocumentCategory::AUDIT_REPORT => [
            "(?:independent\s+)?auditor'?s?'?\s+report" => 5, 'we\s+have\s+audited' => 3,
            'تقرير\s+(?:مراقب|مدقق)\s+(?:ال)?حسابات' => 5, 'تقرير\s+(?:ال)?تدقيق' => 4, 'لقد\s+دققنا' => 3,
        ],
        DocumentCategory::REGULATORY_APPROVAL => [
            '(?:regulatory|marketing|import|ministry)\s+(?:approval|authori[sz]ation|permit)' => 4, 'no\s+objection\s+certificate' => 4,
            'is\s+hereby\s+approved' => 3, 'شهاده\s+(?:عدم\s+ممانعه|لا\s+مانع)' => 4, '(?:تصريح|موافقه)\s+(?:استيراد|تنظيميه|تسويق)' => 4,
        ],
        DocumentCategory::LEGAL_OPINION => [
            'legal\s+(?:opinion|advice|memorandum)' => 4, 'in\s+our\s+opinion' => 2, 'privileged\s+and\s+confidential' => 2,
            'راي\s+قانوني' => 4, 'مذكره\s+قانونيه' => 4, '(?:ال)?استشاره\s+(?:ال)?قانونيه' => 3,
        ],
    ];

    /** @return array{classification: string, method: string, version: string, confidence: ?string} */
    public function suggest(DocumentText $text, string $name = ''): array
    {
        $scores = array_fill_keys(array_keys(self::TERMS), 0);

        if ($text->hasWords()) {
            $lines = explode("\n", str_replace("\f", "\n", Folded::text((string) $text->text)));
            $head = implode(' ', array_slice(array_values(array_filter($lines, static fn (string $l): bool => trim($l) !== '')), 0, self::HEAD));
            $body = implode(' ', $lines);

            foreach (self::TERMS as $kind => $terms) {
                foreach ($terms as $term => $points) {
                    $pattern = '/(?<!\p{L})(?:'.$term.')/ui';

                    if (preg_match($pattern, $head) === 1) {
                        $scores[$kind] += 2 * $points;
                    } elseif (preg_match($pattern, $body) === 1) {
                        $scores[$kind] += $points;
                    }
                }
            }
        }

        // What the file was called counts for something and is never enough on its own.
        $called = Folded::text(strtr($name, ['_' => ' ', '-' => ' ', '.' => ' ']));

        foreach (self::TERMS as $kind => $terms) {
            foreach (array_keys($terms) as $term) {
                if ($scores[$kind] > 0 && $called !== '' && preg_match('/(?<!\p{L})(?:'.$term.')/ui', $called) === 1) {
                    $scores[$kind]++;

                    break;
                }
            }
        }

        arsort($scores);
        [$best, $second] = [(int) array_values($scores)[0], (int) array_values($scores)[1]];

        if ($best < self::ENOUGH || $best < 1.5 * $second) {
            return $this->answer(DocumentCategory::UNCLASSIFIED, null);
        }

        // The share of the matched points that belong to this kind: how clearly it stands apart, and
        // not a chance of being right. Held under one, because words alone never settle it.
        $share = min(9500, intdiv($best * 10000, $best + $second));

        return $this->answer((string) array_key_first($scores), sprintf('0.%04d', $share));
    }

    /** @return array{classification: string, method: string, version: string, confidence: ?string} */
    private function answer(string $classification, ?string $confidence): array
    {
        return [
            'classification' => $classification,
            'method' => self::METHOD,
            'version' => self::VERSION,
            'confidence' => $confidence,
        ];
    }
}
