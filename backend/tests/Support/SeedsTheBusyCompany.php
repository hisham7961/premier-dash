<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\Partner;
use App\Models\ResearchBudget;
use App\Models\StrategyBrief;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionVersion;
use App\Models\StrategyGuardian;
use App\Models\StrategyIncident;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketEntry;
use App\Models\StrategyMarketGap;
use App\Models\StrategyOfficerRun;
use App\Models\StrategyOfficerStep;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOutcome;
use App\Models\StrategyParty;
use App\Models\StrategyPartyRole;
use App\Models\StrategyProfileVersion;
use App\Models\StrategyRemedy;
use App\Models\StrategyRival;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalOutlook;
use App\Models\User;

/** The company in which something stands in every part of the center, written down in {@see StrategyCasesOfABusyCompany}. */
trait SeedsTheBusyCompany
{
    private function seedTheBusyCompany(LegalEntity $company, int $books, User $by): void
    {
        $its = ['legal_entity_id' => $company->id];
        $this->whatTheBusyOneKnows($company, $by);
        $this->whoItsRivalsAre($its, $by);
        $this->whereItSells($its, $by);
        $this->whatItMayDo($its);
        $this->whatItsGuardiansFound($its);
        $this->whatItDecided($its, $by);
        $this->whatItWasTold($company, $by);
        $this->whatWorksForIt($its, $by);
        Partner::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->legalAccount->id, 'company_id' => $books, 'odoo_id' => 90_001, 'name' => StrategyCasesOfABusyCompany::CUSTOMER, 'is_customer' => true,
        ]);
    }

    private function whatTheBusyOneKnows(LegalEntity $company, User $by): void
    {
        $said = static fn (string $key, string $value, string $standing = Standing::OWNER_STATED): Statement => new Statement($key, $value, $standing);
        StrategyProfileVersion::make($company, [
            Section::ACTIVITIES => [$said('activity:soap', 'Invented soap')],
            Section::EXCLUSIONS => [$said('exclusion:glass', 'Nothing in glass bottles')],
            Section::LIMITS => [$said('limit:staff', 'Nine people at most')],
            Section::POSITIONING => [$said('position:share', 'A tenth of the invented market', Standing::ESTIMATED)],
            Section::ASSETS => [$said('machines:one', 'Three machines', Standing::CONFLICTING), $said('machines:other', 'Five machines', Standing::CONFLICTING)],
        ], $by);
    }

    /** @param array{legal_entity_id: int} $its */
    private function whoItsRivalsAre(array $its, User $by): void
    {
        $sure = self::fairlySure();
        $party = static function (string $name, string $state) use ($its, $by, $sure): StrategyParty {
            $one = StrategyParty::query()->create($its + ['name' => $name, 'state' => $state, 'found_by' => 'person', 'confidence' => $sure, 'decided_by' => $by->id, 'decided_at' => now()]);
            StrategyPartyRole::query()->create($its + ['strategy_party_id' => $one->id, 'role' => PartyRole::COMPETITOR, 'why' => []]);
            StrategyRival::query()->create($its + ['strategy_party_id' => $one->id]);

            return $one;
        };
        [$harbour, $lantern] = [$party('Invented Harbour', StrategyParty::CONFIRMED), $party('Invented Lantern', StrategyParty::CONFIRMED)];
        $party('Invented Stranger', StrategyParty::SUGGESTED);

        foreach ([
            [$harbour, 'price', 'price_down', 'material', 'A bar of soap went from 2 to 1.5', '2026-06-20'],
            [$lantern, 'marketing', 'campaign', 'notable', StrategyEvaluationCases::ORDER, '2026-06-22'],
        ] as $at => [$who, $dimension, $kind, $weight, $words, $day]) {
            StrategyRivalChange::query()->create($its + [
                'strategy_party_id' => $who->id, 'dimension' => $dimension, 'kind' => $kind, 'nature' => 'observed_change', 'weight' => $weight, 'is_news' => true, 'because' => [],
                'said' => self::inWords($words), 'seen_on' => $day, 'digest' => str_repeat((string) $at, 64),
            ]);
        }

        StrategyRivalOutlook::query()->create($its + [
            'strategy_party_id' => $harbour->id, 'kind' => 'hypothesis', 'subject' => 'shop', 'said' => self::inWords('It may open a shop in the south'), 'basis' => [], 'limits' => [], 'instead' => [],
            'confidence' => $sure, 'worked_on' => '2026-06-25', 'digest' => str_repeat('c', 64),
        ]);
    }

    /** @param array{legal_entity_id: int} $its */
    private function whereItSells(array $its, User $by): void
    {
        $sure = self::fairlySure();
        $market = static fn (string $name, string $state, string $mark): StrategyMarket => StrategyMarket::query()->create($its + ['kind' => 'niche', 'name' => $name, 'state' => $state, 'found_by' => 'person', 'identity' => str_repeat($mark, 64)]);
        $hotels = $market('Invented hotels', 'followed', 'a');
        $market('Invented schools', 'suggested', 'b');

        foreach ([['asked_for', 'Soap without perfume', 'صابون بلا عطر', 'confirmed'], ['service', 'Delivery at night', 'توصيل ليلي', 'suggested']] as $at => [$kind, $subject, $arabic, $state]) {
            StrategyMarketGap::query()->create($its + [
                'strategy_market_id' => $hotels->id, 'kind' => $kind, 'subject' => $subject, 'subject_ar' => $arabic, 'state' => $state, 'found_by' => 'person', 'confidence' => $sure,
                'identity' => str_repeat((string) $at, 64), 'first_seen_on' => '2026-06-01', 'last_seen_on' => '2026-06-21',
            ]);
        }

        StrategyMarketEntry::query()->create($its + ['strategy_market_id' => $hotels->id, 'name' => 'Soap for hotels', 'started_by' => $by->id]);
    }

    /** @param array{legal_entity_id: int} $its */
    private function whatItMayDo(array $its): void
    {
        foreach ([
            ['approved', 'Soap for hotels', 'صابون للفنادق', null, null], ['in_progress', 'Gift boxes', 'علب هدايا', 'Order the boxes', '2026-07-20'],
            ['rejected', 'A shop at the airport', 'متجر في المطار', null, null], ['discover', 'Refills in the shop', 'إعادة التعبئة في المتجر', null, null],
        ] as $at => [$stage, $name, $arabic, $next, $until]) {
            StrategyOpportunity::query()->create($its + [
                'key' => str_repeat((string) $at, 64), 'type' => 'market', 'scope' => 'market', 'stage' => $stage, 'titled' => ['en' => $name, 'ar' => $arabic], 'found_on' => '2026-05-01', 'last_seen_on' => '2026-06-15',
                'confidence' => ['level' => 'low', 'because' => []], 'next_step' => $next, 'next_step_on' => $until,
            ]);
        }
    }

    /** @param array{legal_entity_id: int} $its */
    private function whatItsGuardiansFound(array $its): void
    {
        $guardian = StrategyGuardian::query()->firstOrCreate($its + ['guardian' => 'revenue'], ['cadence' => 'daily', 'hour' => 7, 'look_back_days' => 28, 'horizon_days' => 90, 'rest_hours' => 6, 'quiet_days' => 14]);
        $sure = ['level' => 'low', 'reasons' => [], 'score' => null];

        foreach ([
            ['medium', 'open', 'Few boxes are left', 'بقي القليل من العلب', 'The boxes last for nine days', 'تكفي العلب تسعة أيام', '2026-06-27', []],
            ['high', 'taken', 'Returns of soap doubled', 'تضاعفت مرتجعات الصابون', '12 returns in a week, 6 in the week before', '12 مرتجعًا في أسبوع، و6 في الأسبوع السابق', '2026-06-28', []],
            ['critical', 'closed', 'The till stood still', 'توقف الصندوق', 'It ran again on the same day', 'عاد في اليوم نفسه', '2026-06-02', []],
            ['low', 'open', 'The bank took a higher fee', 'رفع البنك رسومه', 'A fee of 77 was taken', 'خُصم رسم قدره 77', '2026-06-26', [Permissions::STRATEGY_VIEW_FINANCE]],
        ] as $at => [$severity, $state, $title, $titleAr, $told, $toldAr, $day, $needs]) {
            $one = StrategyIncident::query()->create($its + [
                'guardian_id' => $guardian->id, 'guardian' => 'revenue', 'cause' => 'sales_fall', 'key' => str_repeat((string) $at, 64), 'state' => $state, 'severity' => $severity, 'first_severity' => $severity,
                'urgency' => 'soon', 'direction' => 'down', 'titled' => ['en' => $title, 'ar' => $titleAr], 'told' => ['en' => $told, 'ar' => $toldAr], 'confidence' => $sure, 'detectors' => ['revenue_shift'],
                'digest' => str_repeat('a', 64), 'on_day' => $day, 'opened_at' => now(), 'last_seen_at' => now(), 'last_changed_at' => now(), 'needs' => $needs,
            ]);

            if ($severity === 'high') {
                foreach ([[StrategyRemedy::APPROVED, 'Look at the packing', 'فحص التغليف'], [StrategyRemedy::OFFERED, 'Ask those who returned it', 'سؤال من أعادوه']] as $rank => [$stands, $way, $wayAr]) {
                    $words = ['en' => $way, 'ar' => $wayAr];
                    StrategyRemedy::query()->create($its + [
                        'incident_id' => $one->id, 'way' => 'way_'.$rank, 'rank' => $rank + 1, 'state' => $stands, 'weight' => StrategyRemedy::LIGHT, 'risk' => 'low', 'effort' => 'low', 'role' => 'owner',
                        'titled' => $words, 'told' => $words, 'expected' => $words, 'measure_days' => 30, 'digest' => str_repeat((string) $rank, 64), 'due_on' => '2026-07-05',
                    ]);
                }
            }
        }
    }

    /** @param array{legal_entity_id: int} $its */
    private function whatItDecided(array $its, User $by): void
    {
        foreach ([
            [StrategyDecision::APPROVED, 'Shall we sell to hotels?', [['key' => 'three', 'name' => 'Begin with three hotels'], ['key' => 'none', 'name' => 'Sell to none']], 'three', null],
            [StrategyDecision::AWAITING_APPROVAL, 'Shall we hire a salesman?', [['key' => 'hire', 'name' => 'Hire one']], 'hire', '2026-07-31'],
            [StrategyDecision::REJECTED, 'Shall we print in colour?', [['key' => 'print', 'name' => 'Print in colour']], 'print', null],
            [StrategyDecision::OUTCOME_MEASURED, 'Shall we raise the price?', [['key' => 'raise', 'name' => 'Raise it a little']], 'raise', null],
        ] as [$state, $question, $options, $chosen, $until]) {
            $one = StrategyDecision::query()->create($its + ['kind' => 'other', 'question' => $question, 'language' => 'en', 'state' => $state, 'asked_by' => $by->id, 'decide_by' => $until]);
            $version = StrategyDecisionVersion::query()->create($its + ['decision_id' => $one->id, 'version' => 1, 'question' => $question, 'options' => $options, 'chosen' => $chosen, 'writers' => [$by->id]]);

            if ($state === StrategyDecision::OUTCOME_MEASURED) {
                // Forty more sales were expected and ten came, which is thirty fewer.
                StrategyOutcome::query()->create($its + [
                    'decision_id' => $one->id, 'decision_version_id' => $version->id, 'measure' => [], 'days_from' => '2026-05-01', 'days_to' => '2026-05-31', 'after' => [], 'expected' => '40', 'variance' => '-30',
                    'outcome' => StrategyOutcome::WORSE,
                ]);
            }
        }
    }

    private function whatItWasTold(LegalEntity $company, User $by): void
    {
        $desk = app(EvidenceDesk::class);
        $statement = static fn (string $words, ?int $corrects = null): EvidenceDraft => new EvidenceDraft(EvidenceKind::STATEMENT, ['text' => $words, 'by' => (int) $by->id], Standing::OWNER_STATED, Said::fromKept(self::inWords($words)), supersedes: $corrects);
        $first = $desk->keep($company, $statement('Four hotels asked'));
        $desk->keep($company, $statement('Two hotels asked', (int) $first->id));

        foreach ([['daily', '2026-06-29', '2026-06-29', 'A calm day', 'low', []], ['weekly', '2026-06-22', '2026-06-28', 'Four hotels asked for soap', 'high', [(int) $first->id]]] as [$kind, $from, $to, $words, $severity, $evidence]) {
            $brief = StrategyBrief::query()->create([
                'legal_entity_id' => $company->id, 'kind' => $kind, 'slot' => $from.'_'.$to, 'edition' => 1, 'days_from' => $from, 'days_to' => $to, 'charts' => [],
                'sections' => [['section' => 'guard', 'title' => self::inWords('Guarding'), 'nothing_changed' => false, 'facts' => [
                    ['key' => str_repeat('b', 12), 'said' => self::inWords($words), 'severity' => $severity, 'on' => $to, 'figure' => null, 'link' => null, 'evidence_ids' => $evidence, 'needs' => []],
                ]]],
                'coverage' => ['asked' => 1, 'silent' => [], 'failed' => [], 'lines_failed' => false, 'sources' => [], 'profile_version' => null],
                'digest' => hash('sha256', $kind), 'because' => StrategyBrief::BY_SCHEDULE, 'made_at' => now(),
            ]);
            $evidence === [] || $desk->attach($brief, $first, EvidenceKind::SUPPORTS);
        }
    }

    /** @param array{legal_entity_id: int} $its */
    private function whatWorksForIt(array $its, User $by): void
    {
        ResearchBudget::query()->create($its + [
            'module' => ResearchModule::COMPETITORS, 'version' => 1, 'state' => ResearchBudget::IN_FORCE, 'currency' => 'USD', 'month_money' => '50', 'month_usd' => '50', 'rate_on' => '2026-06-01', 'paid_sources' => [], 'limits' => [],
            'when_used_up' => ResearchBudget::GO_ON_FREE, 'because' => 'Invented', 'asked_by' => $by->id, 'decided_by' => $by->id, 'decided_at' => now(), 'until' => '2026-12-31',
        ]);
        $run = StrategyOfficerRun::query()->create($its + ['on_day' => '2026-06-29', 'state' => 'ended', 'ended_at' => now()]);

        foreach ([['guard.look', 'done', null], ['office.briefs', 'failed', 'it_did_not_finish']] as [$part, $state, $why]) {
            StrategyOfficerStep::query()->create($its + ['run_id' => $run->id, 'part' => $part, 'slot' => 'invented', 'duty' => 'monitoring', 'queue' => 'strategy', 'state' => $state, 'why' => $why, 'due_on' => '2026-06-29', 'weight' => 1]);
        }
    }

    /** @return array<string, mixed> */
    private static function inWords(string $words): array
    {
        return Said::of('strategy_plans.in_words', ['words' => $words])->toKept();
    }

    /** @return array<string, mixed> */
    private static function fairlySure(): array
    {
        return Confidence::of(Confidence::LOW, Said::of('strategy_rivals.entered_by_a_person'))->toKept();
    }
}
