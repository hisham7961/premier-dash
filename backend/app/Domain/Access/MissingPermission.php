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

    /** @return array{en: string, ar: string} */
    public function inBoth(): array
    {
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

        return [
            (string) __($sentence, ['name' => $name], 'en'),
            (string) __($sentence, ['name' => $nameAr], 'ar'),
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
     * What a file says of the figures its reader may see and not take along.
     *
     * @return array{0: string, 1: string}
     */
    public static function leftOut(string $permission): array
    {
        [, $name, $nameAr] = Permissions::catalogue()[$permission];

        return [
            (string) __('company_authority.left_out_of_the_file', ['name' => $name], 'en'),
            (string) __('company_authority.left_out_of_the_file', ['name' => $nameAr], 'ar'),
        ];
    }
}
