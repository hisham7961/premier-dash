<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Authority;

use App\Domain\Access\AuditLogger;
use App\Domain\Fabric\Contracts\AsksForApproval;
use App\Domain\Fabric\Contracts\SaysWhatIsClosed;
use App\Domain\Support\ReadOnce;
use App\Domain\Support\TellsAny;
use App\Models\ConnectSource;
use App\Models\FabricAuthority;
use App\Models\FabricAuthorityVoice;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Who is believed for a fact of a company, from which day to which, and since which decision.
 *
 * One person proposes and another approves. A later version takes the days it names and leaves every other as it was, and
 * no version takes a day of a period that was closed. Until somebody decided the usual ones speak, and are told as such.
 */
final readonly class Authorities
{
    public function __construct(private AsksForApproval $approval, private SaysWhatIsClosed $closed, private AuditLogger $audit) {}

    public function for(int $company, string $fact, string $on): ?Speaks
    {
        $found = array_find($this->over([$company], $fact)[$company], static fn (Speaks $one): bool => $one->holdsOn($on));

        return $found === null || $found->origins() === [] ? null : $found;
    }

    /**
     * All days of each company, the decided ones and between them those on which the usual ones speak.
     *
     * @param  list<int>  $companies
     * @param  ?Speaks  $asIf  what would hold if it were decided last, for whoever wants to see what it changes
     * @return array<int, list<Speaks>>
     */
    public function over(array $companies, string $fact, ?Speaks $asIf = null): array
    {
        return $asIf !== null ? $this->divided($companies, $fact, $asIf)
            : ReadOnce::of('whose days they are for '.$fact.' of '.implode(',', $companies), fn (): array => $this->divided($companies, $fact, null));
    }

    /**
     * @param  list<int>  $companies
     * @return array<int, list<Speaks>>
     */
    private function divided(array $companies, string $fact, ?Speaks $asIf): array
    {
        $rows = self::standing($companies, $fact);
        $found = [];

        foreach ($companies as $company) {
            $decided = array_map(static fn (FabricAuthority $one): array => ['from' => $one->from_day->toDateString(), 'to' => $one->to_day?->toDateString(), 'what' => $one->is_usual ? null : $one], $rows[$company] ?? []);

            if ($asIf !== null && $asIf->company === $company) {
                $decided[] = ['from' => $asIf->from, 'to' => $asIf->to, 'what' => $asIf->origins() === [] ? null : $asIf];
            }

            $found[$company] = array_map(fn (array $part): Speaks => match (true) {
                $part['what'] === null => new Speaks($company, $fact, $part['from'], $part['to'], $this->usual($company, $fact, $part['from'], $part['to']), Facts::datasetsOf($fact) === [] ? self::booksOf($company) : []),
                $part['what'] instanceof Speaks => new Speaks($company, $fact, $part['from'], $part['to'], $part['what']->sources, $part['what']->accounts, $part['what']->version),
                default => self::said($part['what'], $part['from'], $part['to']),
            }, WhichHolds::divided($decided));
        }

        return $found;
    }

    /**
     * The decisions that hold, in the order they were made. The companies are named by whoever asks: a figure is asked for
     * behind doors that know companies by their books alone.
     *
     * @param  list<int>  $companies
     * @return array<int, list<FabricAuthority>>
     */
    private static function standing(array $companies, string $fact): array
    {
        // They are few, and a page asks for one fact after the other.
        $rows = ReadOnce::of('what was decided of whose days they are of '.implode(',', $companies), static fn (): array => DB::table('fabric_authorities')->whereIn('legal_entity_id', $companies)->where('state', FabricAuthority::STANDS)->orderBy('decided_at')->orderBy('id')->get()->all());
        $rows = array_values(array_filter($rows, static fn (stdClass $one): bool => $one->fact === $fact));
        $voices = $rows === [] ? [] : FabricAuthorityVoice::hydrate(DB::table('fabric_authority_voices')->whereIn('legal_entity_id', $companies)->whereIn('fabric_authority_id', array_column($rows, 'id'))->orderBy('id')->get()->all())->groupBy('fabric_authority_id')->all();
        $found = [];

        foreach (FabricAuthority::hydrate($rows) as $one) {
            $found[(int) $one->legal_entity_id][] = $one->setRelation('voices', $voices[$one->id] ?? (new FabricAuthorityVoice)->newCollection());
        }

        return $found;
    }

    /** @return list<int> sources that speak on any of these days where nobody decided, of those that tell of it at all */
    public function usual(int $company, string $fact, ?string $from = null, ?string $to = null): array
    {
        $ended = ReadOnce::of('sources that ended in '.$company, static fn (): array => DB::table('connect_sources')->where('legal_entity_id', $company)->whereNotNull('ended_at')->pluck('ended_at', 'id')
            ->map(static fn (string $one): string => CarbonImmutable::parse($one)->setTimezone((string) config('premier.business_timezone'))->toDateString())->all());
        $found = [];

        foreach (Facts::datasetsOf($fact) as $dataset) {
            $speaks = Facts::usual($dataset, self::telling($company, $dataset), $ended);
            $found = [...$found, ...array_keys(array_filter($speaks, static fn (?string $since, int $one): bool => ($to === null || ($since ?? $to) <= $to) && ($from === null || ($ended[$one] ?? $from) >= $from), ARRAY_FILTER_USE_BOTH))];
        }

        return array_values(array_unique($found));
    }

    /**
     * Who could be believed for it: what this company was given that tells of it, and its accounts of the mirror.
     *
     * @return array{sources: list<array{id: int, name: string, kind: string}>, accounts: list<array{id: int, name: string}>}
     */
    public function choices(int $company, string $fact): array
    {
        $telling = [];

        foreach (Facts::datasetsOf($fact) as $dataset) {
            $telling += self::telling($company, $dataset);
        }

        return [
            'sources' => ConnectSource::query()->where('legal_entity_id', $company)->whereKey(array_keys($telling))->orderBy('name')->orderBy('id')->get(['id', 'name', 'kind'])
                ->map(static fn (ConnectSource $one): array => ['id' => (int) $one->id, 'name' => $one->name, 'kind' => $one->kind])->values()->all(),
            'accounts' => Facts::isInTheBooks($fact) ? DB::table('odoo_connections')->whereIn('id', self::booksOf($company))->orderBy('id')->get(['id', 'name'])
                ->map(static fn (object $one): array => ['id' => (int) $one->id, 'name' => (string) $one->name])->all() : [],
        ];
    }

    /** @return list<string> why this cannot be asked for, or nothing */
    public function whyNot(Speaks $asked): array
    {
        $choices = $this->choices($asked->company, $asked->fact);

        return array_keys(array_filter([
            'no_such_origin' => array_diff($asked->sources, array_column($choices['sources'], 'id')) !== [] || array_diff($asked->accounts, array_column($choices['accounts'], 'id')) !== [],
            // Books and a source together would be one thing told twice.
            'books_or_sources' => $asked->sources !== [] && $asked->accounts !== [],
            'days_are_closed' => $this->closed->among($asked->company, (string) $asked->from, $asked->to) !== [],
            'days_turned_round' => $asked->to !== null && $asked->to < $asked->from,
        ]));
    }

    /**
     * @param  Speaks  $asked  without an origin it asks for the usual ones again
     * @param  list<array<string, mixed>>  $compared  what the figures of the month looked at were and would be
     *
     * @throws NotSettled
     */
    public function propose(Speaks $asked, string $because, User $by, ?string $lookedAt = null, array $compared = []): FabricAuthority
    {
        return DB::transaction(function () use ($asked, $because, $by, $lookedAt, $compared): FabricAuthority {
            // Two people proposing for one company at once are taken one after the other.
            LegalEntity::query()->whereKey($asked->company)->lockForUpdate()->firstOrFail(['id']);
            $before = FabricAuthority::query()->where('legal_entity_id', $asked->company)->where('fact', $asked->fact);
            $problems = [...$this->whyNot($asked), ...((clone $before)->where('state', FabricAuthority::PROPOSED)->exists() ? [NotSettled::ALREADY_WAITING] : []), ...($this->changesNothing($asked) ? ['nothing_changes'] : [])];
            $problems === [] || throw new NotSettled($problems);

            $proposed = FabricAuthority::query()->create([
                'legal_entity_id' => $asked->company, 'fact' => $asked->fact, 'version' => 1 + (int) $before->max('version'), 'from_day' => $asked->from, 'to_day' => $asked->to, 'is_usual' => $asked->origins() === [],
                'because' => $because, 'looked_at' => $lookedAt, 'compared' => $compared, 'proposed_by' => $by->id,
            ]);

            foreach ($asked->sources as $source) {
                FabricAuthorityVoice::query()->create(['legal_entity_id' => $asked->company, 'fabric_authority_id' => $proposed->id, 'connect_source_id' => $source]);
            }

            foreach ($asked->accounts as $account) {
                FabricAuthorityVoice::query()->create(['legal_entity_id' => $asked->company, 'fabric_authority_id' => $proposed->id, 'believed_account_id' => $account]);
            }

            $this->approval->ask($proposed, $by, $because);
            $this->audit->log('enterprise.authority.proposed', $proposed, [], ['fact' => $asked->fact, 'version' => $proposed->version, 'from' => $asked->from, 'to' => $asked->to, 'origins' => $asked->origins()], $by);

            return $proposed;
        });
    }

    public static function said(FabricAuthority $one, ?string $from = null, ?string $to = null): Speaks
    {
        return new Speaks(
            (int) $one->legal_entity_id, $one->fact, $from ?? $one->from_day->toDateString(), func_num_args() === 1 ? $one->to_day?->toDateString() : $to,
            $one->voices->pluck('connect_source_id')->filter()->map(intval(...))->values()->all(), $one->voices->pluck('believed_account_id')->filter()->map(intval(...))->values()->all(),
            $one->version, $one->decided_by === null ? null : (int) $one->decided_by, $one->decided_at?->toIso8601String(), (int) $one->id,
        );
    }

    /** Whether on all of these days exactly this is believed already, by a decision. */
    private function changesNothing(Speaks $asked): bool
    {
        $wanted = $asked->origins();
        sort($wanted);

        return array_all($this->over([$asked->company], $asked->fact)[$asked->company], static function (Speaks $one) use ($asked, $wanted): bool {
            $isApart = ($asked->to !== null && $one->from !== null && $asked->to < $one->from) || ($one->to !== null && $asked->from > $one->to);
            $its = $one->isApproved() ? $one->origins() : [];
            sort($its);

            return $isApart || $its === $wanted;
        });
    }

    /** @return array<int, string> the kind of each source this company was given that ever told of it, by its number */
    private static function telling(int $company, string $dataset): array
    {
        // Each fact asks for its own kinds, and a page for one fact after the other: the sources are gone through once for all of them.
        return ReadOnce::of('who tells of what of '.$company, static function () use ($company): array {
            $all = array_values(array_unique(array_merge(...array_column(Facts::ALL, 'datasets'))));
            $tells = static fn (string $one): string => '('.TellsAny::of('fabric_'.$one, 's')." or exists (select 1 from connect_streams r where r.connect_source_id = s.id and r.legal_entity_id = s.legal_entity_id and r.dataset = '{$one}' and r.is_on)) as {$one}";
            $rows = DB::table('connect_sources as s')->where('s.legal_entity_id', $company)->orderBy('s.id')->selectRaw('s.id, s.kind, '.implode(', ', array_map($tells, $all)))->get();

            return array_combine($all, array_map(static fn (string $one): array => $rows->filter(static fn (stdClass $its): bool => $its->{$one})->pluck('kind', 'id')->all(), $all));
        })[$dataset] ?? [];
    }

    /** @return list<int> the accounts of the mirror the books of a company are in */
    public static function booksOf(int $company): array
    {
        return ReadOnce::of('books behind '.$company, static fn (): array => DB::table('legal_entity_companies as l')->join('companies as c', 'c.id', '=', 'l.company_id')->where('l.legal_entity_id', $company)->where('l.link_state', 'verified')
            ->whereNotNull('c.odoo_connection_id')->distinct()->orderBy('c.odoo_connection_id')->pluck('c.odoo_connection_id')->map(intval(...))->all());
    }
}
