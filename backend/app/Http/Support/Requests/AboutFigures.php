<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Closing\ClosingApproval;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Simulation\LegalScenarioDefinition;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Domain\Legal\Simulation\ScenarioInput;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxEntryTies;
use App\Domain\Legal\Tax\TaxLiabilityEvents;
use App\Models\Approval;
use App\Models\CrossBorderDetermination;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalTaxCredit;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\LegalTaxPeriodResult;
use App\Models\LegalTaxProvision;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** What is asked about something that carries figures: a tax register, a close, a return, a price, a plan. */
final class AboutFigures implements SaysWhatIsAsked
{
    /** The registers of tax, by the name a request gives them. */
    private const REGISTERS = [
        'tax_provision' => LegalTaxProvision::class,
        'tax_credit' => LegalTaxCredit::class,
        'tax_period_result' => LegalTaxPeriodResult::class,
    ];

    public function say(Approval $request, array $asked, Said $said): void
    {
        match ((string) $request->operation) {
            ApprovalOperation::TAX_PROVISION_APPROVE => $this->tax('tax_provision', $asked, $said),
            ApprovalOperation::TAX_CREDIT_APPROVE => $this->tax('tax_credit', $asked, $said),
            ApprovalOperation::TAX_PERIOD_RESULT_APPROVE => $this->tax('tax_period_result', $asked, $said),
            ApprovalOperation::TAX_LEDGER_RELEASE => $this->takenOff($asked, $said),
            ApprovalOperation::TAX_LIABILITY_RESOLVE => $this->liability($asked, $said),
            ApprovalOperation::OWN_BOOKS_RECORD => $this->booked($asked, $said),
            ApprovalOperation::OWN_BOOKS_COMPLETE => $this->complete($asked, $said),
            ApprovalOperation::CLOSING_REVIEW, ApprovalOperation::CLOSING_APPROVE => $this->close($asked, $said),
            ApprovalOperation::CLOSING_REOPEN => $this->openedAgain($asked, $said),
            ApprovalOperation::CLOSING_EXCEPTION => $this->missingFromAClose($asked, $said),
            ApprovalOperation::CLOSING_COUNTERSIGN => $this->besideTheFirst($request, $asked, $said),
            ApprovalOperation::TRANSFER_PRICING_APPROVE => $this->pricing($asked, $said),
            ApprovalOperation::ESTABLISHMENT_CONCLUDE, ApprovalOperation::TAX_STANDING_CONCLUDE => $this->conclusion($asked, $said),
            ApprovalOperation::PLANNING_SCENARIO_APPROVE => $this->plan($asked, $said),
            ApprovalOperation::FILING_REVIEW, ApprovalOperation::FILING_APPROVE => $this->filing($asked, $said),
            ApprovalOperation::FILING_SUBMIT_EXTERNAL => $this->submission($asked, $said),
        };
    }

    /** @param array<string, mixed> $asked */
    private function tax(string $register, array $asked, Said $said): void
    {
        $class = self::REGISTERS[$register];
        $figure = $class::figureColumn();
        $before = ($asked['supersedes_id'] ?? null) === null ? null : $class::query()->find($asked['supersedes_id']);

        $said->among('tax', RuleCitation::taxes(), $asked['tax_type'] ?? null)
            ->words('place', AboutTheLaw::named(Jurisdiction::query()->find($asked['jurisdiction_id'] ?? null)))
            ->days('period', $asked['period_from'] ?? null, $asked['period_to'] ?? null)
            ->money($figure === 'result' ? 'result' : 'amount', $asked[$figure] ?? null, $asked['currency_code'] ?? null)
            ->code('may_be_taken', 'eligibility', $asked['eligibility'] ?? null)
            ->words('taxed_in', AboutTheLaw::named(isset($asked['taxed_in_id']) ? Jurisdiction::query()->find($asked['taxed_in_id']) : null))
            ->code('taxed_on', 'taxed_on', $asked['taxed_on'] ?? null)
            ->money('taken_from', $asked['income_amount'] ?? null, $asked['currency_code'] ?? null)
            ->record('paper', 'document', $asked['document_id'] ?? null)
            ->money('replaces', $before === null ? null : (string) $before->figure(), $before?->currency_code);
    }

    /** @param array<string, mixed> $asked */
    private function takenOff(array $asked, Said $said): void
    {
        $register = (string) ($asked['register'] ?? '');

        if (isset(self::REGISTERS[$register])) {
            $this->tax($register, $asked, $said);
        }

        $said->code('register', 'register', $register)->typed('why', $asked['reason'] ?? null);
    }

    /**
     * What happened to a tax that is owed, and what the paper behind it is.
     *
     * @param  array<string, mixed>  $asked
     */
    private function liability(array $asked, Said $said): void
    {
        [$en, $ar] = LegalTaxLiabilityEvent::describe((string) ($asked['kind'] ?? ''));
        $takesBack = ($asked['act'] ?? null) === TaxLiabilityEvents::TAKE_BACK;
        $isATie = ($asked['act'] ?? null) === TaxEntryTies::ACT;
        // By the name it has on the register, which is where the reader looks it up.
        $tax = (string) ($asked['tax_type'] ?? '');

        $said->words('kind', $isATie ? Said::both('tax_is_an_entry') : ['en' => $en, 'ar' => $ar])
            ->words('what_is_done', Said::both(match (true) {
                $isATie => 'tax_counted_from_its_entry',
                $takesBack => 'liability_event_taken_back',
                default => 'liability_event_counted',
            }))
            ->words('tax', TaxDomain::valid($tax) ? ['en' => TaxDomain::label($tax), 'ar' => TaxDomain::labelAr($tax)] : null)
            ->words('place', AboutTheLaw::named(Jurisdiction::query()->find($asked['jurisdiction_id'] ?? null)))
            ->days('period', $asked['period_from'] ?? null, $asked['period_to'] ?? null)
            ->money('amount', $asked['amount'] ?? null, $asked['currency'] ?? null)
            ->day('happened_on', $asked['happened_on'] ?? null)
            ->day('due_on', $asked['due_on'] ?? null)
            ->typed('reference', $asked['reference'] ?? null)
            ->record('paper', 'document', $asked['document_id'] ?? null)
            ->record('letter', 'letter', $asked['correspondence_id'] ?? null)
            ->typed('why', $asked['reason'] ?? null);
    }

    /**
     * An entry, a file or a quiet month on its way into books kept by hand. What it holds is read in the
     * books themselves: a request is read by many who may not open them.
     *
     * @param  array<string, mixed>  $asked
     */
    private function booked(array $asked, Said $said): void
    {
        $said->from('kind', 'legal_books.kinds', $asked['kind'] ?? null)
            ->days('period', $asked['covers_from'] ?? null, $asked['covers_to'] ?? null)
            ->count('lines', ($asked['lines'] ?? 0) ?: null);
    }

    /**
     * That the books of a month are complete, with what is taken on by saying so.
     *
     * @param  array<string, mixed>  $asked
     */
    private function complete(array $asked, Said $said): void
    {
        $said->days('period', $asked['month_from'] ?? null, $asked['month_to'] ?? null)
            ->items('taken_on', array_map(
                static fn (int|string $reason): array => Said::listed('legal_books.completeness.reasons', (string) $reason),
                array_keys((array) ($asked['taken_on'] ?? [])),
            ))
            ->count('accepted_as_missing', ($asked['gaps'] ?? 0) ?: null);
    }

    /** @param array<string, mixed> $asked */
    private function close(array $asked, Said $said): void
    {
        $scope = ClosingScope::describe((string) ($asked['scope'] ?? ''));
        $items = $asked['blocking_checklist_items'] ?? null;
        $done = $asked['blocking_checklist_items_complete'] ?? null;

        $said->words('about', $scope === null ? null : ['en' => $scope[0], 'ar' => $scope[1]])
            ->days('period', $asked['period_start'] ?? null, $asked['period_end'] ?? null)
            ->code('standing', 'closing_state', $asked['readiness_state'] ?? null)
            ->count('left_undone', is_numeric($items) && is_numeric($done) ? max(0, (int) $items - (int) $done) : null)
            ->count('missing_data', $asked['missing_data_entries_open'] ?? null)
            ->count('checks_run', $asked['reconciliation_checks_run'] ?? null)
            ->count('explained', $asked['findings_explained'] ?? null)
            ->count('held_by', $asked['reasons_holding_the_close'] ?? null)
            // Said where there is something to say: most closes accept nothing and take one name.
            ->count('accepted_as_missing', ($asked['accepted_as_missing'] ?? 0) ?: null)
            ->count('approvers', ($asked['approvers'] ?? 1) > 1 ? $asked['approvers'] : null);
    }

    /** @param array<string, mixed> $asked */
    private function openedAgain(array $asked, Said $said): void
    {
        $scope = ClosingScope::describe((string) ($asked['scope'] ?? ''));

        $said->words('about', $scope === null ? null : ['en' => $scope[0], 'ar' => $scope[1]])
            ->days('period', $asked['period_start'] ?? null, $asked['period_end'] ?? null)
            ->typed('version', $asked['version'] ?? null)
            ->day('approved_on', self::dayOf($asked['approved_at'] ?? null))
            ->typed('why', $asked['because'] ?? null)
            ->count('approvers', $asked['approvers'] ?? null);
    }

    /** @param array<string, mixed> $asked */
    private function missingFromAClose(array $asked, Said $said): void
    {
        $said->words('what_is_missing', ['en' => (string) ($asked['missing'] ?? ''), 'ar' => (string) ($asked['missing_ar'] ?? '')])
            ->days('period', $asked['period_start'] ?? null, $asked['period_end'] ?? null)
            ->typed('why', $asked['because'] ?? null)
            ->day('until', $asked['until'] ?? null)
            ->count('approvers', $asked['approvers'] ?? null);
    }

    /**
     * The second of two names is put to what the first was put to, so it reads as that did, with
     * whose name is there already.
     *
     * @param  array<string, mixed>  $asked
     */
    private function besideTheFirst(Approval $request, array $asked, Said $said): void
    {
        [$decision, $decisionAr] = ClosingApproval::named(ClosingApproval::subjectOf($request));
        $said->words('decision', ['en' => $decision, 'ar' => $decisionAr]);

        match (ClosingApproval::subjectOf($request)) {
            ClosingApproval::REOPEN => $this->openedAgain($asked, $said),
            ClosingApproval::EXCEPTION => $this->missingFromAClose($asked, $said),
            default => $this->close($asked, $said),
        };

        $said->typed('signed_first_by', ClosingApproval::firstOf($request)?->loadMissing('decider')->decider?->name)
            ->day('signed_first_on', self::dayOf($asked['signed_first_at'] ?? null));
    }

    /** The day here of a moment that is kept in universal time. */
    private static function dayOf(mixed $moment): ?string
    {
        return is_string($moment) && $moment !== '' ? BusinessTime::dayOf(CarbonImmutable::parse($moment)) : null;
    }

    /** @param array<string, mixed> $asked */
    private function pricing(array $asked, Said $said): void
    {
        [$from, $to] = array_pad(array_values((array) ($asked['period'] ?? [])), 2, null);
        [$unit, $low, $high] = array_pad(array_values((array) ($asked['range'] ?? [])), 3, null);
        $in = static fn (mixed $figure): ?array => $figure === null ? null : ($unit === null || $unit === ''
            ? ['en' => AboutTheLaw::plain($figure), 'ar' => AboutTheLaw::plain($figure)]
            : ($unit === 'percent'
                ? Said::both('per_cent', ['figure' => AboutTheLaw::plain($figure)])
                : Said::both('in_unit', ['figure' => AboutTheLaw::plain($figure), 'unit' => (string) $unit])));

        $said->from('priced', 'legal_cross_border.workpaper.categories', $asked['category'] ?? null)
            ->record('about', 'transfer_pricing', $asked['workpaper_id'] ?? null)
            ->days('period', $from, $to)
            ->from('method', 'legal_cross_border.workpaper.methods', $asked['method'] ?? null)
            ->from('tested', 'legal_cross_border.workpaper.tested', $asked['tested_party'] ?? null)
            ->words('range', $low === null || $high === null ? null : Said::both('range_of', ['low' => $in($low), 'high' => $in($high)]))
            ->words('tested_result', $in($asked['tested_result'] ?? null))
            ->count('transactions', $asked['transactions'] ?? null)
            ->items('rests_on', AboutTheLaw::rules((array) ($asked['rule_version_ids'] ?? [])))
            ->typed('conclusion', $asked['conclusion'] ?? null)
            ->typed('version', $asked['version'] ?? null);
    }

    /** @param array<string, mixed> $asked */
    private function conclusion(array $asked, Said $said): void
    {
        $question = (string) ($asked['question'] ?? '');
        $answer = CrossBorderDetermination::query()->with('jurisdiction')->find($asked['determination_id'] ?? null);

        $said->from('question', 'legal_rules.cross_border_question', $question)
            ->words('place', AboutTheLaw::named($answer?->jurisdiction))
            ->code('conclusion', $question === 'permanent_establishment' ? 'establishment' : $question, $asked['conclusion'] ?? null)
            ->typed('why', $asked['why'] ?? null);
    }

    /** @param array<string, mixed> $asked */
    private function plan(array $asked, Said $said): void
    {
        $supposed = (array) ($asked['legal_definition'] ?? []);
        $type = (string) ($asked['scenario_type'] ?? '');
        $places = Jurisdiction::query()->whereKey((array) ($supposed['jurisdiction_ids'] ?? []))->orderBy('id')->get()->keyBy('id');
        $names = ScenarioInput::labels();
        $lines = [];

        foreach (LegalScenarioDefinition::FIELDS[$type] ?? [] as $key => [$kind]) {
            if (($shown = self::supposed($kind, $supposed[$key] ?? null, (string) ($supposed['currency'] ?? ''), $places, $said)) !== null) {
                $lines[] = ['en' => $names[$key]['en'].': '.$shown['en'], 'ar' => $names[$key]['ar'].': '.$shown['ar']];
            }
        }

        $said->record('scenario', 'scenario', $asked['scenario_id'] ?? null)
            ->among('kind', LegalScenarioType::catalogue(), $type)
            ->items('place', $places->map(static fn (Jurisdiction $one): array => (array) AboutTheLaw::named($one))->values()->all())
            ->day('as_of', $supposed['as_of'] ?? null)
            ->items('supposes', $lines);
    }

    /**
     * One thing a scenario supposes, as a person would say it.
     *
     * @param  Collection<int, Jurisdiction>  $places
     * @return array{en: string, ar: string}|null
     */
    private static function supposed(string $kind, mixed $value, string $currency, Collection $places, Said $said): ?array
    {
        if ($value === null || $value === '' || $value === [] || $kind === ScenarioInput::CURRENCY) {
            return null;
        }

        $money = static fn (mixed $amount): array => Said::both('in_unit', ['figure' => AboutTheLaw::plain($amount), 'unit' => $currency]);

        return match ($kind) {
            ScenarioInput::BOOLEAN => Said::both($value === true ? 'yes' : 'no'),
            ScenarioInput::DECIMAL => $money($value),
            ScenarioInput::PERCENT => Said::both('per_cent', ['figure' => AboutTheLaw::plain($value)]),
            ScenarioInput::ENTITY => $said->named('entity', [$value])[0] ?? null,
            ScenarioInput::PRODUCT_KIND => Said::listed('legal_requests.word.product_kind', (string) $value),
            ScenarioInput::BANDS => self::joined(array_map(static fn (mixed $band): array => Said::both('paid_a_year', [
                'people' => Said::both('people', [], (int) (((array) $band)['headcount'] ?? 0)),
                'amount' => $money(((array) $band)['annual_salary'] ?? null),
            ]), array_values((array) $value))),
            ScenarioInput::AMOUNTS => self::joined(array_map(static fn (mixed $amount, int|string $place): array => Said::both('in_a_place', [
                'place' => AboutTheLaw::named($places->get((int) $place)) ?? Said::both('numbered', ['number' => (string) $place]),
                'amount' => $money($amount),
            ]), (array) $value, array_keys((array) $value))),
            ScenarioInput::CODES => self::joined(array_map(static fn (mixed $one): array => ['en' => (string) $one, 'ar' => (string) $one], (array) $value)),
            default => ['en' => (string) $value, 'ar' => (string) $value],
        };
    }

    /**
     * @param  list<array{en: string, ar: string}>  $parts
     * @return array{en: string, ar: string}
     */
    private static function joined(array $parts): array
    {
        return ['en' => implode(', ', array_column($parts, 'en')), 'ar' => implode('، ', array_column($parts, 'ar'))];
    }

    /** @param array<string, mixed> $asked */
    private function filing(array $asked, Said $said): void
    {
        $said->record('filing', 'filing', $asked['filing_id'] ?? null)
            ->words('authority', AboutTheLaw::named(LegalAuthority::query()->find($asked['authority_id'] ?? null)))
            ->days('period', $asked['period_from'] ?? null, $asked['period_to'] ?? null)
            ->typed('form', $asked['form'] ?? null)
            ->typed('version', $asked['version'] ?? null)
            ->typed('format', isset($asked['format']) ? strtoupper((string) $asked['format']) : null);
    }

    /** @param array<string, mixed> $asked */
    private function submission(array $asked, Said $said): void
    {
        $this->filing($asked, $said);

        $said->typed('sent_through', $asked['connector'] ?? null)
            ->code('environment', 'environment', $asked['environment'] ?? null)
            ->typed('address', $asked['address'] ?? null)
            ->day('sent_unanswered', $asked['sent_without_an_answer_on'] ?? null);
    }
}
