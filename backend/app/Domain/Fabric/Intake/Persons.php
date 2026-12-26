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

    /** @var array<int, string> */
    private array $keys = [];

    /** @var array<int, string> */
    private array $countries = [];

    public function __construct(private readonly LegalEntityContext $entities) {}

    /** @param  string  $kind  `email`, `phone`, `account`, `number`, or a word for whom it is (`customer`), and then what was given says it */
    public function digest(int $company, string $kind, string $value): string
    {
        [$letter, $plain] = $this->normal($company, $kind, $value);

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
        return self::withoutThem($text) !== $text;
    }

    /** @param  bool  $isSentence  in a sentence every long number is taken for a telephone, elsewhere only one that is written as one */
    public static function withoutThem(string $text, bool $isSentence = false): string
    {
        $text = (string) preg_replace('/[^\s@<>"\',;:()\[\]]+@[^\s@<>"\',;:()\[\]]+/u', '[…]', $text);
        $text = (string) preg_replace('/\+[\s().-]*\p{Nd}(?:[\s().-]*\p{Nd}){7,14}/u', '[…]', $text);

        // The number of an invoice or a bar code can begin with noughts and be as long as a telephone number.
        return $isSentence ? (string) preg_replace('/(?<![\p{Nd}\p{L}])\p{Nd}(?:[\s().-]*\p{Nd}){6,16}(?![\p{Nd}\p{L}])/u', '[…]', $text) : $text;
    }

    /** @return array{0: string, 1: string} */
    private function normal(int $company, string $kind, string $value): array
    {
        $value = trim(strtr($value, array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹'), str_split('01234567890123456789'))));
        $digits = (string) preg_replace('/\D+/', '', $value);

        return match (true) {
            $kind === 'email' || str_contains($value, '@') => ['e', mb_strtolower($value)],
            $kind === 'phone' || (! in_array($kind, ['number', 'account'], true) && preg_match('/^(?:\+|00)[\s\d().-]{8,}$/', $value) === 1) => ['t', $this->telephone($company, $value, $digits)],
            $kind === 'account' || preg_match('/^[A-Z]{2}\d{2}(?:\s?[A-Z0-9]){11,30}$/', $value) === 1 => ['a', mb_strtoupper((string) preg_replace('/[\s-]+/', '', $value))],
            default => ['n', mb_strtolower(Str::squish($value))],
        };
    }

    /** One number is written with its country in front of it, with noughts, or as it is dialled at home. */
    private function telephone(int $company, string $value, string $digits): string
    {
        if (str_starts_with($value, '+')) {
            return $digits;
        }

        if (str_starts_with($digits, '00')) {
            return substr($digits, 2);
        }

        $code = (require resource_path('data/calling_codes.php'))[$this->country($company)] ?? '';

        // With its country and without a sign for it: what is left is still a whole number.
        return $code === '' || (str_starts_with($digits, $code) && strlen($digits) - strlen($code) >= 7) ? $digits : $code.ltrim($digits, '0');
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
