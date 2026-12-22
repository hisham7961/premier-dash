<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Models\LegalRuleVersion;

/**
 * The published pack versions a set of rule versions came out of.
 *
 * A figure worked out from a rule is only checkable later if it names the publication the rule was
 * in: rules move between versions of a pack, and "the rule" on its own does not say which reviewed
 * text was in front of whoever computed it.
 */
final class PackVersions
{
    /**
     * @param  list<int>  $ruleVersionIds
     * @return list<array{
     *     pack: string, title: string, title_ar: string,
     *     version_id: int, version: string, status: string, rule_version_ids: list<int>
     * }>
     */
    public static function behind(array $ruleVersionIds): array
    {
        if ($ruleVersionIds === []) {
            return [];
        }

        $packs = [];

        $versions = LegalRuleVersion::query()
            ->whereIn('id', array_values(array_unique($ruleVersionIds)))
            ->with('packVersion.pack')
            ->orderBy('id')
            ->get();

        foreach ($versions as $version) {
            $published = $version->packVersion;

            if ($published === null || $published->pack === null) {
                continue;
            }

            $id = (int) $published->id;

            $packs[$id] ??= [
                'pack' => (string) $published->pack->code,
                'title' => (string) $published->pack->title,
                'title_ar' => (string) $published->pack->title_ar,
                'version_id' => $id,
                'version' => (string) $published->version_label,
                'status' => (string) $published->status,
                'rule_version_ids' => [],
            ];

            $packs[$id]['rule_version_ids'][] = (int) $version->id;
        }

        ksort($packs);

        return array_values($packs);
    }

    /**
     * The same, as one line somebody can read: `AE.vat 2026.01, AE.wht 2026.02`.
     *
     * @param  list<array<string, mixed>>  $packs  the return of {@see self::behind()}
     */
    public static function named(array $packs): ?string
    {
        return $packs === []
            ? null
            : implode(', ', array_map(static fn (array $pack): string => $pack['pack'].' '.$pack['version'], $packs));
    }
}
