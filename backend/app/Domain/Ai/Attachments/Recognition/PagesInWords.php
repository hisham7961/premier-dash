<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Recognition;

/** "page 7", "pages 3, 5 and 8", in either language, to stand inside a sentence. */
final class PagesInWords
{
    /** @param  non-empty-list<int>  $pages */
    public static function en(array $pages): string
    {
        $last = array_pop($pages);

        return $pages === [] ? 'page '.$last : 'pages '.implode(', ', $pages).' and '.$last;
    }

    /**
     * After a preposition, which is the one form that suits every sentence using it.
     *
     * @param  non-empty-list<int>  $pages
     */
    public static function ar(array $pages): string
    {
        return match (count($pages)) {
            1 => 'الصفحة ',
            2 => 'الصفحتين ',
            default => 'الصفحات ',
        }.implode(' و', $pages);
    }
}
