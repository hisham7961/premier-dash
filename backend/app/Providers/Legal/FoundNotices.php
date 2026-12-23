<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Legal\Monitoring\LimitsPassed;
use App\Domain\Legal\Monitoring\Watch\CriticalWatcher;
use App\Domain\Legal\Monitoring\Watch\MonitoringSubjects;
use App\Domain\Legal\Monitoring\Watch\SalesWatcher;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Worded;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\BidiText;
use App\Domain\Notifications\NotificationTypes;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalMonitoringFinding;
use App\Models\LegalMonitoringRun;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceChange;
use Illuminate\Support\Collection;

/**
 * What somebody is told about what a scheduled look found that was not there before.
 *
 * It says which kind of thing and how many of it, with the day where a limit was passed, never a figure
 * out of the books and never whose invoice it is. Each finding knows what it costs to be told, so readers
 * of one company can be told different amounts of the same look, and nobody is told of it twice.
 */
final class FoundNotices
{
    use BidiText;

    private const LISTED = 50;

    /** @return list<Candidate> */
    public function of(LegalEntity $entity, string $type, DetectionWindow $window): array
    {
        $law = $type === NotificationTypes::LEGAL_REGULATION_CHANGED;

        $runs = LegalMonitoringRun::query()
            ->where('legal_entity_id', $entity->id)
            ->where('state', LegalMonitoringRun::FINISHED)
            ->where('finished_at', '>=', $window->now->subHours((int) config('premier.notifications.max_event_age_hours', 48)))
            ->whereIn('subject', $law ? [MonitoringSubjects::REGULATORY_CHANGES] : array_diff(MonitoringSubjects::all(), [MonitoringSubjects::REGULATORY_CHANGES]))
            ->with(['findings' => static fn ($q) => $q->where('how_many_new', '>', 0)->orderBy('id')])
            ->orderBy('id')
            ->get();

        $told = [];

        foreach ($runs as $run) {
            foreach ($run->findings->groupBy(static fn (LegalMonitoringFinding $f): int => (int) $f->company_id) as $company => $findings) {
                foreach (self::audiences($findings) as $costs => $theirs) {
                    ['needs' => $needs, 'companies' => $companies] = json_decode($costs, true);
                    $told[] = $this->about($entity, $run, $type, $company === 0 ? null : (int) $company, $needs, $companies, $theirs);
                }
            }
        }

        return $told;
    }

    /**
     * Whether a change in the law somebody was told of still waits for anybody.
     *
     * @param  array<string, mixed>  $data
     */
    public function stands(array $data): bool
    {
        $about = collect((array) ($data['about'] ?? []));
        $of = static fn (string $kind): array => $about->where('kind', $kind)->pluck('id')->all();

        return LegalSourceChange::query()->whereKey($of('legal_source_change'))->where('state', LegalSourceChange::OPEN)->exists()
            // A rule in force is answered by somebody reading it, and by nothing in the record.
            || LegalRuleVersion::query()->whereKey($of('legal_rule_version'))->where('status', 'active')->exists();
    }

    /**
     * The findings by what they cost to be told, the fullest account first.
     *
     * Somebody who may read all of them gets the first, and the later ones carry the same key and so
     * do not reach them again. Somebody who may read a part gets that part.
     *
     * @param  Collection<int, LegalMonitoringFinding>  $findings
     * @return array<string, Collection<int, LegalMonitoringFinding>> by the permissions and the companies it costs, as words
     */
    private static function audiences(Collection $findings): array
    {
        $sorted = static fn (iterable $list): array => collect($list)->unique()->sort()->values()->all();
        $costs = static fn (LegalMonitoringFinding $f): array => ['needs' => $sorted($f->needs), 'companies' => $sorted($f->needs_companies)];
        $sets = $findings->map($costs)
            ->push(['needs' => $sorted($findings->flatMap->needs), 'companies' => $sorted($findings->flatMap->needs_companies)])
            ->unique(static fn (array $set): string => json_encode($set, JSON_THROW_ON_ERROR))
            ->sortByDesc(static fn (array $set): int => count($set['needs']) + count($set['companies']));

        $audiences = [];

        foreach ($sets as $set) {
            $audiences[json_encode($set, JSON_THROW_ON_ERROR)] = $findings->filter(static fn (LegalMonitoringFinding $f): bool => array_diff($f->needs, $set['needs']) === []
                && array_diff($f->needs_companies, $set['companies']) === [])->values();
        }

        return $audiences;
    }

    /**
     * @param  list<string>  $needs
     * @param  list<int>  $companies
     * @param  Collection<int, LegalMonitoringFinding>  $findings
     */
    private function about(LegalEntity $entity, LegalMonitoringRun $run, string $type, ?int $company, array $needs, array $companies, Collection $findings): Candidate
    {
        $subject = Worded::of('subject', (string) $run->subject);
        $limits = LimitsPassed::in($findings);
        $said = fn (string $locale): string => (string) __('monitoring.notice_found', [
            'whose' => $this->whose($entity, $company, $locale),
            'what' => $findings->map(static fn (LegalMonitoringFinding $f): string => self::counted($f, $limits[(int) $f->id] ?? [], $locale))
                ->implode($locale === 'ar' ? '؛ ' : '; '),
        ], $locale);
        $about = $findings->flatMap(static fn (LegalMonitoringFinding $f): array => $f->about)->take(self::LISTED)->values();

        return new Candidate(
            type: $type,
            // An entity-wide matter shows beside whichever of its companies was read, and is decided
            // by the entity. One out of a company's books costs that company too.
            companyId: $company ?? ($run->company_ids[0] ?? null),
            dedupeKey: 'legal_look:'.$run->id.':'.($company ?? 0),
            severity: self::severityOf($findings),
            title: $subject['en'],
            titleAr: $subject['ar'],
            body: $said('en'),
            bodyAr: $said('ar'),
            data: [
                'run_id' => (int) $run->id,
                'subject' => $run->subject,
                'legal_entity_id' => (int) $entity->id,
                'findings' => $findings->map(static fn (LegalMonitoringFinding $f): array => [
                    'code' => $f->code, 'how_many' => $f->how_many, 'how_many_new' => $f->how_many_new,
                ])->all(),
                'about' => $about->all(),
            ],
            deepLink: $type === NotificationTypes::LEGAL_REGULATION_CHANGED
                ? ($about->count() === 1 && $about[0]['kind'] === 'legal_source_change' ? RecordPage::PAGES[LegalSourceChange::class].$about[0]['id'] : '/legal/sources')
                : '/legal/monitoring?entity='.$entity->id.'&subject='.$run->subject,
            occurredAt: $run->finished_at,
            announceOnFirstRun: true,
            legalEntityId: (int) $entity->id,
            alsoRequires: $needs,
            companyDecides: $company !== null,
            needsCompanies: $companies,
        );
    }

    private function whose(LegalEntity $entity, ?int $company, string $locale): string
    {
        $name = self::isolated($entity->displayName($locale));

        return $company === null
            ? $name
            : $name.($locale === 'ar' ? '، ' : ', ').self::isolated(Company::query()->find($company)?->displayName());
    }

    /**
     * One of something is said by its name. More of it is counted, and what is new among them is too. A
     * limit that was passed says which one it is and the day as well.
     *
     * @param  list<array{en: string, ar: string}>  $each
     */
    private static function counted(LegalMonitoringFinding $finding, array $each, string $locale): string
    {
        $label = (string) __('monitoring.finding.'.$finding->code, [], $locale);
        $named = implode($locale === 'ar' ? '؛ ' : '; ', array_map(static fn (array $one): string => self::isolated($one[$locale]), $each));

        return match (true) {
            $finding->how_many <= 1 => $label.($named === '' ? '' : ': '.$named),
            $finding->how_many_new === $finding->how_many => $label.': '.$finding->how_many.($named === '' ? '' : ' ('.$named.')'),
            default => $label.': '.__('monitoring.new_among', ['new' => $finding->how_many_new, 'all' => $finding->how_many], $locale).($named === '' ? '' : ' ('.$named.')'),
        };
    }

    /** @param  Collection<int, LegalMonitoringFinding>  $findings */
    private static function severityOf(Collection $findings): string
    {
        $codes = $findings->pluck('code');

        return match (true) {
            $codes->contains(CriticalWatcher::CONFIRMED) => 'danger',
            // Sales that moved are worth knowing, and nothing is wrong because of it.
            $codes->diff([SalesWatcher::ROSE, SalesWatcher::FELL])->isEmpty() => 'info',
            default => 'warning',
        };
    }
}
