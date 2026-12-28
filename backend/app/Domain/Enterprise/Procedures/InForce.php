<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Procedures;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Models\EnterpriseProcedureVersion;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What holds, for whoever asks: a page, a search, an employee, a job. The right of the reader is asked here and at this
 * moment, by company and by procedure, and what they may not read is not there: it is neither counted nor hinted at.
 */
final readonly class InForce
{
    private const AT_ONCE = 50;

    public function __construct(private EntityClock $clock) {}

    /**
     * What holds today and meets what is asked. With a year that is over, also what held in it and does not today.
     *
     * @param  list<LegalEntity>  $companies
     * @param  list<string>  $words  folded
     * @return list<Found> best first
     */
    public function meeting(User $reader, array $companies, array $words, int $most, ?int $year = null): array
    {
        $found = [];
        $enough = max(1, intdiv(count($words) + 2, 3));
        $days = $words === [] ? [] : $this->daysOf($reader, $companies);
        $its = $this->ofCompanies(array_keys($days))
            ->where(static fn (Builder $any): Builder => self::onTheDayOfEach($any, $days, static fn (Builder $of, string $today): Builder => $of->where(static fn (Builder $now): Builder => $now->inForceOn($today))
                ->when($year !== null, static fn (Builder $or): Builder => $or->orWhere(static fn (Builder $then): Builder => $then->where('state', EnterpriseProcedureVersion::APPROVED)->where('from_day', '<=', min($today, $year.'-12-31'))->where('to_day', '>=', $year.'-01-01')))))
            // The words of a paper stand in the archive: what it says is met there or not.
            ->where(static function (Builder $any) use ($words): void {
                $any->whereNotNull('legal_document_id');

                foreach ($words as $word) {
                    $any->orWhere('folded', 'like', '%'.addcslashes($word, '%_\\').'%');
                }
            });

        foreach ($days === [] ? [] : $its->lazyById(self::AT_ONCE) as $one) {
            $found[] = $one->mayBeReadBy($reader) ? self::meets($reader, $one, $words, $enough, $days[(int) $one->legal_entity_id]) : null;
        }

        $found = array_values(array_filter($found));
        usort($found, static fn (Found $a, Found $b): int => [$b->holdsToday, $b->met, $b->version->from_day, $b->version->id] <=> [$a->holdsToday, $a->met, $a->version->from_day, $a->version->id]);

        return array_slice($found, 0, $most);
    }

    /**
     * Those of these procedures that hold on the day of their company, as this reader may know of them.
     *
     * @param  list<LegalEntity>  $companies
     * @param  list<int>  $procedures
     * @return array<int, EnterpriseProcedureVersion> by procedure
     */
    public function now(User $reader, array $companies, array $procedures): array
    {
        $its = [];
        $days = $procedures === [] ? [] : $this->daysOf($reader, $companies);

        foreach ($days === [] ? [] : $this->ofCompanies(array_keys($days))->where(static fn (Builder $any): Builder => self::onTheDayOfEach($any, $days, static fn (Builder $of, string $today): Builder => $of->inForceOn($today)))
            ->whereIn('enterprise_procedure_id', $procedures)->get() as $one) {
            if ($one->mayBeReadBy($reader)) {
                $its[(int) $one->enterprise_procedure_id] = $one;
            }
        }

        return $its;
    }

    /** Whether this version holds on the day of its company. */
    public function holdsToday(LegalEntity $company, EnterpriseProcedureVersion $one): bool
    {
        return $one->standingOn($this->clock->today($company)->toDateString()) === EnterpriseProcedureVersion::IN_FORCE;
    }

    /** What held on a day, for a case of that day. */
    public function on(User $reader, LegalEntity $company, int $procedure, string $day): ?EnterpriseProcedureVersion
    {
        $its = $this->open($reader, [$company]) === [] ? null : $this->ofCompanies([(int) $company->id])->where('enterprise_procedure_id', $procedure)->inForceOn($day)->first();

        return $its?->mayBeReadBy($reader) === true ? $its : null;
    }

    /**
     * One version by its number, whenever it held. A draft is none, nor is one that has not begun or whose words were taken away.
     *
     * @param  list<LegalEntity>  $companies
     */
    public function version(User $reader, array $companies, int $procedure, int $version): ?EnterpriseProcedureVersion
    {
        foreach ($this->open($reader, $companies) as $company) {
            $its = $this->ofCompanies([(int) $company->id])->where('enterprise_procedure_id', $procedure)->where('version', $version)->where('state', EnterpriseProcedureVersion::APPROVED)
                ->whereNull('forgotten_at')->where('from_day', '<=', $this->clock->today($company)->toDateString())->first();

            if ($its !== null) {
                return $its->mayBeReadBy($reader) ? $its : null;
            }
        }

        return null;
    }

    /**
     * @param  list<LegalEntity>  $companies
     * @return list<LegalEntity> asked of all of them in one go
     */
    private function open(User $reader, array $companies): array
    {
        $its = $companies === [] ? [] : OpenCompanies::of($reader, Permissions::ENTERPRISE_VIEW_OPERATIONS);

        return array_values(array_filter($companies, static fn (LegalEntity $one): bool => in_array((int) $one->id, $its, true)));
    }

    /**
     * Which day it is at each of these companies that is open to the reader.
     *
     * @param  list<LegalEntity>  $companies
     * @return array<int, string>
     */
    private function daysOf(User $reader, array $companies): array
    {
        $its = (new Collection($this->open($reader, $companies)))->loadMissing('jurisdiction');

        return $its->mapWithKeys(fn (LegalEntity $one): array => [(int) $one->id => $this->clock->today($one)->toDateString()])->all();
    }

    /**
     * @param  Builder<EnterpriseProcedureVersion>  $any
     * @param  array<int, string>  $days
     * @param  Closure(Builder<EnterpriseProcedureVersion>, string): mixed  $asked
     * @return Builder<EnterpriseProcedureVersion>
     */
    private static function onTheDayOfEach(Builder $any, array $days, Closure $asked): Builder
    {
        foreach (array_unique($days) as $day) {
            $any->orWhere(static fn (Builder $of) => $of->whereIn('legal_entity_id', array_keys($days, $day, true))->where(static function (Builder $its) use ($asked, $day): void {
                $asked($its, $day);
            }));
        }

        return $any;
    }

    /**
     * Whose reader this is, is asked of each by name and not of whoever stands behind the request: a job works for somebody without being them.
     *
     * @param  list<int>  $companies
     * @return Builder<EnterpriseProcedureVersion>
     */
    private function ofCompanies(array $companies): Builder
    {
        return EnterpriseProcedureVersion::query()->whateverItNeeds()->whereIn('legal_entity_id', $companies)->with(self::itsPaperAndHead());
    }

    /** @return array<int|string, mixed> */
    private static function itsPaperAndHead(): array
    {
        return ['legalDocument.latestExtraction', 'reading', 'procedure' => static fn ($query) => $query->whateverItNeeds()];
    }

    /** @param  list<string>  $words */
    private static function meets(User $reader, EnterpriseProcedureVersion $one, array $words, int $enough, string $today): ?Found
    {
        $name = PartsOfAText::folded($one->title.' '.$one->summary);
        $inName = PartsOfAText::met($words, $name);
        $body = $one->text ?? Words::ofThePaper($reader, $one);
        $best = PartsOfAText::meeting(Words::of('', $one->summary, $body, $one->steps), $words)[0] ?? null;
        // What is met only in the name and what is met in a passage are one answer.
        $met = $best === null ? $inName : PartsOfAText::met($words, $name.PartsOfAText::folded($best['heading'].' '.$best['text']));

        return $met < $enough ? null : new Found($one, $best['text'] ?? $one->title, $best['heading'] ?? null, $met, $one->standingOn($today) === EnterpriseProcedureVersion::IN_FORCE);
    }
}
