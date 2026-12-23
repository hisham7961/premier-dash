<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Models\ProductClassification;
use App\Models\ProductMarketParty;
use Illuminate\Database\Eloquent\Model;

/**
 * What a paper of a product is called where it is read away from its file, in both languages.
 *
 * By what it is and what it is about, and never by its number, its holder or the site it was given
 * for. Those are read on the page it leads to.
 */
final class PaperName
{
    /**
     * @param  array{en: string, ar: string}|null  $about  the product, with its market where the line does not say it;
     *                                                     none for a certificate of a site, which covers whatever is made there
     * @return array{en: string, ar: string}
     */
    public static function of(Model $paper, ?array $about): array
    {
        $names = [];

        foreach (['en', 'ar'] as $in) {
            $said = match (true) {
                $paper instanceof ProductClassification => self::word('classification', $in).' '.$paper->scheme.' '.$paper->code,
                $paper instanceof ProductMarketParty => self::word((string) $paper->role, $in),
                default => self::word((string) $paper->kind, $in),
            };
            // Two certificates of one kind are told apart by what they were given against.
            $against = trim((string) ($paper->getAttributes()['standard_reference'] ?? ''));

            $names[$in] = $said.($against === '' ? '' : ' ('.$against.')').($about === null ? '' : ': '.$about[$in]);
        }

        return $names;
    }

    private static function word(string $kind, string $in): string
    {
        return (string) __('legal_products.paper.'.$kind, [], $in);
    }
}
