<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Things;

use App\Domain\Strategy\Said;
use Illuminate\Support\Facades\Lang;

/** The word people read for a word a source told: the dictionary of the facts has one for each. */
final class WordOf
{
    public static function of(string $dataset, string $field, string $word): Said
    {
        foreach (["enterprise_facts.of.{$dataset}.{$field}.{$word}", "enterprise_facts.words.{$word}"] as $key) {
            if (Lang::has($key, 'en')) {
                return Said::of($key);
            }
        }

        return Said::of('enterprise_links.as_told', ['what' => $word]);
    }
}
