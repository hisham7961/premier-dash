<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Search;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Documents\Reading\Folded;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Models\User;

/**
 * The areas under Controls and registers and under Digital and technology, by their names.
 *
 * Each is a page, and only the server knows what it is called: the other pages are named in the
 * clients, which find those without asking and compare the words the same way. One whose workspace is
 * turned off for all a reader can open is not found, as it is not in their menu.
 */
final readonly class AreasByName
{
    /** The rank of a name that the words do not find. */
    private const OTHERWISE = 4;

    public function __construct(private CapabilityStates $states) {}

    /** @return list<array{to: string, title: string, within: string}> the closest name comes first */
    public function called(User $reader, string $words): array
    {
        $asked = self::plain($words);

        if ($asked === '' || ! $reader->hasPermission(Permissions::LEGAL_VIEW)) {
            return [];
        }

        // The Arabic article is put in or left out as people like.
        $asked = array_unique([$asked, (string) preg_replace('/(^| )ال(?=\p{L}{3})/u', '$1', $asked)]);
        $found = [];

        foreach (array_diff(ComplianceModule::WORKSPACES, $this->states->offForReader($reader)) as $workspace) {
            foreach (ComplianceModuleRegistry::in($workspace) as $area) {
                // An area of both workspaces is one page, and its first workspace is the one it is met in.
                if (isset($found[$area->key]) || ! $reader->hasPermission($area->permission)) {
                    continue;
                }

                $ranks = [];

                foreach (['en' => $area->label, 'ar' => $area->labelAr] as $language => $name) {
                    foreach ($asked as $typed) {
                        $ranks[] = self::rank(self::plain($name), self::plain((string) __('legal_modules.name.'.$workspace, [], $language)), $typed);
                    }
                }

                if (min($ranks) < self::OTHERWISE) {
                    $found[$area->key] = ['rank' => min($ranks), 'page' => [
                        'to' => '/legal/'.$workspace.'/'.$area->key,
                        'title' => SearchHit::inLanguage($area->label, $area->labelAr),
                        'within' => (string) __('legal_modules.name.'.$workspace),
                    ]];
                }
            }
        }

        usort($found, static fn (array $one, array $other): int => $one['rank'] <=> $other['rank']);

        return array_column($found, 'page');
    }

    /** Called exactly this, beginning with it, holding it, or saying each word of it together with where the page stands. */
    private static function rank(string $name, string $within, string $asked): int
    {
        $words = explode(' ', $asked);
        $in = static fn (string $text): int => count(array_filter($words, static fn (string $word): bool => str_contains($text, $word)));

        return match (true) {
            $name === $asked => 0,
            str_starts_with($name, $asked) => 1,
            str_contains($name, $asked) => 2,
            count($words) > 1 && $in($name) > 0 && $in($within.' '.$name) === count($words) => 3,
            default => self::OTHERWISE,
        };
    }

    /** Words as they are compared: one case, one spelling of each letter, and nothing but words. */
    private static function plain(string $words): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', str_replace('&', ' and ', mb_strtolower(Folded::text($words)))));
    }
}
