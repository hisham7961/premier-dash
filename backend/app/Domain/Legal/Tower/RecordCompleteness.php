<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Profile\Completeness;
use App\Domain\Legal\Profile\EntityOnADay;
use App\Domain\Legal\Profile\Gap;
use App\Domain\Legal\RecordPage;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How much of what a company's record has to hold somebody has recorded, and by name what is missing.
 *
 * It says nothing about whether the company obeys anybody. A company nobody has filled in yet is at
 * nought with the whole list beside it, and nought here is the measurement and not a gap in it.
 */
final class RecordCompleteness
{
    /** Without these there would be no company to ask about, so that they are there shows nothing. */
    private const ALWAYS_THERE = ['country_code'];

    /** @return array{figure: Metric, companies: array<int, Metric>} */
    public function of(TowerScope $scope): array
    {
        $companies = [];
        $total = ['recorded' => 0, 'asked' => 0, 'withheld' => 0, 'to_check' => 0];
        $missing = [];

        foreach ($scope->entities as $id => $entity) {
            $gaps = collect(Completeness::of(
                EntityOnADay::read($entity, $scope->dayOf($entity)),
                $scope->may(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
            ))->reject(static fn (Gap $gap): bool => in_array($gap->about, self::ALWAYS_THERE, true))->groupBy('about');

            $counts = ['recorded' => 0, 'asked' => 0, 'withheld' => 0, 'to_check' => 0];
            $fields = [];

            foreach ($gaps as $same) {
                if ($same->contains('because', Completeness::NOT_YOURS_TO_SEE)) {
                    $counts['withheld']++;

                    continue;
                }

                $counts['asked']++;
                $nothing = $same->first(static fn (Gap $gap): bool => in_array(
                    $gap->because, [Completeness::NOTHING_RECORDED, Completeness::ONLY_PROPOSED], true,
                ));

                if ($nothing instanceof Gap) {
                    $fields[] = [
                        'section' => $nothing->section, 'about' => $nothing->about, 'because' => $nothing->because,
                        'name' => (string) __('legal_entities.asked.'.$nothing->about, [], 'en'),
                        'name_ar' => (string) __('legal_entities.asked.'.$nothing->about, [], 'ar'),
                    ];

                    continue;
                }

                $counts['recorded']++;
                $counts['to_check'] += $same->contains('state', Gap::HEALTHY) && $same->count() === 1 ? 0 : 1;
            }

            foreach ($counts as $what => $count) {
                $total[$what] += $count;
            }

            $link = (string) RecordPage::of(RecordPage::about($entity), (int) $id);
            $companies[(int) $id] = self::share($counts, ['link' => $link]);
            $missing[] = [...TowerScope::named($entity), 'missing_fields' => $fields, 'link' => $link];
        }

        return [
            'figure' => self::share($total, [
                'missing_fields' => array_values(array_filter($missing, static fn (array $one): bool => $one['missing_fields'] !== [])),
                'references' => References::of([References::JURISDICTIONS => array_keys($scope->places())]),
            ]),
            'companies' => $companies,
        ];
    }

    /**
     * @param  array{recorded: int, asked: int, withheld: int, to_check: int}  $counts
     * @param  array<string, mixed>  $meta
     */
    private static function share(array $counts, array $meta): Metric
    {
        [$numerator, $numeratorAr] = TowerWords::pair('completeness.numerator');
        [$denominator, $denominatorAr] = TowerWords::pair('completeness.denominator');
        $meta = [
            ...$meta,
            'numerator' => $counts['recorded'],
            'denominator' => $counts['asked'],
            'numerator_is' => $numerator, 'numerator_is_ar' => $numeratorAr,
            'denominator_is' => $denominator, 'denominator_is_ar' => $denominatorAr,
            'recorded_and_unproved' => $counts['to_check'],
            'withheld' => $counts['withheld'],
        ];

        if ($counts['asked'] === 0) {
            [$en, $ar] = TowerWords::pair('nobody_in_view');

            return Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE, $en, $meta, $ar);
        }

        $percent = BigDecimal::of($counts['recorded'])->multipliedBy(100)->dividedBy($counts['asked'], 2, RoundingMode::HalfUp);

        if ($counts['withheld'] === 0) {
            return Metric::ok($percent, $meta);
        }

        [$en, $ar] = TowerWords::pair('completeness.some_withheld');

        return Metric::estimated($percent, $en, $meta, $ar);
    }
}
