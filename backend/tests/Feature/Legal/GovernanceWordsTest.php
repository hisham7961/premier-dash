<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\FactField;
use App\Domain\Legal\Governance\ActField;
use App\Domain\Legal\Governance\AuthorityRegister;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Governance\LifecyclePlan;
use App\Domain\Legal\Governance\Meeting;
use App\Domain\Legal\Profile\CapitalRegister;
use App\Domain\Legal\Profile\IdentityRegister;
use App\Domain\Legal\Work\WorkHolder;
use App\Http\Support\Refusal;
use App\Models\LegalBankOpening;
use App\Models\LegalGovernanceAct;
use App\Models\LegalLifecycleCase;
use App\Models\LegalLifecycleStage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Everything a decision's record can say is a phrase in both languages, and no key reaches a reader. */
final class GovernanceWordsTest extends TestCase
{
    #[Test]
    public function every_link_and_every_entry_in_a_companys_life_is_worded(): void
    {
        $codes = [];

        foreach (['ExpansionOutcomes', 'Successions'] as $class) {
            preg_match_all("/'([a-z][a-z_]+):(?:[a-z_]+)?'/", (string) file_get_contents(app_path('Domain/Legal/Governance/'.$class.'.php')), $found);
            $codes = [...$codes, ...$found[1]];
        }

        $this->assertGreaterThan(15, count(array_unique($codes)));
        preg_match_all("/event\(\s*'([a-z_]+[a-z])'/", (string) file_get_contents(app_path('Http/Support/EntityTimeline.php')), $entries);
        $entries = array_unique([
            ...$entries[1], 'registered_in_law', 'refused_in_law', 'work_finished', 'work_stopped', 'went_to_another', 'took_over_another',
            ...array_map(static fn (string $outcome): string => 'step_'.$outcome, LegalLifecycleStage::OUTCOMES),
            ...array_map(static fn (string $status): string => 'bank_'.$status, [LegalBankOpening::OPENED, LegalBankOpening::REFUSED, LegalBankOpening::WITHDRAWN]),
        ]);

        foreach (['en', 'ar'] as $locale) {
            $this->assertSame([], array_values(array_diff($codes, array_keys(trans('legal_governance.problems', [], $locale)))), 'no words in '.$locale);
            $this->assertEqualsCanonicalizing($entries, array_keys(trans('legal_governance.timeline', [], $locale)));
            $this->assertEqualsCanonicalizing(IdentityRegister::dated(), array_keys(trans('legal_entities.particulars', [], $locale)));
        }
    }

    #[Test]
    public function every_reason_a_step_or_a_request_to_a_bank_can_be_refused_for_has_its_sentence(): void
    {
        $codes = [];

        foreach (['LifecycleCases', 'LifecyclePlan', 'BankOpenings', 'Promotion'] as $class) {
            // A problem is written as its code, a colon and the field it is about.
            preg_match_all("/'([a-z][a-z_]+):[a-z_]+'/", (string) file_get_contents(app_path('Domain/Legal/Governance/'.$class.'.php')), $found);
            $codes = [...$codes, ...$found[1]];
        }

        // Who may be given a step is answered as a word on its own.
        preg_match_all("/= '(the_person_[a-z_]+)'/", (string) file_get_contents(app_path('Domain/Legal/Work/WorkHolder.php')), $people);
        // A step belongs to a company and to none of the ERP's, and it is no work on an official text.
        $codes = array_diff(
            array_unique([...$codes, ...$people[1], 'blocked_states_no_reason', 'nobody_has_approved_it', 'the_proof_has_no_paper']),
            [WorkHolder::NOT_THIS_COMPANY, WorkHolder::MAY_NOT_DECIDE, WorkHolder::MAY_NOT_COMPARE],
        );

        $this->assertGreaterThan(35, count($codes));

        foreach (['en', 'ar'] as $locale) {
            $words = trans('legal_lifecycle.problems', [], $locale);
            $this->assertSame([], array_values(array_diff($codes, array_keys($words))), 'no words in '.$locale);
        }

        foreach (LegalLifecycleCase::KINDS as $kind) {
            foreach (LifecyclePlan::stepsOf($kind) as $step) {
                foreach (['steps.'.$step, 'proof.'.LifecyclePlan::proofOf($kind, $step), 'cases.'.$kind] as $key) {
                    $this->assertNotSame('legal_lifecycle.'.$key, __('legal_lifecycle.'.$key, locale: 'en'), $key);
                    $this->assertNotSame(__('legal_lifecycle.'.$key, locale: 'en'), __('legal_lifecycle.'.$key, locale: 'ar'), $key);
                }
            }
        }
    }

    #[Test]
    public function every_reason_a_decision_can_be_refused_for_has_its_sentence(): void
    {
        $codes = [];

        foreach ([
            app_path('Domain/Legal/Governance/GovernanceRegistry.php'), app_path('Domain/Legal/Governance/GovernanceActKind.php'),
            app_path('Domain/Legal/Governance/ActReferences.php'), app_path('Domain/Legal/Profile/ShareTransfers.php'),
            app_path('Domain/Legal/Profile/RegisteredAmendments.php'), app_path('Domain/Approvals/ApprovalGate.php'),
        ] as $file) {
            $source = (string) file_get_contents($file);
            preg_match_all("/problems\[\] = '([a-z_]+)/", $source, $added);
            preg_match_all("/\[null, \['([a-z_]+)/", $source, $answered);
            preg_match_all("/(?:return|\?|:|=>) \['([a-z_]+)(?::[a-z_.]*)?'(?:\.[^\]]+)?\]/", $source, $given);
            $codes = [...$codes, ...$added[1], ...$answered[1], ...$given[1]];
        }

        // What a value can be wrong with, answered as a word on its own and put before the field.
        preg_match_all("/(?:=> |\? |: |return )'([a-z]+(?:_[a-z]+)+)'/", (string) file_get_contents(app_path('Domain/Legal/Governance/ActField.php')), $values);
        $codes = array_diff(
            array_unique([...$codes, ...$values[1]]),
            // Names of columns and tables that are written the same way.
            ['evidence_document_id', 'legal_documents', 'legal_entity_establishments', 'legal_entity_registrations'],
        );

        $this->assertGreaterThan(55, count($codes));

        // Asked of whoever words them for the reader: the gate's own refusals have their words with the gate.
        $said = Refusal::sentences(array_values($codes), 'legal_governance');
        $this->assertSame([], array_values(array_diff($codes, array_column($said, 'code'))), 'no words');

        foreach ($said as $one) {
            $this->assertMatchesRegularExpression('/^[A-Z][^_]+[.!]$/u', $one['en'], $one['code']);
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $one['ar'], $one['code']);
        }
    }

    #[Test]
    public function every_particular_choice_and_answer_has_its_name(): void
    {
        $asked = [];

        foreach (GovernanceActKind::catalogue() as $kind => [, $required, $optional]) {
            foreach ([...$required, ...$optional, ...GovernanceActKind::ON_ANY] as $field) {
                $asked[] = 'fields.'.$field;

                if (ActField::typeOf($kind, $field) === FactField::CHOICE) {
                    $this->assertNotEmpty(ActField::choicesFor($kind, $field));
                    $asked = [...$asked, ...array_map(static fn (string $one): string => 'choices.'.$one, ActField::choicesFor($kind, $field))];
                }
            }
        }

        foreach ([
            'amendable' => ActField::AMENDABLE,
            'authorities' => AuthorityRegister::STATES,
            'endings' => AuthorityRegister::ENDINGS,
            'quorum' => [Meeting::MET, Meeting::NOT_MET, Meeting::UNKNOWN],
            'notice' => [Meeting::MET, Meeting::NOT_MET, Meeting::UNKNOWN],
            'unanswered' => Meeting::REASONS,
            'capital' => CapitalRegister::MOVES,
            'stages' => ['draft', 'proposed', 'agreed', LegalGovernanceAct::RECORDED, LegalGovernanceAct::SUPERSEDED, LegalGovernanceAct::WITHDRAWN],
        ] as $group => $keys) {
            $asked = [...$asked, ...array_map(static fn (string $key): string => $group.'.'.$key, $keys)];
        }

        foreach (['en', 'ar'] as $locale) {
            $words = [];

            foreach (array_unique($asked) as $key) {
                $words[$key] = trans('legal_governance.'.$key, [], $locale);
            }

            $this->assertSame([], array_keys(array_filter($words, static fn (mixed $said, string $key): bool => ! is_string($said) || str_contains($said, $key), ARRAY_FILTER_USE_BOTH)), $locale);
        }

        // And nothing is named that no decision has, so that the two lists stay one list.
        $this->assertSame([], array_values(array_diff(
            array_map(static fn (string $field): string => 'fields.'.$field, array_keys(trans('legal_governance.fields', [], 'en'))),
            $asked,
        )));
    }

    /** The authority registers and this platform writes down. In Arabic that is two words. */
    #[Test]
    public function what_is_only_on_record_here_is_never_called_registered(): void
    {
        $this->assertStringNotContainsString('مسجَّل', trans('legal_governance.stages.recorded', [], 'ar'));
        $this->assertStringContainsString('مسجَّل', trans('legal_governance.effects.registered', [], 'ar'));

        foreach (['awaiting_registration', 'registration_not_settled', 'no_registration_expected'] as $waiting) {
            $this->assertStringNotContainsString('مسجَّل', trans('legal_governance.effects.'.$waiting, [], 'ar'));
            $this->assertStringContainsString('our own record', trans('legal_governance.effects.'.$waiting, [], 'en'));
        }
    }
}
