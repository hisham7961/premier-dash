<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Support\PeriodName;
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
 * as well. What it finds names the concept, the days, the part of a breakdown and the unit, because
 * somebody has to put it right. Finding nothing is not the same as the document being valid, and is
 * never called that.
 *
 * @phpstan-type Fact array{concept: string, name: string, context: string, unit: ?string, decimals: ?string, value: string}
 * @phpstan-type Context array{whose: string, kind: string, from: string, to: string, members: array<string, string>, standing: array<string, string>, problems: list<string>}
 * @phpstan-type Finding array{rule: string, message: string, message_ar: string}
 */
final class InstanceCheck
{
    private const INLINE = 'http://www.xbrl.org/2013/inlineXBRL';

    private const ISO4217 = 'http://www.xbrl.org/2003/iso4217';

    private const XBRLDI = 'http://xbrl.org/2006/xbrldi';

    /** @return list<Finding> */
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
            $findings = [...$findings, ...self::aboutOne($fact, $read, $contexts, $units)];
        }

        return [...$findings, ...self::contradictions($facts, $contexts, $units), ...self::sums($facts, $read, $contexts, $units)];
    }

    /** @return list<Finding> */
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
     * @param  array<string, Context>  $contexts
     * @param  array<string, string>  $units
     * @return list<Finding>
     */
    private static function aboutOne(array $fact, TaxonomyReader $taxonomy, array $contexts, array $units): array
    {
        $name = $fact['name'];
        $concept = $taxonomy->concepts[$fact['concept']] ?? null;

        if ($concept === null || $concept->abstract) {
            return [self::finding('concept:'.$name, "The taxonomy declares nothing to report under {$name}.", "لا يعرّف التصنيف ما يُبلَّغ تحت {$name}.")];
        }

        $context = $contexts[$fact['context']] ?? null;
        $findings = [];

        if ($context === null) {
            $findings[] = self::finding(
                'context:'.$name,
                "{$name} names the context \"{$fact['context']}\", which is not in the document.",
                "يذكر {$name} السياق \"{$fact['context']}\"، وهو غير موجود في المستند.",
            );
        } elseif ($context['kind'] !== $concept->periodType) {
            $aDay = $concept->periodType === LegalTaxonomyMapping::INSTANT;
            $findings[] = self::finding(
                'period:'.$name,
                "{$name} is reported for ".self::days($context, 'en').', and the taxonomy asks for '.($aDay ? 'one day.' : 'a period.'),
                "أُبلغ عن {$name} عن ".self::days($context, 'ar').'، والتصنيف يطلب '.($aDay ? 'يوماً واحداً.' : 'فترة.'),
            );
        }

        $findings = [...$findings, ...self::aboutItsUnit($fact, $concept, $units), ...self::aboutItsParts($fact, $context, $taxonomy)];

        if (! self::holds($concept, $fact['value'])) {
            $findings[] = self::finding('value:'.$name, "{$name} does not hold a value of its kind.", "لا يحمل {$name} قيمة من نوعه.");
        }

        return $findings;
    }

    /**
     * @param  Fact  $fact
     * @param  array<string, string>  $units
     * @return list<Finding>
     */
    private static function aboutItsUnit(array $fact, TaxonomyConcept $concept, array $units): array
    {
        $name = $fact['name'];
        $unit = self::measureOf($fact, $units);
        $findings = [];

        $measured = match (true) {
            $unit === '' => LegalTaxonomyMapping::NONE,
            str_starts_with($unit, self::ISO4217.'#') => LegalTaxonomyMapping::CURRENCY,
            $unit === TaxonomyReader::XBRLI.'#pure' => LegalTaxonomyMapping::PURE,
            default => $unit,
        };

        if ($measured !== $concept->unit()) {
            [$found, $foundAr] = self::unitInWords($measured, $unit === '' ? (string) $fact['unit'] : TaxonomyDimensions::nameOf($unit));
            [$asked, $askedAr] = self::unitInWords($concept->unit());
            $findings[] = self::finding(
                'unit:'.$name,
                "{$name} is reported as {$found}, and the taxonomy asks for {$asked}.",
                "أُبلغ عن {$name} بوصفه {$foundAr}، والتصنيف يطلب {$askedAr}.",
            );
        }

        if (($concept->unit() === LegalTaxonomyMapping::NONE) !== ($fact['decimals'] === null)) {
            $findings[] = $fact['decimals'] === null
                ? self::finding('decimals:'.$name, "{$name} does not say how exact it is.", "لا يبيّن {$name} مدى دقته.")
                : self::finding('decimals:'.$name, "{$name} is words and says how exact it is.", "{$name} نص، ومع ذلك يذكر مدى دقته.");
        }

        return $findings;
    }

    /**
     * Whether the part of a breakdown it is reported for is one the taxonomy has for it.
     *
     * @param  Fact  $fact
     * @param  Context|null  $context
     * @return list<Finding>
     */
    private static function aboutItsParts(array $fact, ?array $context, TaxonomyReader $taxonomy): array
    {
        if ($context === null) {
            return [];
        }

        $problems = $context['problems'] !== []
            ? $context['problems']
            : $taxonomy->dimensions()->fit($fact['concept'], $context['members'], $context['standing'])[0];

        return array_map(static fn (array $said): array => self::finding(
            'dimension:'.$fact['name'],
            "{$fact['name']}, for ".self::where($context, 'en').'. '.$said['en'],
            "{$fact['name']}، عن ".self::where($context, 'ar').'. '.$said['ar'],
        ), FilingWords::explain($problems));
    }

    private static function holds(TaxonomyConcept $concept, string $value): bool
    {
        return match ($concept->holds) {
            TaxonomyConcept::MONETARY, TaxonomyConcept::NUMERIC => self::number($value) !== null,
            TaxonomyConcept::DATE => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1,
            default => $value !== '',
        };
    }

    /**
     * One concept said twice for the same entity, period, part and unit with two values.
     *
     * @param  list<Fact>  $facts
     * @param  array<string, Context>  $contexts
     * @param  array<string, string>  $units
     * @return list<Finding>
     */
    private static function contradictions(array $facts, array $contexts, array $units): array
    {
        $said = [];
        $findings = [];

        foreach ($facts as $fact) {
            $at = $fact['concept'].' '.self::placeOf($fact, $contexts, $units);

            if (isset($said[$at]) && $said[$at] !== $fact['value']) {
                [$where, $whereAr] = self::whereOf($fact, $contexts);
                $findings[] = self::finding(
                    'contradiction:'.$fact['name'],
                    "{$fact['name']} is reported twice with two values{$where}.",
                    "أُبلغ عن {$fact['name']} مرتين بقيمتين مختلفتين{$whereAr}.",
                );
            }

            $said[$at] ??= $fact['value'];
        }

        return $findings;
    }

    /**
     * The sums the taxonomy states. One binds where its total and at least one of its parts are
     * reported together, for the same days and the same part of a breakdown, and it is compared to the
     * places the total says it is exact to.
     *
     * @param  list<Fact>  $facts
     * @param  array<string, Context>  $contexts
     * @param  array<string, string>  $units
     * @return list<Finding>
     */
    private static function sums(array $facts, TaxonomyReader $taxonomy, array $contexts, array $units): array
    {
        $reported = [];

        foreach ($facts as $fact) {
            $reported[self::placeOf($fact, $contexts, $units)][$fact['concept']] ??= $fact;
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
                    [$where, $whereAr] = self::whereOf($total, $contexts);
                    $findings[] = self::finding(
                        'calculation:'.$total['name'],
                        "{$total['name']} is {$stated}{$where}, and the parts the taxonomy adds up to it come to {$added->strippedOfTrailingZeros()}.",
                        "قيمة {$total['name']} هي {$stated}{$whereAr}، والأجزاء التي يجمعها التصنيف فيه تبلغ {$added->strippedOfTrailingZeros()}.",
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

    /** @return array<string, Context> */
    private static function contextsIn(DOMDocument $document): array
    {
        $contexts = [];

        foreach ($document->getElementsByTagNameNS(TaxonomyReader::XBRLI, 'context') as $context) {
            $said = static fn (string $element): string => trim((string) $context->getElementsByTagNameNS(TaxonomyReader::XBRLI, $element)->item(0)?->textContent);
            $day = $said('instant');
            $members = [];
            $standing = [];
            $problems = [];

            foreach ($context->getElementsByTagNameNS(self::XBRLDI, '*') as $member) {
                $axis = TaxonomyReader::qualified($member, $member->getAttribute('dimension'));

                if ($member->localName !== 'explicitMember') {
                    $problems[] = 'axis_takes_a_value:'.TaxonomyDimensions::nameOf($axis);
                } elseif (isset($members[$axis])) {
                    $problems[] = 'axis_named_twice:'.TaxonomyDimensions::nameOf($axis);
                } else {
                    $members[$axis] = TaxonomyReader::qualified($member, trim($member->textContent));
                    $standing[$axis] = (string) $member->parentNode?->localName;
                }
            }

            ksort($members);
            $contexts[$context->getAttribute('id')] = [
                'whose' => $context->getElementsByTagNameNS(TaxonomyReader::XBRLI, 'identifier')->item(0)?->getAttribute('scheme').' '.$said('identifier'),
                'kind' => $day === '' ? LegalTaxonomyMapping::DURATION : LegalTaxonomyMapping::INSTANT,
                'from' => $day === '' ? $said('startDate') : $day,
                'to' => $day === '' ? $said('endDate') : $day,
                'members' => $members, 'standing' => $standing, 'problems' => $problems,
            ];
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

    /**
     * The measure a figure is in. Empty where it names none, or one the document does not have.
     *
     * @param  Fact  $fact
     * @param  array<string, string>  $units
     */
    private static function measureOf(array $fact, array $units): string
    {
        return $fact['unit'] === null ? '' : ($units[$fact['unit']] ?? '');
    }

    /**
     * What a figure is said for, by what its context says and not by what the document calls it: two
     * contexts can say the same.
     *
     * @param  Fact  $fact
     * @param  array<string, Context>  $contexts
     * @param  array<string, string>  $units
     */
    private static function placeOf(array $fact, array $contexts, array $units): string
    {
        $context = $contexts[$fact['context']] ?? null;
        $said = $context === null ? [$fact['context']] : [
            $context['whose'], $context['kind'], $context['from'], $context['to'],
            http_build_query($context['members']),
        ];

        return implode("\n", [...$said, self::measureOf($fact, $units)]);
    }

    /**
     * The end of a sentence about it. Nothing where the document describes no such context.
     *
     * @param  Fact  $fact
     * @param  array<string, Context>  $contexts
     * @return array{0: string, 1: string}
     */
    private static function whereOf(array $fact, array $contexts): array
    {
        $context = $contexts[$fact['context']] ?? null;

        return $context === null ? ['', ''] : [' for '.self::where($context, 'en'), ' عن '.self::where($context, 'ar')];
    }

    /** @param  Context  $context */
    private static function where(array $context, string $locale): string
    {
        return implode($locale === 'ar' ? '، ' : ', ', [
            self::days($context, $locale),
            ...array_map(TaxonomyDimensions::nameOf(...), array_values($context['members'])),
        ]);
    }

    /** @param  Context  $context */
    private static function days(array $context, string $locale): string
    {
        foreach ([$context['from'], $context['to']] as $day) {
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $read) !== 1 || ! checkdate((int) $read[2], (int) $read[3], (int) $read[1])) {
                return $locale === 'ar' ? 'أيام لا تُقرأ' : 'days that cannot be read';
            }
        }

        return $context['kind'] === LegalTaxonomyMapping::INSTANT
            ? PeriodName::day($context['to'], $locale)
            : PeriodName::between($context['from'], $context['to'], $locale, within: true);
    }

    /** @return array{0: string, 1: string} */
    private static function unitInWords(string $unit, string $called = ''): array
    {
        return match ($unit) {
            LegalTaxonomyMapping::CURRENCY => $called === '' ? ['an amount in a currency', 'مبلغاً بعملة'] : ["an amount in {$called}", "مبلغاً بعملة {$called}"],
            LegalTaxonomyMapping::PURE => ['a plain number', 'رقماً بلا وحدة'],
            LegalTaxonomyMapping::NONE => $called === '' ? ['something with no unit', 'قيمة بلا وحدة'] : ["something in the unit \"{$called}\", which is not in the document", "قيمة بالوحدة \"{$called}\" غير الموجودة في المستند"],
            default => ["something in {$called}", "قيمة بوحدة {$called}"],
        };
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

    /** @return Finding */
    private static function finding(string $rule, string $message, string $messageAr): array
    {
        return ['rule' => $rule, 'message' => $message, 'message_ar' => $messageAr];
    }
}
