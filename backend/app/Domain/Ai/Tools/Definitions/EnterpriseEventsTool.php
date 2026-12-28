<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\EntityClock;
use App\Domain\Ai\Tools\Enterprise\EnterpriseGround;
use App\Domain\Ai\Tools\Enterprise\EnterpriseLines;
use App\Domain\Ai\Tools\Enterprise\EnterpriseTool;
use App\Domain\Ai\Tools\Enterprise\WhoTellsIt;
use App\Domain\Fabric\Events\EventType;
use App\Domain\Fabric\Events\HubWords;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Said;
use App\Models\FabricEvent;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** What happened at the connected systems, as codes, numbers and days, and never in the words of whoever told it. */
final class EnterpriseEventsTool extends EnterpriseTool
{
    /** The gravest are told whatever came after them, up to so many. */
    private const GRAVEST = 10;

    public function __construct(EnterpriseGround $ground, InTurn $inTurn, private readonly EntityClock $clock, private readonly WhoTellsIt $tellers)
    {
        parent::__construct($ground, $inTurn);
    }

    public function key(): string
    {
        return 'enterprise_events';
    }

    public function purpose(): string
    {
        return 'What happened at the connected systems of the company in some days: a payment that failed, a connection that stopped, a parcel that is late, a build that broke. The latest first. An event says that something happened, and not why.';
    }

    protected function takes(): array
    {
        return [
            ...self::days(), 'type' => ['type' => 'string', 'enum' => EventType::all(), 'description' => 'Only this kind of event.'],
            'severity' => ['type' => 'string', 'enum' => FabricEvent::SEVERITIES, 'description' => 'Only what is at least this grave.'],
        ];
    }

    protected function read(LegalEntity $company, User $reader, EnterpriseLines $lines, array $arguments): ?array
    {
        $days = self::range($arguments, 'last_7_days');
        $type = self::choice($arguments, 'type', EventType::all());
        $least = self::choice($arguments, 'severity', FabricEvent::SEVERITIES);
        $zone = $this->clock->zoneOf($company)['zone'];

        $all = FabricEvent::query()->with('connectSource:id,name')->where('legal_entity_id', $company->id)
            ->where('occurred_at', '>=', CarbonImmutable::parse($days->startDate(), $zone)->utc())->where('occurred_at', '<', CarbonImmutable::parse($days->endDate(), $zone)->addDay()->utc())
            ->when($type !== null, static fn ($these) => $these->where('type', $type))
            ->when($least !== null, static fn ($these) => $these->whereIn('severity', array_slice(FabricEvent::SEVERITIES, (int) array_search($least, FabricEvent::SEVERITIES, true))));

        // What they may not see is neither told nor counted, and it is said that there is something.
        $open = array_values(array_filter(EventType::all(), static fn (string $one): bool => ($needs = EventType::of($one)->needs()) === null || $reader->hasPermission($needs)));
        $lines->holdBack((clone $all)->whereNotIn('type', $open)->exists());

        $mine = $all->whereIn('type', $open);
        $each = (clone $mine)->toBase()->groupBy('severity')->selectRaw('severity, count(*) as number')->pluck('number', 'severity');
        $number = (int) $each->sum();
        $number > 0 && $lines->figure('events', EnterpriseLines::word('columns.events'), $number);

        foreach (array_reverse(FabricEvent::SEVERITIES) as $one) {
            isset($each[$one]) && $lines->figure('events.'.$one, Said::of('enterprise_tools.events_of', ['severity' => Said::of('enterprise_hub.severity.'.$one)]), (int) $each[$one]);
        }

        // A source that never stops talking does not talk the one thing away that is grave.
        $latest = static fn (Builder $these, int $most): Collection => $these->orderByDesc('occurred_at')->orderByDesc('id')->limit($most)->get();
        $gravest = $latest((clone $mine)->where('severity', FabricEvent::CRITICAL), self::GRAVEST);
        $told = $gravest->concat($latest($mine->whereKeyNot($gravest->modelKeys()), EnterpriseLines::MOST_ROWS - $gravest->count()))->sortByDesc(static fn (FabricEvent $one): array => [$one->occurred_at, $one->id])->values();

        $lines->table('events', EnterpriseLines::word('titles.events'), array_combine($keys = ['day', 'what', 'severity', 'source', 'facts'], array_map(static fn (string $one): array => EnterpriseLines::word('columns.'.$one), $keys)),
            $told->map(static fn (FabricEvent $one): array => [
                'day' => $one->occurred_at->setTimezone($zone)->toDateString(), 'what' => EventType::names($one->type), 'severity' => HubWords::of('severity', $one->severity), 'source' => $one->connectSource?->name, 'facts' => self::facts($one),
            ])->all(), $number);

        foreach ($gravest as $one) {
            $lines->found('event.'.$one->id, EventType::names($one->type), 'urgent');
        }

        // Who would have told of orders is not asked where only what is graver was.
        $grave = static fn (string $one): bool => $least === null || array_search(EventType::of($one)->severity, FabricEvent::SEVERITIES, true) >= array_search($least, FabricEvent::SEVERITIES, true);
        $this->tellers->ofEvents($lines, $company, array_filter($type === null ? $open : array_intersect([$type], $open), $grave), $type !== null, $number > 0);

        return ['start' => $days->startDate(), 'end' => $days->endDate()];
    }

    /** @return array{en: string, ar: string}|null  its numbers and codes, each by its name */
    private static function facts(FabricEvent $event): ?array
    {
        $facts = HubWords::facts(EventType::of($event->type), $event->facts);

        if ($facts === []) {
            return null;
        }

        $said = static fn (string $in, string $between): string => implode($between, array_map(static function (array $one) use ($in): string {
            $value = $one['value'];
            $value = is_array($one['words'] ?? null) ? $one['words'][$in] : (is_bool($value) ? (string) __('enterprise_tools.'.($value ? 'yes' : 'no'), [], $in) : (string) $value);

            return $one['name'][$in].': '.trim($value.' '.($one['currency'] ?? ''));
        }, array_slice($facts, 0, 6)));

        return ['en' => $said('en', '; '), 'ar' => $said('ar', '؛ ')];
    }
}
