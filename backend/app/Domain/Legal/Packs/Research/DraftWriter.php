<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs\Research;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Documents\Reading\DatesInText;
use App\Domain\Legal\LegalRuleRegistry;
use App\Models\CountryPackVersion;
use App\Models\LegalRule;
use App\Models\LegalRuleResearchProposal;
use App\Models\LegalRuleResearchRun;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Turns one proposal of a model into a draft of a rule, or says why it is none.
 *
 * Only what is named below is read out of a proposal. A state, an approval or an author written into it
 * is not looked at, so nothing a text or a model says can put a rule in force: it is a draft marked as a
 * model's, and it stays one until a person answers for it and another approves it.
 */
final readonly class DraftWriter
{
    /** Its passage is not in the text that was read. */
    public const NOT_IN_THE_TEXT = 'not_in_the_text';

    /** The subject has a rule of that name, and a model changes nobody's rule. */
    public const ON_RECORD = 'on_record';

    /** It is not a rule this platform could put to anybody. */
    public const NOT_A_RULE = 'not_a_rule';

    public function __construct(private LegalRuleRegistry $rules, private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $proposed  as the model sent it
     * @param  string  $sent  the words the model was shown
     * @return string|null null where it was written, or why it was not
     */
    public function write(LegalRuleResearchRun $run, CountryPackVersion $into, LegalSourceVersion $text, array $proposed, string $sent, User $by): ?string
    {
        $quoted = $proposed['passage'] ?? null;
        $long = is_string($quoted) ? mb_strlen(trim($quoted)) : 0;
        // In the words it was shown, and then in the stored ones, whose spacing is the one that is kept.
        $passage = $long >= Passage::SHORTEST && $long <= Passage::LONGEST && Passage::asItStands($quoted, $sent) !== null
            ? Passage::asItStands($quoted, (string) $text->original_text)
            : null;

        if ($passage === null) {
            return self::NOT_IN_THE_TEXT;
        }

        $key = self::line($proposed['key'] ?? null, 96);
        $kind = self::line($proposed['kind'] ?? null, 48);
        $rule = LegalRule::query()->where('country_pack_id', $into->country_pack_id)->where('key', $key)->first();

        if ($rule !== null && ($rule->kind !== $kind || $rule->versions()->where('country_pack_version_id', $into->id)->exists())) {
            return self::ON_RECORD;
        }

        DB::beginTransaction();

        try {
            $written = $this->draft($run, $into, $text, $proposed, $passage, $rule, ['key' => $key, 'kind' => $kind], $by);
            // The rule goes with its version: a rule with nothing in it would be on record for no reason.
            $written === null ? DB::rollBack() : DB::commit();
        } catch (Throwable $failed) {
            DB::rollBack();

            throw $failed;
        }

        if ($written === null) {
            return self::NOT_A_RULE;
        }

        $this->audit->log('legal.rule_version.recorded', $written, [], [
            'legal_rule_id' => (int) $written->legal_rule_id,
            'country_pack_version_id' => (int) $written->country_pack_version_id,
            'version_label' => $written->version_label,
            'provenance' => $written->provenance,
            'expression_digest' => $written->expression_digest,
            'research_run_id' => (int) $run->id,
        ], $by);

        return null;
    }

    /**
     * @param  array<string, mixed>  $proposed
     * @param  array{key: string, kind: string}  $named
     */
    private function draft(LegalRuleResearchRun $run, CountryPackVersion $into, LegalSourceVersion $text, array $proposed, string $passage, ?LegalRule $rule, array $named, User $by): ?LegalRuleVersion
    {
        $rule ??= $this->rules->createRule($into->pack()->firstOrFail(), [
            ...$named,
            'title' => self::line($proposed['title'] ?? null, 255),
            'title_ar' => self::line($proposed['title_ar'] ?? null, 255),
        ], $by)[0];

        if ($rule === null) {
            return null;
        }

        [$version] = $this->rules->propose($rule, $into, [
            'version_label' => LegalRuleRegistry::freeLabel($rule, (string) $into->version_label),
            'expression' => $proposed['expression'] ?? null,
            'inputs' => $proposed['inputs'] ?? [],
            'outcome' => self::outcome($proposed['outcome'] ?? []),
            'effective_from' => self::day($proposed['effective_from'] ?? null, $passage, $text->effective_from?->toDateString()),
            'effective_to' => self::day($proposed['effective_to'] ?? null, $passage, $text->effective_to?->toDateString()),
        ], $by, self::sure($proposed['confidence'] ?? null));

        if ($version === null) {
            return null;
        }

        $article = self::line($proposed['article'] ?? null, 255);

        if ($this->rules->cite($version, (int) $text->id, $article === '' ? $text->article_section : $article)[0] === null) {
            return null;
        }

        LegalRuleResearchProposal::query()->create([
            'legal_rule_research_run_id' => $run->id,
            'legal_rule_version_id' => $version->id,
            'legal_source_version_id' => $text->id,
            'passage' => $passage,
        ]);

        return $version;
    }

    /** A field sent as null is one the text does not state, which is said by leaving it out. */
    private static function outcome(mixed $outcome): mixed
    {
        return is_array($outcome) ? array_filter($outcome, static fn (mixed $value): bool => $value !== null) : $outcome;
    }

    /**
     * A day the passage itself names.
     *
     * One it does not name was taken from somewhere else, and the field is left empty: a rule is not
     * put in force without a day, so somebody has to write it. Where no day was proposed at all, the
     * one somebody recorded for the text stands, and {@see FiguresOfARule::daysNotIn()} says so.
     */
    private static function day(mixed $day, string $passage, ?string $ofTheText): ?string
    {
        if ($day === null || $day === '') {
            return $ofTheText;
        }

        return is_string($day) && DatesInText::names($passage, $day) ? $day : null;
    }

    private static function sure(mixed $confidence): ?string
    {
        return is_numeric($confidence) && $confidence >= 0 && $confidence <= 1 ? number_format((float) $confidence, 3, '.', '') : null;
    }

    private static function line(mixed $words, int $most): string
    {
        return is_string($words) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags($words))), 0, $most) : '';
    }
}
