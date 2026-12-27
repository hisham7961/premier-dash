<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Assure;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Value\Improvements;
use App\Domain\Enterprise\Value\ImprovementTold;
use App\Domain\Strategy\Standing;
use App\Domain\Workforce\Knowledge\AtSource;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\Source;
use App\Domain\Workforce\Knowledge\SourceAsk;
use App\Models\EnterpriseImprovement;
use Illuminate\Support\Collection;

/** What a company learned from an improvement, for the memory its employees ask: read by somebody else, and only within that company. */
final readonly class LessonsForEmployees implements Source
{
    private const int LATELY = 400;

    public function key(): string
    {
        return 'improvement';
    }

    public function find(SourceAsk $ask): array
    {
        return $this->lessons($ask)->map(static fn (EnterpriseImprovement $one): array => [$ask->meets((string) $one->lesson, self::about($one)), $one])
            ->filter(static fn (array $its): bool => $its[0] > 0)->sortBy([static fn (array $a, array $b): int => $b[0] <=> $a[0], static fn (array $a, array $b): int => $b[1]->id <=> $a[1]->id])->take($ask->atMost)
            ->map(fn (array $its): Known => new Known('company', (string) $its[1]->lesson, ['kind' => $this->key(), 'id' => (int) $its[1]->id, 'title' => self::title($its[1])], Standing::OWNER_STATED, $its[1]->lesson_read_at?->toDateString(),
                self::needs($its[1]), key: 'improvement:'.$its[1]->id, about: self::about($its[1]), kind: 'lesson', companyId: (int) $its[1]->legal_entity_id, link: Improvements::page($its[1])))->values()->all();
    }

    public function stands(SourceAsk $ask, array $ids): array
    {
        return $this->lessons($ask, array_map(intval(...), array_filter($ids, ctype_digit(...))))->mapWithKeys(static fn (EnterpriseImprovement $one): array => [(string) $one->id => new AtSource(
            AtSource::markOf($one->lesson), self::title($one), null, $one->lesson_read_at?->toDateString(), self::needs($one), Improvements::page($one))])->all();
    }

    /**
     * @param  list<int>|null  $ids
     * @return Collection<int, EnterpriseImprovement>
     */
    private function lessons(SourceAsk $ask, ?array $ids = null): Collection
    {
        $user = $ask->acting->user;
        $open = array_values(array_filter(array_keys($ask->companies), static fn (int $one): bool => CompanyAuthority::holdsForEntity($user, P::ENTERPRISE_VIEW, $one) && CompanyAuthority::holdsForEntity($user, P::ENTERPRISE_VIEW_OPERATIONS, $one)));

        return EnterpriseImprovement::query()->whateverItNeeds()->whereIn('legal_entity_id', $open)->where('stage', EnterpriseImprovement::LEARNED)->when($ids !== null, static fn ($some) => $some->whereKey($ids))->orderByDesc('id')->limit(self::LATELY)->get()
            ->filter(static fn (EnterpriseImprovement $one): bool => $one->mayBeReadBy($user))->values();
    }

    private static function title(EnterpriseImprovement $one): string
    {
        return __('enterprise_assure.found.title', ['title' => ImprovementTold::title($one)->in('en')], 'en');
    }

    /** By its cause it is found again, in both languages. */
    private static function about(EnterpriseImprovement $one): string
    {
        return ImprovementTold::title($one)->in('en').' · '.__('enterprise_assure.causes.'.$one->cause, locale: 'en').' · '.__('enterprise_assure.causes.'.$one->cause, locale: 'ar');
    }

    /** @return list<string> */
    private static function needs(EnterpriseImprovement $one): array
    {
        return array_values(array_unique([P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS, ...$one->needs]));
    }
}
