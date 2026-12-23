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

    public static function of(string $permission, ?User $reader = null): self
    {
        return new self(...[...self::said($permission, $reader), $permission]);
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
}
