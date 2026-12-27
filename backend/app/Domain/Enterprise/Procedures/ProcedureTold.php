<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Procedures;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Enterprise\Written\Papers;
use App\Domain\Enterprise\Written\Versions;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseProcedure;
use App\Models\EnterpriseProcedureVersion;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** What the page of a procedure is drawn from: what holds today or held on a day, every version, and how it was followed. */
final readonly class ProcedureTold
{
    /** How it was followed is told of so many days. */
    public const DAYS = 90;

    /** So many cases that went otherwise are shown. The count is of all. */
    private const SHOWN = 20;

    public function __construct(private EntityClock $clock, private Conformance $conformance) {}

    /** @return array<string, mixed>|null as if it were not there for whoever may not read it */
    public function one(LegalEntity $company, int $procedure, User $reader, ?string $onDay = null): ?array
    {
        $its = EnterpriseProcedure::query()->where('legal_entity_id', $company->id)->with(['owner:id,name', 'versions.writtenBy:id,name', 'versions.decidedBy:id,name', 'versions.approval', 'versions.legalDocument.latestExtraction', 'versions.reading'])->find($procedure);

        if ($its === null) {
            return null;
        }

        $today = $this->clock->today($company)->toDateString();
        $on = $onDay ?? $today;
        $holds = $its->versions->first(static fn (EnterpriseProcedureVersion $one): bool => $one->standingOn($on) === EnterpriseProcedureVersion::IN_FORCE);
        $then = $its->versions->first(static fn (EnterpriseProcedureVersion $one): bool => in_array($one->state, [$one::DRAFT, $one::WAITING], true))?->needs_then;

        return [
            'id' => (int) $its->id, 'number' => $its->number, 'kind' => $its->kind, 'kind_title' => self::say('kinds_of_procedure.'.$its->kind), 'area' => $its->area, 'area_title' => $its->area === null ? null : Said::of('enterprise_base.areas.'.$its->area.'.title'), 'process' => $its->process,
            'needs' => self::rights($its->needs), 'needs_then' => $then === null ? null : self::rights($then), 'owner_id' => (int) $its->owner_id, 'owner' => $its->owner?->name, 'keeps_months' => $its->keeps_months, 'today' => $today, 'on_day' => $on,
            'title' => ($its->versions->first(static fn (EnterpriseProcedureVersion $one): bool => $one->standingOn($today) === EnterpriseProcedureVersion::IN_FORCE) ?? $its->versions->first())?->title,
            'holds' => $holds === null ? null : (int) $holds->id,
            // That none held is not said where one did that asks more of its reader than this one holds.
            'is_withheld' => $holds === null && EnterpriseProcedureVersion::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->where('enterprise_procedure_id', $its->id)->inForceOn($on)->exists(),
            'versions' => $its->versions->map(static fn (EnterpriseProcedureVersion $one): array => self::version($one, $today, $reader))->all(),
            'followed' => $this->followed($company, $its, $today),
        ];
    }

    /**
     * @param  list<string>  $needs
     * @return list<array{value: string, title: array{en: string, ar: string}}>
     */
    public static function rights(array $needs): array
    {
        $named = Permissions::namesOf($needs);

        return array_map(static fn (string $one): array => ['value' => $one, 'title' => ['en' => $named[$one]['name'], 'ar' => $named[$one]['name_ar']]], array_values($needs));
    }

    /** @return array<string, mixed> */
    private static function version(EnterpriseProcedureVersion $one, string $today, User $reader): array
    {
        $paper = $one->legal_document_id === null ? null : Papers::named((int) $one->legal_entity_id, [(int) $one->legal_document_id], $reader)[0];

        return [
            'id' => (int) $one->id, 'version' => $one->version, 'lock_version' => $one->lock_version, 'standing' => $one->standingOn($today), 'standing_title' => self::say('standing.'.$one->standingOn($today)), 'title' => $one->title, 'summary' => $one->summary,
            'text' => $one->text, 'paper' => $paper, 'paper_has_words' => $paper === null || $paper['title'] === null || $one->forgotten_at !== null ? null : filled(Words::reading($one)?->text),
            'paper_says_otherwise' => $paper !== null && $paper['title'] !== null && Words::readOtherwiseSince($one), 'steps' => $one->steps, 'because' => $one->because,
            'from' => $one->from_day?->toDateString(), 'to' => $one->to_day?->toDateString(), 'review_on' => $one->review_on?->toDateString(), 'is_due' => $one->standingOn($today) === $one::IN_FORCE && $one->review_on->toDateString() <= $today,
            'written_by' => $one->writtenBy?->name, 'drafted_with' => $one->drafted_with, 'drafted_by_name' => $one->drafted_by_name, 'decided_by' => $one->decidedBy?->name, 'forgotten_on' => $one->forgotten_at?->toDateString(),
            'approval' => $one->state === $one::WAITING && $one->approval !== null ? ['id' => (int) $one->approval_id, 'may_decide' => Versions::isReadBy($one, $reader) && app(ApprovalGate::class)->mayAnswer($reader, $one->approval)] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function followed(LegalEntity $company, EnterpriseProcedure $its, string $today): array
    {
        $from = date('Y-m-d', (int) strtotime($today.' -'.(self::DAYS - 1).' days'));
        $told = $its->process === null ? [] : $this->conformance->processes((int) $company->id);
        /** @var Collection<int, EnterpriseProcedureVersion> $agreed */
        $agreed = $its->versions->where('state', EnterpriseProcedureVersion::APPROVED);
        $judged = $its->process === null ? null : $this->conformance->of((int) $company->id, $its->process, $agreed, $told, $from, $today);
        $about = ['from' => $from, 'to' => $today];

        if ($judged === null) {
            return $about + ['is_known' => false, 'why' => self::say('followed.'.match (true) {
                $its->process === null => 'no_process',
                ! isset($told[$its->process]) => 'no_cases',
                default => 'no_step_told',
            })];
        }

        $counts = array_merge(array_fill_keys(Followed::ALL, 0), array_count_values(array_map(static fn (array $one): string => $one['followed']->how, $judged['judged'])));
        $steps = [];

        foreach ($judged['judged'] as $one) {
            foreach (in_array($one['followed']->how, [Followed::SKIPPED, Followed::OTHER_ORDER], true) ? $one['followed']->steps : [] as $step) {
                $steps[$one['followed']->how][$step] = ($steps[$one['followed']->how][$step] ?? 0) + 1;
            }
        }

        $otherwise = array_values(array_filter($judged['judged'], static fn (array $one): bool => in_array($one['followed']->how, [Followed::SKIPPED, Followed::OTHER_ORDER], true)));
        $latest = $agreed->first();
        $untold = $latest === null ? [] : array_values(array_filter($latest->steps, static fn (array $one): bool => $one['activity'] === null || ! in_array($one['activity'], $told[$its->process], true)));

        return $about + [
            'is_known' => true, 'cases' => count($judged['judged']), 'is_all' => $judged['is_all'], 'before' => $judged['before'], 'counts' => array_map(static fn (string $how): array => ['key' => $how, 'title' => self::say('how_followed.'.$how), 'count' => $counts[$how]], Followed::ALL),
            'steps' => array_merge(...array_map(static fn (string $how): array => array_map(static fn (string|int $step, int $count): array => ['activity' => (string) $step, 'how' => $how, 'title' => self::say('how_followed.'.$how), 'count' => $count], array_keys($steps[$how] ?? []), $steps[$how] ?? []), [Followed::SKIPPED, Followed::OTHER_ORDER])),
            'otherwise' => array_map(static fn (array $one): array => ['key' => $one['followed']->case->key, 'began' => $one['followed']->case->began, 'version' => $one['version']->version, 'how' => $one['followed']->how, 'title' => self::say('how_followed.'.$one['followed']->how), 'steps' => $one['followed']->steps, 'link' => $one['followed']->case->link], array_slice($otherwise, 0, self::SHOWN)),
            'not_measured' => array_column($untold, 'text'),
        ];
    }

    private static function say(string $what): Said
    {
        return Said::of('enterprise_keep.'.$what);
    }
}
