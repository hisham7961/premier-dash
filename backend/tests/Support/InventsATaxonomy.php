<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * A taxonomy nobody published: five things to report, a heading, and one sum.
 *
 * It says what this platform does with a taxonomy. It says nothing of any authority's own, and
 * none of those is in this repository.
 */
trait InventsATaxonomy
{
    /** Nobody can own this address, so nothing in a test can point at a real one. */
    private const NAMESPACE = 'http://taxonomy.example.invalid/2026';

    private const ENTRY = 'http://taxonomy.example.invalid/2026/return.xsd';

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
}
