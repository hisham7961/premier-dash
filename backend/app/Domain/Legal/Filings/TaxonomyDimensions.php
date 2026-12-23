<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use Brick\Math\BigDecimal;
use DOMDocument;
use DOMElement;

/**
 * How a taxonomy breaks down what it has names for: the tables its definition links declare, the axes
 * of each table and the members of every axis.
 *
 * Read as XBRL Dimensions 1.0 has it. A concept is in a table where the table is stated for it or for
 * something above it. An axis has the members below it. One of them can be what is meant where nothing
 * is said, and is then never written.
 *
 * @phpstan-type Arc array{kind: string, role: string, from: string, to: string, onward: string, usable: bool, closed: bool, container: string, order: BigDecimal, priority: int, prohibited: bool}
 * @phpstan-type Axis array{typed: bool, default: ?string, members: list<string>}
 * @phpstan-type Table array{forbidden: bool, closed: bool, container: string, axes: array<string, Axis>}
 */
final readonly class TaxonomyDimensions
{
    /** Where in a context the members of a table stand. */
    public const SEGMENT = 'segment';

    public const SCENARIO = 'scenario';

    private const XBRLDT = 'http://xbrl.org/2005/xbrldt';

    private const ARCROLE = 'http://xbrl.org/int/dim/arcrole/';

    /**
     * @param  array<string, bool>  $axes  every axis it declares, and whether it takes a typed value in place of a member
     * @param  array<string, array<string, list<Table>>>  $tables  by concept, and by the role each is stated in
     */
    private function __construct(private array $axes, private array $tables) {}

    /**
     * @param  array<string, DOMDocument>  $documents
     * @param  array<string, string>  $byId  what each id in the schemas is the id of
     */
    public static function in(array $documents, array $byId): self
    {
        $arcs = self::arcsIn($documents, $byId);
        $axes = self::axesIn($documents);
        $defaults = [];

        foreach ($arcs['dimension-default'] ?? [] as $starts) {
            foreach ($starts as $axis => $to) {
                // One axis has one, whichever role it is stated in.
                $defaults[$axis] ??= $to[0]['to'];
            }
        }

        $tables = [];

        foreach (['all' => false, 'notAll' => true] as $kind => $forbidden) {
            foreach ($arcs[$kind] ?? [] as $role => $starts) {
                foreach ($starts as $concept => $stated) {
                    $named = [$concept, ...array_keys(self::below($concept, $role, $arcs))];

                    foreach ($stated as $arc) {
                        $table = [
                            'forbidden' => $forbidden,
                            'closed' => $arc['closed'],
                            'container' => $arc['container'],
                            'axes' => self::axesOfTable($arc['to'], $arc['onward'], $arcs, $axes, $defaults),
                        ];

                        foreach ($named as $one) {
                            $tables[$one][$role][] = $table;
                        }
                    }
                }
            }
        }

        return new self($axes, $tables);
    }

    /**
     * What one concept can be broken down by, for whoever is choosing. An axis is `needed` where the
     * concept is reported nowhere without a member of it.
     *
     * @return array<string, array{typed: bool, default: ?string, members: list<string>, needed: bool}>
     */
    public function axesOf(string $concept): array
    {
        $found = [];
        $roles = array_filter(array_map(
            static fn (array $tables): array => array_filter($tables, static fn (array $table): bool => ! $table['forbidden']),
            $this->tables[$concept] ?? [],
        ));

        foreach ($roles as $tables) {
            foreach (array_merge(...array_column($tables, 'axes')) as $axis => $said) {
                $found[$axis] ??= [...$said, 'in' => 0];
                $found[$axis]['members'] = array_values(array_unique([...$found[$axis]['members'], ...$said['members']]));
                $found[$axis]['in']++;
            }
        }

        return array_map(static fn (array $axis): array => [
            'typed' => $axis['typed'], 'default' => $axis['default'], 'members' => $axis['members'],
            'needed' => $axis['default'] === null && $axis['in'] === count($roles),
        ], $found);
    }

    /**
     * What is wrong with reporting a concept for these members, and where in a context each belongs.
     *
     * Where more than one role states tables for the concept, keeping to one of them is enough, and what
     * is said is what keeps it from the nearest.
     *
     * @param  array<string, string>  $members  by axis
     * @param  array<string, string>|null  $standing  where each stands in a context that is already written
     * @return array{0: list<string>, 1: array<string, string>}
     */
    public function fit(string $concept, array $members, ?array $standing = null): array
    {
        $unknown = [];

        foreach (array_keys($members) as $axis) {
            if (! isset($this->axes[$axis])) {
                $unknown[] = 'axis_unknown:'.self::nameOf($axis);
            } elseif ($this->axes[$axis]) {
                $unknown[] = 'axis_takes_a_value:'.self::nameOf($axis);
            }
        }

        $roles = $this->tables[$concept] ?? [];

        if ($unknown !== [] || $roles === []) {
            return [$unknown !== [] || $members === [] ? $unknown : ['concept_not_broken_down:'.self::nameOf($concept)], []];
        }

        $nearest = null;

        foreach ($roles as $tables) {
            [$problems, $containers] = self::fitIn($tables, $concept, $members, $standing);

            if ($problems === []) {
                return [[], $containers];
            }

            $nearest = $nearest === null || count($problems) < count($nearest) ? $problems : $nearest;
        }

        return [$nearest ?? [], []];
    }

    /**
     * @param  list<Table>  $tables  the ones one role states, all of which have to be kept to
     * @param  array<string, string>  $members
     * @param  array<string, string>|null  $standing
     * @return array{0: list<string>, 1: array<string, string>}
     */
    private static function fitIn(array $tables, string $concept, array $members, ?array $standing): array
    {
        $problems = [];
        $containers = [];

        foreach ($tables as $table) {
            $against = self::against($table, $members, $standing);

            if ($table['forbidden']) {
                $problems = [...$problems, ...($against === [] ? ['members_excluded:'.self::nameOf($concept)] : [])];

                continue;
            }

            $problems = [...$problems, ...$against];
            $containers += array_fill_keys(array_keys(array_intersect_key($members, $table['axes'])), $table['container']);
        }

        foreach (array_keys(array_diff_key($members, $containers)) as $axis) {
            $problems[] = 'axis_of_another_concept:'.self::nameOf($axis);
        }

        return [array_values(array_unique($problems)), $containers];
    }

    /**
     * @param  Table  $table
     * @param  array<string, string>  $members
     * @param  array<string, string>|null  $standing
     * @return list<string>
     */
    private static function against(array $table, array $members, ?array $standing): array
    {
        $problems = [];

        foreach ($table['axes'] as $axis => $said) {
            $member = $members[$axis] ?? null;
            $problems[] = match (true) {
                $said['typed'] => 'axis_takes_a_value:'.self::nameOf($axis),
                $member === null => $said['default'] === null ? 'axis_missing:'.self::nameOf($axis) : null,
                // What is meant where nothing is said may not be said as well.
                $member === $said['default'] => 'member_is_the_default:'.self::nameOf($member),
                ! in_array($member, $said['members'], true) => 'member_unknown:'.self::nameOf($member),
                $standing !== null && ($standing[$axis] ?? null) !== $table['container'] => 'member_out_of_place:'.self::nameOf($member),
                default => null,
            };
        }

        if ($table['closed']) {
            foreach (array_keys(array_diff_key($members, $table['axes'])) as $axis) {
                $problems[] = 'axis_of_another_concept:'.self::nameOf($axis);
            }
        }

        return array_values(array_filter($problems));
    }

    /**
     * @param  array<string, array<string, array<string, list<Arc>>>>  $arcs
     * @param  array<string, bool>  $axes
     * @param  array<string, string>  $defaults
     * @return array<string, Axis>
     */
    private static function axesOfTable(string $table, string $role, array $arcs, array $axes, array $defaults): array
    {
        $found = [];

        foreach ($arcs['hypercube-dimension'][$role][$table] ?? [] as $arc) {
            $usable = [];

            foreach ($arcs['dimension-domain'][$arc['onward']][$arc['to']] ?? [] as $domain) {
                foreach ([$domain['to'] => $domain['usable']] + self::below($domain['to'], $domain['onward'], $arcs) as $member => $can) {
                    $usable[$member] = ($usable[$member] ?? true) && $can;
                }
            }

            $found[$arc['to']] = [
                'typed' => $axes[$arc['to']] ?? false,
                'default' => $defaults[$arc['to']] ?? null,
                'members' => array_keys(array_filter($usable)),
            ];
        }

        return $found;
    }

    /**
     * Everything below one thing, and whether each may be used. A relation can go on in another role,
     * and none is followed twice, so a circle ends.
     *
     * @param  array<string, array<string, array<string, list<Arc>>>>  $arcs
     * @return array<string, bool>
     */
    private static function below(string $top, string $role, array $arcs): array
    {
        $found = [];
        $seen = [];
        $open = [[$top, $role]];

        while ($open !== []) {
            [$from, $within] = array_shift($open);

            foreach ($arcs['domain-member'][$within][$from] ?? [] as $arc) {
                $found[$arc['to']] = ($found[$arc['to']] ?? true) && $arc['usable'];
                $next = $arc['to'].' '.$arc['onward'];

                if (! isset($seen[$next])) {
                    $seen[$next] = true;
                    $open[] = [$arc['to'], $arc['onward']];
                }
            }
        }

        return $found;
    }

    /**
     * The relations that count, by what they say, the role they are stated in and where each starts.
     *
     * Another file of the taxonomy can take a relation away or state it again with a higher priority.
     *
     * @param  array<string, DOMDocument>  $documents
     * @param  array<string, string>  $byId
     * @return array<string, array<string, array<string, list<Arc>>>>
     */
    private static function arcsIn(array $documents, array $byId): array
    {
        $stated = [];

        foreach ($documents as $document) {
            foreach ($document->getElementsByTagNameNS(TaxonomyReader::LINK, 'definitionLink') as $link) {
                $role = $link->getAttributeNS(TaxonomyReader::XLINK, 'role');
                $labels = TaxonomyReader::labelsIn($link, $byId);

                foreach ($link->getElementsByTagNameNS(TaxonomyReader::LINK, 'definitionArc') as $element) {
                    $arc = self::arc($element, $role, $labels);

                    if ($arc === null) {
                        continue;
                    }

                    $at = implode("\n", [$arc['kind'], $role, $arc['from'], $arc['to']]);
                    $before = $stated[$at] ?? null;

                    if ($before === null || $arc['priority'] > $before['priority'] || ($arc['priority'] === $before['priority'] && $arc['prohibited'])) {
                        $stated[$at] = $arc;
                    }
                }
            }
        }

        $counted = array_filter($stated, static fn (array $arc): bool => ! $arc['prohibited']);
        usort($counted, static fn (array $one, array $other): int => $one['order']->compareTo($other['order']));
        $arcs = [];

        foreach ($counted as $arc) {
            $arcs[$arc['kind']][$arc['role']][$arc['from']][] = $arc;
        }

        return $arcs;
    }

    /**
     * @param  array<string, string>  $labels
     * @return Arc|null
     */
    private static function arc(DOMElement $element, string $role, array $labels): ?array
    {
        $says = $element->getAttributeNS(TaxonomyReader::XLINK, 'arcrole');
        $from = $labels[$element->getAttributeNS(TaxonomyReader::XLINK, 'from')] ?? null;
        $to = $labels[$element->getAttributeNS(TaxonomyReader::XLINK, 'to')] ?? null;

        if (! str_starts_with($says, self::ARCROLE) || $from === null || $to === null) {
            return null;
        }

        $order = trim($element->getAttribute('order'));
        $onward = $element->getAttributeNS(self::XBRLDT, 'targetRole');

        return [
            'kind' => substr($says, strlen(self::ARCROLE)),
            'role' => $role,
            'from' => $from,
            'to' => $to,
            // The role the relations after this one are stated in.
            'onward' => $onward === '' ? $role : $onward,
            'usable' => ! in_array($element->getAttributeNS(self::XBRLDT, 'usable'), ['false', '0'], true),
            'closed' => in_array($element->getAttributeNS(self::XBRLDT, 'closed'), ['true', '1'], true),
            'container' => $element->getAttributeNS(self::XBRLDT, 'contextElement') === self::SCENARIO ? self::SCENARIO : self::SEGMENT,
            'order' => BigDecimal::of(preg_match('/^\d+(\.\d+)?$/', $order) === 1 ? $order : 1),
            'priority' => (int) $element->getAttribute('priority'),
            'prohibited' => $element->getAttribute('use') === 'prohibited',
        ];
    }

    /**
     * @param  array<string, DOMDocument>  $documents
     * @return array<string, bool>
     */
    private static function axesIn(array $documents): array
    {
        $axes = [];

        foreach ($documents as $document) {
            $root = $document->documentElement;

            foreach ($root?->localName === 'schema' ? $root->childNodes : [] as $element) {
                if ($element instanceof DOMElement && $element->localName === 'element'
                    && TaxonomyReader::qualified($element, $element->getAttribute('substitutionGroup')) === self::XBRLDT.'#dimensionItem') {
                    $axes[TaxonomyConcept::key($root->getAttribute('targetNamespace'), $element->getAttribute('name'))]
                        = $element->hasAttributeNS(self::XBRLDT, 'typedDomainRef');
                }
            }
        }

        return $axes;
    }

    /** The name of something without the namespace it is in. */
    public static function nameOf(string $key): string
    {
        return TaxonomyConcept::named($key)['name'];
    }
}
