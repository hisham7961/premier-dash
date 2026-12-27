<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Raised;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Contracts\RaisesAlerts;
use App\Domain\Enterprise\Tower\AffairsOfLaw;
use App\Domain\Enterprise\Tower\Heard;
use App\Domain\Enterprise\Tower\PutOffHere;
use App\Domain\Enterprise\Tower\Signal;
use App\Domain\Legal\ControlTower;
use App\Domain\Legal\Obligations\LicenceRenewals;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Tower\TowerWords;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Said;
use App\Models\User;

/**
 * What the tower of the law has for somebody to look at, one line for each sort of a company and never a judgement: what
 * is confirmed to be wrong, what is past its day, what comes soon. Which papers and duties those are stands on its pages.
 */
final readonly class OfTheLaw implements RaisesAlerts
{
    public const KIND = 'legal.';

    /** Asked for in the list of what waits for a yes, and not here a second time. */
    public function __construct(private AffairsOfLaw $law) {}

    public function from(): string
    {
        return 'law';
    }

    public function heard(User $reader, array $companies): Heard
    {
        $open = array_values(array_filter($companies, static fn (int $one): bool => CompanyAuthority::holdsForEntity($reader, Permissions::LEGAL_VIEW, $one)));

        if ($open === []) {
            return new Heard(gaps: [Said::of('enterprise_tower.gaps.law')]);
        }

        [$off, $signals, $told] = [PutOffHere::of($reader, $companies), [], $this->law->wants($reader, $open)];

        foreach ($told['confirmed_critical']['items'] as $one) {
            $isDuty = $one['kind'] === 'obligation';
            $company = (int) $one['legal_entity']['id'];
            $signals[] = self::signal('confirmed_'.$one['kind'], (int) $one['id'], $company, Severity::CRITICAL, $one['title'] === null ? Said::of('enterprise_tower.law.confirmed_risk')
                : Said::of('enterprise_tower.law.confirmed_duty', ['duty' => $one['title']]), (string) RecordPage::of(($isDuty ? '/legal/status/' : '/legal/risks/').$one['id'], $company), $told['as_of'], $off, $one['due_on'] ?? null, $one['since'] ?? null);
        }

        foreach ($told['attention'] as $row) {
            foreach ($this->each($row, $reader, $open) as $company => [$count, $link]) {
                $said = TowerWords::count('attention.'.$row['key'], $count, ['days' => LicenceRenewals::AHEAD_DAYS]);
                $signals[] = self::signal($row['key'], $company, $company, $row['pressing'] === 'late' ? Severity::HIGH : Severity::MEDIUM,
                    Said::of('enterprise_tower.as_told', ['what' => ['en' => $said['en'], 'ar' => $said['ar']]]), $link, $told['as_of'], $off);
            }
        }

        return new Heard($signals, count($open) === count($companies) ? [] : [Said::of('enterprise_tower.gaps.law')], max(0, (int) $told['confirmed_critical']['count'] - count($told['confirmed_critical']['items'])));
    }

    /**
     * How many of it each company has. What is told without a company beside it is asked again of each, which is seldom.
     *
     * @param  array<string, mixed>  $row
     * @param  non-empty-list<int>  $companies
     * @return array<int, array{0: int, 1: string}>
     */
    private function each(array $row, User $reader, array $companies): array
    {
        if ($row['companies'] !== []) {
            return array_map(static fn (array $one): array => [$one['count'], $one['link']], array_column($row['companies'], null, 'id'));
        }

        if (count($companies) === 1) {
            return [$companies[0] => [$row['count'], $row['link'] ?? ControlTower::PAGE]];
        }

        $its = [];

        foreach ($companies as $company) {
            foreach ($this->law->wants($reader, [$company])['attention'] as $one) {
                $one['key'] === $row['key'] && $its[$company] = [$one['count'], $one['link'] ?? ControlTower::PAGE];
            }
        }

        return $its;
    }

    private static function signal(string $what, int $record, int $company, string $severity, Said $words, string $link, string $asOf, PutOffHere $off, ?string $due = null, ?string $since = null): Signal
    {
        $until = $off->until($company, self::KIND.$what, $record, $severity);

        return new Signal(
            'law', self::KIND.$what, $record, $company, $severity, $until === null ? Signal::OPEN : Signal::PUT_OFF, substr($since ?? $asOf, 0, 10), static fn (): array => ['title' => $words, 'says' => null],
            $link, areas: ['law'], due: $due, sure: 'high', asOf: $asOf, isLaw: true, until: $until,
        );
    }
}
