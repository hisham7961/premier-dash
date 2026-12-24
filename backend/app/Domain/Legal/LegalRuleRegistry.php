<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\StateInTheBooks;
use App\Domain\Legal\Discovery\TellsOfTheLaw;
use App\Domain\Legal\Monitoring\TextComparisons;
use App\Domain\Legal\Packs\FormsOfCompany;
use App\Domain\Legal\Packs\RuleCases;
use App\Domain\Legal\Rules\EntityAttribute;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulePlace;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Domain\Legal\Rules\ShareOf;
use App\Models\Approval;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalRuleVersionSource;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of the rules, and the only path from a draft rule to one a figure may rest on.
 *
 * It exists for one reason: a rule must be validated *before* it is stored, and its digest computed
 * *here*. §4 makes a change invalidate an approval, which works only while the digest is of what is
 * actually stored — a digest the caller supplied is a claim about a digest, and a rule stored without
 * validation is a rule the engine will throw on later, at whichever unlucky moment somebody asks it a
 * question.
 *
 * So every write goes through {@see RuleExpression::problemsWith()}, {@see RuleInputs::problemsWith()}
 * and {@see RuleOutcome::problemsWith()}, and `expression_digest` is recomputed on every one. The
 * database agrees independently: `legal_rule_versions_digest_is_hex` refuses a digest that is not one,
 * and `legal_rule_versions_cites_its_source` refuses an activation with nothing behind it.
 *
 * ## Activation is a decision, not a status change
 *
 * §29 lists `legal.rule_version.activate` as an approved operation and §7 gives it a qualified
 * reviewer. `activate()` consumes an approval bound to the expression digest and the outcome, so a
 * rule edited between the request and the activation no longer matches the approval. Four database
 * guards sit under that: an active row must name an approval, must rest on accepted texts that somebody
 * compared with the original, must have a case it can be held to, and must not be `ai_proposed`.
 *
 * ## What a model may do here
 *
 * `propose()` writes a version with `provenance = 'ai_proposed'` and a confidence score. It validates
 * exactly as a human-authored one does — a proposal that fails validation is refused, not stored with
 * a warning — and it cannot be activated at all until a person rewrites the provenance with
 * {@see takeResponsibilityFor()}, which is audited and deliberate. §7 lets a model propose; §29
 * requires a human to enact.
 */
final class LegalRuleRegistry
{
    /**
     * A rule key is cited by obligations and filings, so it is a readable dotted identifier.
     *
     * Defined by {@see RuleOutcome::KEY_SHAPE}, which also validates a filing requirement's
     * `dated_by` field — one identifier, one shape. Two regexes for it would eventually
     * disagree, with the registry accepting a key the outcome then refuses.
     */
    private const KEY_SHAPE = RuleOutcome::KEY_SHAPE;

    public function __construct(
        private readonly ApprovalGate $approvals,
        private readonly RuleCases $cases,
        private readonly TellsOfTheLaw $outside,
    ) {}

    // ------------------------------------------------------------------ rules

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function ruleProblemsWith(CountryPack $pack, array $attributes, ?LegalRule $existing = null): array
    {
        $problems = [];

        $key = $attributes['key'] ?? $existing?->key;

        if (! is_string($key) || preg_match(self::KEY_SHAPE, $key) !== 1 || mb_strlen($key) > 96) {
            $problems[] = 'malformed:key';
        } else {
            $taken = LegalRule::query()
                ->where('country_pack_id', $pack->id)
                ->where('key', $key)
                ->when($existing !== null, fn ($q) => $q->whereKeyNot($existing?->id))
                ->exists();

            if ($taken) {
                $problems[] = 'already_taken:key';
            }
        }

        if ($existing !== null && array_key_exists('key', $attributes) && $attributes['key'] !== $existing->key) {
            $cited = $existing->versions()->whereIn('status', LegalRuleVersion::READABLE)->exists();

            if ($cited) {
                // Obligations, filings and explanations cite the key. Renaming one that has been in
                // force breaks every citation of it, and a citation that resolves to nothing reads as
                // evidence.
                $problems[] = 'a_key_in_force_cannot_be_renamed';
            }
        }

        /*
         * §15's merge identity, declared by the curator. Two rules that carry the same one reach the
         * same obligation, so getting it wrong merges two different filings into one row or splits
         * one into two — which is why it is validated as strictly as the key and may not be changed
         * once the rule has been in force.
         */
        $declared = $attributes['obligation_identity'] ?? $existing?->obligation_identity;

        if ($declared !== null && $declared !== '') {
            if (! is_string($declared) || preg_match(self::KEY_SHAPE, $declared) !== 1 || mb_strlen($declared) > 96) {
                $problems[] = 'malformed:obligation_identity';
            }
        }

        if ($existing !== null
            && array_key_exists('obligation_identity', $attributes)
            && ($attributes['obligation_identity'] ?: null) !== ($existing->obligation_identity ?: null)
            && $existing->versions()->whereIn('status', LegalRuleVersion::READABLE)->exists()) {
            /*
             * Obligations already recorded carry the key this identity produced. Changing it would
             * leave them keyed under an identity no rule declares any more, and §9 requires an
             * obligation already filed to keep the identity it was filed under. The same reasoning,
             * and the same refusal, as renaming a key that has been in force.
             */
            $problems[] = 'an_identity_in_force_cannot_be_changed';
        }

        $kind = $attributes['kind'] ?? $existing?->kind;

        if (! is_string($kind) || ! in_array($kind, LegalRule::KINDS, true)) {
            $problems[] = 'unknown:kind';
        }

        if ($existing !== null && array_key_exists('kind', $attributes) && $attributes['kind'] !== $existing->kind) {
            // The kind decides what the outcome may say. A rule whose kind changed is a different
            // question wearing the same key, and every version beneath it was reviewed as the old one.
            $problems[] = 'a_rule_does_not_change_kind';
        }

        foreach (['title', 'title_ar'] as $field) {
            $value = $attributes[$field] ?? $existing?->{$field};

            if (! is_string($value) || trim($value) === '') {
                $problems[] = 'missing:'.$field;
            } elseif (mb_strlen(trim($value)) > 255) {
                $problems[] = 'too_long:'.$field;
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalRule, 1: list<string>}
     */
    public function createRule(CountryPack $pack, array $attributes, User $by): array
    {
        $problems = $this->ruleProblemsWith($pack, $attributes);

        if ($problems !== []) {
            return [null, $problems];
        }

        /** @var LegalRule $rule */
        $rule = LegalRule::query()->create([
            'country_pack_id' => $pack->id,
            'key' => (string) $attributes['key'],
            'kind' => (string) $attributes['kind'],
            // Null, not the empty string: null means "this rule is its own identity", and the CHECK
            // on the column refuses a blank one precisely so that a forgotten declaration cannot
            // merge every such rule into a single obligation.
            'obligation_identity' => ($attributes['obligation_identity'] ?? null) ?: null,
            'title' => trim((string) $attributes['title']),
            'title_ar' => trim((string) $attributes['title_ar']),
            'notes' => $this->textOrNull($attributes['notes'] ?? null),
            'created_by' => $by->id,
        ]);

        return [$rule, []];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalRule, 1: list<string>}
     */
    public function updateRule(LegalRule $rule, array $attributes): array
    {
        $pack = $rule->pack;

        if ($pack === null) {
            return [null, ['unknown:country_pack_id']];
        }

        $problems = $this->ruleProblemsWith($pack, $attributes, $rule);

        if ($problems !== []) {
            return [null, $problems];
        }

        $writable = [];

        foreach (['key', 'title', 'title_ar'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $writable[$field] = trim((string) $attributes[$field]);
            }
        }

        if (array_key_exists('notes', $attributes)) {
            $writable['notes'] = $this->textOrNull($attributes['notes']);
        }

        if (array_key_exists('obligation_identity', $attributes)) {
            // Blank means "its own identity" and is stored as null, never as ''. The validator above
            // has already refused a change to one that has been in force.
            $writable['obligation_identity'] = ($attributes['obligation_identity'] ?: null);
        }

        if ($writable !== []) {
            $rule->forceFill($writable)->save();
        }

        return [$rule->fresh(), []];
    }

    // ---------------------------------------------------------- rule versions

    /**
     * What is wrong with this rule version, or an empty list.
     *
     * The three validators run in order and all of them run: a curator should see that the expression
     * references an undeclared input *and* that the outcome is missing its unit, rather than fixing one
     * and resubmitting to learn about the other.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function versionProblemsWith(
        LegalRule $rule,
        CountryPackVersion $packVersion,
        array $attributes,
        ?LegalRuleVersion $existing = null,
    ): array {
        $problems = [];

        if ((int) $packVersion->country_pack_id !== (int) $rule->country_pack_id) {
            // A rule belongs to a pack and a version of that pack is what carries it. Across packs the
            // citation chain would say a VAT pack published a corporate tax rule.
            $problems[] = 'pack_version_belongs_to_another_pack';
        }

        if ($packVersion->isActive()) {
            // An active pack version's content is what a reviewer approved. Adding a rule to it after
            // the fact would put a figure in front of a reader on nobody's authority.
            $problems[] = 'pack_version_is_already_published';
        } elseif ($packVersion->isReadable()) {
            // Replaced or withdrawn, and still what the law is read from for its own days.
            $problems[] = 'what_was_in_force_stays_as_it_was';
        }

        $label = $attributes['version_label'] ?? $existing?->version_label;

        if (! is_string($label) || trim($label) === '' || mb_strlen($label) > 64) {
            $problems[] = 'malformed:version_label';
        } elseif (self::labelIsTaken($rule, trim($label), $existing)) {
            $problems[] = 'already_taken:version_label';
        }

        $inputs = $attributes['inputs'] ?? $existing?->inputs ?? [];
        $expression = $attributes['expression'] ?? $existing?->expression;
        $outcome = $attributes['outcome'] ?? $existing?->outcome ?? [];

        $law = RulePlace::of($packVersion->pack()->firstOrFail()->jurisdiction()->firstOrFail());
        // Asked of what is newly written, and not of a rule taken over word for word: see below.
        $newer = [];
        $inputProblems = RuleInputs::problemsWith($inputs);
        $problems = array_merge($problems, $inputProblems);

        if ($inputProblems === [] && is_array($inputs)) {
            /** @var array<string, array{type: string, unit?: string, values?: list<string>}> $declared */
            $declared = $inputs;
            $problems = array_merge($problems, RuleExpression::problemsWith($expression, $declared));

            // A declared input nobody reads shows a reviewer a question the rule never puts, and §7's
            // "missing inputs" trace would name it as missing for no reason.
            $unread = array_values(array_diff(array_keys($declared), RuleExpression::inputsRead($expression)));

            foreach ($unread as $name) {
                $problems[] = 'declared_but_never_read:'.$name;
            }

            // Only the database knows which states there are. One it does not have, or a place no
            // address states, would leave the figure unknown for good.
            foreach ($declared as $name => $input) {
                if (isset($input['state']) && StateInTheBooks::of((string) $input['state']) === null) {
                    $problems[] = 'not_a_state_on_the_register:'.$name;
                }

                // A form is known by the code another rule of the same country gave it. One that no
                // rule describes would match no company, and the rule would be a no for all of them.
                if (($input['entity_key'] ?? null) === EntityAttribute::LEGAL_FORM && self::namesAFormNobodyDescribed($expression, (string) $name, $law?->country, $packVersion->pack->isSynthetic())) {
                    $newer[] = 'not_a_form_on_file:'.$name;
                }
            }
        }

        $problems = array_merge($problems, RuleOutcome::problemsWith((string) $rule->kind, $outcome));

        // A limit on what was sold to a country or a state is of the one whose law it is.
        if (is_array($outcome) && is_string($measured = $outcome['measures'] ?? null)) {
            array_push($problems, ...match (true) {
                DealingFigure::namesAState($measured) && $law?->state() === null => ['the_law_is_of_no_state:measures'],
                DealingFigure::namesACountry($measured) && $law?->country === null => ['the_law_is_of_no_country:measures'],
                default => [],
            });
        }

        // The first period follows a registration, and a return that names no tax follows none. One
        // written before this was asked for is read by the tax its key names.
        if (is_array($outcome) && ($outcome['first_period_after_registration'] ?? null) === true && ($outcome['tax'] ?? null) === null) {
            $newer[] = 'a_first_period_needs_its_tax:first_period_after_registration';
        }

        // A percentage of something nobody here can read would be taken as the rate of the tax itself.
        // One that sets out to be a band of the profit and is not has been told so above.
        if (is_array($outcome) && ShareOf::unread((string) $rule->kind, $outcome) !== null && ! in_array('a_band_of_the_profit_cannot_be_read:basis', $problems, true)) {
            $newer[] = 'a_share_is_chosen_from_the_list:basis';
        }

        // A pack that holds a rule from before this was asked for is still continued in a next version,
        // which is where the rule is put right.
        if ($newer !== [] && ! self::isTakenOver($rule, $expression, $inputs, $outcome)) {
            array_push($problems, ...$newer);
        }

        $cases = $attributes['cases'] ?? $existing?->cases ?? [];

        if ($cases !== [] && is_array($inputs) && is_array($outcome)) {
            array_push($problems, ...RuleCases::problemsWith($cases, (string) $rule->kind, $expression, $inputs, $outcome));
        }

        // `RuleOutcome` checks the shape of a `dated_by` key; only the database knows whether it names
        // anything. A filing requirement pointing at a rule that does not exist, or at one of the
        // wrong kind, is a deadline that silently never appears — the worst failure mode available
        // here, because nothing is displayed and nothing is wrong on screen.
        if (is_array($outcome) && isset($outcome['dated_by']) && is_string($outcome['dated_by'])) {
            $problems = array_merge($problems, $this->problemsWithDatingRule($rule, $outcome['dated_by']));
        }

        foreach (['effective_from', 'effective_to'] as $field) {
            $value = $attributes[$field] ?? null;

            if ($value !== null && $value !== '' && ! $this->isDate((string) $value)) {
                $problems[] = 'not_a_date:'.$field;
            }
        }

        $from = array_key_exists('effective_from', $attributes) ? $attributes['effective_from'] : $existing?->effective_from?->toDateString();
        $to = array_key_exists('effective_to', $attributes) ? $attributes['effective_to'] : $existing?->effective_to?->toDateString();

        if (is_string($from) && is_string($to) && $from !== '' && $to !== '' && $to < $from) {
            $problems[] = 'ends_before_it_starts:effective_to';
        }

        foreach (['status', 'approval_id', 'expression_digest', 'provenance', 'recorded_by'] as $field) {
            if (array_key_exists($field, $attributes)) {
                // The digest is computed here, the status is moved by activating or superseding, and
                // the provenance is changed only by somebody taking responsibility for a proposal.
                $problems[] = 'not_writable:'.$field;
            }
        }

        if (array_key_exists('supersedes_id', $attributes) && $attributes['supersedes_id'] !== null) {
            $predecessor = LegalRuleVersion::query()->whereKey($attributes['supersedes_id'])->first();

            if ($predecessor === null || (int) $predecessor->legal_rule_id !== (int) $rule->id) {
                $problems[] = 'unknown:supersedes_id';
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * Record a version of a rule. A draft: writing down what a law says is not putting it in force.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalRuleVersion, 1: list<string>}
     */
    public function recordVersion(
        LegalRule $rule,
        CountryPackVersion $packVersion,
        array $attributes,
        User $by,
    ): array {
        return $this->write($rule, $packVersion, $attributes, $by, LegalRuleVersion::HUMAN, null);
    }

    /**
     * Correct a version that is not in force yet.
     *
     * The same version said better, so it keeps its place and its history. What somebody checked was
     * the earlier wording, so it goes back to being a draft, and an approval asked for the earlier
     * wording no longer matches what is stored. A model's draft stays a model's draft: a corrected
     * sentence is not somebody answering for the whole of it.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalRuleVersion, 1: list<string>}
     */
    public function reviseVersion(LegalRuleVersion $version, array $attributes): array
    {
        return $this->held($version, function (LegalRuleVersion $version) use ($attributes): array {
            if ($version->isReadable()) {
                return [null, [$version->isActive() ? 'already_active' : 'what_was_in_force_stays_as_it_was']];
            }

            $version->loadMissing(['rule', 'packVersion']);
            $rule = $version->rule;
            $packVersion = $version->packVersion;

            if ($rule === null || $packVersion === null) {
                return [null, ['pack_version_belongs_to_another_pack']];
            }

            $problems = $this->versionProblemsWith($rule, $packVersion, $attributes, $version);

            if ($problems !== []) {
                return [null, $problems];
            }

            $written = ['status' => LegalRuleVersion::DRAFT, 'reviewed_by' => null, 'reviewed_at' => null];

            foreach (['expression', 'inputs', 'outcome', 'cases', 'supersedes_id'] as $field) {
                if (array_key_exists($field, $attributes)) {
                    $written[$field] = $attributes[$field];
                }
            }

            foreach (['version_label', 'effective_from', 'effective_to', 'review_note'] as $field) {
                if (array_key_exists($field, $attributes)) {
                    $written[$field] = $this->textOrNull($attributes[$field]);
                }
            }

            if (isset($written['expression'])) {
                $written['expression_digest'] = RuleExpression::digest($written['expression']);
            }

            $version->forceFill($written)->save();

            return [$version->fresh(), []];
        });
    }

    /**
     * The label if no version of the rule has it, and the first free one after it otherwise.
     *
     * For versions written by the dozen, from an earlier version of a pack or from a file. Somebody
     * writing one by hand is told that the name is taken.
     */
    public static function freeLabel(LegalRule $rule, string $label): string
    {
        $free = $label;

        for ($more = 2; self::labelIsTaken($rule, $free); $more++) {
            $free = mb_substr($label, 0, 58).' ('.$more.')';
        }

        return $free;
    }

    /**
     * Whether a rule of this country compares the legal form with a code that no rule of it describes.
     * What an invented rule describes counts only for another invented one.
     */
    private static function namesAFormNobodyDescribed(mixed $expression, string $input, ?string $country, bool $isInvented): bool
    {
        $described = array_column(array_filter(
            FormsOfCompany::onFile(),
            static fn (array $form): bool => $form['country'] === $country && ($isInvented || ! $form['is_invented']),
        ), 'code');

        return array_diff(RuleExpression::literalsFor($expression, [$input]), $described) !== [];
    }

    /** Whether this is word for word what an earlier version of the rule says. */
    private static function isTakenOver(LegalRule $rule, mixed $expression, mixed $inputs, mixed $outcome): bool
    {
        return LegalRuleVersion::query()->where('legal_rule_id', $rule->id)->get(['id', 'expression', 'inputs', 'outcome'])->contains(
            static fn (LegalRuleVersion $before): bool => $before->expression == $expression && ($before->inputs ?? []) == $inputs && ($before->outcome ?? []) == $outcome,
        );
    }

    private static function labelIsTaken(LegalRule $rule, string $label, ?LegalRuleVersion $but = null): bool
    {
        return LegalRuleVersion::query()
            ->where('legal_rule_id', $rule->id)
            ->where('version_label', $label)
            ->when($but, static fn ($versions, $own) => $versions->whereKeyNot($own->id))
            ->exists();
    }

    /**
     * Record a version a model wrote.
     *
     * Validated exactly as a human-authored one is. A proposal that fails validation is refused rather
     * than stored with a warning beside it: §1 requires AI interpretations to be distinguishable from
     * verified facts, and the way to keep that true is for an invalid proposal never to become a row.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalRuleVersion, 1: list<string>}
     */
    public function propose(
        LegalRule $rule,
        CountryPackVersion $packVersion,
        array $attributes,
        User $by,
        ?string $confidence = null,
    ): array {
        if ($confidence !== null && (! is_numeric($confidence) || (float) $confidence < 0 || (float) $confidence > 1)) {
            return [null, ['out_of_range:confidence']];
        }

        return $this->write($rule, $packVersion, $attributes, $by, LegalRuleVersion::AI_PROPOSED, $confidence);
    }

    /**
     * Record a version that came in a file somebody else wrote.
     *
     * Checked like anything typed by hand, and a draft like it. Its own provenance, so that a reader
     * knows nobody here wrote it.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalRuleVersion, 1: list<string>}
     */
    public function recordImported(LegalRule $rule, CountryPackVersion $packVersion, array $attributes, User $by): array
    {
        return $this->write($rule, $packVersion, $attributes, $by, LegalRuleVersion::IMPORTED, null);
    }

    /**
     * A person takes responsibility for a model's proposal, which is what makes it enactable.
     *
     * The confidence score goes with the provenance: a number beside a rule somebody has signed for
     * reads as a measurement of how true the law is, and
     * `legal_rule_versions_confidence_is_a_proposal` refuses the row otherwise.
     *
     * @return array{0: ?LegalRuleVersion, 1: list<string>}
     */
    public function takeResponsibilityFor(LegalRuleVersion $version, User $by, ?string $note = null): array
    {
        if (! $version->isProposal()) {
            return [null, ['not_a_proposal']];
        }

        $version->forceFill([
            'provenance' => LegalRuleVersion::HUMAN,
            'confidence' => null,
            'reviewed_by' => $by->id,
            'reviewed_at' => now(),
            'review_note' => $this->textOrNull($note) ?? $version->review_note,
        ])->save();

        return [$version->fresh(), []];
    }

    /**
     * Move a version through the states that need no authority.
     *
     * `active` is not reachable here, for the reason `CountryPackRegistry::markVersion()` does not
     * reach it either: activation consumes an approval, and a status setter that could also activate
     * would be the hole §29 exists to close.
     *
     * @return array{0: ?LegalRuleVersion, 1: list<string>}
     */
    public function markVersion(LegalRuleVersion $version, string $status, User $by, ?string $note = null): array
    {
        return $this->held($version, function (LegalRuleVersion $version) use ($status, $by, $note): array {
            $reachable = [
                LegalRuleVersion::RESEARCHED,
                LegalRuleVersion::DRAFT,
                LegalRuleVersion::VERIFIED,
                LegalRuleVersion::REVIEWED,
                LegalRuleVersion::UNAVAILABLE,
                LegalRuleVersion::UNSUPPORTED,
            ];

            if (! in_array($status, $reachable, true)) {
                return [null, ['not_reachable_without_an_approval:'.$status]];
            }

            if ($version->isActive()) {
                return [null, ['already_active']];
            }

            if ($version->isReadable()) {
                // It still decides the periods it governed. Taken back to a draft it would leave them
                // with no law at all, and every return filed under it with nothing behind it.
                return [null, ['what_was_in_force_stays_as_it_was']];
            }

            $version->forceFill([
                'status' => $status,
                'status_note' => $note,
                'reviewed_by' => in_array($status, [LegalRuleVersion::VERIFIED, LegalRuleVersion::REVIEWED], true)
                    ? $by->id
                    : $version->reviewed_by,
                'reviewed_at' => in_array($status, [LegalRuleVersion::VERIFIED, LegalRuleVersion::REVIEWED], true)
                    ? now()
                    : $version->reviewed_at,
            ])->save();

            return [$version->fresh(), []];
        });
    }

    /**
     * Set the cases a version has to pass, while it is not yet in force.
     *
     * All of them at once, as they are read: a case changed on its own would leave a reader guessing
     * which of the others it was meant to stand beside. Other cases than those it was checked with
     * send it back to be checked, as another wording does.
     *
     * @param  list<array<string, mixed>>  $cases
     * @return array{0: ?LegalRuleVersion, 1: list<string>}
     */
    public function setCases(LegalRuleVersion $version, array $cases): array
    {
        return $this->held($version, function (LegalRuleVersion $version) use ($cases): array {
            if ($version->isReadable()) {
                return [null, [$version->isActive() ? 'already_active' : 'what_was_in_force_stays_as_it_was']];
            }

            $problems = RuleCases::problemsWith(
                $cases,
                (string) $version->loadMissing('rule')->rule?->kind,
                $version->expression,
                is_array($version->inputs) ? $version->inputs : [],
                is_array($version->outcome) ? $version->outcome : [],
            );

            if ($problems !== []) {
                return [null, $problems];
            }

            $cases = array_values($cases);
            $changed = RuleExpression::digest($cases) !== RuleExpression::digest($version->cases ?? []);
            $version->forceFill(['cases' => $cases]);
            $changed ? self::askForAnotherReview($version) : $version->save();

            return [$version->fresh(), []];
        });
    }

    // -------------------------------------------------------------- citations

    /**
     * Cite a text this version rests on.
     *
     * Refused on an active version: the citation is part of what a reviewer approved, and
     * `legal_rule_versions_active_is_frozen` does not cover this table, so the check is here. For the
     * same reason a version that was checked without this text is checked again with it.
     *
     * @return array{0: ?LegalRuleVersionSource, 1: list<string>}
     */
    public function cite(LegalRuleVersion $version, int $sourceVersionId, ?string $article = null): array
    {
        return $this->held($version, function (LegalRuleVersion $version) use ($sourceVersionId, $article): array {
            if ($version->isReadable()) {
                return [null, [$version->isActive() ? 'already_active' : 'what_was_in_force_stays_as_it_was']];
            }

            $text = LegalSourceVersion::query()->whereKey($sourceVersionId)->first();

            if ($text === null) {
                return [null, ['unknown:legal_source_version_id']];
            }

            $already = LegalRuleVersionSource::query()
                ->where('legal_rule_version_id', $version->id)
                ->where('legal_source_version_id', $sourceVersionId)
                ->exists();

            if ($already) {
                // The unique pair refuses it in the database too; this is so the answer is a problem key
                // rather than a 500 with a constraint name in it.
                return [null, ['already_cited']];
            }

            /** @var LegalRuleVersionSource $citation */
            $citation = LegalRuleVersionSource::query()->create([
                'legal_rule_version_id' => $version->id,
                'legal_source_version_id' => $sourceVersionId,
                'article_note' => $this->textOrNull($article),
            ]);
            self::askForAnotherReview($version);

            return [$citation, []];
        });
    }

    /**
     * Remove a citation from a version that is not yet in force.
     *
     * @return array{0: bool, 1: list<string>}
     */
    public function uncite(LegalRuleVersion $version, int $sourceVersionId): array
    {
        return $this->held($version, function (LegalRuleVersion $version) use ($sourceVersionId): array {
            if ($version->isReadable()) {
                // Removing the evidence from under a rule a figure was computed from is the retroactive
                // rewriting §30 forbids, whatever the reason, and a rule since replaced has the figures
                // of its own periods resting on it.
                return [false, [$version->isActive() ? 'already_active' : 'what_was_in_force_stays_as_it_was']];
            }

            $removed = LegalRuleVersionSource::query()
                ->where('legal_rule_version_id', $version->id)
                ->where('legal_source_version_id', $sourceVersionId)
                ->delete();

            if ($removed === 0) {
                return [false, ['unknown:legal_source_version_id']];
            }

            self::askForAnotherReview($version);

            return [true, []];
        });
    }

    // ------------------------------------------------------------- activation

    /**
     * The payload an approval to activate this version must be bound to.
     *
     * @return array<string, mixed>
     */
    public function activationPayload(LegalRuleVersion $version): array
    {
        return [
            'legal_rule_id' => (int) $version->legal_rule_id,
            'rule_key' => (string) ($version->rule?->key ?? ''),
            'version_id' => (int) $version->id,
            'version_label' => (string) $version->version_label,
            'expression_digest' => (string) $version->expression_digest,
            // §4 binds an approval to "exact immutable payload hashes; changes invalidate
            // approval", and until this line it bound the expression alone. `expression_digest`
            // covers `expression`, and the freeze trigger protects `inputs` only once a version is
            // already `active` — so between an approval being granted and the activation being
            // performed, a version's declarations could be rewritten while the digest the approver
            // signed stayed identical. Swapping one `fact_key` from `licensed_activity` to
            // `actual_activity` changes what the rule asks about the business; changing a `reads`
            // changes whether a node asks about one value or a set. Both are the question, not its
            // formatting.
            //
            // `RuleExpression::digest()` is reused rather than reimplemented because the two
            // digests must canonicalise alike: a second spelling of "sort the keys and hash it" is
            // how one of them comes to treat a reordering as a change while the other does not, and
            // then a reviewer is asked to re-approve a reformatting.
            'inputs_digest' => RuleExpression::digest($version->inputs),
            'outcome' => $version->outcome,
            // What it was tried against is part of what is signed for.
            'cases_digest' => RuleExpression::digest($version->cases ?? []),
            'effective_from' => $version->effective_from?->toDateString(),
            'effective_to' => $version->effective_to?->toDateString(),
            'cites' => $version->citations()->orderBy('legal_source_version_id')->pluck('legal_source_version_id')
                ->map(static fn ($id): int => (int) $id)->all(),
        ];
    }

    /**
     * What stands in the way of activating this version, or an empty list.
     *
     * Every item here is also refused by the database. The duplication is on purpose: these produce a
     * readable problem key for a curator, and the constraints produce a refusal for everything that
     * does not come through this class.
     *
     * @return list<string>
     */
    public function activationProblemsWith(LegalRuleVersion $version): array
    {
        if ($version->isActive()) {
            return ['already_active'];
        }

        $version->loadMissing(['rule.pack.jurisdiction', 'packVersion']);

        if ($version->isReadable() || ($version->packVersion?->isReadable() === true && ! $version->packVersion->isActive())) {
            // A pack that was replaced or withdrawn speaks for days that are over. A rule put in force
            // inside it now would change what the law was then, after returns were filed under it.
            return ['what_was_in_force_stays_as_it_was'];
        }

        $problems = [];

        if (! in_array($version->status, [LegalRuleVersion::VERIFIED, LegalRuleVersion::REVIEWED], true)) {
            $problems[] = 'not_reviewed';
        }

        if ($version->isProposal()) {
            // §7 lets a model propose, §29 requires a human to enact. `takeResponsibilityFor()` is the
            // step, and it is a deliberate act by a named person rather than a flag on a request.
            $problems[] = 'a_proposal_cannot_be_activated';
        }

        if ($version->effective_from === null) {
            $problems[] = 'missing:effective_from';
        }

        if (! $version->digestMatches()) {
            // Nothing in this class writes an expression without recomputing the digest, so this is a
            // corruption report rather than a validation failure. Activating on it would bind an
            // approval to a tree the reviewer never saw.
            $problems[] = 'digest_does_not_match_the_expression';
        }

        $place = $version->rule?->pack?->jurisdiction;

        if (($version->cases ?? []) === []) {
            // Until somebody writes what the text answers, nothing shows that the rule answers it.
            $problems[] = 'has_no_case_to_pass';
        } elseif ($place !== null && $this->cases->run($version, $place)['failed'] > 0) {
            // Its own cases, and no others: a rule that already answers wrongly is not put in front
            // of whoever has to sign for it.
            $problems[] = 'a_case_fails';
        }

        $synthetic = $version->rule?->pack?->isSynthetic() ?? false;

        if (! $synthetic) {
            $citable = $version->sourceVersions()
                ->whereIn('legal_source_versions.status', LegalSourceVersion::CITABLE)
                ->exists();

            if (! $citable) {
                $problems[] = 'cites_no_accepted_text';
            }

            // Accepted is not the same as compared with what was published. Both are asked, of every
            // accepted text it quotes, and the database asks the same on the way in.
            $problems = [...$problems, ...TextComparisons::problemsBehind($version)];
        }

        return $problems;
    }

    /**
     * Ask for permission to activate. Returns the approval to be decided, not an activation.
     *
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function requestActivation(LegalRuleVersion $version, User $by): array
    {
        $problems = $this->activationProblemsWith($version);

        if ($problems !== []) {
            return [null, $problems];
        }

        return $this->approvals->request(
            ApprovalOperation::RULE_ACTIVATE,
            $by,
            $this->activationPayload($version),
            jurisdictionId: $version->rule?->pack?->jurisdiction_id,
            subjectType: 'legal_rule_version',
            subjectId: (int) $version->id,
            subjectVersion: (string) $version->expression_digest,
        );
    }

    /**
     * Activate a version, on an approval granted for exactly this rule.
     *
     * The activation and the consumption of the approval are one transaction, and the predecessor is
     * closed in the same one. Half of this would leave §4's record of what authorised the act unable
     * to answer the only question it exists for.
     *
     * @return array{0: ?LegalRuleVersion, 1: list<string>}
     */
    public function activate(LegalRuleVersion $version, User $by, int $approvalId): array
    {
        return $this->held($version, function (LegalRuleVersion $version) use ($by, $approvalId): array {
            // Everything is asked of the row as it stands under its lock: what was looked at before
            // it was held may be another wording than the one that would go in force.
            $problems = $this->activationProblemsWith($version);

            if ($problems !== []) {
                return [null, $problems];
            }

            $live = LegalRuleVersion::query()
                ->where('legal_rule_id', $version->legal_rule_id)
                ->where('status', LegalRuleVersion::ACTIVE)
                ->whereKeyNot($version->id)
                ->lockForUpdate()
                ->first();

            if ($live !== null && (int) ($version->supersedes_id ?? 0) !== (int) $live->id) {
                return [null, ['another_version_is_live_and_this_does_not_supersede_it']];
            }

            [$consumed, $approvalProblems] = $this->approvals->consume(
                ApprovalOperation::RULE_ACTIVATE,
                $approvalId,
                $by,
                $this->activationPayload($version),
            );

            if ($consumed === null) {
                return [null, $approvalProblems];
            }

            if ($live !== null) {
                $live->forceFill([
                    'status' => LegalRuleVersion::SUPERSEDED,
                    'superseded_by_id' => $version->id,
                    'superseded_at' => now(),
                ])->save();
            }

            $version->forceFill([
                'status' => LegalRuleVersion::ACTIVE,
                'approval_id' => $consumed->id,
                'activated_at' => now(),
            ])->save();
            $place = $version->packVersion?->pack?->jurisdiction;
            $place === null || $this->outside->stands($place);

            return [$version->fresh(), []];
        });
    }

    /**
     * Do something to a version on its own row, read again under its lock.
     *
     * Whoever changes a version and whoever puts it in force wait for one another here, so that what
     * goes in force is what was checked and approved, down to its cases and the texts it cites.
     *
     * @template T
     *
     * @param  callable(LegalRuleVersion): T  $do
     * @return T
     */
    private function held(LegalRuleVersion $version, callable $do): mixed
    {
        return DB::transaction(static function () use ($version, $do): mixed {
            $row = LegalRuleVersion::query()->whereKey($version->id)->lockForUpdate()->firstOrFail();
            $answer = $do($row);
            // The caller's copy says what the row says, whatever it said before.
            $version->setRawAttributes($row->getAttributes(), true);

            return $answer;
        });
    }

    /** What was checked was the version with the cases and the texts it had, so it is read again. */
    private static function askForAnotherReview(LegalRuleVersion $version): void
    {
        if (in_array($version->status, [LegalRuleVersion::VERIFIED, LegalRuleVersion::REVIEWED], true)) {
            $version->forceFill(['status' => LegalRuleVersion::DRAFT, 'reviewed_by' => null, 'reviewed_at' => null]);
        }

        $version->save();
    }

    // ------------------------------------------------------------ simulation

    /**
     * Run a version against supplied evidence.
     *
     * The first place §9's yes/no/unknown becomes visible to a person, so it is deliberately available
     * for a version that is not in force: the point of a simulation is to see what a draft rule would
     * answer before anybody signs for it. What a simulation must never be is a figure presented as a
     * determination — the verdict carries the version's status so the screen can say which it is.
     *
     * @param  array<string, mixed>  $evidence
     * @return array{0: ?RuleVerdict, 1: list<string>}
     */
    public function simulate(LegalRuleVersion $version, array $evidence): array
    {
        if (! $version->digestMatches()) {
            return [null, ['digest_does_not_match_the_expression']];
        }

        try {
            return [$version->evaluate($evidence), []];
        } catch (\InvalidArgumentException) {
            // The expression stopped being valid while stored, which `digestMatches()` cannot see: the
            // digest is of whatever is there. Reported rather than raised as a 500.
            return [null, ['the_stored_expression_is_not_valid']];
        }
    }

    // ---------------------------------------------------------------- writing

    /**
     * The one place a rule version is created, whoever wrote it.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalRuleVersion, 1: list<string>}
     */
    private function write(
        LegalRule $rule,
        CountryPackVersion $packVersion,
        array $attributes,
        User $by,
        string $provenance,
        ?string $confidence,
    ): array {
        $problems = $this->versionProblemsWith($rule, $packVersion, $attributes);

        if ($problems !== []) {
            return [null, $problems];
        }

        $expression = $attributes['expression'];

        /** @var LegalRuleVersion $version */
        $version = LegalRuleVersion::query()->create([
            'legal_rule_id' => $rule->id,
            'country_pack_version_id' => $packVersion->id,
            'version_label' => trim((string) $attributes['version_label']),
            'status' => LegalRuleVersion::DRAFT,
            'expression' => $expression,
            // Computed here, never accepted from the caller. §4's "changes invalidate approval" holds
            // only while the digest is of what is actually stored.
            'expression_digest' => RuleExpression::digest($expression),
            'inputs' => $attributes['inputs'] ?? [],
            'outcome' => $attributes['outcome'] ?? [],
            'cases' => $attributes['cases'] ?? [],
            'effective_from' => $this->textOrNull($attributes['effective_from'] ?? null),
            'effective_to' => $this->textOrNull($attributes['effective_to'] ?? null),
            'provenance' => $provenance,
            'confidence' => $provenance === LegalRuleVersion::AI_PROPOSED ? $confidence : null,
            'supersedes_id' => $attributes['supersedes_id'] ?? null,
            'review_note' => $this->textOrNull($attributes['review_note'] ?? null),
            'recorded_by' => $by->id,
            'recorded_at' => now(),
        ]);

        return [$version, []];
    }

    private function textOrNull(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * Whether a `dated_by` names a rule that can actually date the filing or registration it is on.
     *
     * Same pack, because a deadline belongs to the regime that imposes the filing: a pack for one
     * country dating another country's return is not a link a reviewer would approve. Kind
     * `due_date`, because that is the only kind whose outcome states an anchor and an offset.
     *
     * @return list<string>
     */
    private function problemsWithDatingRule(LegalRule $rule, string $key): array
    {
        if (! in_array($rule->kind, [RuleOutcome::FILING_REQUIREMENT, RuleOutcome::REGISTRATION_THRESHOLD, RuleOutcome::EVENT_DUTY], true)) {
            // Unreachable through `RuleOutcome`, which allows the field on a filing, on a
            // registration limit and on what an event gives rise to. Kept so a later kind gaining
            // the field does not inherit the check by accident.
            return ['dated_by_is_not_for_this_kind:'.$rule->kind];
        }

        $dating = LegalRule::query()
            ->where('country_pack_id', $rule->country_pack_id)
            ->where('key', $key)
            ->first();

        if (! $dating instanceof LegalRule) {
            return ['dating_rule_not_in_this_pack:'.$key];
        }

        if ($dating->kind !== RuleOutcome::DUE_DATE) {
            return ['dating_rule_is_not_a_due_date_rule:'.$key];
        }

        return [];
    }

    private function isDate(string $value): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match) !== 1) {
            return false;
        }

        return checkdate((int) $match[2], (int) $match[3], (int) $match[1]);
    }
}
