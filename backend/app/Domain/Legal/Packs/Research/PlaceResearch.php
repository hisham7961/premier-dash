<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs\Research;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\Packs\NextVersion;
use App\Domain\Legal\Rules\RuleCitation;
use App\Jobs\ResearchPlaceRules;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleResearchRun;
use App\Models\LegalRuleResearchText;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Has a model read the official texts held for one place and draft the rules they state on one subject.
 *
 * Somebody asks for it, or the legal officer begins it where nobody did, and either way it is one
 * person's money and that person's permission. It reads those texts and nothing else: no search, no
 * company, no record of the business. What it writes are drafts beside anybody's, and none of them
 * decides anything until a person answers for it and another approves it.
 */
final readonly class PlaceResearch
{
    public const ASKED = 'legal.rule_research.asked';

    public const ENDED = 'legal.rule_research.ended';

    /** What is put before the model at once, cut where a paragraph ends. */
    public const LETTERS_AT_ONCE = 20_000;

    /** How many times one run asks, and for how long. What is beyond either is said to be unread. */
    public const PARTS = 12;

    private const SECONDS = 600;

    /** One nobody has heard from for this long is not coming back. */
    private const GIVEN_UP_AFTER_MINUTES = 90;

    /** A model that answered with nonsense twice will not be paid a third time. */
    private const UNREADABLE_ANSWERS = 2;

    /** Whoever asked may no longer ask. */
    public const NOT_ALLOWED = 'not_allowed_any_more';

    /** The worker went away in the middle. What it had written stays. */
    public const CUT_OFF = 'cut_off';

    public function __construct(
        private DraftsFromLaw $model,
        private DraftWriter $drafts,
        private CountryPackRegistry $packs,
        private NextVersion $next,
        private AuditLogger $audit,
    ) {}

    /**
     * The texts a run over this place would read: accepted, in force or still to come, published by an
     * authority, and kept here in words that may be kept.
     *
     * @return Builder<LegalSourceVersion>
     */
    private static function readable(Jurisdiction $place): Builder
    {
        return LegalSourceVersion::query()
            ->where('status', LegalSourceVersion::ACCEPTED)
            ->whereRaw("btrim(coalesce(original_text, '')) <> ''")
            ->where(static fn ($to) => $to->whereNull('effective_to')->orWhereDate('effective_to', '>=', BusinessTime::today()->toDateString()))
            ->whereHas('source', static fn ($source) => $source
                ->where('jurisdiction_id', $place->id)
                ->where('review_state', LegalSource::ACCEPTED)
                ->where('text_is_permitted', true)
                ->whereIn('trust_tier', LegalSource::AUTHORITATIVE_TIERS));
    }

    /**
     * Those texts, the newest first, with how long each is and not with its words.
     *
     * @return Collection<int, LegalSourceVersion>
     */
    public static function textsOf(Jurisdiction $place): Collection
    {
        return self::readable($place)
            ->with('source:id,name,name_ar')
            ->select(['id', 'legal_source_id', 'version_label', 'article_section', 'effective_from', 'effective_to'])
            ->selectRaw('char_length(original_text) as letters')
            ->orderByRaw('effective_from desc nulls last')
            ->orderByDesc('id')
            ->get();
    }

    public static function mayAsk(?User $person): bool
    {
        return $person !== null && $person->is_active
            && $person->hasPermission(Permissions::LEGAL_MANAGE_JURISDICTIONS)
            && $person->hasPermission(Permissions::AI_USE);
    }

    /**
     * @param  User  $by  who asked, or who pays where the legal officer began it
     * @param  list<int>|null  $only  the texts to read, or null for all of them
     * @param  User|null  $officerOf  on whose authority the legal officer began it, or null where a person asked
     * @return array{0: ?LegalRuleResearchRun, 1: list<string>}
     */
    public function ask(Jurisdiction $place, string $subject, User $by, ?array $only = null, ?User $officerOf = null): array
    {
        if ($this->model->whyNot() !== null) {
            return [null, ['no_model_to_ask']];
        }

        if (! $this->model->canBePaidForBy($by)) {
            return [null, ['no_spending_limit']];
        }

        $texts = self::textsOf($place);

        if ($only !== null && array_diff($only, $texts->modelKeys()) !== []) {
            return [null, ['not_a_text_to_read']];
        }

        $texts = $only === null ? $texts : $texts->only($only);

        if ($texts->isEmpty()) {
            return [null, ['no_text_to_read']];
        }

        self::giveUpOnTheLost($place, $subject);

        try {
            $run = DB::transaction(static function () use ($place, $subject, $by, $officerOf, $texts): LegalRuleResearchRun {
                $run = LegalRuleResearchRun::query()->create([
                    'jurisdiction_id' => $place->id, 'topic' => $subject, 'state' => LegalRuleResearchRun::WAITING,
                    'asked_by' => $by->id, 'asked_at' => now(), 'begun_by_officer' => $officerOf !== null,
                ]);
                $run->texts()->createMany($texts->map(static fn (LegalSourceVersion $text): array => [
                    'legal_source_version_id' => $text->id, 'letters' => (int) $text->getAttribute('letters'),
                ])->values()->all());

                return $run;
            });
        } catch (UniqueConstraintViolationException) {
            // The database allows one at a time, so two people asking at once are one question.
            return [null, ['already_asked']];
        }

        $this->audit->log(self::ASKED, $run, [], [
            'jurisdiction_id' => (int) $place->id, 'topic' => $subject, 'texts' => $texts->count(),
            ...($officerOf === null ? [] : ['paid_for_by' => (int) $by->id]),
        ], $officerOf ?? $by);
        ResearchPlaceRules::dispatch((int) $run->id);

        return [$run, []];
    }

    /** Go through it once. A second worker with the same message finds it taken. */
    public function carryOut(int $runId): void
    {
        $mine = LegalRuleResearchRun::query()->whereKey($runId)->where('state', LegalRuleResearchRun::WAITING)
            ->update(['state' => LegalRuleResearchRun::RUNNING, 'started_at' => now(), 'updated_at' => now()]);

        if ($mine !== 1) {
            return;
        }

        $run = LegalRuleResearchRun::query()->with(['texts', 'jurisdiction', 'asker'])->findOrFail($runId);
        $by = $run->asker;

        self::mayAsk($by) ? $this->through($run, $by) : $this->end($run, self::NOT_ALLOWED);
    }

    public function wasCutOff(int $runId): void
    {
        $run = LegalRuleResearchRun::query()->find($runId);

        if ($run !== null && $run->isUnderWay()) {
            $this->end($run, self::CUT_OFF);
        }
    }

    private function through(LegalRuleResearchRun $run, User $by): void
    {
        $asked = 0;
        $until = now()->addSeconds(self::SECONDS);
        $unreadable = 0;
        $leftOut = [];
        $subject = (string) $run->topic;
        $pack = self::packOf($run->jurisdiction, $subject);

        foreach ($run->texts as $text) {
            // Asked for again, because it may have been taken back while this waited its turn.
            $source = self::readable($run->jurisdiction)->find($text->legal_source_version_id);

            foreach ($source === null ? [] : self::parts((string) $source->original_text) as $words) {
                if ($asked++ === self::PARTS || now()->greaterThan($until)) {
                    break 2;
                }

                $read = $this->model->from(new PartOfALaw(
                    place: (string) $run->jurisdiction->name,
                    subject: RuleCitation::topics()[$subject]['en'],
                    language: (string) $source->original_language,
                    words: $words,
                    onRecord: $pack === null ? [] : LegalRule::query()->where('country_pack_id', $pack->id)->orderBy('key')->pluck('kind', 'key')->all(),
                ), $by, 'legal_research:'.$run->id);

                self::progress($run, $text, $read, mb_strlen($words));

                if ($read->why === DraftsRead::UNREADABLE && ++$unreadable < self::UNREADABLE_ANSWERS) {
                    continue;
                }

                if ($read->why !== null) {
                    $this->end($run, $read->why, $leftOut);

                    return;
                }

                foreach (self::inOrder($read->rules) as $proposed) {
                    $into ??= $this->versionToWriteIn($run, $by);
                    $pack ??= $into->pack;
                    $why = $this->drafts->write($run, $into, $source, $proposed, $read->sent, $by);
                    $leftOut[$why ?? ''] = ($leftOut[$why ?? ''] ?? 0) + 1;
                }
            }
        }

        $this->end($run, null, $leftOut);
    }

    /** @param  array<string, int>  $leftOut  how many, by why they were not written; those that were are under '' */
    private function end(LegalRuleResearchRun $run, ?string $why, array $leftOut = []): void
    {
        $written = $leftOut[''] ?? 0;
        unset($leftOut['']);

        $run->forceFill([
            'state' => $why === null ? LegalRuleResearchRun::DONE : LegalRuleResearchRun::STOPPED,
            'why' => $why,
            'left_out' => (object) ($leftOut + ($run->left_out ?? [])),
            'ended_at' => now(),
        ])->save();

        $this->audit->log(self::ENDED, $run, [], ['state' => $run->state, 'why' => $why, 'drafts' => $written, 'not_written' => array_sum($leftOut)], $run->asker);
    }

    private static function progress(LegalRuleResearchRun $run, LegalRuleResearchText $text, DraftsRead $read, int $letters): void
    {
        // A part nobody answered for is not a part that was read.
        if ($read->why === null) {
            $text->forceFill(['letters_read' => $text->letters_read + $letters, 'held_back' => $text->held_back + $read->heldBack])->save();
        }

        $run->forceFill(['model' => $read->model ?? $run->model])->touch();
    }

    /**
     * A text in parts that end where a paragraph does.
     *
     * @return iterable<string>
     */
    private static function parts(string $text): iterable
    {
        $long = mb_strlen($text);

        for ($from = 0; $from < $long; $from += mb_strlen($part)) {
            $part = mb_substr($text, $from, self::LETTERS_AT_ONCE);
            $paragraph = $from + mb_strlen($part) < $long ? mb_strrpos($part, "\n") : false;

            // One endless paragraph is cut where it has to be, or it would never end.
            if ($paragraph !== false && $paragraph > intdiv(self::LETTERS_AT_ONCE, 2)) {
                $part = mb_substr($part, 0, $paragraph + 1);
            }

            yield $part;
        }
    }

    /**
     * The days first, because a return that names the rule its day comes from is refused where that rule
     * is not on record yet.
     *
     * @param  list<array<string, mixed>>  $rules
     * @return list<array<string, mixed>>
     */
    private static function inOrder(array $rules): array
    {
        $days = array_filter($rules, static fn (array $rule): bool => ($rule['kind'] ?? null) === 'due_date');

        return [...array_values($days), ...array_values(array_diff_key($rules, $days))];
    }

    /**
     * The version its drafts go into: the one somebody is writing, or the next one after what is on record.
     */
    private function versionToWriteIn(LegalRuleResearchRun $run, User $by): CountryPackVersion
    {
        $place = $run->jurisdiction;
        $subject = (string) $run->topic;
        $pack = self::packOf($place, $subject) ?? $this->packs->createPack([
            'jurisdiction_id' => $place->id,
            'topic' => $subject,
            'code' => $place->code.'.'.$subject,
            'title' => RuleCitation::topics()[$subject]['en'],
            'title_ar' => RuleCitation::topics()[$subject]['ar'],
        ], $by)[0] ?? throw new RuntimeException('No pack could be opened for '.$place->code.' and '.$subject.'.');

        $newest = $pack->versions()->whereNull('withdrawn_at')
            ->whereIn('status', [...CountryPackVersion::ON_THE_WAY, CountryPackVersion::ACTIVE])
            ->orderByDesc('id')->first();

        // One that was checked is not written into: what somebody checked was what stood in it.
        if (! in_array($newest?->status, [CountryPackVersion::RESEARCHED, CountryPackVersion::DRAFT], true)) {
            $about = [
                'version_label' => self::freeName($pack),
                'summary' => (string) __('legal_research.begun_by_a_model', locale: 'en'),
                'summary_ar' => (string) __('legal_research.begun_by_a_model', locale: 'ar'),
            ];
            [$newest, $problems] = $newest === null ? $this->packs->recordVersion($pack, $about, $by) : $this->next->from($newest, $about, $by);

            if ($newest === null) {
                throw new RuntimeException('No version could be opened in '.$pack->code.': '.implode(', ', $problems));
            }

            $this->audit->log('legal.country_pack_version.recorded', $newest, [], [
                'country_pack_id' => (int) $pack->id,
                'version_label' => $newest->version_label,
                'research_run_id' => (int) $run->id,
            ], $by);
        }

        $run->forceFill(['country_pack_version_id' => $newest->id])->save();

        return $newest->setRelation('pack', $pack);
    }

    private static function packOf(Jurisdiction $place, string $subject): ?CountryPack
    {
        return CountryPack::query()->real()->where('jurisdiction_id', $place->id)->where('topic', $subject)->orderBy('id')->first();
    }

    /** Today, and today again with a number where the subject has a version of that name. */
    private static function freeName(CountryPack $pack): string
    {
        $today = BusinessTime::today()->toDateString();
        $taken = $pack->versions()->where('version_label', 'like', $today.'%')->pluck('version_label')->all();
        $name = $today;

        for ($more = 2; in_array($name, $taken, true); $more++) {
            $name = $today.' ('.$more.')';
        }

        return $name;
    }

    private static function giveUpOnTheLost(Jurisdiction $place, string $subject): void
    {
        self::underWay($place, $subject)
            ->where('updated_at', '<', now()->subMinutes(self::GIVEN_UP_AFTER_MINUTES))
            ->update(['state' => LegalRuleResearchRun::STOPPED, 'why' => self::CUT_OFF, 'ended_at' => now(), 'updated_at' => now()]);
    }

    /** @return Builder<LegalRuleResearchRun> */
    private static function underWay(Jurisdiction $place, string $subject): Builder
    {
        return LegalRuleResearchRun::query()->where('jurisdiction_id', $place->id)->where('topic', $subject)
            ->whereIn('state', LegalRuleResearchRun::UNDER_WAY);
    }
}
