<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Worded;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\CountryPackVersion;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;
use App\Models\Scopes\TaskScope;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Rules that are in force although nobody compared a text they rest on with the original.
 *
 * They entered into force before that was asked. They stay, because a rule that stops deciding without
 * a word does more harm than one that says what it rests on, and each of their texts is listed, and is
 * somebody's work, until it has been compared or nothing in force rests on it any more.
 */
final readonly class UncomparedTexts
{
    public function __construct(private TaskBoard $tasks, private TaskTrail $trail) {}

    /**
     * @param  ?list<int>  $texts  only the rules resting on one of these
     * @return Builder<LegalRuleVersion>
     */
    public static function rules(?array $texts = null): Builder
    {
        return LegalRuleVersion::query()
            // Named with their table: a count by place joins the packs, which have both of these too.
            ->where('legal_rule_versions.status', LegalRuleVersion::ACTIVE)
            ->where(static fn (Builder $q) => $q->whereNull('legal_rule_versions.effective_to')
                ->orWhereDate('legal_rule_versions.effective_to', '>=', BusinessTime::today()->toDateString()))
            // A rule approved in a pack nobody has published decides nothing, and the pack is not
            // published before its texts have been compared.
            ->whereHas('packVersion', static fn ($version) => $version->where('status', CountryPackVersion::ACTIVE)
                ->whereHas('pack', static fn ($pack) => $pack->real()))
            ->whereHas('sourceVersions', static fn ($text) => $text
                ->whereIn('legal_source_versions.status', LegalSourceVersion::CITABLE)
                ->when($texts !== null, static fn ($only) => $only->whereIn('legal_source_versions.id', $texts))
                ->notVerified());
    }

    /** @return array<int, int> how many such rules each place has, for the places that have any */
    public static function rulesByPlace(): array
    {
        return self::rules()
            ->join('country_pack_versions as version', 'version.id', '=', 'legal_rule_versions.country_pack_version_id')
            ->join('country_packs as pack', 'pack.id', '=', 'version.country_pack_id')
            ->groupBy('pack.jurisdiction_id')
            ->selectRaw('pack.jurisdiction_id as place, count(*) as rules')
            ->toBase()
            ->pluck('rules', 'place')
            ->map(static fn (int|string $id): int => (int) $id)
            ->all();
    }

    /**
     * Each of those texts with why it is listed and the rules that rest on it.
     *
     * @param  ?list<int>  $places  the places asked about, and every place where nobody named one
     * @return list<array<string, mixed>>
     */
    public static function listed(?array $places = null): array
    {
        $rules = self::rules()
            ->when($places !== null, static fn ($q) => $q->whereHas('packVersion.pack', static fn ($pack) => $pack->whereIn('jurisdiction_id', $places)))
            ->with([
                'rule:id,title,title_ar',
                'packVersion:id,country_pack_id',
                'packVersion.pack:id,jurisdiction_id',
                'packVersion.pack.jurisdiction:id,code,name,name_ar',
                'sourceVersions' => static fn ($text) => $text->whereIn('legal_source_versions.status', LegalSourceVersion::CITABLE)->notVerified()->with('source'),
            ])
            ->orderBy('id')
            ->get();
        $texts = [];

        foreach ($rules as $rule) {
            foreach ($rule->sourceVersions as $text) {
                /** @var LegalSource $source */
                $source = $text->source;
                $place = $rule->packVersion?->pack?->jurisdiction;

                $texts[(int) $text->id] ??= [
                    'id' => (int) $text->id,
                    'version_label' => $text->version_label,
                    'source' => ['id' => (int) $source->id, 'name' => $source->name, 'name_ar' => $source->name_ar],
                    'trust_tier' => Worded::of('trust_tier', (string) $source->trust_tier),
                    'verification' => Worded::of('verification', self::saidOf($text)),
                    'place' => $place?->only(['id', 'code', 'name', 'name_ar']),
                    'rules' => [],
                ];
                $texts[(int) $text->id]['rules'][] = [
                    'version_id' => (int) $rule->id,
                    'title' => $rule->rule?->title,
                    'title_ar' => $rule->rule?->title_ar,
                    'effective_from' => $rule->effective_from?->toDateString(),
                ];
            }
        }

        return array_values($texts);
    }

    /** How far a text that is not verified was checked, in the words every page uses for it. */
    public static function saidOf(LegalSourceVersion $text): string
    {
        return $text->verification_state === LegalSourceVersion::HUMAN_VERIFIED
            ? RuleProvenance::NO_OFFICIAL_PLACE
            : (string) $text->verification_state;
    }

    /**
     * The texts to look at: those a rule in force rests on, and those somebody already has the work of.
     *
     * @return list<int>
     */
    public static function toFollow(): array
    {
        $behind = DB::table('legal_rule_version_sources as cited')
            ->join('legal_source_versions as text', 'text.id', '=', 'cited.legal_source_version_id')
            ->whereIn('cited.legal_rule_version_id', self::rules()->select('id'))
            ->whereIn('text.status', LegalSourceVersion::CITABLE)
            ->whereRaw('not premier_text_is_verified(text.id)')
            ->pluck('text.id');
        $begun = Task::query()->withoutGlobalScope(TaskScope::class)->live()
            ->where('kind', Task::RULE_REVIEW)
            ->where('subject_type', (new LegalSourceVersion)->getMorphClass())
            ->pluck('subject_id');

        return $behind->merge($begun)->map(static fn (int|string $id): int => (int) $id)->unique()->sort()->values()->all();
    }

    /** Somebody has the work of comparing it, or the work is over. Safe to ask for again. */
    public function follow(LegalSourceVersion $text, ?User $by = null): void
    {
        if (self::rules([(int) $text->id])->exists()) {
            [$reader, $namedBy] = self::readerOf($text);
            [$task] = $this->tasks->openFor($text, Task::RULE_REVIEW, [
                'title' => $text->source?->name.', '.$text->version_label,
                'target_on' => BusinessTime::today()->addDays(SourceChanges::daysToRead())->toDateString(),
                'origin' => $by === null ? Task::BY_A_SCHEDULE : Task::BY_A_PERSON,
            ], $namedBy, $reader);

            if ($task?->wasRecentlyCreated === true) {
                $this->trail->opened($task, $by, ['legal_source_version_id' => (int) $text->id]);
            }

            return;
        }

        $task = Task::query()->withoutGlobalScope(TaskScope::class)->forSubject($text)->where('kind', Task::RULE_REVIEW)->live()->first();

        if ($task instanceof Task) {
            $isDone = $by instanceof User && LegalSourceVersion::query()->whereKey($text->id)->verified()->exists();
            $before = $this->trail->of($task);
            $this->tasks->move($task, $isDone ? Task::DONE : Task::CANCELLED, $isDone ? $by : null);
            $this->trail->changed($task, $before, $by);
        }
    }

    /**
     * Whoever was named to read the source, where they may also say how a comparison came out. Nobody
     * is a valid answer: the text is then listed for everybody who may.
     *
     * @return array{0: ?User, 1: ?User}
     */
    private static function readerOf(LegalSourceVersion $text): array
    {
        $reader = $text->source?->reader;
        $namedBy = $text->source?->readerNamer;

        return $reader instanceof User && $namedBy instanceof User && WorkHolder::problems($reader, null, kind: Task::RULE_REVIEW) === []
            ? [$reader, $namedBy]
            : [null, null];
    }
}
