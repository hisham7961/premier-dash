<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleName;
use App\Domain\Legal\Tax\DoubleTaxRelief;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Money\Money;
use App\Models\CrossBorderDetermination;
use App\Models\IntercompanyArrangement;
use App\Models\IntercompanyArrangementEntry;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\TaxTreatyVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * An agreement between two related parties as one reader sees it.
 *
 * Three permissions meet here and each hides its own part: who the other side is, what was recorded
 * in money, and what was worked out from it. A part that is hidden says that it is.
 */
final readonly class ArrangementView
{
    public function __construct(private RelatedParties $parties, private ArrangementEvidence $evidence) {}

    /**
     * @param  iterable<IntercompanyArrangement>  $rows  with `party`, `evidence` and `workpapers`
     * @return list<array<string, mixed>>
     */
    public function many(LegalEntity $entity, iterable $rows, User $reader): array
    {
        $rows = collect($rows);
        $answers = self::answers($entity, $rows->pluck('id')->map(intval(...))->all());

        return $rows->map(fn (IntercompanyArrangement $row): array => $this->brief($row, $answers->get((int) $row->id), $reader))->values()->all();
    }

    /** @return array<string, mixed> */
    public function one(LegalEntity $entity, IntercompanyArrangement $row, CarbonImmutable $from, CarbonImmutable $to, User $reader): array
    {
        $answer = self::answers($entity, [(int) $row->id])->get((int) $row->id);
        $recorded = $reader->hasPermission(Permissions::FINANCE_VIEW);
        $modelled = $reader->hasPermission(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE);
        $names = $this->names($row, $reader);

        return [
            ...$this->brief($row, $answer, $reader),
            'entries' => $row->entries->sortBy([['entry_on', 'asc'], ['id', 'asc']])->map(static fn (IntercompanyArrangementEntry $entry): array => [
                'id' => (int) $entry->id,
                'kind' => $entry->kind,
                'on' => $entry->entry_on->toDateString(),
                'period_from' => $entry->period_from?->toDateString(),
                'period_to' => $entry->period_to?->toDateString(),
                'amount' => $recorded ? Money::fromDatabase($entry->amount, (string) $row->currency_code)->jsonSerialize() : null,
                'note' => $entry->note,
                'shares' => array_map(static fn (array $share): array => [
                    ...$share,
                    'party' => $share['party_id'] === null ? null : ['id' => $share['party_id'], 'name' => $names[$share['party_id']] ?? null],
                    'amount' => $modelled ? $share['amount']->jsonSerialize() : null,
                ], ArrangementFigures::allocation($entry, (string) $row->currency_code)),
            ])->values()->all(),
            'may_enter' => Arrangements::entriesOf($row),
            'worked_out' => self::workedOut($row, $from, $to, $modelled),
            'evidence' => $this->evidence->rows($entity, $row, $reader),
            'withholding' => self::withholding($answer, $row, $reader),
        ];
    }

    /**
     * What was put to the rules about a payment under it, and what came back.
     *
     * The figures are tax worked out, so they cost what every estimate of tax costs. Who would have to
     * settle an open one, and why it is open, cost nothing: that is how it gets settled.
     *
     * @return array<string, mixed>|null
     */
    public static function withholding(?CrossBorderDetermination $row, IntercompanyArrangement $under, User $reader): ?array
    {
        if ($row === null) {
            return null;
        }

        $result = $row->result;
        $currency = (string) $row->case_put['currency'];
        $may = TaxDisclosure::visibleTo($reader);
        $mayRead = $may->modelled;
        $figure = static fn (string $key): ?array => $mayRead && isset($result[$key])
            ? Money::of((string) $result[$key], $currency)->jsonSerialize() : null;
        $treaty = $row->treaty_version_id === null ? null : TaxTreatyVersion::query()->with('treaty')->find($row->treaty_version_id);

        return [
            ...DeterminationView::many([$row])[0],
            'payment_kind' => $row->case_put['kind'],
            'we_pay' => Payment::isPaidByUs($under),
            'currency' => $currency,
            'figures_withheld' => ! $mayRead,
            'withheld_because' => $may->whyNotTheEstimate(),
            'gross' => $mayRead ? Money::of((string) $row->case_put['gross'], $currency)->jsonSerialize() : null,
            'withholding' => $figure('withholding'),
            'relief' => $figure('relief'),
            'withheld' => $figure('withheld'),
            'net' => $figure('net'),
            'domestic_rate' => $result['domestic_rate'] ?? null,
            'applied_rate' => $result['applied_rate'] ?? null,
            'treaty' => [
                'standing' => $result['treaty'] ?? ($row->outcome === 'treaty_rate_applies' ? 'applied' : null),
                'title' => $treaty?->treaty?->title,
                'title_ar' => $treaty?->treaty?->title_ar,
                'version_label' => $treaty?->version_label,
                'article' => $result['article'] ?? null,
                'residence_relief' => self::relief($result['residence_relief'] ?? null, $currency, $mayRead),
            ],
        ];
    }

    /**
     * What the recipient's country does about the tax: the way a treaty names, and of a payment this
     * business receives what comes back of it, by which rules.
     *
     * @param  array<string, mixed>|null  $relief
     * @return array<string, mixed>|null
     */
    private static function relief(?array $relief, string $currency, bool $mayRead): ?array
    {
        if (! isset($relief['at_home'])) {
            return $relief;
        }

        $found = $relief['at_home'];
        $named = array_merge(...array_map(static fn (array $reason): array => $reason['names'] ?? [], $found['reasons']));
        $versions = LegalRuleVersion::query()->with('rule')->whereKey(array_filter([$found['relief_version_id'], $found['rate_version_id'], ...$named]))->get()->keyBy('id');
        $rule = $versions->get($found['relief_version_id'] ?? 0);
        $rate = $versions->get($found['rate_version_id'] ?? 0);
        $cited = static fn (?LegalRuleVersion $one): ?array => $one === null ? null : ['version_id' => (int) $one->id, 'title' => $one->rule?->title, 'title_ar' => $one->rule?->title_ar];
        $say = static fn (string $locale): string => (string) __('legal_cross_border.at_home.'.($found['costs'] === null ? 'before_costs' : 'after_costs'), locale: $locale);

        return [
            'method' => $relief['method'],
            'article' => $relief['article'],
            'at_home' => [
                'place' => DeterminationView::place(Jurisdiction::query()->find($found['jurisdiction_id'])),
                'rule' => $cited($rule),
                'says' => $rule === null ? null : DoubleTaxRelief::said((array) $rule->outcome),
                'rate' => $cited($rate),
                'percent' => $found['percent'],
                'costs' => $mayRead && $found['costs'] !== null ? Money::of($found['costs'], $currency)->jsonSerialize() : null,
                ...array_map(
                    static fn (?string $amount): ?array => $mayRead && $amount !== null ? Money::of($amount, $currency)->jsonSerialize() : null,
                    array_intersect_key($found, array_flip(ReliefAtHome::FIGURES)),
                ),
                'reasons' => DeterminationView::reasons($found['reasons'], collect(), $versions->map(static fn (LegalRuleVersion $one): array => RuleName::of($one->rule ?? []))->all()),
                'taken_as' => $found['tax_here'] === null ? null : ['en' => $say('en'), 'ar' => $say('ar')],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function brief(IntercompanyArrangement $row, ?CrossBorderDetermination $answer, User $reader): array
    {
        $recorded = $reader->hasPermission(Permissions::FINANCE_VIEW);
        $isTitled = $this->parties->mayTitle($row, $reader);
        $missing = ArrangementEvidence::missing($row, $row->evidence);
        $paper = $row->workpapers->sortByDesc('version')->first();
        $needsAPaper = in_array($row->kind, CrossBorderVocabulary::WORKPAPER_CATEGORIES, true);

        $reasons = [
            ...array_map(static fn (string $purpose): array => ['key' => ArrangementEvidence::ABSENT[$purpose]], $missing),
            ...($needsAPaper && ! $row->workpapers->contains('state', CrossBorderVocabulary::WORKPAPER_APPROVED)
                ? [['key' => 'its_price_has_no_approved_workpaper']] : []),
        ];

        return [
            'id' => (int) $row->id,
            'kind' => $row->kind,
            'our_side' => $row->our_side,
            'title' => $isTitled ? $row->title : null,
            'covers' => $row->covers,
            // Whoever receives a payment says what it cost to earn, so the page has to know who that is.
            'we_pay' => isset(CrossBorderVocabulary::PAYMENT_OF[$row->kind]) ? Payment::isPaidByUs($row) : null,
            'party' => $row->party === null ? null : [
                'id' => (int) $row->party->id, 'name' => $this->parties->mayName($row->party, $reader) ? $row->party->name : null,
            ],
            'currency' => $row->currency_code,
            'effective_from' => $row->effective_from->toDateString(),
            'effective_to' => $row->effective_to?->toDateString(),
            'title_withheld' => ! $isTitled,
            'amounts_withheld' => ! $recorded,
            'terms' => self::terms($row, $recorded, $reader),
            // Two things are looked at and no figure is judged: whether the papers are there, and
            // whether somebody qualified has accepted the price.
            'status' => $reasons === [] ? 'documented' : CrossBorderVocabulary::REVIEW_REQUIRED,
            'reasons' => DeterminationView::reasons($reasons, collect()),
            'missing' => $missing,
            'workpaper' => $paper === null ? null : ['id' => (int) $paper->id, 'state' => $paper->state, 'version' => (int) $paper->version],
            'answer' => $answer === null ? null : ['status' => $answer->status, 'outcome' => $answer->outcome],
        ];
    }

    /** @return array<string, mixed> */
    private static function terms(IntercompanyArrangement $row, bool $recorded, User $reader): array
    {
        $money = static fn (mixed $amount): ?array => $recorded && $amount !== null
            ? Money::fromDatabase($amount, (string) $row->currency_code)->jsonSerialize() : null;
        $holding = $row->shareholding;

        return [
            'principal' => $money($row->principal),
            'annual_rate_percent' => $row->annual_rate_percent,
            'day_count' => $row->day_count,
            'allocation_basis' => $row->allocation_basis,
            'price_basis' => $row->price_basis,
            'price_rate_percent' => $row->price_rate_percent,
            'declared_on' => $row->declared_on?->toDateString(),
            'payable_on' => $row->payable_on?->toDateString(),
            'gross_amount' => $money($row->gross_amount),
            // Read from the shareholder record through its own mask. Nothing is copied here.
            'shareholding' => $holding === null ? null : [
                'fact_id' => (int) $holding->id,
                'is_confirmed' => $holding->provenance === LegalFactKey::VERIFIED,
                'percentage' => $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES)
                    ? (string) ($holding->value['percentage'] ?? '') : null,
                'withheld' => ! $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function workedOut(IntercompanyArrangement $row, CarbonImmutable $from, CarbonImmutable $to, bool $mayRead): array
    {
        $hidden = Metric::unavailable(Unavailable::NOT_PERMITTED);
        $isALoan = $row->kind === CrossBorderVocabulary::LOAN;
        $isOneEvent = $row->kind === CrossBorderVocabulary::DIVIDEND;
        $interest = $isALoan ? ArrangementFigures::interest($row, $from, $to) : null;
        $charges = $isALoan || $isOneEvent ? null : ArrangementFigures::charges($row, $from, $to);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'total' => $mayRead ? ($interest['total'] ?? $charges['total'] ?? ArrangementFigures::due($row, $from, $to)) : $hidden,
            'outstanding' => $isALoan ? ($mayRead ? $interest['outstanding'] : $hidden) : null,
            'stretches' => $mayRead ? ($interest['stretches'] ?? []) : [],
            'charges' => $mayRead ? ($charges['charges'] ?? []) : [],
        ];
    }

    /** @return array<int, string> the parties that share a cost, where this reader may know who they are */
    private function names(IntercompanyArrangement $row, User $reader): array
    {
        return $row->entries->flatMap->shares->pluck('party')->filter()->unique('id')
            ->filter(fn ($party): bool => $this->parties->mayName($party, $reader))
            ->pluck('name', 'id')->all();
    }

    /**
     * The standing answer about each one's payment, by the arrangement.
     *
     * @param  list<int>  $ids
     * @return Collection<int, CrossBorderDetermination>
     */
    private static function answers(LegalEntity $entity, array $ids): Collection
    {
        return CrossBorderDetermination::query()
            ->where('legal_entity_id', $entity->id)
            ->where('subject_type', CrossBorderVocabulary::ABOUT_A_PAYMENT)
            ->whereIn('subject_id', $ids)
            ->standing()->get()->keyBy(static fn (CrossBorderDetermination $row): int => (int) $row->subject_id);
    }
}
