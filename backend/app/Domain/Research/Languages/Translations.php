<?php

declare(strict_types=1);

namespace App\Domain\Research\Languages;

use App\Domain\Support\Reading\Folded;
use App\Models\ResearchObservation;
use App\Models\ResearchPageVersion;
use App\Models\ResearchTranslation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Translations of what a page said, kept beside the original and marked with who made them.
 *
 * The original is never changed by one, and every reader is given both. A line whose figures are not those
 * of the original is not kept: a price that changed on its way into another language would be a new price.
 */
final class Translations
{
    /** Lines put into words in one go, and what is worth translating at all. */
    private const MOST = 60;

    private const NOT_WORDS = ['address', 'published', 'also_in', 'gtin', 'sku', 'mpn', 'availability', 'kind'];

    public const NO_MODEL = 'no_model_to_translate';

    public const NOTHING_LEFT = 'nothing_left_to_translate';

    public const FIGURES_CHANGED = 'translation_changed_figures';

    public function __construct(private readonly Translates $translator) {}

    /** @return string|int how many lines were kept, or a code that says why none */
    public function make(ResearchPageVersion $version, string $to, User $by): string|int
    {
        $rows = ResearchObservation::query()->where('research_page_version_id', $version->id)
            ->whereNotNull('said')->whereNull('number')->whereNotIn('attribute', self::NOT_WORDS)
            ->where(static fn (Builder $query) => $query->whereNull('language')->orWhere('language', 'not like', $to.'%'))
            ->whereNotExists(ResearchTranslation::query()->whereColumn('research_observation_id', 'research_observations.id')->where('language', $to)->toBase())
            ->orderBy('id')->limit(self::MOST)->get();
        $lines = array_values($rows->pluck('said')->unique()->all());

        if ($lines === []) {
            return self::NOTHING_LEFT;
        }

        $made = $this->translator->lines($lines, $version->language, $to, $by);

        if (is_string($made)) {
            return $made;
        }

        $kept = [];

        foreach ($lines as $at => $line) {
            $words = trim($made['lines'][$at] ?? '');

            if ($words !== '' && self::figures($words) === self::figures($line)) {
                $kept[$line] = $words;
            }
        }

        foreach ($rows as $row) {
            isset($kept[$row->said]) && ResearchTranslation::query()->firstOrCreate(
                ['research_observation_id' => $row->id, 'language' => $to],
                ['words' => $kept[$row->said], 'made_by' => mb_substr($made['by'], 0, 160), 'made_at' => now()],
            );
        }

        return $kept === [] ? self::FIGURES_CHANGED : count($kept);
    }

    /** @return list<string> the figures of a line, in any order: another language may turn them round */
    private static function figures(string $line): array
    {
        preg_match_all('/\d+/', Folded::text($line), $found);
        sort($found[0]);

        return $found[0];
    }
}
