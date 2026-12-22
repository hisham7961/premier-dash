<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\Withholding;
use App\Domain\Legal\Modules\Records\Places;
use App\Domain\Money\Money;
use App\Domain\Support\Figures;
use App\Models\TaxTreaty;
use App\Models\TaxTreatyRate;
use App\Models\TaxTreatyVersion;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * What a treaty on record says of a dividend, beside the paying country's own rate.
 *
 * It takes nothing off the tax worked out. Who holds the shares, where they are taxed and whose the
 * income is cannot be seen from here, and a relief nobody proved is a tax still owed. So a lower
 * rate is offered with what would have to be shown for it, and two countries with no treaty on
 * record are an unknown: one may well exist that nobody entered.
 *
 * @phpstan-type Text array{id: int, title: string, title_ar: string, version: string, from: string, source_version_id: int|null, rates: list<array{id: int, article: string, percent: string, least_share: string|null, own_income: bool, note: string|null}>}
 */
final class TreatyPosition
{
    /** How the record of a run names what it read here. */
    private const READING = 'treaty';

    /**
     * @param  string|null  $rate  what the paying country's own rules would take, or null where none was settled
     * @return array{options: list<array<string, mixed>>, unknown: array{0: string, 1: string}|null, note: array{0: string, 1: string}|null}
     */
    public static function onADividend(ScenarioRun $run, int $place, string $amount, string $currency, ?string $rate): array
    {
        $answer = ['options' => [], 'unknown' => null, 'note' => null];
        $payer = $run->countryOf($place);
        $recipient = $run->definition->text('recipient_country');

        // Nothing crosses a border, or nothing is withheld for a treaty to lower.
        if ($payer === null || $payer === $recipient || ($rate !== null && BigDecimal::of($rate)->isZero())) {
            return $answer;
        }

        // The author's to say, and no gap in what is on record.
        if ($recipient === null) {
            return [...$answer, 'note' => $rate === null ? null : [
                'The shareholder\'s country is not stated, so no tax treaty was looked for.',
                'لم تُذكر دولة المساهم، فلم يُبحث عن معاهدة ضريبية.',
            ]];
        }

        $texts = self::between($run, $payer, $recipient);

        if (count($texts) !== 1) {
            return [...$answer, 'unknown' => $texts === [] ? [
                'No tax treaty between the two countries is on record here as in force on that day, so none is '
                    .'counted. That does not mean there is none.',
                'لا معاهدة ضريبية بين البلدين مسجَّلة هنا على أنها سارية في ذلك اليوم، فلا يُحتسب شيء منها. '
                    .'وهذا لا يعني عدم وجودها.',
            ] : [
                'More than one version of a treaty between the two countries claims that day, so none is used.',
                'أكثر من نسخة من معاهدة بين البلدين تشمل ذلك اليوم، فلا تُستعمل أيٌّ منها.',
            ]];
        }

        $text = $texts[0];

        if ($text['rates'] === []) {
            return [...$answer, 'unknown' => [
                'The treaty on record between the two countries gives no rate for a dividend, so nothing is taken from it.',
                'لا تذكر المعاهدة المسجَّلة بين البلدين نسبة لتوزيعات الأرباح، فلا يُؤخذ منها شيء.',
            ]];
        }

        $share = $run->definition->decimal('recipient_share_percent');
        $open = array_values(array_filter($text['rates'], static fn (array $one): bool => $share === null
            || $one['least_share'] === null
            || ! BigDecimal::of($share)->isLessThan($one['least_share'])));

        if ($rate === null) {
            $most = static fn (string $between): string => implode($between, array_unique(array_map(
                static fn (array $one): string => (string) Figures::inline($one['percent'].'%'), $open === [] ? $text['rates'] : $open,
            )));

            return [...$answer, 'unknown' => [
                'The treaty on record between the two countries lets no more than this be withheld from a dividend, by its '
                    .'conditions: '.$most(', ').'. The rate here is not known, so nothing is worked out from it.',
                'لا تسمح المعاهدة المسجَّلة بين البلدين باستقطاع أكثر من هذا من توزيعات الأرباح، بحسب شروطها: '
                    .$most('، ').'. والنسبة هنا غير معروفة، فلا يُحتسب منها شيء.',
            ]];
        }

        $lower = array_values(array_filter($open, static fn (array $one): bool => BigDecimal::of($one['percent'])->isLessThan($rate)));

        return $lower === [] ? [...$answer, 'note' => [
            'The treaty on record between the two countries gives no lower rate on this payment.',
            'لا تعطي المعاهدة المسجَّلة بين البلدين نسبة أقل على هذه الدفعة.',
        ]] : [...$answer, 'options' => array_map(
            static fn (array $one): array => self::option($run, $place, $text, $one, $recipient, $amount, $currency), $lower,
        )];
    }

    /**
     * The treaty versions these readings rested on.
     *
     * @param  array<string, mixed>  $readings  as `ScenarioRecord::all()` gives them
     * @return list<int>
     */
    public static function readIn(array $readings): array
    {
        $read = [];

        foreach ($readings as $key => $texts) {
            if (str_starts_with((string) $key, self::READING.'|') && is_array($texts)) {
                $read = [...$read, ...array_map(intval(...), array_column($texts, 'id'))];
            }
        }

        $read = array_values(array_unique($read));
        sort($read);

        return $read;
    }

    /**
     * The texts in force between two countries on the scenario's day, each with its dividend rates,
     * the lowest first.
     *
     * @return list<Text>
     */
    private static function between(ScenarioRun $run, string $payer, string $recipient): array
    {
        /** @var list<Text> */
        return $run->record->remember(
            implode('|', [self::READING, $payer, $recipient, $run->asOf()]),
            static fn (): array => Withholding::treatiesBetween($payer, $recipient)
                ->flatMap(static fn (TaxTreaty $treaty): Collection => $treaty->versions()->governingOn($run->date())->with(['treaty', 'rates'])->orderBy('id')->get())
                ->map(static fn (TaxTreatyVersion $version): array => [
                    'id' => (int) $version->id,
                    'title' => (string) $version->treaty?->title,
                    'title_ar' => (string) $version->treaty?->title_ar,
                    'version' => (string) $version->version_label,
                    'from' => $version->effective_from->toDateString(),
                    'source_version_id' => $version->legal_source_version_id === null ? null : (int) $version->legal_source_version_id,
                    'rates' => $version->rates
                        ->where('payment_kind', CrossBorderVocabulary::DIVIDEND)
                        ->sort(static fn (TaxTreatyRate $one, TaxTreatyRate $other): int => BigDecimal::of($one->rate_percent)->compareTo($other->rate_percent) ?: $one->id <=> $other->id)
                        ->map(static fn (TaxTreatyRate $rate): array => [
                            'id' => (int) $rate->id,
                            'article' => (string) $rate->article,
                            'percent' => self::plain((string) $rate->rate_percent),
                            'least_share' => $rate->minimum_shareholding_percent === null ? null : self::plain((string) $rate->minimum_shareholding_percent),
                            'own_income' => (bool) $rate->requires_beneficial_owner,
                            'note' => $rate->condition_note,
                        ])
                        ->values()->all(),
                ])
                ->values()->all(),
        );
    }

    /**
     * One rate of a treaty, in the shape a relief of the paying country's own law has.
     *
     * @param  Text  $text
     * @param  array{id: int, article: string, percent: string, least_share: string|null, own_income: bool, note: string|null}  $rate
     * @return array<string, mixed>
     */
    private static function option(ScenarioRun $run, int $place, array $text, array $rate, string $recipient, string $amount, string $currency): array
    {
        $country = Places::named($recipient);
        $least = (string) Figures::inline($rate['least_share'].'%');

        return [
            'jurisdiction_id' => $place,
            'rule_id' => null,
            'rule_key' => null,
            'rule_version_id' => null,
            'rule_version_label' => null,
            'effective_from' => $text['from'],
            'pack' => null,
            'pack_version' => null,
            'source_version_ids' => array_filter([$text['source_version_id']]),
            'is_ai_proposed' => false,
            'title' => $text['title'],
            'title_ar' => $text['title_ar'],
            'treaty' => [
                'treaty_version_id' => $text['id'],
                'treaty_rate_id' => $rate['id'],
                'version' => $text['version'],
                'article' => $rate['article'],
            ],
            'scope' => null,
            'is_full' => BigDecimal::of($rate['percent'])->isZero(),
            'reduced_rate_percent' => $rate['percent'],

            // An if, and never what the scenario says is owed.
            'would_withhold' => $run->disclosure->modelled(SimulatedBasis::estimated(
                Money::of(ScenarioRates::percentOf($amount, $rate['percent']), $currency),
                ['base' => $amount, 'rate_percent' => $rate['percent'], 'treaty_version_id' => $text['id']],
            )),
            'conditions' => [
                self::condition('recipient_country', 'residence for tax in '.$country['name'], 'الإقامة الضريبية في '.$country['name_ar']),
                ...($rate['own_income'] ? [self::condition('recipient_is_beneficial_owner', 'that the dividend is the shareholder\'s own income', 'أن الأرباح دخلٌ للمساهم نفسه')] : []),
                ...($rate['least_share'] === null ? [] : [self::condition('recipient_share_percent', 'a holding of at least '.$least.' of the company', 'حصة لا تقل عن '.$least.' من الشركة')]),
                ...($rate['note'] === null ? [] : [self::condition('condition_note', $rate['note'], $rate['note'])]),
            ],
            'verification' => LawfulPlanning::VERIFICATION,
            'verification_ar' => LawfulPlanning::VERIFICATION_AR,
            'is_a_qualification_finding' => false,
        ];
    }

    /** @return array{input: string, label: string, label_ar: string, is_established: null} */
    private static function condition(string $input, string $en, string $ar): array
    {
        return ['input' => $input, 'label' => $en, 'label_ar' => $ar, 'is_established' => null];
    }

    private static function plain(string $percent): string
    {
        return (string) BigDecimal::of($percent)->strippedOfTrailingZeros();
    }
}
