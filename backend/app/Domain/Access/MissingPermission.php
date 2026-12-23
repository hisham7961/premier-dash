<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * What somebody lacks, by the name it has where permissions are given, so that they know what to ask for.
 *
 * Thrown where a page is closed, and its sentence is used on its own where one figure of a page is.
 */
final class MissingPermission extends AccessDeniedHttpException
{
    private function __construct(string $english, public readonly string $arabic, public readonly string $permission)
    {
        parent::__construct($english);
    }

    /** @param  string|null  $about  the key of a sentence to put before it, on what was asked for */
    public static function of(string $permission, ?User $reader = null, ?string $about = null): self
    {
        [$english, $arabic] = self::said($permission, $reader);
        $before = static fn (string $locale): string => $about === null ? '' : __($about, [], $locale).' ';

        return new self($before('en').$english, $before('ar').$arabic, $permission);
    }

    /**
     * Where several are missing at once, all of them, so that whoever asks for them asks once.
     *
     * @param  non-empty-list<string>  $permissions
     */
    public static function several(array $permissions, ?User $reader = null): self
    {
        if (count($permissions) === 1) {
            return self::of($permissions[0], $reader);
        }

        $names = Permissions::namesOf($permissions);

        return new self(
            __('company_authority.missing.several', ['names' => implode(', ', array_map(static fn (array $one): string => '“'.$one['name'].'”', $names))], 'en').' '.__('ledger.whom_to_ask', [], 'en'),
            __('company_authority.missing.several', ['names' => implode('، ', array_map(static fn (array $one): string => '«'.$one['name_ar'].'»', $names))], 'ar').' '.__('ledger.whom_to_ask', [], 'ar'),
            $permissions[0],
        );
    }

    /** @return array{en: string, ar: string} */
    public function inBoth(): array
    {
        // @redaction-exempt — composed in of() from the name of a permission.
        return ['en' => $this->getMessage(), 'ar' => $this->arabic];
    }

    /**
     * The sentence, in English and in Arabic. Somebody who was given it for named companies is told that
     * it does not reach everything in view, and not that they do not have it.
     *
     * @return array{0: string, 1: string}
     */
    public static function said(string $permission, ?User $reader = null): array
    {
        [, $name, $nameAr] = Permissions::catalogue()[$permission];
        $sentence = 'company_authority.missing.'.(($reader?->companyPermissions()[$permission] ?? []) === [] ? 'altogether' : 'for_all_of_these');

        // On no role, so whoever meets one of these has nobody to ask by their work.
        $ask = static fn (string $locale): string => in_array($permission, Permissions::overJournals(), true)
            ? ' '.__('ledger.whom_to_ask', [], $locale) : '';

        return [
            __($sentence, ['name' => $name], 'en').$ask('en'),
            __($sentence, ['name' => $nameAr], 'ar').$ask('ar'),
        ];
    }

    /**
     * The same as a field of an answer, beside a button or a figure that is not there. Null where
     * nothing is missing.
     *
     * @return array{en: string, ar: string}|null
     */
    public static function field(?string $permission, ?User $reader = null): ?array
    {
        return $permission === null ? null : array_combine(['en', 'ar'], self::said($permission, $reader));
    }

    /**
     * What a file says of what its reader may see and not take along: figures of tax, or the numbers tax
     * authorities gave a company.
     *
     * @return array{0: string, 1: string}
     */
    public static function leftOut(string $permission, string $what = 'left_out_of_the_file'): array
    {
        [, $name, $nameAr] = Permissions::catalogue()[$permission];

        return [
            (string) __('company_authority.'.$what, ['name' => $name], 'en'),
            (string) __('company_authority.'.$what, ['name' => $nameAr], 'ar'),
        ];
    }
}
