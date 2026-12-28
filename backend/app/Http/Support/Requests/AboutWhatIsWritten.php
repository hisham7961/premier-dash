<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Access\Permissions;
use App\Models\Approval;

/** One version of a plan for the day something is gone, or of how something is done. Its words are read on its own page: of one that not everybody may read, not even the name stands here. */
final class AboutWhatIsWritten implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        if (($asked['about'] ?? null) === 'plan') {
            $said->typed('name', $asked['name'] ?? null)->words('back_within', self::span($asked['back_within'] ?? null))->words('loses_at_most', self::span($asked['loses_at_most'] ?? null));
        } else {
            $said->from('kind', 'enterprise_keep.kinds_of_procedure', $asked['kind'] ?? null)->typed('number', $asked['number'] ?? null)->typed('name', $asked['title'] ?? null)->words('reader_needs', self::rights((array) ($asked['needs'] ?? [])))
                ->words('reader_needs_then', array_key_exists('needs_then', $asked) ? self::rights((array) $asked['needs_then']) ?? self::everybody() : null);
        }

        $said->typed('version', $asked['version'] ?? null)->day('begins_on', $asked['from'] ?? null)->day('looked_at_again', $asked['review_on'] ?? null)->typed('why', $asked['because'] ?? null);
    }

    /** @return array{en: string, ar: string} */
    private static function everybody(): array
    {
        return ['en' => (string) __('enterprise_keep.nothing_more', [], 'en'), 'ar' => (string) __('enterprise_keep.nothing_more', [], 'ar')];
    }

    /** @return array{en: string, ar: string} an aim nobody said is told as not agreed */
    private static function span(mixed $minutes): array
    {
        return is_int($minutes) ? ['en' => trans_choice('enterprise_keep.lasts.minutes', $minutes, [], 'en'), 'ar' => trans_choice('enterprise_keep.minutes', $minutes, [], 'ar')]
            : ['en' => (string) __('enterprise_keep.not_agreed', [], 'en'), 'ar' => (string) __('enterprise_keep.not_agreed', [], 'ar')];
    }

    /**
     * @param  array<int, string>  $needs
     * @return array{en: string, ar: string}|null
     */
    private static function rights(array $needs): ?array
    {
        $its = Permissions::namesOf($needs);

        return $its === [] ? null : ['en' => implode(', ', array_column($its, 'name')), 'ar' => implode('، ', array_column($its, 'name_ar'))];
    }
}
