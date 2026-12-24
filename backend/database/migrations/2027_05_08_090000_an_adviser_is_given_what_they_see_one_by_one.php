<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What each adviser was given to see: one line for one record, one room or one whole page.
 *
 * An engagement goes on naming which kinds may be given. What was put to an adviser and is still
 * open, and the papers that were handed to them, become lines of this table on the terms of their
 * engagement. Nothing else is opened by itself: whoever manages the engagement finds one piece of
 * work that asks what the adviser is to see.
 */
return new class extends Migration
{
    private const KINDS = [
        'obligation', 'filing', 'document', 'letter', 'data_room', 'case', 'risk', 'registration', 'report', 'rule_version', 'register',
    ];

    private const ORIGINS = ['given', 'asked_about', 'handed_over'];

    private const ENGAGEMENT = 'App\\Models\\UserLegalEntityAccess';

    private const TITLE = ['ar' => 'حدِّد ما يطّلع عليه المستشار: ', 'en' => 'Say what this adviser is to see: '];

    public function up(): void
    {
        Schema::create('adviser_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('engagement_id')->constrained('user_legal_entity_access')->restrictOnDelete();
            $table->string('subject_kind', 24);
            $table->unsignedBigInteger('subject_id')->nullable();
            // A page about the whole entity has a name in place of a number.
            $table->string('register_key', 64)->nullable();
            $table->string('origin', 16);
            $table->string('purpose', 500);
            $table->boolean('may_take_copy')->default(false);
            $table->timestamp('starts_at');
            $table->timestamp('expires_at');
            // Nobody where the platform carried it over.
            $table->foreignId('given_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('carried_from_id')->nullable()->constrained('adviser_assignments')->nullOnDelete();
            $table->foreignId('data_room_link_id')->nullable()->constrained('legal_data_room_links')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoked_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['engagement_id', 'subject_kind', 'subject_id']);
            $table->index(['legal_entity_id', 'id']);
        });

        foreach ([
            'kind_known' => 'check (subject_kind in ('.self::listed(self::KINDS).'))',
            'origin_known' => 'check (origin in ('.self::listed(self::ORIGINS).'))',
            'one_record_or_one_page' => "check ((subject_kind = 'register') = (register_key is not null) and (register_key is null) = (subject_id is not null))",
            'says_what_for' => "check (btrim(purpose) <> '')",
            'ends_after_it_begins' => 'check (expires_at > starts_at)',
        ] as $name => $rule) {
            DB::statement("alter table adviser_assignments add constraint adviser_assignments_{$name} {$rule}");
        }

        DB::statement(<<<'SQL'
            create unique index adviser_assignments_one_that_stands on adviser_assignments
            (engagement_id, subject_kind, coalesce(subject_id, 0), coalesce(register_key, '')) where revoked_at is null
        SQL);

        $this->carryOver();
        $this->askWhoManagesThem();
    }

    public function down(): void
    {
        DB::table('tasks')->where('subject_type', self::ENGAGEMENT)->where('kind', 'general')->where('origin', 'schedule')->delete();
        Schema::dropIfExists('adviser_assignments');
    }

    /** What waits for a verdict, and the papers given in answer, of the engagements that are not over. */
    private function carryOver(): void
    {
        DB::statement(<<<'SQL'
            insert into adviser_assignments
                (legal_entity_id, engagement_id, subject_kind, subject_id, origin, purpose, may_take_copy, starts_at, expires_at, given_by, created_at, updated_at)
            select distinct on (e.id, given.kind, given.id)
                e.legal_entity_id, e.id, given.kind, given.id, given.origin,
                left(coalesce(nullif(btrim(e.purpose), ''), 'As engaged'), 500), given.is_a_file and e.may_take_copies,
                coalesce(e.starts_at, e.created_at, (now() at time zone 'utc')), coalesce(e.expires_at, (now() at time zone 'utc') + interval '1 year'),
                given.by_whom, (now() at time zone 'utc'), (now() at time zone 'utc')
            from user_legal_entity_access e
            join (
                select r.engagement_id, r.subject_kind as kind, r.subject_id as id, 'asked_about' as origin, r.subject_kind = 'report' as is_a_file, r.asked_by as by_whom
                from legal_advice_reviews r where r.state = 'open'
                union all
                select standing.id, 'document', q.answer_document_id, 'handed_over', true, q.answered_by
                from legal_advice_requests q
                join user_legal_entity_access standing on standing.user_id = q.asked_by and standing.legal_entity_id = q.legal_entity_id
                where q.answer_document_id is not null
            ) given on given.engagement_id = e.id
            where e.kind = 'advisor' and e.discipline is not null and e.revoked_at is null
              and (e.expires_at is null or e.expires_at > (now() at time zone 'utc'))
            order by e.id, given.kind, given.id
        SQL);
    }

    /** One piece of work for each engagement that goes on, on the list of whoever gave it or of an owner. */
    private function askWhoManagesThem(): void
    {
        $owner = DB::table('users')->where('is_owner', true)->where('is_active', true)->whereNull('deleted_at')->orderBy('id')->first(['id', 'locale']);

        $engagements = DB::table('user_legal_entity_access as e')
            ->join('users as adviser', 'adviser.id', '=', 'e.user_id')
            ->leftJoin('users as giver', static fn ($join) => $join->on('giver.id', '=', 'e.granted_by')->where('giver.is_active', true)->whereNull('giver.deleted_at'))
            ->where('e.kind', 'advisor')->whereNotNull('e.discipline')->whereNull('e.revoked_at')
            ->where(static fn ($end) => $end->whereNull('e.expires_at')->orWhere('e.expires_at', '>', now()))
            ->orderBy('e.id')
            ->get(['e.id', 'e.legal_entity_id', 'adviser.name', 'giver.id as giver_id', 'giver.locale as giver_locale']);

        foreach ($engagements as $one) {
            $who = $one->giver_id ?? $owner?->id;
            $locale = ($one->giver_id === null ? $owner?->locale : $one->giver_locale) === 'en' ? 'en' : 'ar';

            DB::table('tasks')->insert([
                'kind' => 'general',
                'subject_type' => self::ENGAGEMENT,
                'subject_id' => $one->id,
                'scope_kind' => 'legal_entity',
                'legal_entity_id' => $one->legal_entity_id,
                'title' => mb_substr(self::TITLE[$locale].$one->name, 0, 255),
                'assigned_to' => $who,
                'assigned_by' => $who,
                'assigned_at' => $who === null ? null : now(),
                'state' => 'open',
                'origin' => 'schedule',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** @param  list<string>  $words */
    private static function listed(array $words): string
    {
        return implode(', ', array_map(static fn (string $word): string => "'{$word}'", $words));
    }
};
