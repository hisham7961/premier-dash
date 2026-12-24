<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Office\BriefMaker;
use App\Domain\Strategy\Office\BriefRead;
use App\Domain\Strategy\Office\BriefReader;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\StrategyBrief;
use App\Models\User;
use Illuminate\Support\Collection;

/** Companies with books, and briefs whose parts say what the test gives them to say. */
trait OfficeWorld
{
    use GuardedCompany;

    /** @param  list<class-string<SpeaksInABrief>>|null  $parts  all of the center where nothing is named */
    private function speaking(?array $parts, ?\Closure $says = null): void
    {
        SpeaksAsTold::$says = $says;

        if ($parts !== null) {
            $this->app->when(BriefMaker::class)->needs('$parts')->give(fn (): array => array_map(fn (string $one): SpeaksInABrief => $this->app->make($one), $parts));
        }
    }

    /** @param  list<string>  $needs */
    private static function fact(string $words = 'Something', string $severity = Severity::MEDIUM, array $needs = [], ?string $link = '/strategy/incidents/7', ?string $on = null): BriefFact
    {
        return new BriefFact(Said::of('strategy_office.asks.typed', ['question' => $words]), $severity, $on, needs: $needs, link: $link);
    }

    private static function section(BriefFact ...$facts): BriefPart
    {
        $title = Said::of('strategy_office.asks.typed', ['question' => 'Guarding']);

        return $facts === [] ? BriefPart::nothingChanged('guard', $title) : BriefPart::of('guard', $title, array_values($facts));
    }

    private function briefOf(string $from, ?string $to = null, string $kind = 'daily', ?LegalEntity $company = null): StrategyBrief
    {
        $company ??= $this->ours;

        return $this->unattended($company, static fn (): StrategyBrief => app(BriefMaker::class)->make(app(CompanyKnowledge::class)->of($company), $kind, DateRange::of($from, $to ?? $from), StrategyBrief::BY_SCHEDULE));
    }

    private function readBy(User $person, StrategyBrief $brief): BriefRead
    {
        return $this->readingAs($person, static fn (): BriefRead => app(BriefReader::class)->read($brief, $person));
    }

    /** @return list<string> */
    private static function said(BriefRead $read): array
    {
        return array_map(static fn (array $one): string => $one['said']->in('en'), $read->facts());
    }

    /** @return Collection<int, Notification> */
    private function toldOf(string $type, ?User $person = null): Collection
    {
        return Notification::query()->withoutGlobalScopes()->where('type', $type)->when($person !== null, static fn ($all) => $all->where('user_id', $person->id))->orderBy('id')->get();
    }

    private function officeAt(string $path = '', ?LegalEntity $company = null): string
    {
        return '/api/v1/strategy/companies/'.($company ?? $this->ours)->id.'/office'.$path;
    }
}
