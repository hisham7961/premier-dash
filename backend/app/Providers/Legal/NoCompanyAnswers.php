<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Support\Figures;
use App\Models\LegalEntity;

/** Why a report out of the legal record cannot be drawn up for any company in scope. */
final class NoCompanyAnswers
{
    /**
     * One reason shared by every company is said once. Two are told apart by whose they are.
     *
     * @param  array<string, list<array{0: string, 1: array{en: string, ar: string}}>>  $why  by reason: whose it is, and in what words
     * @param  list<int>  $entityIds  the legal entities in scope, for the case where none of their books could be asked
     * @return array{available: false, missing: list<string>, reason: string, reason_ar: string}
     */
    public static function because(array $why, array $entityIds = []): array
    {
        $why = $why === [] ? ['no_books' => [['', self::nobodyWasAsked($entityIds)]]] : $why;
        $several = count($why) > 1;
        $sentence = static fn (string $in): string => implode(' ', array_map(
            static fn (array $because): string => ($several ? implode($in === 'ar' ? '، ' : ', ', array_map(Figures::name(...), array_column($because, 0))).': ' : '').$because[0][1][$in],
            array_values($why),
        ));

        return ['available' => false, 'missing' => array_keys($why), 'reason' => $sentence('en'), 'reason_ar' => $sentence('ar')];
    }

    /**
     * There are no books, or there are and their company is not open to whoever asks.
     *
     * @param  list<int>  $entityIds
     * @return array{en: string, ar: string}
     */
    private static function nobodyWasAsked(array $entityIds): array
    {
        $onOdoo = LegalEntity::query()->whereKey($entityIds)->count() > LegalEntity::query()->withoutAnOdooCompany()->whereKey($entityIds)->count();

        return $onOdoo ? [
            'en' => (string) __('legal_books.read_from.out_of_view', [], 'en'),
            'ar' => (string) __('legal_books.read_from.out_of_view', [], 'ar'),
        ] : Unavailable::because(EntityBooks::whyThereAreNone());
    }
}
