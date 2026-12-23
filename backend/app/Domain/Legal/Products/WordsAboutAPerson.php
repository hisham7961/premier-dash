<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Documents\Reading\Folded;
use App\Models\LegalCorrespondence;
use App\Models\LegalEntity;
use App\Models\Product;
use App\Models\ProductAdverseEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Whether words meant for others repeat what a report of harm keeps about a person.
 *
 * What is written about somebody who was hurt is read on the report and nowhere else. A letter to an
 * authority, a text about a recall and work that stands on a shared list are read by more people, so
 * each is held against the report before it is kept. A name, a way to reach somebody and a run of words
 * out of what was written are found. The same thing told in other words is not, and whoever approves
 * the text reads it for that.
 *
 * A refusal says which rule it is and not which words, because it would otherwise tell what is on the
 * report to somebody who may not open it. The trail says that there was one and whose, so that
 * guessing is seen.
 */
final readonly class WordsAboutAPerson
{
    /**
     * How many words in a row are out of the report and no coincidence, and how many of them have to be
     * its own: a product's name can be longer than any of these.
     *
     * @var array<string, array{int, int}>
     */
    private const IN_A_ROW = [
        'reporter_name' => [2, 1],
        'reporter_contact' => [3, 2],
        'patient_description' => [3, 2],
        'narrative' => [5, 3],
        'assessment' => [5, 3],
    ];

    /** Where a number is somebody's: elsewhere it is as likely to be a batch or a dose. */
    private const NUMBERS_OF_A_PERSON = ['reporter_name', 'reporter_contact', 'patient_description'];

    /** A shorter number is an age, a dose or the number of a house. */
    private const DIGITS = 6;

    /** One telephone number is written with its country in front of it or without. */
    private const LAST_DIGITS = 7;

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  list<string|null>  $texts  as they would be kept
     * @param  Model  $in  what they would be kept in or about
     */
    public function repeat(ProductAdverseEvent $report, array $texts, Model $in, User $by): bool
    {
        if (! self::areIn($report, $texts)) {
            return false;
        }

        $this->audit->log('legal.product_words_about_a_person_refused', $in, context: [
            'legal_entity_id' => (int) $report->legal_entity_id,
            'product_adverse_event_id' => (int) $report->id,
        ], actor: $by, companyId: (int) $report->company_id);

        return true;
    }

    /**
     * The same for a letter of ours about a report or about the recall it led to. A letter that came is
     * kept as it came, and one about anything else has nobody to protect here.
     *
     * @param  list<string|null>  $texts
     */
    public function repeatInLetter(LegalCorrespondence $letter, array $texts, User $by): bool
    {
        $report = $letter->isOutgoing() ? $letter->reportBehind() : null;

        return $report !== null && $this->repeat($report, $texts, $letter->exists ? $letter : $report, $by);
    }

    /** @param  list<string|null>  $texts */
    public static function areIn(ProductAdverseEvent $report, array $texts): bool
    {
        $texts = array_values(array_filter(array_map(self::folded(...), $texts), static fn (string $text): bool => $text !== ''));

        if ($texts === []) {
            return false;
        }

        [$runs, $numbers, $addresses] = self::keptBy($report);
        $said = array_map(static fn (string $text): string => ' '.implode(' ', self::words($text)).' ', $texts);

        foreach ($texts as $at => $text) {
            foreach ($runs as $run) {
                if (str_contains($said[$at], ' '.$run.' ')) {
                    return true;
                }
            }

            foreach ($addresses as $address) {
                if (str_contains($text, $address)) {
                    return true;
                }
            }

            foreach (self::numbers($text) as $number) {
                foreach ($numbers as $kept) {
                    if (str_contains($number, $kept)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * What to look for: runs of words, numbers and addresses.
     *
     * @return array{0: list<string>, 1: list<string>, 2: list<string>}
     */
    private static function keptBy(ProductAdverseEvent $report): array
    {
        $open = self::openWords($report);
        [$runs, $numbers, $addresses] = [[], [], []];

        foreach (self::IN_A_ROW as $field => [$length, $own]) {
            $kept = self::folded((string) $report->getAttribute($field));

            if ($kept === '') {
                continue;
            }

            preg_match_all('/[^\s<>(),;]+@[^\s<>(),;]+/u', $kept, $found);
            $addresses = [...$addresses, ...$found[0]];

            if (in_array($field, self::NUMBERS_OF_A_PERSON, true)) {
                $numbers = [...$numbers, ...array_map(
                    static fn (string $number): string => substr($number, -self::LAST_DIGITS),
                    array_filter(self::numbers($kept), static fn (string $number): bool => strlen($number) >= self::DIGITS && ! isset($open[$number])),
                )];
            }

            $words = self::words((string) str_replace($found[0], ' ', $kept));
            $length = min($length, max(1, count($words)));

            for ($from = 0; $from + $length <= count($words); $from++) {
                $run = array_slice($words, $from, $length);
                $theirs = array_filter($run, static fn (string $word): bool => ! isset($open[$word]));

                // One short word on its own says nothing: "Al" is in a hundred names.
                if (count($theirs) >= min($own, $length) && mb_strlen(implode('', $theirs)) > 2) {
                    $runs[] = implode(' ', $run);
                }
            }
        }

        return [array_values(array_unique($runs)), array_values(array_unique($numbers)), array_values(array_unique($addresses))];
    }

    /**
     * The words the report says in the open, which are nobody's: the product, the country, the batch,
     * the business itself, and what kind of person reported it.
     *
     * @return array<string, true>
     */
    private static function openWords(ProductAdverseEvent $report): array
    {
        $product = Product::query()->withoutCompanyScope()->find($report->product_id);
        $entity = LegalEntity::query()->find($report->legal_entity_id);
        $market = $report->jurisdiction;
        $open = [
            $product?->name, $product?->default_code, $entity?->name, $entity?->name_ar, $entity?->short_name, $market?->name, $market?->name_ar,
            $report->batch, $report->reference,
        ];

        foreach (['source.'.$report->source, 'severity.'.$report->severity] as $word) {
            foreach (['en', 'ar'] as $language) {
                $open[] = (string) __('legal_products.'.$word, [], $language);
            }
        }

        $words = [];

        foreach ($open as $said) {
            $said = self::folded((string) $said);

            foreach ([...self::words($said), ...self::numbers($said)] as $word) {
                $words[$word] = true;
            }
        }

        return $words;
    }

    private static function folded(?string $text): string
    {
        return mb_strtolower(trim(Folded::text((string) $text)));
    }

    /** @return list<string> */
    private static function words(string $folded): array
    {
        return preg_split('/[^\p{L}\p{N}]+/u', $folded, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * Every number of more than one digit, however it is spaced: a telephone number is written in
     * groups, with dashes or in brackets.
     *
     * @return list<string>
     */
    private static function numbers(string $folded): array
    {
        preg_match_all('/\d(?:[\s().\-]{0,2}\d)+/u', $folded, $found);

        return array_map(static fn (string $number): string => (string) preg_replace('/\D+/', '', $number), $found[0]);
    }
}
