<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Intake;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Support\KeyedDigest;
use App\Models\FabricPersonKey;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What stands for a person: a digest only this company can make. The same person is another one in the next company.
 *
 * The first letter says what it was made of: `e` an e-mail address, `t` a telephone number, `a` a bank account, `n` a
 * number of the shop, `x` nobody any more. A number of a shop is only somebody inside that shop, so the intake makes it
 * one of its source (`s`) before it is kept. The key is the company's own and sealed at rest: a new key of the platform
 * seals it again, and every person stays who they were.
 */
final class Persons
{
    /** What a kept digest looks like. */
    public const KEPT = '/^[etasx][0-9a-f]{64}$/';

    /** With fewer digits it is nobody's telephone. */
    private const LEAST_DIGITS = 7;

    /** What shops write where nobody was named. It is no person, and never one and the same. */
    private const NOBODY = [
        'na', 'none', 'null', 'nil', 'no', 'not available', 'not applicable', 'unknown', 'undefined', 'guest', 'anonymous', 'nobody', 'empty', 'test',
        'لا يوجد', 'لايوجد', 'غير معروف', 'غير متوفر', 'غير محدد', 'زائر', 'ضيف', 'مجهول', 'بدون', 'لا شيء',
    ];

    /** A sign of an address, as it stands in a text, in the address of a page, and as a wide one. */
    private const AT = '(?:@|＠|﹫|%(?:25)*40|%(?:25)*EF%(?:25)*BC%(?:25)*A0|&#64;)';

    private const PLUS = '(?:\+|＋|﹢|%(?:25)*2B|&#43;)';

    /** @var array<string, string>|null */
    private static ?array $codes = null;

    /** @var array<int, string> */
    private array $keys = [];

    /** @var array<int, string> */
    private array $countries = [];

    public function __construct(private readonly LegalEntityContext $entities) {}

    /**
     * @param  string  $kind  `email`, `phone`, `account`, `number`, or a word for whom it is (`customer`), and then what was given says it
     * @return ?string null where what was given is nothing of that kind: a dash, a nought or 'unknown' is nobody
     */
    public function digest(int $company, string $kind, string $value): ?string
    {
        [$letter, $plain] = $this->normal($company, $kind, $value);

        if ($plain === null) {
            return null;
        }

        return $letter.KeyedDigest::under($this->key($company), $letter.'|'.$plain);
    }

    /** A digest as it is kept: what is only somebody inside one shop is made one of that shop. */
    public function ofSource(int $company, int $source, string $digest): string
    {
        return $digest[0] === 'n' ? 's'.KeyedDigest::under($this->key($company), 's|'.$source.'|'.$digest) : $digest;
    }

    /** What is kept of the text of a bank, so that a change of it is seen without repeating it. */
    public function ofText(int $company, string $text): string
    {
        return KeyedDigest::under($this->key($company), 'text|'.$text);
    }

    /** Whether a text holds an address or a telephone number somebody can be reached at. */
    public static function isReachedBy(string $text): bool
    {
        return self::withoutThem($text, isNumber: true) !== $text;
    }

    /**
     * @param  bool  $isSentence  in a sentence every long number is taken for a telephone, elsewhere only one that is written as one
     * @param  bool  $isNumber  the text is the number of a thing, which may begin with two noughts and be as long as a telephone number
     */
    public static function withoutThem(string $text, bool $isSentence = false, bool $isNumber = false): string
    {
        // Seven digits at least make a telephone, fifteen signs with two digits an account, and an address has a sign of its own.
        if (preg_match(strlen($text) < 15 ? '/^[A-Za-z ._-]*(?:[0-9][A-Za-z ._-]*){0,6}$/D' : '/^[A-Za-z ._-]*(?:[0-9][A-Za-z ._-]*)?$/D', $text) === 1) {
            return $text;
        }

        $part = '[^\s@<>"\',;:()\[\]]';
        $between = '(?:[\s().-]|%(?:25)*20)*';
        $text = (string) preg_replace("/{$part}+".self::AT."{$part}+/iu", '[…]', $text);
        $text = (string) preg_replace('/'.self::PLUS."{$between}\\p{Nd}(?:{$between}\\p{Nd}){7,14}/iu", '[…]', $text);
        $text = (string) preg_replace_callback('/(?<![\p{L}\p{Nd}])[A-Z]{2}\d{2}(?:[ -]?[A-Z0-9]){11,30}(?![\p{L}\p{Nd}])/iu', static fn (array $found): string => self::isAnAccount($found[0]) ? '[…]' : $found[0], $text);
        // With two noughts in front of the country, and in groups as one is written, or in a text that is not the number of a thing.
        $text = (string) preg_replace_callback('/(?<![\p{L}\p{Nd}])[0٠۰]{2}\p{Nd}+(?:[\s().-]+\p{Nd}+)*(?![\p{L}\p{Nd}])/u', static function (array $found) use ($isNumber): string {
            $digits = (string) preg_replace('/\D+/', '', self::inOurDigits($found[0]));

            return strlen($digits) >= 10 && strlen($digits) <= 17 && self::codeOf(substr($digits, 2)) !== '' && (! $isNumber || preg_match_all('/\s+\p{Nd}/u', $found[0]) >= 2) ? '[…]' : $found[0];
        }, $text);

        // The number of an invoice or a bar code can begin with noughts and be as long as a telephone number.
        return $isSentence ? (string) preg_replace('/(?<![\p{Nd}\p{L}])\p{Nd}(?:[\s().-]*\p{Nd}){6,16}(?![\p{Nd}\p{L}])/u', '[…]', $text) : $text;
    }

    private static function inOurDigits(string $text): string
    {
        return strtr($text, array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹＠＋'), str_split('01234567890123456789@+')));
    }

    /** Whether what was given can be somebody of that kind at all, whatever company asks. */
    public static function canBe(string $kind, string $value): bool
    {
        return self::plain($kind, $value) !== null;
    }

    /** The number of a bank account says of itself whether it is one: its rest by 97 is 1. */
    private static function isAnAccount(string $text): bool
    {
        $text = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '', $text));
        $rest = 0;

        foreach (str_split(substr($text, 4).substr($text, 0, 4)) as $sign) {
            foreach (str_split(ctype_alpha($sign) ? (string) (ord($sign) - 55) : $sign) as $digit) {
                $rest = ($rest * 10 + (int) $digit) % 97;
            }
        }

        return $rest === 1;
    }

    /**
     * What was given, in digits of one kind and without what stands around it.
     *
     * @return ?array{0: string, 1: string} the letter and the text; null where nobody is told by it
     */
    private static function plain(string $kind, string $value): ?array
    {
        $value = trim(Str::squish(self::inOurDigits($value)));
        $signs = trim((string) preg_replace('/[^\p{L}\p{Nd}]+/u', '', $value));

        // Of dashes or noughts alone, or a word for nobody.
        if (ltrim($signs, '0') === '' || in_array(mb_strtolower($value), self::NOBODY, true) || in_array(mb_strtolower($signs), self::NOBODY, true)) {
            return null;
        }

        $isAddress = preg_match('/^[^\s@]+@[^\s@]+\.[^\s@.]+$/u', $value) === 1;

        return match (true) {
            $kind === 'email' || $isAddress => $isAddress ? ['e', mb_strtolower($value)] : null,
            $kind === 'phone' || (! in_array($kind, ['number', 'account'], true) && preg_match('/^(?:\+|00)[\s\d().-]{8,}$/', $value) === 1) => strlen(ltrim((string) preg_replace('/\D+/', '', $value), '0')) >= self::LEAST_DIGITS ? ['t', $value] : null,
            $kind === 'account' || preg_match('/^[A-Z]{2}\d{2}(?:\s?[A-Z0-9]){11,30}$/', $value) === 1 => preg_match_all('/\d/', $value) >= 4 ? ['a', mb_strtoupper((string) preg_replace('/[\s-]+/', '', $value))] : null,
            default => ['n', mb_strtolower($value)],
        };
    }

    /** @return array{0: string, 1: ?string} */
    private function normal(int $company, string $kind, string $value): array
    {
        [$letter, $plain] = self::plain($kind, $value) ?? ['', null];

        return [$letter, $letter === 't' ? $this->telephone($company, (string) $plain) : $plain];
    }

    /**
     * One number is written with its country in front of it, with noughts, or as it is dialled at home. The nought that is
     * dialled only at home stands in none of them.
     */
    private function telephone(int $company, string $value): ?string
    {
        $digits = (string) preg_replace('/\D+/', '', $value);
        $home = self::codes()[$this->country($company)] ?? '';

        $whole = match (true) {
            str_starts_with($value, '+') => $digits,
            str_starts_with($digits, '00') => substr($digits, 2),
            // With its country and without a sign for it: what is left is still a whole number.
            $home === '' || (str_starts_with($digits, $home) && strlen($digits) - strlen($home) >= self::LEAST_DIGITS) => $digits,
            default => $home.ltrim($digits, '0'),
        };
        $code = self::codeOf($whole);
        $whole = $code.ltrim(substr($whole, strlen($code)), '0');

        return strlen($whole) >= self::LEAST_DIGITS ? $whole : null;
    }

    /** What stands in front for the country, the longest that fits, or nothing. */
    private static function codeOf(string $digits): string
    {
        foreach ([3, 2, 1] as $long) {
            if (in_array($code = substr($digits, 0, $long), self::codes(), true)) {
                return $code;
            }
        }

        return '';
    }

    /** @return array<string, string> */
    private static function codes(): array
    {
        return self::$codes ??= require resource_path('data/calling_codes.php');
    }

    private function country(int $company): string
    {
        return $this->countries[$company] ??= mb_strtoupper((string) $this->entities->runOnly($company, static fn (): ?string => LegalEntity::query()->whereKey($company)->value('country_code')));
    }

    private function key(int $company): string
    {
        return $this->keys[$company] ??= $this->entities->runOnly($company, static function () use ($company): string {
            $kept = FabricPersonKey::query()->first();

            if ($kept === null) {
                $new = new FabricPersonKey(['legal_entity_id' => $company, 'secret' => bin2hex(random_bytes(32))]);
                DB::table('fabric_person_keys')->insertOrIgnore(['legal_entity_id' => $company, 'secret' => $new->getAttributes()['secret'], 'created_at' => now(), 'updated_at' => now()]);
                // Whoever was first made it. Two would be two persons for one.
                $kept = FabricPersonKey::query()->firstOrFail();
            }

            return (string) $kept->secret;
        });
    }
}
