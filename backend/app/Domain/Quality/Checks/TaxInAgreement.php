<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\AsksWhoIsReading;
use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use App\Domain\Quality\TaxAgreement;
use App\Domain\Support\Figures;
use App\Domain\Support\PeriodName;
use App\Models\User;

/**
 * Tax that is one amount in the books, another by the approved rules or another on the register.
 *
 * One line for each set of books and tax. A difference is a warning and never a confirmed fault: an entry,
 * a return and the reading of a rule can each be the wrong one, and the amounts do not say which. What
 * could not be compared is unknown, with the reason. Nothing on record is not agreement.
 */
final class TaxInAgreement extends MirrorCheck implements AsksWhoIsReading
{
    /** What these amounts are called among the datasets of this page. */
    public const DATASET = 'tax_figures';

    /** What an authority was told or what is entered as owed to it, which weighs more than a line of a sale. */
    private const WEIGHS_MORE = [TaxAgreement::RETURNED, TaxAgreement::ASSESSED, TaxAgreement::ENTERED];

    /** Which of the three each amount of a pair is, under the name the evidence gives it. */
    private const STANDS = [
        TaxAgreement::SALES => 'in_the_books', TaxAgreement::WITHHELD => 'in_the_books', TaxAgreement::ENTERED => 'in_the_books',
        TaxAgreement::RETURNED => 'on_the_register', TaxAgreement::ASSESSED => 'on_the_register',
        TaxAgreement::BY_THE_RULES => 'by_the_rules', TaxAgreement::IN_THE_BOOKS => 'in_the_books',
    ];

    public function key(): string
    {
        return 'tax_agreement';
    }

    public function dataset(): string
    {
        return self::DATASET;
    }

    public function permission(): string
    {
        return TaxAgreement::PERMISSION;
    }

    public function isFor(User $reader): bool
    {
        return app(TaxAgreement::class)->mayBeToldTo($reader);
    }

    /** None: which of the amounts is the wrong one is not known, and with it which figure is. */
    public function affectedMetrics(): array
    {
        return [];
    }

    protected function label(): string
    {
        return 'Differences between the tax figures';
    }

    protected function labelAr(): string
    {
        return 'الفروق بين أرقام الضريبة';
    }

    protected function remediation(): array
    {
        return self::said('remediation');
    }

    public function run(QualityScope $scope): array
    {
        if ($scope->isEmpty() || ! $this->isFor($scope->user)) {
            return [];
        }

        $told = app(TaxAgreement::class)->compared($scope->companyIds);

        if ($told['companies'] === 0 && $told['withheld'] === 0) {
            return [$this->unknown($told['turned_off'] > 0 ? self::said('turned_off') : [
                'en' => (string) __('quality_legal.nobody_on_record', locale: 'en'), 'ar' => (string) __('quality_legal.nobody_on_record', locale: 'ar'),
            ])];
        }

        $readAt = $this->mirrorWrittenAt($scope->connectionIds());
        $found = array_map(fn (array $tax): ?Finding => $this->ofOneTax($tax, $scope, $readAt), $told['taxes']);

        foreach ($told['without'] as $one) {
            $found[] = $this->unknown(self::said($one['because'] === null ? 'no_tax' : 'without', static fn (string $locale): array => [
                'company' => self::name($one['company'], $locale), 'because' => $one['because'][$locale] ?? '',
            ]), [], ...self::whose($one['company_id'], $scope));
        }

        if ($told['turned_off'] > 0) {
            $found[] = $this->unknown(self::said('some_turned_off', count: $told['turned_off']));
        }

        if ($told['withheld'] > 0) {
            $found[] = $this->unknown(self::said('withheld', count: $told['withheld']));
        }

        if ($told['left_out'] > 0) {
            $found[] = $this->unknown(self::said('too_many', count: $told['left_out']), ['taxes_not_compared' => $told['left_out']]);
        }

        $found = array_values(array_filter($found));

        return $found !== [] ? $found : [$this->clean(
            self::said('clean', static fn (): array => ['most' => (string) TaxAgreement::PERIODS_AT_MOST]), ['taxes' => count($told['taxes']), 'periods_compared' => array_sum(array_column($told['taxes'], 'compared'))], $readAt,
        )];
    }

    /**
     * What there is to say of one tax, or null where everything that was compared agrees and nothing was
     * left open.
     *
     * @param  array<string, mixed>  $tax  one of the taxes of {@see TaxAgreement::compared()}
     */
    private function ofOneTax(array $tax, QualityScope $scope, ?string $readAt): ?Finding
    {
        $about = static fn (string $locale): array => [
            'company' => self::name($tax['company'], $locale),
            // Inside a sentence. Arabic has no capitals to take off.
            'tax' => $locale === 'en' ? lcfirst($tax['tax']['name']) : $tax['tax']['name_ar'],
            'place' => self::name($tax['place'], $locale),
        ];
        $periods = static fn (array $of): int => count(array_unique(array_map(static fn (array $one): string => $one['from'].' '.$one['to'], $of)));
        $counted = ['periods_compared' => $tax['compared'], 'periods_apart' => $periods($tax['apart']), 'periods_not_compared' => $periods($tax['open'])];

        if ($tax['apart'] === []) {
            $open = $tax['open'][0] ?? null;

            return $open === null ? null : $this->unknown(self::said('not_compared', static fn (string $locale): array => [
                ...$about($locale), 'when' => PeriodName::between($open['from'], $open['to'], $locale, within: true), 'because' => $open['because'][$locale],
            ]), ['from' => $open['from'], 'to' => $open['to'], ...array_diff_key($counted, ['periods_apart' => true])], ...self::whose($tax['company_id'], $scope))->opens($tax['link']);
        }

        $latest = $tax['apart'][0];
        $others = count($tax['apart']) - 1;
        $weighsMore = array_intersect(array_column($tax['apart'], 'what'), self::WEIGHS_MORE) !== [];

        return $this->warning(
            $weighsMore ? Finding::HIGH : Finding::MEDIUM,
            self::said('title', $about, $counted['periods_apart']),
            self::joined(
                self::said('apart.'.$latest['what'].'.'.$latest['beside'], static fn (string $locale): array => [
                    'when' => PeriodName::between($latest['from'], $latest['to'], $locale)
                        .($latest['place'] === null ? '' : ($locale === 'en' ? ', ' : '، ').self::name($latest['place'], $locale)),
                    'first' => Figures::inline($latest['first']), 'second' => Figures::inline($latest['second']),
                ]),
                self::said('gap', static fn (): array => ['apart' => Figures::inline($latest['apart'])]),
                $others === 0 ? null : self::said('more', count: $others),
            ),
            [
                'from' => $latest['from'], 'to' => $latest['to'],
                self::STANDS[$latest['what']] => $latest['first'], self::STANDS[$latest['beside']] => $latest['second'],
                'apart' => $latest['apart'], ...$counted,
            ],
            ...[...self::whose($tax['company_id'], $scope), $readAt],
        )->opens($tax['link']);
    }

    /** @return array{0: int|null, 1: string|null, 2: int|null, 3: string|null} the account and the company the books are of, where they are on Odoo */
    private static function whose(?int $companyId, QualityScope $scope): array
    {
        $connectionId = $companyId === null ? null : $scope->connectionOf($companyId);

        return [$connectionId, $scope->connectionName($connectionId), $companyId, $scope->companyName($companyId)];
    }

    /** @param  array{name: string, name_ar: string}  $one */
    private static function name(array $one, string $locale): string
    {
        return $locale === 'ar' ? $one['name_ar'] : $one['name'];
    }

    /**
     * @param  (callable(string): array<string, string>)|null  $with  what stands in the sentence, by the language it is in
     * @return array{en: string, ar: string}
     */
    private static function said(string $key, ?callable $with = null, ?int $count = null): array
    {
        $in = static function (string $locale) use ($key, $with, $count): string {
            $words = $with === null ? [] : $with($locale);

            return $count === null
                ? (string) __('quality_legal.tax_agreement.'.$key, $words, $locale)
                : trans_choice('quality_legal.tax_agreement.'.$key, $count, [...$words, 'count' => $count], $locale);
        };

        return ['en' => $in('en'), 'ar' => $in('ar')];
    }

    /**
     * @param  array{en: string, ar: string}|null  ...$sentences
     * @return array{en: string, ar: string}
     */
    private static function joined(?array ...$sentences): array
    {
        $said = array_values(array_filter($sentences));

        return ['en' => implode(' ', array_column($said, 'en')), 'ar' => implode(' ', array_column($said, 'ar'))];
    }
}
