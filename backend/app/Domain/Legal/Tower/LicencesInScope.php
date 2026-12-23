<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Obligations\LicenceRenewals;
use App\Domain\Legal\Obligations\LicencesOnRecord;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use Carbon\CarbonImmutable;

/**
 * The licences, certificates and registrations that have run out, or will within the quarter.
 *
 * One whose last day nobody recorded is neither good nor bad. It is counted as not known and listed,
 * and is never taken for one that is in date.
 */
final class LicencesInScope
{
    public const EXPIRED = 'expired';

    public const DUE = 'due';

    public const NOT_RECORDED = 'not_recorded';

    public const LATER = 'later';

    /** In the order somebody has to deal with them. */
    private const ORDER = [self::EXPIRED, self::DUE, self::NOT_RECORDED, self::LATER];

    /** @var array<string, ?Jurisdiction> */
    private array $placesByCode = [];

    /** @return array{figure: Metric, companies: array<int, array{expired: int, due: int, not_recorded: int, on_record: int}>} */
    public function of(TowerScope $scope): array
    {
        $rows = $this->everyOne($scope);
        $companies = [];

        foreach ($scope->everybodysIds() as $id) {
            $companies[$id] = self::counted(array_filter($rows, static fn (array $row): bool => $row['company']['id'] === $id));
        }

        $counts = self::counted($rows);
        $listed = array_values(array_filter($rows, static fn (array $row): bool => $row['state'] !== self::LATER));
        $meta = [
            ...$counts,
            'window_days' => LicenceRenewals::AHEAD_DAYS,
            'rows' => array_slice($listed, 0, References::CAP),
            'rows_are_capped_at' => References::CAP,
            'references' => References::of([
                References::JURISDICTIONS => array_values(array_filter(array_column(array_column($rows, 'place'), 'id'))),
                References::EVIDENCE => in_array(References::WITHHELD, array_column(array_column($rows, 'evidence'), 'state'), true)
                    ? null
                    : array_values(array_filter(array_column(array_column($rows, 'evidence'), 'id'))),
            ]),
        ];

        if ($rows === []) {
            [$en, $ar] = TowerWords::pair('licences.none_on_record');

            return ['figure' => Metric::unavailable(Unavailable::NOBODY_RECORDED_IT, $en, $meta, $ar), 'companies' => $companies];
        }

        return ['figure' => Metric::ok($counts['expired'] + $counts['due'], $meta), 'companies' => $companies];
    }

    /**
     * Every one on record, in the order somebody has to deal with them.
     *
     * @return list<array<string, mixed>>
     */
    public function everyOne(TowerScope $scope): array
    {
        $rows = [];

        foreach ($scope->everyone as $entity) {
            array_push($rows, ...array_filter(
                $this->rowsOf($entity, $scope),
                static fn (array $row): bool => $scope->covers($row['place']['id'] ?? null),
            ));
        }

        usort($rows, static fn (array $one, array $other): int => [array_search($one['state'], self::ORDER, true), $one['expires_on'] ?? '', $one['id']]
            <=> [array_search($other['state'], self::ORDER, true), $other['expires_on'] ?? '', $other['id']]);

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{expired: int, due: int, not_recorded: int, on_record: int}
     */
    private static function counted(array $rows): array
    {
        $states = array_count_values(array_column($rows, 'state'));

        return [
            'expired' => $states[self::EXPIRED] ?? 0,
            'due' => $states[self::DUE] ?? 0,
            'not_recorded' => $states[self::NOT_RECORDED] ?? 0,
            'on_record' => count($rows),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function rowsOf(LegalEntity $entity, TowerScope $scope): array
    {
        $today = $scope->dayOf($entity);
        $rows = [];

        foreach (LicencesOnRecord::heldBy((int) $entity->id, $today) as $held) {
            $value = is_array($held->value) ? $held->value : [];

            $rows[] = [
                'id' => (int) $held->id,
                'kind' => $held->fact_key === LegalFactKey::LICENCE ? 'licence' : 'certificate',
                ...self::called((string) ($value['label'] ?? '')),
                'number' => $value['number'] ?? null,
                'authority' => $this->authority($value['authority'] ?? null),
                'place' => TowerScope::placed($this->placeCalled($value['jurisdiction_code'] ?? null) ?? $entity->jurisdiction),
                'evidence' => $this->paper($held->evidence_document_id, $scope),
                ...self::ending(LicencesOnRecord::endOf($held), $today),
                ...self::whose($entity, '/activities'),
            ];
        }

        $registrations = LegalEntityRegistration::query()
            ->where('legal_entity_id', $entity->id)
            ->active()
            ->with(['jurisdiction', 'authority'])
            ->orderBy('id')
            ->get();

        $taxes = RegistrationDisclosure::visibleTo($scope->reader);

        foreach ($registrations as $registration) {
            // Something runs out on that day, whoever reads this. Which tax it is for is not everybody's.
            $shown = $taxes->shown($registration);

            $rows[] = [
                'id' => (int) $registration->id,
                'kind' => 'registration',
                ...($shown['kind'] === null
                    ? array_combine(['label', 'label_ar'], RegistrationDisclosure::called())
                    : self::called($shown['kind'], LegalRegistrationKind::isKnown($shown['kind']))),
                'number' => $shown['number'],
                'is_tax' => LegalRegistrationKind::isTax((string) $registration->kind),
                'withheld_because' => $shown['withheld_because'],
                'authority' => $registration->authority === null || $shown['kind'] === null ? null : [
                    'name' => (string) $registration->authority->name, 'name_ar' => (string) $registration->authority->name_ar,
                ],
                'place' => TowerScope::placed($registration->jurisdiction),
                'evidence' => $this->paper($registration->evidence_document_id, $scope),
                ...self::ending($registration->effective_to?->toDateString(), $today),
                ...self::whose($entity, '/who'),
            ];
        }

        return $rows;
    }

    /**
     * What it is called: as somebody typed it, or by the name a kind of registration has.
     *
     * @return array{label: string, label_ar: string}
     */
    private static function called(string $as, bool $isKind = false): array
    {
        $said = static fn (string $in): string => $isKind ? (string) __('legal_entities.registration_kinds.'.$as, [], $in) : $as;

        return ['label' => $said('en'), 'label_ar' => $said('ar')];
    }

    /** @return array{expires_on: ?string, days_left: ?int, state: string} */
    private static function ending(?string $on, string $today): array
    {
        $left = $on === null ? null : (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($on), false);

        return ['expires_on' => $on, 'days_left' => $left, 'state' => match (true) {
            $left === null => self::NOT_RECORDED,
            $left < 0 => self::EXPIRED,
            $left <= LicenceRenewals::AHEAD_DAYS => self::DUE,
            default => self::LATER,
        }];
    }

    /**
     * @param  string  $part  the part of the company's page it is kept on
     * @return array{company: array{id: int, name: string, name_ar: string}, link: string}
     */
    private static function whose(LegalEntity $entity, string $part): array
    {
        return [
            'company' => TowerScope::named($entity),
            'link' => (string) RecordPage::of(RecordPage::about($entity).$part, (int) $entity->id),
        ];
    }

    /** Somebody typed it once, in whichever language. @return array{name: string, name_ar: string}|null */
    private function authority(mixed $said): ?array
    {
        return is_string($said) && trim($said) !== '' ? ['name' => $said, 'name_ar' => $said] : null;
    }

    private function placeCalled(mixed $code): ?Jurisdiction
    {
        return ! is_string($code) || $code === '' ? null
            : ($this->placesByCode[$code] ??= Jurisdiction::query()->where('code', $code)->first());
    }

    /** @return array{state: string, id?: int, link?: string, note?: string, note_ar?: string} */
    private function paper(mixed $id, TowerScope $scope): array
    {
        return match (true) {
            $id === null => ['state' => References::NONE],
            ! EvidenceBehind::mayRead([(int) $id], $scope) => References::withheld(),
            default => ['state' => References::NAMED, 'id' => (int) $id, 'link' => RecordPage::PAGES[LegalDocument::class].(int) $id],
        };
    }
}
