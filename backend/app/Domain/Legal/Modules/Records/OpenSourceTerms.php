<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

/**
 * What the well-known open-source licences ask for, by their SPDX identifier.
 *
 * A reading aid and not advice: it names the obligation a person has to look at. An identifier that
 * is not here answers null, which means "read the licence" and never "nothing to do".
 */
final class OpenSourceTerms
{
    /** Asks for the source, or the same licence, when a product carrying it is given to others. */
    private const STRONG = ['notice', 'state_changes', 'disclose_source', 'same_licence'];

    private const LIBRARY = ['notice', 'state_changes', 'disclose_source'];

    /** @var array<string, list<string>> */
    private const TERMS = [
        'MIT' => ['notice'],
        'ISC' => ['notice'],
        'BSD-2-Clause' => ['notice'],
        'BSD-3-Clause' => ['notice'],
        'Zlib' => ['notice'],
        'Unlicense' => ['none_known'],
        'CC0-1.0' => ['none_known'],
        'Apache-2.0' => ['notice', 'state_changes', 'patents'],
        'MPL-2.0' => [...self::LIBRARY, 'patents'],
        'EPL-2.0' => [...self::LIBRARY, 'patents'],
        'CDDL-1.0' => [...self::LIBRARY, 'patents'],
        'LGPL-2.1-only' => self::LIBRARY,
        'LGPL-2.1-or-later' => self::LIBRARY,
        'LGPL-3.0-only' => [...self::LIBRARY, 'patents'],
        'LGPL-3.0-or-later' => [...self::LIBRARY, 'patents'],
        'GPL-2.0-only' => self::STRONG,
        'GPL-2.0-or-later' => self::STRONG,
        'GPL-3.0-only' => [...self::STRONG, 'patents'],
        'GPL-3.0-or-later' => [...self::STRONG, 'patents'],
        'OSL-3.0' => [...self::STRONG, 'network_use', 'patents'],
        'EUPL-1.2' => [...self::STRONG, 'network_use'],
        'AGPL-3.0-only' => [...self::STRONG, 'network_use', 'patents'],
        'AGPL-3.0-or-later' => [...self::STRONG, 'network_use', 'patents'],
        'SSPL-1.0' => [...self::STRONG, 'network_use'],
    ];

    /** @return list<string>|null The obligations by name, or null for an identifier not listed here. */
    public static function of(string $spdxId): ?array
    {
        return self::TERMS[$spdxId] ?? null;
    }

    /**
     * The obligation that pulls against how the component is shipped, or null where none does.
     *
     * "Conflicts" is a reason to look, never a finding of breach. Whether it bites depends on how
     * the component is linked and delivered, which only the determination on the record says.
     */
    public static function conflictWith(string $spdxId, string $distribution): ?string
    {
        $terms = self::of($spdxId) ?? [];

        return match ($distribution) {
            'proprietary_distributed' => in_array('same_licence', $terms, true) ? 'same_licence' : null,
            'hosted' => in_array('network_use', $terms, true) ? 'network_use' : null,
            'not_known' => in_array('same_licence', $terms, true) ? 'same_licence' : null,
            default => null,
        };
    }
}
