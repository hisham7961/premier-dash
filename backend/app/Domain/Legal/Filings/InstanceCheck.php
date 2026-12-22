<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalTaxonomy;
use App\Models\LegalTaxonomyMapping;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * What can be found wrong with a written document by reading it back beside its taxonomy.
 *
 * It reads the bytes and not the figures they were written from, so a fault in the writing is found
 * as well. Finding nothing is not the same as the document being valid, and is never called that.
 *
 * @phpstan-type Fact array{concept: string, name: string, context: string, unit: ?string, decimals: ?string, value: string}
 */
final class InstanceCheck
{
    private const INLINE = 'http://www.xbrl.org/2013/inlineXBRL';

    private const ISO4217 = 'http://www.xbrl.org/2003/iso4217';

    /** @return list<array{rule: string, message: string, message_ar: string}> */
    public static function of(string $bytes, LegalTaxonomy $taxonomy): array
    {
        $document = TaxonomyReader::parse($bytes);

        if ($document === null) {
            return [self::finding('not_xml', 'The document cannot be read as XML.', 'لا يمكن قراءة المستند بوصفه XML.')];
        }

        $read = TaxonomyReader::of($taxonomy);
        $contexts = self::contextsIn($document);
        $units = self::unitsIn($document);
        $facts = self::factsIn($document);
        $findings = self::aboutItsReference($document, (string) $taxonomy->entry_point);

        if ($facts === []) {
            $findings[] = self::finding('no_facts', 'The document reports nothing.', 'لا يبلّغ المستند بشيء.');
        }

        foreach ($facts as $fact) {
            $findings = [...$findings, ...self::aboutOne($fact, $read->concepts[$fact['concept']] ?? null, $contexts, $units)];
        }

        return [...$findings, ...self::contradictions($facts), ...self::sums($facts, $read)];
    }

    /** @return list<array{rule: string, message: string, message_ar: string}> */
    private static function aboutItsReference(DOMDocument $document, string $entryPoint): array
    {
        foreach ($document->getElementsByTagNameNS(TaxonomyReader::LINK, 'schemaRef') as $reference) {
            if ($reference->getAttributeNS(TaxonomyReader::XLINK, 'href') === $entryPoint) {
                return [];
            }
        }

        return [self::finding('schema_reference', 'The document does not point at the taxonomy it is written in.', 'لا يشير المستند إلى التصنيف الذي كُتب به.')];
    }

    /**
     * @param  Fact  $fact
     * @param  array<string, string>  $contexts
     * @param  array<string, string>  $units
     * @return list<array{rule: string, message: string, message_ar: string}>
     */
    private static function aboutOne(array $fact, ?TaxonomyConcept $concept, array $contexts, array $units): array
    {
        $name = $fact['name'];

        if ($concept === null || $concept->abstract) {
            return [self::finding('concept:'.$name, "The taxonomy declares nothing to report under {$name}.", "لا يعرّف التصنيف ما يُبلَّغ تحت {$name}.")];
        }

        $context = $contexts[$fact['context']] ?? null;
        $unit = $fact['unit'] === null ? null : ($units[$fact['unit']] ?? null);
        $findings = [];

        if ($context === null) {
            $findings[] = self::finding('context:'.$name, "{$name} names a context that is not in the document.", "يذكر {$name} سياقاً غير موجود في المستند.");
        } elseif ($context !== $concept->periodType) {
            $findings[] = self::finding('period:'.$name, "{$name} is reported for the wrong kind of period.", "أُبلغ عن {$name} لنوع خاطئ من الفترات.");
        }

        $measured = match (true) {
            $unit === null => LegalTaxonomyMapping::NONE,
            str_starts_with($unit, self::ISO4217.'#') => LegalTaxonomyMapping::CURRENCY,
            $unit === TaxonomyReader::XBRLI.'#pure' => LegalTaxonomyMapping::PURE,
            default => $unit,
        };

        if ($measured !== $concept->unit()) {
            $findings[] = self::finding('unit:'.$name, "{$name} is not in the unit the taxonomy asks for.", "ليس {$name} بالوحدة التي يطلبها التصنيف.");
        }

        if (($concept->unit() === LegalTaxonomyMapping::NONE) !== ($fact['decimals'] === null)) {
            $findings[] = self::finding('decimals:'.$name, "{$name} does not say how exact it is.", "لا يبيّن {$name} مدى دقته.");
        }

        $readable = match ($concept->holds) {
            TaxonomyConcept::MONETARY, TaxonomyConcept::NUMERIC => self::number($fact['value']) !== null,
            TaxonomyConcept::DATE => preg_match('/^\d{4}-\d{2}-\d{2}$/', $fact['value']) === 1,
            default => $fact['value'] !== '',
        };

        if (! $readable) {
            $findings[] = self::finding('value:'.$name, "{$name} does not hold a value of its kind.", "لا يحمل {$name} قيمة من نوعه.");
        }

        return $findings;
    }

    /**
     * One concept said twice for the same entity, period and unit with two values.
     *
     * @param  list<Fact>  $facts
     * @return list<array{rule: string, message: string, message_ar: string}>
     */
    private static function contradictions(array $facts): array
    {
        $said = [];
        $findings = [];

        foreach ($facts as $fact) {
            $at = $fact['concept'].' '.$fact['context'].' '.$fact['unit'];

            if (isset($said[$at]) && $said[$at] !== $fact['value']) {
                $findings[] = self::finding('contradiction:'.$fact['name'], "{$fact['name']} is reported twice with two values.", "أُبلغ عن {$fact['name']} مرتين بقيمتين مختلفتين.");
            }

            $said[$at] ??= $fact['value'];
        }

        return $findings;
    }

    /**
     * The sums the taxonomy states. One binds where its total and at least one of its parts are
     * reported together, and it is compared to the places the total says it is exact to.
     *
     * @param  list<Fact>  $facts
     * @return list<array{rule: string, message: string, message_ar: string}>
     */
    private static function sums(array $facts, TaxonomyReader $taxonomy): array
    {
        $reported = [];

        foreach ($facts as $fact) {
            $reported[$fact['context'].' '.$fact['unit']][$fact['concept']] ??= $fact;
        }

        $findings = [];

        foreach ($taxonomy->sums as $sum) {
            foreach ($reported as $together) {
                $total = $together[$sum['total']] ?? null;
                $parts = array_filter($sum['parts'], static fn (array $part): bool => isset($together[$part['concept']]));
                $stated = $total === null ? null : self::number($total['value']);

                if ($total === null || $stated === null || $parts === []) {
                    continue;
                }

                $added = BigDecimal::zero();

                foreach ($parts as $part) {
                    $one = $together[$part['concept']];
                    $value = self::rounded(self::number($one['value']) ?? BigDecimal::zero(), $one['decimals']);
                    $added = $added->plus($value->multipliedBy(BigDecimal::of($part['weight'])));
                }

                if (! self::rounded($added, $total['decimals'])->isEqualTo(self::rounded($stated, $total['decimals']))) {
                    $findings[] = self::finding(
                        'calculation:'.$total['name'],
                        "{$total['name']} is {$stated}, and the parts the taxonomy adds up to it come to {$added->strippedOfTrailingZeros()}.",
                        "قيمة {$total['name']} هي {$stated}، والأجزاء التي يجمعها التصنيف فيه تبلغ {$added->strippedOfTrailingZeros()}.",
                    );
                }
            }
        }

        return $findings;
    }

    /** @return list<Fact> */
    private static function factsIn(DOMDocument $document): array
    {
        $root = $document->documentElement;
        $facts = [];

        if ($root?->namespaceURI === TaxonomyReader::XBRLI && $root->localName === 'xbrl') {
            foreach ($root->childNodes as $node) {
                if ($node instanceof DOMElement && ! in_array($node->namespaceURI, [TaxonomyReader::XBRLI, TaxonomyReader::LINK], true)) {
                    $facts[] = [
                        'concept' => TaxonomyConcept::key((string) $node->namespaceURI, (string) $node->localName),
                        'name' => (string) $node->localName,
                        'context' => $node->getAttribute('contextRef'),
                        'unit' => $node->hasAttribute('unitRef') ? $node->getAttribute('unitRef') : null,
                        'decimals' => $node->hasAttribute('decimals') ? $node->getAttribute('decimals') : null,
                        'value' => trim($node->textContent),
                    ];
                }
            }

            return $facts;
        }

        foreach (['nonFraction', 'nonNumeric'] as $kind) {
            foreach ($document->getElementsByTagNameNS(self::INLINE, $kind) as $node) {
                /** @var DOMElement $node */
                [$prefix, $name] = explode(':', $node->getAttribute('name'), 2) + [1 => ''];
                $facts[] = [
                    'concept' => TaxonomyConcept::key((string) $node->lookupNamespaceURI($prefix), $name),
                    'name' => $name,
                    'context' => $node->getAttribute('contextRef'),
                    'unit' => $node->hasAttribute('unitRef') ? $node->getAttribute('unitRef') : null,
                    'decimals' => $node->hasAttribute('decimals') ? $node->getAttribute('decimals') : null,
                    'value' => ($node->getAttribute('sign') === '-' ? '-' : '').trim($node->textContent),
                ];
            }
        }

        return $facts;
    }

    /** @return array<string, string> whether each one is a day or a stretch of days */
    private static function contextsIn(DOMDocument $document): array
    {
        $contexts = [];

        foreach ($document->getElementsByTagNameNS(TaxonomyReader::XBRLI, 'context') as $context) {
            $contexts[$context->getAttribute('id')] = $context->getElementsByTagNameNS(TaxonomyReader::XBRLI, 'instant')->length > 0
                ? LegalTaxonomyMapping::INSTANT
                : LegalTaxonomyMapping::DURATION;
        }

        return $contexts;
    }

    /** @return array<string, string> the measure of each unit, by namespace and name */
    private static function unitsIn(DOMDocument $document): array
    {
        $units = [];

        foreach ((new DOMXPath($document))->query('//*[local-name()="unit"]/*[local-name()="measure"]') ?: [] as $measure) {
            /** @var DOMElement $measure */
            /** @var DOMElement $unit */
            $unit = $measure->parentNode;
            [$prefix, $name] = explode(':', trim($measure->textContent), 2) + [1 => ''];
            $units[$unit->getAttribute('id')] = $measure->lookupNamespaceURI($prefix).'#'.$name;
        }

        return $units;
    }

    private static function number(string $value): ?BigDecimal
    {
        try {
            return preg_match('/^[-+]?\d+(\.\d+)?$/', $value) === 1 ? BigDecimal::of($value) : null;
        } catch (MathException) {
            return null;
        }
    }

    private static function rounded(BigDecimal $value, ?string $decimals): BigDecimal
    {
        if ($decimals === null || $decimals === 'INF') {
            return $value;
        }

        $places = (int) $decimals;

        // A negative number of places is exact to tens, hundreds or more.
        return $places >= 0
            ? $value->toScale($places, RoundingMode::HalfEven)
            : $value->withPointMovedLeft(-$places)->toScale(0, RoundingMode::HalfEven)->withPointMovedRight(-$places);
    }

    /** @return array{rule: string, message: string, message_ar: string} */
    private static function finding(string $rule, string $message, string $messageAr): array
    {
        return ['rule' => $rule, 'message' => $message, 'message_ar' => $messageAr];
    }
}
