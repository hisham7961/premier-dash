<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\LegalTaxonomy;
use App\Models\LegalTaxonomyFile;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A taxonomy nobody published: five things to report, a heading, one sum, and in two more files how
 * some of it is broken down.
 *
 * It says what this platform does with a taxonomy. It says nothing of any authority's own, and
 * none of those is in this repository.
 */
trait InventsATaxonomy
{
    /** Nobody can own this address, so nothing in a test can point at a real one. */
    private const NAMESPACE = 'http://taxonomy.example.invalid/2026';

    private const ENTRY = 'http://taxonomy.example.invalid/2026/return.xsd';

    /** Where the axes and their members are. */
    private const PARTS = 'http://taxonomy.example.invalid/2026/parts';

    private static function schema(): string
    {
        $concept = static fn (string $name, string $type, string $period, string $more = ''): string => sprintf(
            '<xs:element name="%1$s" id="fx_%1$s" type="%2$s" substitutionGroup="xbrli:item" xbrli:periodType="%3$s" nillable="true"%4$s/>',
            $name, $type, $period, $more,
        );

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema" xmlns:xbrli="http://www.xbrl.org/2003/instance" xmlns:fx="'.self::NAMESPACE.'" targetNamespace="'.self::NAMESPACE.'" elementFormDefault="qualified">'
            // One type derived from another, as every real taxonomy has them.
            .'<xs:complexType name="taxAmount"><xs:simpleContent><xs:restriction base="xbrli:monetaryItemType"/></xs:simpleContent></xs:complexType>'
            .$concept('ReturnHeading', 'xbrli:stringItemType', 'duration', ' abstract="true"')
            .$concept('OutputTax', 'fx:taxAmount', 'duration')
            .$concept('InputTax', 'xbrli:monetaryItemType', 'duration')
            .$concept('NetTax', 'xbrli:monetaryItemType', 'duration')
            .$concept('TaxOwed', 'xbrli:monetaryItemType', 'instant')
            .$concept('TaxNumber', 'xbrli:stringItemType', 'duration')
            .'</xs:schema>';
    }

    /** What the net is made of: output less input, unless a test says otherwise. */
    private static function sums(string $input = '-1'): string
    {
        $place = static fn (string $name): string => '<link:loc xlink:type="locator" xlink:href="return.xsd#fx_'.$name.'" xlink:label="'.$name.'"/>';
        $arc = static fn (string $part, string $weight): string => '<link:calculationArc xlink:type="arc" xlink:arcrole="http://www.xbrl.org/2003/arcrole/summation-item" xlink:from="NetTax" xlink:to="'.$part.'" order="1" weight="'.$weight.'"/>';

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<link:linkbase xmlns:link="http://www.xbrl.org/2003/linkbase" xmlns:xlink="http://www.w3.org/1999/xlink">'
            .'<link:calculationLink xlink:type="extended" xlink:role="http://www.xbrl.org/2003/role/link">'
            .$place('NetTax').$place('OutputTax').$place('InputTax').$arc('OutputTax', '1').$arc('InputTax', $input)
            .'</link:calculationLink></link:linkbase>';
    }

    /**
     * Two ways of breaking it down. Output and net tax by place, where all places are meant if none is
     * named. Input tax by scheme, of which one has to be named.
     */
    private static function parts(): string
    {
        $element = static fn (string $name, string $group, string $more = ''): string => sprintf(
            '<xs:element name="%1$s" id="pt_%1$s" type="xbrli:stringItemType" substitutionGroup="%2$s" xbrli:periodType="duration" abstract="true" nillable="true"%3$s/>',
            $name, $group, $more,
        );

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema" xmlns:xbrli="http://www.xbrl.org/2003/instance" xmlns:xbrldt="http://xbrl.org/2005/xbrldt" xmlns:pt="'.self::PARTS.'" targetNamespace="'.self::PARTS.'">'
            .$element('PlaceTable', 'xbrldt:hypercubeItem').$element('SchemeTable', 'xbrldt:hypercubeItem')
            .$element('PlaceAxis', 'xbrldt:dimensionItem').$element('SchemeAxis', 'xbrldt:dimensionItem')
            .$element('BranchAxis', 'xbrldt:dimensionItem', ' xbrldt:typedDomainRef="#pt_branch"')
            .implode('', array_map(static fn (string $member): string => $element($member, 'xbrli:item'), ['AllPlaces', 'NorthPlace', 'SouthPlace', 'ClosedPlace', 'AllSchemes', 'CashScheme']))
            .'</xs:schema>';
    }

    private static function breakdown(): string
    {
        $link = static function (string $role, array $arcs): string {
            $places = array_values(array_unique(array_merge(...array_map(static fn (array $arc): array => [$arc[1], $arc[2]], $arcs))));
            $order = 0;

            return '<link:definitionLink xlink:type="extended" xlink:role="http://taxonomy.example.invalid/role/'.$role.'">'
                .implode('', array_map(static fn (string $id): string => '<link:loc xlink:type="locator" xlink:href="'.(str_starts_with($id, 'fx_') ? 'return' : 'parts').'.xsd#'.$id.'" xlink:label="'.$id.'"/>', $places))
                .implode('', array_map(static function (array $arc) use (&$order): string {
                    return '<link:definitionArc xlink:type="arc" xlink:arcrole="http://xbrl.org/int/dim/arcrole/'.$arc[0].'" xlink:from="'.$arc[1].'" xlink:to="'.$arc[2].'" order="'.++$order.'"'.($arc[3] ?? '').'/>';
                }, $arcs))
                .'</link:definitionLink>';
        };

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<link:linkbase xmlns:link="http://www.xbrl.org/2003/linkbase" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:xbrldt="http://xbrl.org/2005/xbrldt">'
            .$link('places', [
                ['all', 'fx_ReturnHeading', 'pt_PlaceTable', ' xbrldt:contextElement="segment" xbrldt:closed="true"'],
                ['domain-member', 'fx_ReturnHeading', 'fx_OutputTax'],
                ['domain-member', 'fx_ReturnHeading', 'fx_NetTax'],
                ['hypercube-dimension', 'pt_PlaceTable', 'pt_PlaceAxis'],
                ['dimension-domain', 'pt_PlaceAxis', 'pt_AllPlaces'],
                ['dimension-default', 'pt_PlaceAxis', 'pt_AllPlaces'],
                ['domain-member', 'pt_AllPlaces', 'pt_NorthPlace'],
                ['domain-member', 'pt_AllPlaces', 'pt_SouthPlace'],
                ['domain-member', 'pt_AllPlaces', 'pt_ClosedPlace', ' xbrldt:usable="false"'],
            ])
            .$link('schemes', [
                ['all', 'fx_InputTax', 'pt_SchemeTable', ' xbrldt:contextElement="scenario"'],
                ['hypercube-dimension', 'pt_SchemeTable', 'pt_SchemeAxis'],
                ['dimension-domain', 'pt_SchemeAxis', 'pt_AllSchemes', ' xbrldt:usable="false"'],
                ['domain-member', 'pt_AllSchemes', 'pt_CashScheme'],
            ])
            .'</link:linkbase>';
    }

    /**
     * One that is on nobody's record, with its files handed over instead of looked up.
     *
     * @param  array<string, string>  $files  path => contents
     */
    private static function taxonomyHolding(array $files): LegalTaxonomy
    {
        $taxonomy = new class extends LegalTaxonomy
        {
            /** @var Collection<int, LegalTaxonomyFile> */
            public Collection $published;

            public function files(): HasMany
            {
                return new class($this->published) extends HasMany
                {
                    /** @param  Collection<int, LegalTaxonomyFile>  $published */
                    public function __construct(private readonly Collection $published) {}

                    public function get($columns = ['*'])
                    {
                        return $this->published;
                    }
                };
            }
        };
        $taxonomy->published = new Collection(array_map(
            static fn (string $path, string $contents): LegalTaxonomyFile => (new LegalTaxonomyFile)->forceFill(['path' => $path, 'contents' => $contents]),
            array_keys($files), array_values($files),
        ));

        return $taxonomy->forceFill(['entry_point' => self::ENTRY]);
    }
}
