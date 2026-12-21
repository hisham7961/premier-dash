<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Models\LegalEntity;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceActRegistration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §18's capitalised sentence, held by the database rather than by a docblock.
 *
 * > "Local governance workflows and draft resolutions **do not legally incorporate, authorize,
 * > transfer ownership or dissolve a company.**"
 *
 * Every assertion here is run against real PostgreSQL, because every mechanism being tested is a
 * CHECK, a trigger or a missing column — none of them exists in PHP, and a test that mocked them
 * would be testing the mock. The questions are: can any write make this platform's record read as
 * though a legal act happened here, and is the history §18 asks to be preserved actually
 * unrewritable.
 */
final class GovernanceSpineTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $overrides */
    private function entity(array $overrides = []): LegalEntity
    {
        /** @var LegalEntity $entity */
        // `$overrides` first, for the reason spelled out in `actRow()`: `+` keeps the left operand.
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create($overrides + [
            'name' => 'Premier Holding',
            'kind' => LegalEntity::KIND_PLANNED,
            'status' => 'draft',
            'country_code' => 'AE',
        ]);

        return $entity;
    }

    // ------------------------------------------------------------------ the absent column

    /** @return iterable<string, array{string}> */
    public static function columnsThatWouldConflateTheRecordWithTheWorld(): iterable
    {
        // Each of these is the column a later reader turns into `effective === true`. The point of
        // the list is that the conflating write is a missing-column error and not a judgement call
        // somebody has to catch in review.
        foreach ([
            'registered_on', 'authority_id', 'authority_reference', 'certificate_number',
            'gazette_date', 'effective_from', 'takes_effect_from', 'in_force', 'status',
        ] as $column) {
            yield $column => [$column];
        }
    }

    #[Test]
    #[DataProvider('columnsThatWouldConflateTheRecordWithTheWorld')]
    public function the_act_has_no_column_that_could_say_the_world_moved(string $column): void
    {
        $columns = DB::table('information_schema.columns')
            ->where('table_name', 'legal_governance_acts')
            ->pluck('column_name')
            ->all();

        self::assertNotContains($column, $columns, sprintf(
            'legal_governance_acts.%s would let one UPDATE say an authority acted; the proof is a '
            .'separate table whose own constraints demand a date, a counterpart, a quoted reference '
            .'and an instrument kind',
            $column,
        ));
    }

    #[Test]
    public function the_states_a_record_can_be_in_contain_no_word_for_external_effect(): void
    {
        // Four words, every one of them about the record. Adding `effective`, `registered` or
        // `in_force` means altering a named CHECK in a migration, which a reviewer sees.
        //
        // The row is otherwise complete — a decider, a recorder — on purpose. The first version of
        // this test left both out, and `..._recorded_names_its_decider` refused every non-drafted
        // state before the vocabulary was ever consulted: it passed, and would have gone on passing
        // with `effective` in the list. A negative check found that.
        $entity = $this->entity();

        foreach (['effective', 'registered', 'completed', 'executed', 'in_force'] as $claim) {
            $this->expectsRefusal(
                fn () => DB::table('legal_governance_acts')->insert($this->actRow($entity->id, [
                    'record_state' => $claim,
                    'decided_by_body' => 'board',
                    'recorded_by' => $this->user()->id,
                    'minute_reference' => 'BM-2026-'.substr($claim, 0, 3),
                ])),
                $claim,
            );
        }

        // And the four that are the vocabulary go in, which is what makes the refusals above mean
        // the vocabulary and not the fixture.
        DB::table('legal_governance_acts')->insert($this->actRow($entity->id, [
            'record_state' => 'drafted',
            'minute_reference' => 'BM-2026-ok',
        ]));

        self::assertSame(1, DB::table('legal_governance_acts')->where('legal_entity_id', $entity->id)->count());
    }

    // ------------------------------------------------------------------ §18's own sentence

    #[Test]
    public function a_company_is_not_recorded_as_registered_because_somebody_patched_a_field(): void
    {
        // This is the hole. `LegalEntity::STATUSES` has no `registered` — it is a `kind` value — and
        // `LegalEntityDirectory::writable()` lists `kind`, so one PATCH carrying
        // `{"kind":"registered"}` was the whole of what it took for the platform's record to say a
        // company legally exists. `scopeRegistered()` is the denominator every compliance count
        // reads.
        $entity = $this->entity();

        $this->expectsRefusal(
            fn () => DB::table('legal_entities')->where('id', $entity->id)
                ->update(['kind' => LegalEntity::KIND_REGISTERED]),
            'kind moved with no act behind it',
        );

        // A *drafted* incorporation act does not satisfy it either: a draft resolution is the thing
        // §18 says does not incorporate anything.
        $act = $this->act($entity->id, 'incorporation', state: 'drafted');

        $this->expectsRefusal(
            fn () => DB::table('legal_entities')->where('id', $entity->id)
                ->update(['kind' => LegalEntity::KIND_REGISTERED]),
            'a draft act is still not an incorporation',
        );

        // Nor does a recorded act on its own. The resolution is the local half; the registrar is
        // the other one, and §18 asks for "proof of external registration".
        $this->record($act, $entity->id);

        $this->expectsRefusal(
            fn () => DB::table('legal_entities')->where('id', $entity->id)
                ->update(['kind' => LegalEntity::KIND_REGISTERED]),
            'a recorded resolution is not a registration',
        );

        // With the registration, it goes through — and only then.
        $this->registration($act, $entity->id);

        DB::table('legal_entities')->where('id', $entity->id)
            ->update(['kind' => LegalEntity::KIND_REGISTERED]);

        self::assertSame(
            LegalEntity::KIND_REGISTERED,
            DB::table('legal_entities')->where('id', $entity->id)->value('kind'),
        );
    }

    #[Test]
    public function a_withdrawn_proof_stops_holding_the_company_in_existence(): void
    {
        // The defect the design review found in its own first draft: an attestation's withdrawal
        // and the act's state were independent and neither read the other, so withdrawing one left
        // the other standing. Both are read, at the moment of the write.
        $entity = $this->entity();
        $act = $this->act($entity->id, 'incorporation');
        $this->record($act, $entity->id);
        $registration = $this->registration($act, $entity->id);

        DB::table('legal_governance_act_registrations')->where('id', $registration)->update([
            'withdrawn_at' => now(),
            'withdrawn_by' => $this->user()->id,
            'withdrawal_reason' => 'The certificate number was transcribed from the wrong filing.',
        ]);

        $this->expectsRefusal(
            fn () => DB::table('legal_entities')->where('id', $entity->id)
                ->update(['kind' => LegalEntity::KIND_REGISTERED]),
            'a withdrawn proof is not proof',
        );
    }

    #[Test]
    public function a_superseded_act_stops_holding_the_company_in_existence(): void
    {
        // The other half of the same defect: record an incorporation in error, supersede it, and the
        // superseded row went on satisfying the gate for ever.
        $entity = $this->entity();
        $act = $this->act($entity->id, 'incorporation');
        $this->record($act, $entity->id);
        $this->registration($act, $entity->id);

        $successor = $this->act($entity->id, 'incorporation', minute: 'BM-2026-02');
        $this->record($successor, $entity->id);

        DB::table('legal_governance_acts')->where('id', $act)->update([
            'record_state' => 'superseded',
            'superseded_by_act_id' => $successor,
            'settled_reason' => 'Re-recorded against the correct licence.',
            'settled_by' => $this->user()->id,
            'settled_at' => now(),
        ]);

        $this->expectsRefusal(
            fn () => DB::table('legal_entities')->where('id', $entity->id)
                ->update(['kind' => LegalEntity::KIND_REGISTERED]),
            'the superseded act no longer counts',
        );
    }

    #[Test]
    public function the_lifecycle_moves_only_where_an_act_says_this_move(): void
    {
        // R18.1's append-only attributed log, and it is this table rather than a second one: the log
        // *is* `kind = 'lifecycle_transition'` ordered by `decided_on`, so `status` stays the
        // materialised current value and §2's rule against a parallel system holds.
        $entity = $this->entity();

        $this->expectsRefusal(
            fn () => DB::table('legal_entities')->where('id', $entity->id)->update(['status' => 'active']),
            'status moved with nothing behind it',
        );

        // An act for a *different* move does not do: the particulars name this from and this to.
        $wrong = $this->act($entity->id, 'lifecycle_transition', particulars: [
            'from_status' => 'active',
            'to_status' => 'dormant',
        ]);
        $this->record($wrong, $entity->id);

        $this->expectsRefusal(
            fn () => DB::table('legal_entities')->where('id', $entity->id)->update(['status' => 'active']),
            'an act about another transition is not about this one',
        );

        $right = $this->act($entity->id, 'lifecycle_transition', minute: 'BM-2026-03', particulars: [
            'from_status' => 'draft',
            'to_status' => 'active',
        ]);
        $this->record($right, $entity->id);

        DB::table('legal_entities')->where('id', $entity->id)->update(['status' => 'active']);

        self::assertSame('active', DB::table('legal_entities')->where('id', $entity->id)->value('status'));
    }

    #[Test]
    public function a_dissolution_needs_the_registrar_and_not_only_the_board(): void
    {
        // A company is not dissolved because a board resolved to dissolve it. Every other lifecycle
        // move is the platform's own record of its own state; this one is a statement about whether
        // the company exists.
        $entity = $this->entity(['status' => 'liquidating']);

        $act = $this->act($entity->id, 'lifecycle_transition', particulars: [
            'from_status' => 'liquidating',
            'to_status' => 'dissolved',
        ]);
        $this->record($act, $entity->id);

        $this->expectsRefusal(
            fn () => DB::table('legal_entities')->where('id', $entity->id)->update(['status' => 'dissolved']),
            'a resolution to dissolve is not a dissolution',
        );

        $this->registration($act, $entity->id);

        // `legal_entities_dissolution_agrees` already pairs the status with the date, and has since
        // M1: dissolution is recorded, never represented by deleting a row. The trigger above is
        // the other half — the date says *when*, the act says *who decided and who registered it*.
        DB::table('legal_entities')->where('id', $entity->id)
            ->update(['status' => 'dissolved', 'dissolution_date' => '2026-12-04']);

        self::assertSame('dissolved', DB::table('legal_entities')->where('id', $entity->id)->value('status'));
    }

    #[Test]
    public function an_entity_is_not_born_dissolved(): void
    {
        // The `dissolution_date` is supplied, and that is the point: without it
        // `legal_entities_dissolution_agrees` refuses the row for a missing date and this test
        // passes without the trigger existing at all. A negative check found exactly that.
        $this->expectsRefusal(
            fn () => DB::table('legal_entities')->insert([
                'name' => 'A company with no history at all',
                'kind' => LegalEntity::KIND_PLANNED,
                'status' => 'dissolved',
                'dissolution_date' => '2026-12-04',
                'country_code' => 'AE',
                'created_at' => now(),
                'updated_at' => now(),
            ]),
            'born dissolved',
        );
    }

    // ------------------------------------------------------------------ the proof's own demands

    #[Test]
    public function saying_an_authority_registered_it_takes_four_facts_and_not_a_flag(): void
    {
        $entity = $this->entity();
        $act = $this->act($entity->id, 'incorporation');
        $this->record($act, $entity->id);
        $approval = $this->approval($entity->id, 'legal.governance_registration.attest', [
            'content_digest' => $this->digest,
            'legal_governance_act_id' => (string) $act,
        ]);

        // Each of these is a row that claims the world moved while leaving out one of the four.
        foreach ([
            'no date' => ['registered_on' => null, 'authority_reference' => 'CR-1', 'instrument_kind' => 'certificate'],
            'no reference' => ['registered_on' => '2026-12-04', 'authority_reference' => null, 'instrument_kind' => 'certificate'],
            'a blank reference' => ['registered_on' => '2026-12-04', 'authority_reference' => '   ', 'instrument_kind' => 'certificate'],
            'no instrument' => ['registered_on' => '2026-12-04', 'authority_reference' => 'CR-1', 'instrument_kind' => null],
        ] as $label => $missing) {
            $this->expectsRefusal(fn () => DB::table('legal_governance_act_registrations')->insert($missing + [
                'legal_governance_act_id' => $act,
                'legal_entity_id' => $entity->id,
                'external_party' => 'Department of Economic Development',
                'requirement' => 'required',
                'outcome' => 'registered',
                'filed_on' => '2026-12-02',
                'approval_id' => $approval,
                'recorded_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]), $label);
        }
    }

    #[Test]
    public function saying_no_registration_was_needed_names_its_ground(): void
    {
        // The slide §18 describes needs somebody to assert that no external act was required. This
        // makes the assertion impossible to make silently, and `unknown` is the default so a row
        // created and forgotten blocks rather than waves through.
        $entity = $this->entity();
        $act = $this->act($entity->id, 'shareholder_meeting');
        $this->record($act, $entity->id);
        $approval = $this->approval($entity->id, 'legal.governance_registration.attest', [
            'content_digest' => $this->digest,
            'legal_governance_act_id' => (string) $act,
        ]);

        $row = [
            'legal_governance_act_id' => $act,
            'legal_entity_id' => $entity->id,
            'requirement' => 'not_required',
            'outcome' => 'not_filed',
            'approval_id' => $approval,
            'recorded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $this->expectsRefusal(
            fn () => DB::table('legal_governance_act_registrations')->insert($row),
            'not_required with no ground',
        );

        DB::table('legal_governance_act_registrations')->insert(
            ['requirement_basis' => 'A partners\' meeting minute is not filed in this jurisdiction.'] + $row
        );

        self::assertSame(1, DB::table('legal_governance_act_registrations')->count());
    }

    #[Test]
    public function proof_of_a_draft_is_proof_of_nothing(): void
    {
        $entity = $this->entity();
        $act = $this->act($entity->id, 'incorporation', state: 'drafted');
        $approval = $this->approval($entity->id, 'legal.governance_registration.attest', [
            'content_digest' => $this->digest,
            'legal_governance_act_id' => (string) $act,
        ]);

        $this->expectsRefusal(fn () => DB::table('legal_governance_act_registrations')->insert([
            'legal_governance_act_id' => $act,
            'legal_entity_id' => $entity->id,
            'external_party' => 'Department of Economic Development',
            'requirement' => 'required',
            'outcome' => 'registered',
            'filed_on' => '2026-12-02',
            'registered_on' => '2026-12-04',
            'authority_reference' => 'CR-1',
            'instrument_kind' => 'certificate',
            'approval_id' => $approval,
            'recorded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]), 'a draft cannot have been registered');
    }

    // ------------------------------------------------------------------ the history is preserved

    #[Test]
    public function a_recorded_act_cannot_be_rewritten(): void
    {
        $entity = $this->entity();
        $act = $this->act($entity->id, 'share_transfer');
        $this->record($act, $entity->id);

        foreach ([
            'its text' => ['title' => 'Something else entirely'],
            'its particulars' => ['particulars' => json_encode(['rewritten' => true])],
            'its kind' => ['kind' => 'resolution_other'],
            'its date' => ['decided_on' => '2026-11-01'],
            'its approval' => ['approval_id' => null],
            'who entered it' => ['recorded_by' => null],
        ] as $label => $change) {
            $this->expectsRefusal(
                fn () => DB::table('legal_governance_acts')->where('id', $act)->update($change),
                $label,
            );
        }
    }

    #[Test]
    public function a_recorded_act_cannot_go_back_to_being_a_draft(): void
    {
        // Without this, `record_state` sits in the freeze's carve-out — settling is what a frozen
        // record is still allowed to do — and two updates return an act to draft and rewrite its
        // text. `Approval`'s own statuses are one-way for the same reason.
        $entity = $this->entity();
        $act = $this->act($entity->id, 'dividend_declaration');
        $this->record($act, $entity->id);

        $this->expectsRefusal(
            fn () => DB::table('legal_governance_acts')->where('id', $act)->update(['record_state' => 'drafted']),
            'recorded back to drafted',
        );
    }

    #[Test]
    public function a_recorded_act_is_withdrawn_or_superseded_and_never_deleted(): void
    {
        $entity = $this->entity();
        $act = $this->act($entity->id, 'officer_change');
        $this->record($act, $entity->id);

        $this->expectsRefusal(
            fn () => DB::table('legal_governance_acts')->where('id', $act)->delete(),
            'deleting a recorded act',
        );

        // A draft is freely deletable: it is being written, and nothing rests on it.
        $draft = $this->act($entity->id, 'officer_change', state: 'drafted', minute: 'BM-2026-09');
        DB::table('legal_governance_acts')->where('id', $draft)->delete();

        self::assertSame(0, DB::table('legal_governance_acts')->where('id', $draft)->count());
    }

    #[Test]
    public function deleting_the_entity_still_works_despite_every_freeze(): void
    {
        // The reason `pg_trigger_depth() = 0` guards each freeze and each delete refusal. A
        // referential `set null` runs as a real UPDATE and fires row triggers, so without the guard
        // the cascade aborts inside itself and leaves an entity nobody can ever delete — which is
        // the opposite of what a freeze is for, and worse than the thing it was guarding against.
        $entity = $this->entity();
        $act = $this->act($entity->id, 'incorporation');
        $this->record($act, $entity->id);
        $this->registration($act, $entity->id);

        DB::table('legal_entities')->where('id', $entity->id)->delete();

        self::assertSame(0, DB::table('legal_governance_acts')->where('legal_entity_id', $entity->id)->count());
        self::assertSame(
            0,
            DB::table('legal_governance_act_registrations')->where('legal_entity_id', $entity->id)->count(),
        );
    }

    #[Test]
    public function an_act_on_one_entity_can_never_name_another_entitys_act(): void
    {
        // Every reference is composite, through `(id, legal_entity_id)`. A single-column
        // `superseded_by_id` cannot say this.
        $first = $this->entity();
        $second = $this->entity(['name' => 'Premier Logistics']);

        $theirs = $this->act($second->id, 'resolution_other');

        $this->expectsRefusal(fn () => DB::table('legal_governance_acts')->insert(
            $this->actRow($first->id, ['supersedes_act_id' => $theirs, 'minute_reference' => 'BM-2026-77'])
        ), 'naming another entity\'s act');
    }

    #[Test]
    public function a_board_cannot_have_decided_something_tomorrow(): void
    {
        // A trigger and not a CHECK, because a CHECK must be IMMUTABLE and `current_date` is only
        // STABLE. There was no test for it until a negative check found the refusal could be made a
        // no-op with nothing going red.
        $entity = $this->entity();

        $this->expectsRefusal(
            fn () => DB::table('legal_governance_acts')->insert($this->actRow($entity->id, [
                'decided_on' => now()->addDay()->toDateString(),
                'minute_reference' => 'BM-2026-future',
            ])),
            'decided tomorrow',
        );

        // Today is fine. A board that met this morning is not a board that met in the future.
        DB::table('legal_governance_acts')->insert($this->actRow($entity->id, [
            'decided_on' => now()->toDateString(),
            'minute_reference' => 'BM-2026-today',
        ]));

        self::assertSame(1, DB::table('legal_governance_acts')->where('legal_entity_id', $entity->id)->count());
    }

    #[Test]
    public function removing_a_person_does_not_abort_on_a_frozen_act_they_recorded(): void
    {
        // What the depth guard on the freeze is actually for, demonstrated by a route that happens
        // without anybody deleting an entity: `recorded_by` detaches when a user row goes, which is
        // a real UPDATE against a frozen row and fires the freeze.
        //
        // The first version of this file claimed the guard was proven by the entity cascade, and a
        // negative check showed it was not — taking the guard off left that test green, because the
        // cascade's own order can remove the act before anything tries to null its columns. This
        // route has no such luck in it.
        $entity = $this->entity();

        // The approver first, so that `user()` — which takes the first row — is not the clerk. A
        // user who has *consumed* an approval cannot be deleted at all:
        // `approvals_consumption_follows_approval` refuses the `set null` the cascade would make,
        // which is that table holding its own line and worth knowing about separately.
        $this->user();

        $act = $this->act($entity->id, 'officer_change');

        // A clerk who entered it and approved nothing, so deleting them touches `recorded_by` and
        // nothing else. Routing it through the approver instead would run into
        // `approvals_consumption_follows_approval`, which is that table defending itself and not
        // what this test is about.
        $clerk = $this->clerk();
        $this->record($act, $entity->id, $clerk);

        self::assertSame(
            $clerk,
            (int) DB::table('legal_governance_acts')->where('id', $act)->value('recorded_by'),
        );

        DB::table('users')->where('id', $clerk)->delete();

        self::assertNull(
            DB::table('legal_governance_acts')->where('id', $act)->value('recorded_by'),
            'the reference detaches and the frozen act survives',
        );

        // And the act itself is otherwise untouched: detaching a person is not rewriting a record.
        self::assertSame(
            'recorded',
            DB::table('legal_governance_acts')->where('id', $act)->value('record_state'),
        );
    }

    /**
     * The same route, on the three columns the recorded-by fix did not reach.
     *
     * M5d found that `..._recorded_names_its_decider` demanded `recorded_by`, which made **any
     * person who had ever recorded an act undeletable**: the user cascade sets the column null, the
     * CHECK re-evaluates, and a CHECK has no `pg_trigger_depth()` escape to make an exception with.
     * That one was corrected to ask for the organ instead. Three columns with the same shape were
     * left behind, and they are the three M5e is about to start writing:
     *
     *  - `settled_by` on a withdrawn or superseded act;
     *  - `verified_by` on a registration whose provenance is `verified`;
     *  - `withdrawn_by` on a registration somebody took back.
     *
     * Each is `nullOnDelete`, so each turns a person into a row nobody can remove. The fix is the
     * same as M5d's: the **record** of what happened is what the constraint is for — a reason, a
     * moment — and the person is an attribution that detaches when the person goes.
     *
     * Three cases in one test on purpose: they are one defect with one remedy, and splitting them
     * would make the second and third read as separate discoveries.
     *
     * @param  'act'|'verified'|'withdrawn'  $column
     */
    #[Test]
    #[DataProvider('personColumns')]
    public function removing_a_person_does_not_abort_on_a_record_that_names_them(string $column): void
    {
        $entity = $this->entity();
        $this->user();

        $clerk = $this->clerk();
        $act = $this->act($entity->id, 'officer_change');
        $this->record($act, $entity->id);

        // A registration is immutable from birth — `..._is_frozen` refuses every update but the
        // withdrawal's own — so the verified one is *born* verified rather than updated into it.
        // Getting this wrong is how the first draft of this test met the freeze and read as though
        // the defect under test had been fixed.
        [$table, $id, $field] = match ($column) {
            'act' => ['legal_governance_acts', $act, 'settled_by'],
            'verified' => [
                'legal_governance_act_registrations',
                $this->registration($act, $entity->id, [
                    'provenance' => 'verified',
                    'verified_by' => $clerk,
                    'verified_at' => now(),
                ]),
                'verified_by',
            ],
            default => [
                'legal_governance_act_registrations',
                $this->registration($act, $entity->id),
                'withdrawn_by',
            ],
        };

        $write = match ($column) {
            'act' => [
                'record_state' => 'withdrawn',
                'settled_reason' => 'Minuted in error.',
                'settled_by' => $clerk,
                'settled_at' => now(),
            ],
            'verified' => [],
            default => [
                'withdrawn_at' => now(),
                'withdrawn_by' => $clerk,
                'withdrawal_reason' => 'The certificate number was mistyped.',
            ],
        };

        if ($write !== []) {
            DB::table($table)->where('id', $id)->update($write);
        }

        self::assertSame($clerk, (int) DB::table($table)->where('id', $id)->value($field));

        DB::table('users')->where('id', $clerk)->delete();

        self::assertNull(
            DB::table($table)->where('id', $id)->value($field),
            'the attribution detaches and the record survives, as it does for `recorded_by`',
        );

        // And what the constraint is actually for is still there: the record of what happened.
        $row = DB::table($table)->where('id', $id)->first();
        self::assertNotNull($row);

        match ($column) {
            'act' => self::assertSame('Minuted in error.', $row->settled_reason),
            'verified' => self::assertNotNull($row->verified_at),
            default => self::assertNotNull($row->withdrawn_at),
        };
    }

    /** @return array<string, array{0: string}> */
    public static function personColumns(): array
    {
        return [
            'an act they settled' => ['act'],
            'a proof they verified' => ['verified'],
            'a proof they withdrew' => ['withdrawn'],
        ];
    }

    // ------------------------------------------------------------------ reading it back

    #[Test]
    public function standing_means_recorded_and_not_replaced(): void
    {
        // The scope every gate and every count reads, and the same question the two triggers on
        // `legal_entities` ask in SQL. Written once in Eloquent so a reader asking "what is this
        // entity's position" and the database asking "may this status move" cannot disagree.
        $entity = $this->entity();

        $draft = $this->act($entity->id, 'resolution_other', minute: 'BM-2026-201');
        $recorded = $this->act($entity->id, 'resolution_other', minute: 'BM-2026-202');
        $this->record($recorded, $entity->id);
        $replaced = $this->act($entity->id, 'resolution_other', minute: 'BM-2026-203');
        $this->record($replaced, $entity->id);

        DB::table('legal_governance_acts')->where('id', $replaced)->update([
            'record_state' => 'superseded',
            'superseded_by_act_id' => $recorded,
            'settled_reason' => 'Re-minuted with the correct figure.',
            'settled_by' => $this->user()->id,
            'settled_at' => now(),
        ]);

        $standing = LegalGovernanceAct::query()->withoutLegalEntityScope()
            ->where('legal_entity_id', $entity->id)->standing()->pluck('id')->all();

        self::assertSame([$recorded], array_map('intval', $standing));
        self::assertNotContains($draft, $standing, 'a draft is being written, not a position');
        self::assertNotContains($replaced, $standing, 'a replaced act is not a position either');
    }

    #[Test]
    public function an_act_with_no_term_is_not_an_answer_to_who_held_authority_that_day(): void
    {
        // A mandate has a term; a decision does not. An act with no `operative_from` is a decision,
        // and reading it as running for ever would answer "who could sign on 1 March" with every
        // resolution the company ever passed.
        $entity = $this->entity();

        $mandate = $this->act($entity->id, 'signatory_authority', minute: 'BM-2026-301');
        DB::table('legal_governance_acts')->where('id', $mandate)
            ->update(['operative_from' => '2026-01-01', 'operative_to' => '2026-06-30']);

        $decision = $this->act($entity->id, 'resolution_other', minute: 'BM-2026-302');

        $onThatDay = LegalGovernanceAct::query()->withoutLegalEntityScope()
            ->where('legal_entity_id', $entity->id)->operativeOn('2026-03-01')->pluck('id')->all();

        self::assertSame([$mandate], array_map('intval', $onThatDay));
        self::assertNotContains($decision, $onThatDay);

        // And it has lapsed by the autumn.
        self::assertSame([], LegalGovernanceAct::query()->withoutLegalEntityScope()
            ->where('legal_entity_id', $entity->id)->operativeOn('2026-10-01')->pluck('id')->all());
    }

    #[Test]
    public function whether_an_authority_registered_it_is_asked_of_the_proof_and_not_of_a_column(): void
    {
        // The only method that looks both ways, which is the separation expressed in code: there is
        // no column here to read, so the question has to be asked of the other table.
        $entity = $this->entity();
        $act = $this->act($entity->id, 'incorporation');
        $this->record($act, $entity->id);

        /** @var LegalGovernanceAct $row */
        $row = LegalGovernanceAct::query()->withoutLegalEntityScope()->findOrFail($act);

        self::assertFalse($row->isRegistered(), 'a recorded resolution is not a registration');

        $registration = $this->registration($act, $entity->id);

        // Still false, and that is right rather than a defect: the proof is read through
        // `LegalEntityScope`, which fails closed when no entity context is resolved. A method that
        // crosses to another table crosses the scope with it, and *nothing* is the safe answer to
        // "what does this entity hold" asked by a caller standing nowhere.
        self::assertFalse(
            $row->fresh()?->isRegistered(),
            'with no resolved entity context the scope answers nothing, which is the safe answer',
        );

        $standing = fn (): bool => LegalGovernanceActRegistration::query()->withoutLegalEntityScope()
            ->where('legal_governance_act_id', $act)->standing()->exists();

        self::assertTrue($standing(), 'and the proof is there for a caller who may see it');

        DB::table('legal_governance_act_registrations')->where('id', $registration)->update([
            'withdrawn_at' => now(),
            'withdrawn_by' => $this->user()->id,
            'withdrawal_reason' => 'Transcribed from the wrong filing.',
        ]);

        self::assertFalse($standing(), 'a withdrawn proof is not proof');
    }

    /**
     * A proof can be retracted after its act has been superseded.
     *
     * `premier_act_registration_attests_a_recorded_act` fires `before insert OR update` and demands
     * that the act be `recorded`. The only UPDATE the proof's own freeze permits is a withdrawal —
     * so once a correction superseded the act, or the act was withdrawn, its proofs could never be
     * retracted at all. On an incorporation act that is the worst case available: the one row that
     * lets this platform's record say a company exists, un-retractable, because the decision behind
     * it was corrected.
     *
     * The insert still demands a recorded act. Nothing else sensible is possible: an authority
     * cannot have registered a decision this platform has not recorded. But an act superseded
     * afterwards says nothing about whether the registrar acted, and it certainly does not make a
     * mistranscribed certificate number true for ever.
     */
    #[Test]
    public function a_proof_of_a_superseded_act_can_still_be_withdrawn(): void
    {
        $entity = $this->entity();

        $act = $this->act($entity->id, 'incorporation');
        $this->record($act, $entity->id);
        $registration = $this->registration($act, $entity->id);

        // The correction: a second act, recorded, naming the first.
        $correction = $this->act($entity->id, 'incorporation', minute: 'BM-CORRECTION');
        DB::table('legal_governance_acts')->where('id', $correction)->update(['supersedes_act_id' => $act]);
        $this->record($correction, $entity->id);

        DB::table('legal_governance_acts')->where('id', $act)->update([
            'record_state' => 'superseded',
            'superseded_by_act_id' => $correction,
            'settled_reason' => 'The first minute named the wrong share class.',
            'settled_by' => $this->user()->id,
            'settled_at' => now(),
        ]);

        DB::table('legal_governance_act_registrations')->where('id', $registration)->update([
            'withdrawn_at' => now(),
            'withdrawn_by' => $this->user()->id,
            'withdrawal_reason' => 'The certificate number was transcribed from the wrong filing.',
        ]);

        self::assertNotNull(
            DB::table('legal_governance_act_registrations')->where('id', $registration)->value('withdrawn_at'),
            'a proof on a superseded act could not be retracted, which leaves a false record standing for ever',
        );
    }

    #[Test]
    public function a_fact_can_name_the_decision_that_caused_it_and_can_never_be_reattributed(): void
    {
        // §18 asks that ownership and decision history be preserved together; this is the join. And
        // a fact whose cause was reassigned is a rewritten ownership history, so the database
        // refuses it.
        $entity = $this->entity();
        $act = $this->act($entity->id, 'share_transfer');
        $this->record($act, $entity->id);

        $fact = DB::table('legal_entity_facts')->insertGetId([
            'legal_entity_id' => $entity->id,
            'fact_key' => 'shareholder',
            'value' => json_encode(['name' => 'A holder', 'percentage' => '40']),
            'provenance' => 'asserted',
            'effective_from' => '2026-12-04',
            'recorded_at' => now(),
            'caused_by_act_id' => $act,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $other = $this->act($entity->id, 'share_transfer', minute: 'BM-2026-401');
        $this->record($other, $entity->id);

        $this->expectsRefusal(
            fn () => DB::table('legal_entity_facts')->where('id', $fact)
                ->update(['caused_by_act_id' => $other]),
            'reattributing a fact to another decision',
        );

        // Unsetting it is the same rewrite and is refused the same way.
        $this->expectsRefusal(
            fn () => DB::table('legal_entity_facts')->where('id', $fact)
                ->update(['caused_by_act_id' => null]),
            'unsetting a fact\'s cause',
        );
    }

    // ------------------------------------------------------------------ the plumbing

    private string $digest = '';

    private function user(): object
    {
        /** @var object $user */
        $user = DB::table('users')->first()
            ?? DB::table('users')->find(
                DB::table('users')->insertGetId([
                    'name' => 'Curator',
                    'email' => 'curator@example.test',
                    'password' => bcrypt('x'),
                    'created_at' => now(),
                    'updated_at' => now(),
                ])
            );

        return $user;
    }

    /** @param array<string, mixed> $overrides */
    private function actRow(int $entityId, array $overrides = []): array
    {
        $particulars = $overrides['particulars'] ?? '{}';
        unset($overrides['particulars']);

        $this->digest = hash('sha256', (string) $particulars);

        // `$overrides` first: PHP's `+` keeps the LEFT operand on a collision, so writing the
        // defaults first would silently ignore every override and this file's refusal assertions
        // would pass by inserting the default row instead of the one they meant to.
        return $overrides + [
            'legal_entity_id' => $entityId,
            'kind' => 'resolution_other',
            'record_state' => 'drafted',
            'title' => 'A resolution of the board',
            'particulars' => $particulars,
            'content_digest' => $this->digest,
            'decision_mode' => 'meeting',
            'decided_on' => '2026-12-01',
            'decided_on_is_unknown' => false,
            'recorded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /** @param array<string, mixed> $particulars */
    private function act(
        int $entityId,
        string $kind,
        string $state = 'drafted',
        ?string $minute = null,
        array $particulars = [],
    ): int {
        $row = $this->actRow($entityId, [
            'kind' => $kind,
            'record_state' => 'drafted',
            'particulars' => json_encode($particulars === [] ? new \stdClass : $particulars),
            'minute_reference' => $minute ?? 'BM-2026-'.str_pad((string) random_int(1, 999), 3, '0', STR_PAD_LEFT),
        ]);

        $id = (int) DB::table('legal_governance_acts')->insertGetId($row);

        if ($state === 'recorded') {
            $this->record($id, $entityId);
        }

        return $id;
    }

    /** Move a drafted act to recorded, through the approval the trigger demands. */
    private function record(int $act, int $entityId, ?int $recordedBy = null): void
    {
        $row = DB::table('legal_governance_acts')->where('id', $act)->first();
        self::assertNotNull($row);

        $approval = $this->approval($entityId, 'legal.governance_act.record', [
            'content_digest' => $row->content_digest,
            'act_kind' => $row->kind,
        ]);

        DB::table('legal_governance_acts')->where('id', $act)->update([
            'record_state' => 'recorded',
            'decided_by_body' => 'board',
            'recorded_by' => $recordedBy ?? $this->user()->id,
            'approval_id' => $approval,
        ]);
    }

    /** A second person, for the one test that needs a recorder who is not the approver. */
    private function clerk(): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => 'A clerk',
            'email' => 'clerk-'.random_int(1000, 9999).'@example.test',
            'password' => bcrypt('x'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @param array<string, string> $payload */
    private function approval(int $entityId, string $operation, array $payload): int
    {
        return (int) DB::table('approvals')->insertGetId([
            'operation' => $operation,
            'scope_kind' => 'legal_entity',
            'legal_entity_id' => $entityId,
            'status' => 'approved',
            'payload' => json_encode($payload),
            'payload_digest' => hash('sha256', (string) json_encode($payload)),
            'requested_by' => $this->user()->id,
            'requested_at' => now(),
            'decided_by' => $this->user()->id,
            'decided_at' => now(),
            // `approvals_consumption_follows_approval` refuses a consumption with nobody behind it,
            // and rightly: "this was spent" with no spender is the claim the gate exists to stop.
            'consumed_at' => now(),
            'consumed_by' => $this->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides  `$overrides` first, for `actRow()`'s reason: `+`
     *                                           keeps the left operand, so defaults-first would
     *                                           silently ignore every one of them
     */
    private function registration(int $act, int $entityId, array $overrides = []): int
    {
        $row = DB::table('legal_governance_acts')->where('id', $act)->first();
        self::assertNotNull($row);

        $approval = $this->approval($entityId, 'legal.governance_registration.attest', [
            'content_digest' => $row->content_digest,
            'legal_governance_act_id' => (string) $act,
        ]);

        return (int) DB::table('legal_governance_act_registrations')->insertGetId($overrides + [
            'legal_governance_act_id' => $act,
            'legal_entity_id' => $entityId,
            'external_party' => 'Department of Economic Development',
            'requirement' => 'required',
            'outcome' => 'registered',
            'filed_on' => '2026-12-02',
            'registered_on' => '2026-12-04',
            'authority_reference' => 'CR-'.random_int(100000, 999999),
            'instrument_kind' => 'certificate',
            'approval_id' => $approval,
            'recorded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Assert the database refused a write, and leave the test's own transaction usable.
     *
     * The write goes inside a nested `DB::transaction()`, which Laravel implements as a SAVEPOINT.
     * Without it the first refusal aborts `RefreshDatabase`'s outer transaction and every later
     * statement comes back `25P02 current transaction is aborted` — so a test that asserts several
     * refusals would pass its first and then fail on plumbing rather than on the thing it checks.
     */
    private function expectsRefusal(callable $write, string $label): void
    {
        try {
            DB::transaction(static function () use ($write): void {
                $write();
            });

            self::fail('the database accepted a write it had to refuse: '.$label);
        } catch (QueryException $refused) {
            self::assertStringContainsString('SQLSTATE', $refused->getMessage(), $label);
        }
    }
}
