<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\FirstReading;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * How old the figures are.
 *
 * The least glamorous tool here and one of the most important. Every figure this application
 * reports is a copy of something Odoo holds, taken at the last successful sync, and an answer
 * that does not say so is making a claim about right now that it cannot support. The brief
 * lists *stale data* and *failed synchronization* among the states an answer must be able to
 * distinguish, and this is where that distinction comes from.
 *
 * It is also how "there were no sales yesterday" is told from "yesterday has not arrived yet".
 * Those look identical in the figures and are completely different facts, and the brief names
 * the mistake: *"Never mark unavailable data as zero."*
 */
final class SyncStatusTool implements AiTool
{
    /** Past this, an answer has to say out loud how old its figures are. */
    private const STALE_AFTER_HOURS = 6;

    public function key(): string
    {
        return 'data_freshness';
    }

    public function purpose(): string
    {
        return 'Report when business data was last synchronised from the accounting system, and whether any '
            .'part of it is behind. Call this before answering anything about today or the last few days, and '
            .'say in your answer how old the figures are whenever they are stale. The time it gives is of the '
            .'accounting system that is furthest behind, and where the companies are kept in several it lists '
            .'each with its own. A period that has not been synchronised yet is not a period with no activity.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => [], 'required' => [], 'additionalProperties' => false];
    }

    public function ceiling(): string
    {
        // When each dataset was last read from Odoo. The owner's own operational facts, and
        // nobody's personal information.
        return Classification::INTERNAL;
    }

    public function permission(): ?string
    {
        return Permissions::DASHBOARD_VIEW;
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $checkpoints = SyncCheckpoint::query()
            /*
             * The connection half of the same rule.
             *
             * `Freshness::hasEverSynced()` puts this predicate immediately before the identical
             * null-company branch, and for the identical reason: a checkpoint with no company
             * belongs to a connection, not to the installation, so without it a second Odoo
             * account's sync decides how fresh this account's figures are. One account syncing
             * on the hour would report the other's stalled mirror as current, or the reverse.
             * The company half was copied here and the connection half was not.
             */
            ->whereIn('odoo_connection_id', Company::query()
                ->whereIn('id', $context->companyIds())
                ->select('odoo_connection_id'))
            ->where(function ($query) use ($context): void {
                $query->whereIn('company_id', $context->companyIds())
                    // Streams that belong to no single company — exchange rates among them —
                    // still decide how current a company's figures are, so a freshness answer
                    // that ignored them would call a stale conversion current.
                    ->orWhereNull('company_id');
            })
            ->get();

        if ($checkpoints->whereNotNull('last_success_at')->isEmpty()) {
            return new ToolResult(
                data: [
                    'synced' => false,
                    'last_success_at' => null,
                    'streams_never_synced' => $checkpoints->count(),
                    'state' => 'never_synced',
                ],
                classification: Classification::INTERNAL,
                // The fact, and only the fact: this sentence is rendered on the answer the
                // owner reads. What the model should do with it travels separately.
                note: [
                    'en' => 'Nothing has been synchronised from the accounting system yet, so there are no figures to read.',
                    'ar' => 'لم يُزامَن شيء من النظام المحاسبي بعد، فلا أرقام تُقرأ.',
                ],
                direction: 'Say this plainly rather than reporting zeros.',
            );
        }

        $accounts = $this->accountByAccount($context->companyIds(), $checkpoints);
        $oldest = $accounts->whereNotNull('hours_ago')->sortByDesc('hours_ago')->first();
        $worst = collect(['never_synced', 'stale'])->first(
            static fn (string $state): bool => $accounts->contains('state', $state),
            'current',
        );
        $arriving = $accounts->sum('datasets_still_arriving');

        return new ToolResult(
            data: [
                'synced' => $worst !== 'never_synced',
                // Of the account that is furthest behind. The newest reading of any of them says
                // nothing about the others.
                'last_success_at' => $oldest['last_success_at'],
                'timezone' => BusinessTime::zone(),
                'hours_ago' => $oldest['hours_ago'],
                'streams_never_synced' => $accounts->sum('streams_never_synced'),
                'state' => $worst,
                ...($arriving > 0 ? ['datasets_still_arriving' => $arriving] : []),
                ...($accounts->count() > 1 ? ['accounts' => $accounts->all()] : []),
            ],
            classification: Classification::INTERNAL,
            entities: $accounts->count() > 1 ? $this->named($context->companyIds()) : [],
            note: $this->said($accounts),
            direction: $worst === 'current' && $arriving === 0 ? null : 'Say so in the answer.'
                .($accounts->count() > 1 ? ' Say whose figures they are, and do not report zeros for companies nothing was read for.' : ''),
        );
    }

    /**
     * Each accounting system behind these companies on its own, as old as the oldest of its streams.
     *
     * @param  list<int>  $companies
     * @param  Collection<int, SyncCheckpoint>  $checkpoints
     * @return Collection<int, array{companies: list<string>, being_read: bool, last_success_at: ?string, hours_ago: ?int, streams_never_synced: int, datasets: int, datasets_still_arriving: int, state: string}>
     */
    private function accountByAccount(array $companies, Collection $checkpoints): Collection
    {
        $behind = Company::query()->whereIn('id', $companies)->orderBy('id')->get(['id', 'name', 'odoo_connection_id'])
            ->groupBy('odoo_connection_id');
        $accounts = OdooConnection::query()->whereIn('id', $behind->keys())->get()->keyBy('id');

        return $behind
            ->map(static function (Collection $books, int $account) use ($checkpoints, $accounts): array {
                $reading = FirstReading::of($accounts[$account]);
                $streams = $checkpoints->where('odoo_connection_id', $account);
                $oldest = $streams->whereNotNull('last_success_at')->min('last_success_at');
                $at = $oldest === null ? null : CarbonImmutable::parse($oldest)->timezone(BusinessTime::zone());
                $hours = $at === null ? null : (int) $at->diffInHours(CarbonImmutable::now(BusinessTime::zone()));

                return [
                    'companies' => $books->pluck('name')->map(strval(...))->all(),
                    // One that somebody switched off stands still on purpose.
                    'being_read' => $accounts[$account]->is_active,
                    'last_success_at' => $at?->format('Y-m-d H:i'),
                    'hours_ago' => $hours,
                    'streams_never_synced' => $streams->whereNull('last_success_at')->count(),
                    'datasets' => $reading['datasets'],
                    'datasets_still_arriving' => $reading['state'] === FirstReading::UNDER_WAY ? count($reading['missing']) : 0,
                    'state' => match (true) {
                        $hours === null => 'never_synced',
                        $hours >= self::STALE_AFTER_HOURS => 'stale',
                        default => 'current',
                    },
                ];
            })
            ->values();
    }

    /**
     * What there is to say of each accounting system that is behind or still arriving, or nothing where
     * none is.
     *
     * @param  Collection<int, array{companies: list<string>, being_read: bool, last_success_at: ?string, hours_ago: ?int, streams_never_synced: int, datasets: int, datasets_still_arriving: int, state: string}>  $accounts
     * @return array{en: string, ar: string}|null
     */
    private function said(Collection $accounts): ?array
    {
        $alone = $accounts->count() === 1;
        $words = ['en' => [], 'ar' => []];

        foreach ($accounts->where('state', '<>', 'current') as $one) {
            [$age, $ageAr] = $this->age((int) $one['hours_ago']);
            [$whose, $whoseAr] = [implode(', ', $one['companies']), implode('، ', $one['companies'])];

            [$words['en'][], $words['ar'][]] = match (true) {
                $one['state'] === 'never_synced' => [
                    "Nothing has been synchronised from the accounting system of {$whose} yet, so there are no figures of theirs to read.",
                    "لم يُزامَن شيء بعد من النظام المحاسبي الخاص بـ {$whoseAr}، فلا أرقام تُقرأ لها.",
                ],
                $one['being_read'] => $alone
                    ? ["These figures are {$age} old.", "هذه الأرقام عمرها {$ageAr}."]
                    : ["The figures of {$whose} are {$age} old.", "أرقام {$whoseAr} عمرها {$ageAr}."],
                default => $alone
                    ? ["These figures are {$age} old, because the account they come from is switched off.", "هذه الأرقام عمرها {$ageAr}، لأن الحساب الذي تأتي منه موقوف."]
                    : ["The figures of {$whose} are {$age} old, because the account they come from is switched off.", "أرقام {$whoseAr} عمرها {$ageAr}، لأن الحساب الذي تأتي منه موقوف."],
            };
        }

        foreach ($accounts->where('datasets_still_arriving', '>', 0) as $one) {
            $here = $one['datasets'] - $one['datasets_still_arriving'];

            $words['en'][] = ($alone ? 'The books' : 'The books of '.implode(', ', $one['companies']))
                ." are still arriving from the accounting system: {$here} of {$one['datasets']} datasets are here. What has not arrived is unknown, not zero.";
            $words['ar'][] = ($alone ? 'ما زالت الدفاتر' : 'ما زالت دفاتر '.implode('، ', $one['companies']))
                ." تصل من النظام المحاسبي: وصل {$here} من أصل {$one['datasets']} من مجموعات البيانات. وما لم يصل مجهول وليس صفراً.";
        }

        return $words['en'] === [] ? null : ['en' => implode(' ', $words['en']), 'ar' => implode(' ', $words['ar'])];
    }

    /** @return array{string, string} hours up to two days, and days from there */
    private function age(int $hours): array
    {
        $count = $hours < 48 ? $hours : intdiv($hours, 24);
        // Arabic counts three to ten in the plural, and from eleven on in the singular again.
        $few = $count % 100 >= 3 && $count % 100 <= 10;

        return $hours < 48
            ? [$count.' hours', $count.($few ? ' ساعات' : ' ساعة')]
            : [$count.' days', match (true) {
                $count === 2 => 'يومان',
                $few => $count.' أيام',
                $count % 100 > 10 => $count.' يوماً',
                default => $count.' يوم',
            }];
    }

    /**
     * @param  list<int>  $companies
     * @return list<array{kind: string, id: int, name: string}>
     */
    private function named(array $companies): array
    {
        return Company::query()->whereIn('id', $companies)->orderBy('id')->get(['id', 'name'])
            ->map(static fn (Company $one): array => ['kind' => 'company', 'id' => $one->id, 'name' => (string) $one->name])
            ->all();
    }
}
