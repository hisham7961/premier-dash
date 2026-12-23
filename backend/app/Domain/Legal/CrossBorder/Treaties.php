<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\Jurisdiction;
use App\Models\LegalSourceVersion;
use App\Models\TaxTreaty;
use App\Models\TaxTreatyRate;
use App\Models\TaxTreatyVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Tax treaties as somebody read them off the official text, and how one comes to be relied on.
 *
 * Drafted, checked against an accepted text, and put in force by an approval, in that order. The
 * platform ships none, and a pair of countries with none on record is a pair nobody has looked at:
 * it is never a finding that no treaty exists.
 */
final readonly class Treaties
{
    public const NONE_ON_RECORD = 'none_on_record';

    public const RECORDED = 'recorded_and_not_in_force';

    public const IN_FORCE = 'in_force';

    public function __construct(private ApprovalGate $approvals, private AuditLogger $audit) {}

    /**
     * @param  array{code: string, title: string, title_ar: string, jurisdiction_ids: list<int>}  $values
     * @return array{0: TaxTreaty|null, 1: list<string>}
     */
    public function open(array $values, User $by): array
    {
        $ids = array_values(array_unique(array_map(intval(...), $values['jurisdiction_ids'])));

        $problems = array_keys(array_filter([
            'a_treaty_binds_at_least_two_countries' => count($ids) < 2
                || Jurisdiction::query()->whereKey($ids)->where('level', 'country')->count() !== count($ids),
            'that_treaty_is_already_on_record' => TaxTreaty::query()->where('code', $values['code'])->exists(),
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        return [DB::transaction(function () use ($values, $ids, $by): TaxTreaty {
            $treaty = TaxTreaty::query()->create([
                'code' => $values['code'], 'title' => $values['title'], 'title_ar' => $values['title_ar'], 'created_by' => (int) $by->id,
            ]);
            $treaty->countries()->attach($ids);
            $this->audit->log('legal.treaty.opened', $treaty, [], ['jurisdiction_ids' => $ids], $by);

            return $treaty;
        }), []];
    }

    /**
     * Write a version down, or write it again while it is still a draft.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: TaxTreatyVersion|null, 1: list<string>}
     */
    public function draft(TaxTreaty $treaty, array $values, User $by, ?TaxTreatyVersion $draft = null): array
    {
        $problems = array_keys(array_filter([
            'it_has_left_draft' => $draft !== null && $draft->state !== CrossBorderVocabulary::TREATY_DRAFT,
            'that_version_is_already_on_record' => $treaty->versions()->where('version_label', $values['version_label'])
                ->when($draft !== null, static fn ($q) => $q->whereKeyNot($draft->id))->exists(),
            'relief_abroad_names_its_article' => (($values['relief_method'] ?? null) === null) !== (($values['relief_article'] ?? null) === null),
            ...array_fill_keys(CrossBorderRecords::problemsWithDates($values), true),
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        return [DB::transaction(function () use ($treaty, $values, $by, $draft): TaxTreatyVersion {
            $row = $draft ?? new TaxTreatyVersion(['tax_treaty_id' => (int) $treaty->id, 'state' => CrossBorderVocabulary::TREATY_DRAFT, 'drafted_by' => (int) $by->id]);
            $row->forceFill([
                'version_label' => $values['version_label'],
                'legal_source_version_id' => $values['legal_source_version_id'] ?? null,
                'effective_from' => $values['effective_from'],
                'effective_to' => $values['effective_to'] ?? null,
                'relief_method' => $values['relief_method'] ?? null,
                'relief_article' => $values['relief_article'] ?? null,
                'notes' => $values['notes'] ?? null,
            ])->save();

            $row->rates()->delete();

            foreach ($values['rates'] as $rate) {
                $row->rates()->create([
                    'payment_kind' => $rate['payment_kind'],
                    'article' => $rate['article'],
                    'rate_percent' => $rate['rate_percent'],
                    'minimum_shareholding_percent' => $rate['minimum_shareholding_percent'] ?? null,
                    'requires_beneficial_owner' => (bool) ($rate['requires_beneficial_owner'] ?? false),
                    'condition_note' => $rate['condition_note'] ?? null,
                ]);
            }

            $this->say($draft === null ? 'drafted' : 'redrafted', $row, $by);

            return $row->refresh();
        }), []];
    }

    /**
     * Say that it was compared with the official text. From here its rates cannot be changed.
     *
     * @return array{0: TaxTreatyVersion|null, 1: list<string>}
     */
    public function verify(TaxTreatyVersion $row, User $by): array
    {
        $problems = [...self::problemsWithSource($row), ...array_keys(array_filter([
            'it_has_left_draft' => $row->state !== CrossBorderVocabulary::TREATY_DRAFT,
            'it_states_no_rate' => $row->rates()->doesntExist(),
        ]))];

        if ($problems !== []) {
            return [null, $problems];
        }

        $row->forceFill([
            'state' => CrossBorderVocabulary::TREATY_VERIFIED, 'verified_by' => (int) $by->id, 'verified_at' => CarbonImmutable::now(),
        ])->save();
        $this->say('verified', $row, $by);

        return [$row, []];
    }

    /** @return array<string, mixed> what an approval is given on, down to each rate */
    public static function payload(TaxTreatyVersion $row): array
    {
        return [
            'operation' => ApprovalOperation::TREATY_ACTIVATE,
            'treaty_version_id' => (int) $row->id,
            'treaty' => $row->treaty->code,
            'version_label' => $row->version_label,
            'legal_source_version_id' => (int) $row->legal_source_version_id,
            'effective_from' => $row->effective_from->toDateString(),
            'effective_to' => $row->effective_to?->toDateString(),
            'relief' => [$row->relief_method, $row->relief_article],
            'rates' => $row->rates()->orderBy('id')->get()->map(static fn (TaxTreatyRate $rate): array => [
                $rate->payment_kind, $rate->article, $rate->rate_percent, $rate->minimum_shareholding_percent, $rate->requires_beneficial_owner,
            ])->all(),
        ];
    }

    /** @return array{0: Approval|null, 1: list<string>} */
    public function requestActivation(TaxTreatyVersion $row, User $by): array
    {
        $problems = self::problemsWithActivation($row);

        return $problems !== [] ? [null, $problems] : $this->approvals->request(
            ApprovalOperation::TREATY_ACTIVATE,
            $by,
            self::payload($row),
            subjectType: TaxTreatyVersion::class,
            subjectId: (int) $row->id,
            idempotencyKey: 'treaty:'.$row->id,
        );
    }

    /**
     * Put it in force. The version before it stops the day before and still answers for its time.
     *
     * @return array{0: TaxTreatyVersion|null, 1: list<string>}
     */
    public function activate(TaxTreatyVersion $row, int $approvalId, User $by): array
    {
        $problems = self::problemsWithActivation($row);

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($row, $approvalId, $by): array {
            [$approval, $refused] = $this->approvals->consume(ApprovalOperation::TREATY_ACTIVATE, $approvalId, $by, self::payload($row), 'treaty:'.$row->id);

            if (! $approval instanceof Approval) {
                return [null, $refused];
            }

            $lastDay = $row->effective_from->subDay()->toDateString();

            foreach ($this->inForceOf($row) as $before) {
                $before->forceFill([
                    'state' => CrossBorderVocabulary::TREATY_SUPERSEDED,
                    'effective_to' => $before->effective_to === null ? $lastDay : min($before->effective_to->toDateString(), $lastDay),
                ])->save();
            }

            $row->forceFill([
                'state' => CrossBorderVocabulary::TREATY_ACTIVE,
                'approval_id' => (int) $approval->id,
                'activated_by' => (int) $by->id,
                'activated_at' => CarbonImmutable::now(),
            ])->save();
            $this->say('activated', $row, $by, ['approval_id' => (int) $approval->id]);

            return [$row, []];
        });
    }

    /**
     * Take a version out of use because it was wrong. Answers already given keep naming it.
     *
     * @return array{0: TaxTreatyVersion|null, 1: list<string>}
     */
    public function withdraw(TaxTreatyVersion $row, string $because, User $by): array
    {
        if ($row->state === CrossBorderVocabulary::TREATY_WITHDRAWN) {
            return [null, ['it_was_already_withdrawn']];
        }

        $row->forceFill([
            'state' => CrossBorderVocabulary::TREATY_WITHDRAWN,
            'notes' => trim($because."\n".$row->notes),
        ])->save();
        $this->say('withdrawn', $row, $by);

        return [$row, []];
    }

    /**
     * Where one country stands with each of the others: what is recorded, and what may be relied on.
     *
     * About the research and not about the law. A pair with nothing on record has not been looked at.
     *
     * @return list<array{country: Jurisdiction, coverage: string, versions: list<TaxTreatyVersion>}>
     */
    public static function coverage(Jurisdiction $country, CarbonImmutable $on): array
    {
        $treaties = TaxTreaty::query()
            ->whereHas('countries', static fn ($q) => $q->whereKey($country->id))
            ->with(['countries', 'versions.rates', 'versions.treaty'])->orderBy('id')->get();

        return Jurisdiction::query()->where('level', 'country')->whereKeyNot($country->id)->orderBy('name')->get()
            ->map(static function (Jurisdiction $other) use ($treaties, $on): array {
                $between = $treaties->filter(static fn (TaxTreaty $treaty): bool => $treaty->countries->contains('id', $other->id));
                $versions = $between->flatMap->versions
                    ->where('state', '<>', CrossBorderVocabulary::TREATY_WITHDRAWN)->sortByDesc('effective_from')->values();
                $governing = $versions->filter(static fn (TaxTreatyVersion $row): bool => self::governs($row, $on))->values();

                return [
                    'country' => $other,
                    'coverage' => match (true) {
                        $governing->isNotEmpty() => self::IN_FORCE,
                        $between->isNotEmpty() => self::RECORDED,
                        default => self::NONE_ON_RECORD,
                    },
                    'versions' => ($governing->isNotEmpty() ? $governing : $versions)->all(),
                ];
            })->all();
    }

    private static function governs(TaxTreatyVersion $row, CarbonImmutable $on): bool
    {
        return in_array($row->state, CrossBorderVocabulary::TREATY_GOVERNS, true)
            && $row->effective_from->toDateString() <= $on->toDateString()
            && ($row->effective_to === null || $row->effective_to->toDateString() >= $on->toDateString());
    }

    /** @return list<string> */
    private static function problemsWithActivation(TaxTreatyVersion $row): array
    {
        return [...self::problemsWithSource($row), ...array_keys(array_filter([
            'it_has_not_been_checked_against_the_text' => $row->state !== CrossBorderVocabulary::TREATY_VERIFIED,
            'one_in_force_starts_on_or_after_it' => $row->state === CrossBorderVocabulary::TREATY_VERIFIED
                && TaxTreatyVersion::query()->where('tax_treaty_id', $row->tax_treaty_id)->where('state', CrossBorderVocabulary::TREATY_ACTIVE)
                    ->whereDate('effective_from', '>=', $row->effective_from->toDateString())->exists(),
        ]))];
    }

    /** @return list<string> */
    private static function problemsWithSource(TaxTreatyVersion $row): array
    {
        return $row->legal_source_version_id !== null && LegalSourceVersion::query()
            ->whereKey($row->legal_source_version_id)->whereIn('status', LegalSourceVersion::CITABLE)->exists()
                ? [] : ['it_cites_no_accepted_text'];
    }

    /** @return iterable<TaxTreatyVersion> */
    private function inForceOf(TaxTreatyVersion $row): iterable
    {
        return TaxTreatyVersion::query()->where('tax_treaty_id', $row->tax_treaty_id)
            ->where('state', CrossBorderVocabulary::TREATY_ACTIVE)->whereKeyNot($row->id)->lockForUpdate()->get();
    }

    /** @param  array<string, mixed>  $context */
    private function say(string $what, TaxTreatyVersion $row, User $by, array $context = []): void
    {
        $this->audit->log('legal.treaty_version.'.$what, $row, [], [
            'treaty_id' => (int) $row->tax_treaty_id, 'version_label' => $row->version_label, ...$context,
        ], $by);
    }
}
