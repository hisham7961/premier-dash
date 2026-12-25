<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceRead;
use App\Domain\Strategy\Said;
use App\Models\Notification;
use App\Models\StrategyBrief;
use App\Models\StrategyBriefMark;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What one reader gets of a brief, judged at the moment they read it.
 *
 * A fact is theirs where they hold every permission it takes and may read everything it rests on, whatever they
 * held when it was written. What rests on something that was corrected since says so.
 */
final readonly class BriefReader
{
    /** The part told something. */
    public const TOLD = 'told';

    /** It looked at these days and nothing had changed. */
    public const NOTHING_CHANGED = 'nothing_changed';

    /** There is something, and not for this reader. */
    public const WITHHELD = 'withheld';

    public function __construct(private EvidenceDesk $evidence, private AuditLogger $audit) {}

    /** @param  list<string>  $first  the sections this reader wants first */
    public function read(StrategyBrief $brief, User $reader, array $first = []): BriefRead
    {
        $evidence = $this->evidence->of($brief, $reader);
        $stale = $evidence->rows->pluck('stale', 'id')->all();
        $readable = array_keys($stale);
        $withheld = false;
        $sections = [];

        foreach ($brief->sections as $section) {
            $open = array_values(array_filter($section['facts'], fn (array $fact): bool => self::holds($reader, $brief, $fact['needs']) && array_diff($fact['evidence_ids'], $readable) === []));
            // How many more there were is told of those this reader may read, and that there are others as everywhere.
            $left = $section['more'] ?? [];
            $theirs = array_filter($left, static fn (array $one): bool => self::holds($reader, $brief, $one['needs']));
            $isAll = count($open) === count($section['facts']) && count($theirs) === count($left);
            $withheld = $withheld || ! $isAll;

            $sections[] = [
                'section' => $section['section'], 'title' => Said::fromKept($section['title']),
                'state' => match (true) {
                    $section['nothing_changed'] => self::NOTHING_CHANGED,
                    $open === [] && $theirs === [] => self::WITHHELD,
                    default => self::TOLD,
                },
                'some_are_withheld' => ! $isAll, 'more' => array_sum(array_column($theirs, 'count')),
                'facts' => array_map(static fn (array $fact): array => self::fact($fact, $stale), $open),
            ];
        }

        // In the order of what this reader may read. How grave the rest is would be told by where it stands.
        $place = array_flip($first);
        $weight = static fn (array $one): array => [$place[$one['section']] ?? count($place), array_search($one['state'], [self::TOLD, self::NOTHING_CHANGED, self::WITHHELD], true), BriefMaker::rank($one['facts'][0]['severity'] ?? '')];
        usort($sections, static fn (array $a, array $b): int => $weight($a) <=> $weight($b));

        $lines = array_values(array_filter($brief->charts, fn (array $one): bool => self::holds($reader, $brief, $one['needs'])));

        return new BriefRead($brief, $sections, array_map(self::line(...), $lines), new EvidenceRead($evidence->rows, $evidence->withheld), $withheld || count($lines) !== count($brief->charts));
    }

    /**
     * What each brief of something grave is about: the gravest thing in it that this reader may read. Several of one
     * day would look alike in a list without it. A brief of a rhythm holds many things and is known by its days.
     *
     * @param  Collection<int, StrategyBrief>  $briefs
     * @return array<int, Said>
     */
    public function about(Collection $briefs, User $reader): array
    {
        $about = [];

        foreach (StrategyBrief::query()->whereKey($briefs->where('kind', BriefKinds::EVENT)->pluck('id'))->get() as $brief) {
            $readable = null;
            $facts = array_merge(...array_column($brief->sections, 'facts'));
            usort($facts, static fn (array $a, array $b): int => BriefMaker::rank($a['severity']) <=> BriefMaker::rank($b['severity']));

            foreach ($facts as $fact) {
                if (self::holds($reader, $brief, $fact['needs']) && array_diff($fact['evidence_ids'], $fact['evidence_ids'] === [] ? [] : $readable ??= $this->evidence->of($brief, $reader)->rows->pluck('id')->all()) === []) {
                    $about[(int) $brief->id] = Said::fromKept($fact['said']);

                    break;
                }
            }
        }

        return $about;
    }

    /**
     * Who has seen it and who took it on. Somebody who answered the notice answered the brief.
     *
     * @param  Collection<int, StrategyBrief>  $briefs
     * @return array<int, array{seen_at: string|null, acknowledged_at: string|null, acknowledged_by: string|null, is_mine: bool}>
     */
    public function marks(Collection $briefs, User $reader): array
    {
        $marks = StrategyBriefMark::query()->whereIn('brief_id', $briefs->pluck('id'))->orderBy('acknowledged_at')->get()->groupBy('brief_id');
        $names = User::query()->withTrashed()->whereKey($marks->flatten()->whereNotNull('acknowledged_at')->pluck('user_id')->unique())->pluck('name', 'id');

        return $briefs->mapWithKeys(static function (StrategyBrief $brief) use ($marks, $names, $reader): array {
            $its = $marks->get($brief->id) ?? collect();
            $answered = $its->first(static fn (StrategyBriefMark $one): bool => $one->acknowledged_at !== null);

            return [(int) $brief->id => [
                'seen_at' => $its->firstWhere('user_id', $reader->id)?->seen_at->toIso8601String(), 'acknowledged_at' => $answered?->acknowledged_at->toIso8601String(),
                'acknowledged_by' => $answered === null ? null : $names->get($answered->user_id), 'is_mine' => (int) $answered?->user_id === (int) $reader->id,
            ]];
        })->all();
    }

    public function seen(StrategyBrief $brief, User $reader): void
    {
        StrategyBriefMark::query()->createOrFirst(['brief_id' => $brief->id, 'user_id' => $reader->id], ['legal_entity_id' => $brief->legal_entity_id, 'seen_at' => now()]);
    }

    /** Somebody takes it on. The notices of it are answered with that, so nobody is asked a second time. */
    public function acknowledge(StrategyBrief $brief, User $reader): void
    {
        $this->seen($brief, $reader);
        $isNew = StrategyBriefMark::query()->where('brief_id', $brief->id)->where('user_id', $reader->id)->whereNull('acknowledged_at')->update(['acknowledged_at' => now()]) === 1;

        if ($isNew) {
            $this->audit->log('strategy.brief.acknowledged', $brief, [], [], actor: $reader);
        }

        Notification::query()->where('legal_entity_id', $brief->legal_entity_id)->where('matter', BriefTelling::matterOf($brief))->whereNull('acknowledged_at')
            ->update(['acknowledged_at' => now(), 'acknowledged_by' => $reader->id]);
    }

    /** @param  list<string>  $needs */
    private static function holds(User $reader, StrategyBrief $brief, array $needs): bool
    {
        return array_all($needs, static fn (string $one): bool => CompanyAuthority::holdsForEntity($reader, $one, (int) $brief->legal_entity_id));
    }

    /**
     * @param  array<string, mixed>  $fact
     * @param  array<int, string|null>  $stale
     * @return array<string, mixed>
     */
    private static function fact(array $fact, array $stale): array
    {
        $why = array_filter(array_map(static fn (int $id): ?string => $stale[$id] ?? null, $fact['evidence_ids']));

        return [
            'key' => $fact['key'], 'said' => Said::fromKept($fact['said']), 'severity' => $fact['severity'], 'on' => $fact['on'], 'figure' => $fact['figure'], 'link' => $fact['link'],
            'question' => WhereItBelongs::question($fact['link']), 'evidence_ids' => $fact['evidence_ids'],
            'is_unknown' => $fact['is_unknown'] ?? false,
            'stale' => in_array(EvidenceDesk::CORRECTED, $why, true) ? EvidenceDesk::CORRECTED : (array_values($why)[0] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private static function line(array $line): array
    {
        return [...array_diff_key($line, ['needs' => null]), 'title' => Said::fromKept($line['title']), 'lines' => array_map(static fn (array $one): array => [
            'name' => $one['name'],
            'points' => array_map(static fn (array $point): array => [...$point, 'metric' => Metric::fromKept($point['metric'])], $one['points']),
        ], $line['lines'])];
    }
}
