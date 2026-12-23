<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Matching;

/**
 * The name of a business in a form that can be laid beside another.
 *
 * People write one name in many ways: with dots or without, in capitals, with one alef or another. None
 * of that makes another business of it. A word does, and so does the legal form: a name that carries
 * one is only near to the same name without it, and near is not the same.
 */
final readonly class BusinessName
{
    /**
     * Legal forms as people write them, in full and by their letters, the longer ones first. Only
     * spellings of one form lead to one answer, so a company of one form is never taken for its
     * namesake of another.
     */
    private const FORMS = [
        'limited liability partnership' => 'partnership', 'public joint stock company' => 'public_shares', 'closed joint stock company' => 'closed_shares',
        'limited liability company' => 'limited_liability', 'with limited liability' => 'limited_liability', 'public limited company' => 'public_limited',
        'joint stock company' => 'shares', 'free zone establishment' => 'free_zone', 'free zone company' => 'free_zone_company', 'one person company' => 'one_person',
        'ذات المسووليه المحدوده' => 'limited_liability', 'ذات مسووليه محدوده' => 'limited_liability', 'مساهمه كويتيه مقفله' => 'closed_shares',
        'limited liability' => 'limited_liability', 'private limited' => 'private_limited', 'pvt limited' => 'private_limited', 'private ltd' => 'private_limited',
        'pvt ltd' => 'private_limited', 'مساهمه مقفله' => 'closed_shares', 'مساهمه عامه' => 'public_shares', 'الشخص الواحد' => 'one_person', 'شخص واحد' => 'one_person',
        'llc' => 'limited_liability', 'wll' => 'limited_liability', 'ذمم' => 'limited_liability', 'limited' => 'limited', 'ltd' => 'limited', 'plc' => 'public_limited',
        'pjsc' => 'public_shares', 'kscp' => 'public_shares', 'شمكع' => 'public_shares', 'kscc' => 'closed_shares', 'شمكم' => 'closed_shares',
        'jsc' => 'shares', 'ksc' => 'shares', 'bsc' => 'shares', 'qsc' => 'shares', 'شمك' => 'shares', 'مساهمه' => 'shares', 'llp' => 'partnership',
        'spc' => 'one_person', 'fze' => 'free_zone', 'fzco' => 'free_zone_company', 'fzc' => 'free_zone_company', 'incorporated' => 'incorporated', 'inc' => 'incorporated',
        'corporation' => 'corporation', 'corp' => 'corporation', 'establishment' => 'establishment', 'est' => 'establishment', 'موسسه' => 'establishment',
        'gmbh' => 'gmbh', 'sarl' => 'sarl', 'srl' => 'srl', 'bv' => 'bv', 'company' => self::COMPANY, 'co' => self::COMPANY, 'شركه' => self::COMPANY,
    ];

    /** A word that stands beside every form and says nothing of which. */
    private const COMPANY = 'company';

    /** Letters that are written one for another, and marks that are left out as often as not. */
    private const LETTERS = ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ئ' => 'ي', 'ة' => 'ه', 'ؤ' => 'و'];

    private const MARKS = '/[\x{064B}-\x{0652}\x{0670}\x{0640}]/u';

    /**
     * @param  string  $plain  every letter and digit of it
     * @param  string  $base  the same without its legal form
     * @param  list<string>  $forms  the legal forms it carries, in order
     */
    private function __construct(public string $plain, public string $base, public array $forms) {}

    public static function of(?string $name): self
    {
        $words = self::joined(preg_split('/[^\p{L}\p{N}]+/u', self::folded($name), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        [$left, $forms] = self::withoutForms($words);

        return new self(implode('', $words), implode('', $left), $forms);
    }

    /** Every letter and digit alone, for a first look over many names. */
    public static function plain(?string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', self::folded($name));
    }

    /** Whether both are one name: the same letters, or the same words with the same legal form spelled another way. */
    public function is(self $other): bool
    {
        if ($this->plain === '' || $other->plain === '') {
            return false;
        }

        [$ours, $theirs] = [array_values(array_diff($this->forms, [self::COMPANY])), array_values(array_diff($other->forms, [self::COMPANY]))];

        return $this->plain === $other->plain
            || ($this->base === $other->base && $ours === $theirs && ($ours !== [] || $this->forms === $other->forms));
    }

    /** Whether the words are the same and the legal form is not: only one of the two carries one, or each another. */
    public function isNear(self $other): bool
    {
        return $this->base !== '' && $this->base === $other->base && ! $this->is($other);
    }

    private static function folded(?string $name): string
    {
        return strtr((string) preg_replace(self::MARKS, '', mb_strtolower((string) $name)), self::LETTERS);
    }

    /**
     * Letters with dots or spaces between them are one word: `w. l. l.` is `wll`.
     *
     * @param  list<string>  $words
     * @return list<string>
     */
    private static function joined(array $words): array
    {
        $joined = [];
        $letters = '';

        foreach ($words as $word) {
            if (mb_strlen($word) === 1 && ! is_numeric($word)) {
                $letters .= $word;

                continue;
            }

            array_push($joined, ...$letters === '' ? [] : [$letters], ...[$word]);
            $letters = '';
        }

        return $letters === '' ? $joined : [...$joined, $letters];
    }

    /**
     * Takes the legal form off the end, and off the beginning where Arabic puts it. A name that is
     * nothing but a legal form keeps it as its name.
     *
     * @param  list<string>  $words
     * @return array{0: list<string>, 1: list<string>}
     */
    private static function withoutForms(array $words): array
    {
        $forms = [];

        do {
            $before = count($words);

            foreach (self::FORMS as $spelling => $form) {
                $said = explode(' ', $spelling);
                $long = count($said);

                if ($long >= count($words)) {
                    continue;
                }

                if (array_slice($words, -$long) === $said) {
                    $words = array_slice($words, 0, -$long);
                    $forms[$form] = $form;
                } elseif (array_slice($words, 0, $long) === $said && preg_match('/^\p{Arabic}/u', $spelling) === 1) {
                    $words = array_slice($words, $long);
                    $forms[$form] = $form;
                }
            }
        } while (count($words) < $before);

        ksort($forms);

        return [$words, array_values($forms)];
    }
}
