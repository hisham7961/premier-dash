<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Discovery\TellsOfTheLaw;
use App\Domain\Legal\Packs\PackDryRuns;
use App\Domain\Legal\Rules\RuleExpression;
use App\Models\Approval;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of the country packs, and the only thing that may say what a country's coverage is.
 *
 * Two jobs, and they are one job. A pack version carries what this platform believes about a topic of
 * a jurisdiction's law; `jurisdictions.coverage_status` says, for the whole jurisdiction, whether
 * there is anything here a figure may be shown against. §4:
 *
 * > No coverage means unknown, not 100% compliance.
 *
 * That sentence is true only while the field which says what is known is moved by the thing that
 * knows. So `coverage_status` is **derived** from the packs on every publication and withdrawal, and
 * it is unwritable everywhere else: {@see JurisdictionRegistry} refuses it from any payload with
 * `coverage_is_not_set_by_hand`, and `CoverageIsDerivedTest` holds the tree to exactly two writers —
 * the `unknown` a new jurisdiction is born with, and the derivation below — failing the build on any
 * third, which matters because `Jurisdiction` is `$guarded = ['id']` and nothing else would stop
 * one.
 *
 * ## What the registry refuses, and why it returns problems rather than throwing
 *
 * Every method answers `[result, problems]`. A curator filling in a pack should see everything wrong
 * with it at once, and an import should report every bad row rather than stopping at the first — the
 * same reason `LegalFactKey::problemsWith()` and `SourceRegistry` are shaped this way.
 *
 * ## Publication goes through the shared approval gate
 *
 * §29 lists `legal.country_pack.publish` as an approved operation, and §2 forbids a legal-only
 * workflow engine beside the shared one. So publication consumes an approval bound to a payload that
 * names the version and its digest: if the pack moves between the request and the publication, the
 * digest moves with it and the approval no longer matches. The database agrees independently —
 * `country_pack_versions_active_is_approved` refuses an active row that names no approval — so the
 * gate is the process and the constraint is the floor.
 */
final class CountryPackRegistry
{
    /**
     * How advanced a version's status is, for deriving coverage.
     *
     * `superseded` is absent deliberately: a superseded version is history, and a pack whose only
     * version has been replaced by nothing holds nothing in force. `unavailable` and `unsupported`
     * are absent because they are not degrees of coverage — they are answers about why there is none,
     * and they are read separately below.
     *
     * @var array<string, int>
     */
    private const COVERAGE_RANK = [
        CountryPackVersion::RESEARCHED => 1,
        CountryPackVersion::DRAFT => 2,
        CountryPackVersion::VERIFIED => 3,
        CountryPackVersion::REVIEWED => 4,
        CountryPackVersion::ACTIVE => 5,
    ];

    /** A pack code is referenced in imports and in support conversations, so it is readable or nothing. */
    private const CODE_SHAPE = '/^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$/';

    public function __construct(private readonly ApprovalGate $approvals, private readonly TellsOfTheLaw $outside) {}

    // ------------------------------------------------------------------ packs

    /**
     * What is wrong with these pack attributes, or an empty list.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function packProblemsWith(array $attributes, ?CountryPack $existing = null): array
    {
        $problems = [];

        $jurisdictionId = $existing === null
            ? ($attributes['jurisdiction_id'] ?? null)
            : $existing->jurisdiction_id;

        if ($existing === null && ! Jurisdiction::query()->whereKey($jurisdictionId)->exists()) {
            $problems[] = 'unknown:jurisdiction_id';
        }

        if (array_key_exists('jurisdiction_id', $attributes)
            && $existing !== null
            && (int) $attributes['jurisdiction_id'] !== (int) $existing->jurisdiction_id) {
            // Moving a pack between countries would move every rule and every citation under it to a
            // jurisdiction nobody reviewed them for. The way to cover another country is another pack.
            $problems[] = 'a_pack_does_not_change_country';
        }

        $topic = $existing === null ? ($attributes['topic'] ?? null) : ($attributes['topic'] ?? $existing->topic);

        if (! is_string($topic) || ! in_array($topic, CountryPack::TOPICS, true)) {
            $problems[] = 'unknown:topic';
        }

        if ($existing !== null && array_key_exists('topic', $attributes) && $attributes['topic'] !== $existing->topic) {
            // The topic is what a reviewer is qualified for. Changing it would carry their approval of
            // a VAT rule over to a corporate tax rule they never read.
            $problems[] = 'a_pack_does_not_change_topic';
        }

        if ($existing !== null
            && array_key_exists('test_only', $attributes)
            && (bool) $attributes['test_only'] !== (bool) $existing->test_only) {
            // §33's M2 acceptance keeps "synthetic rules tested" and "real rules have official
            // evidence" apart. They stay apart because there is no flag to flip: a synthetic pack is a
            // different row, and the citation trigger exempts it precisely because it has no official
            // text behind it to cite.
            $problems[] = 'a_synthetic_pack_does_not_become_a_real_one';
        }

        $code = $attributes['code'] ?? $existing?->code;

        if (! is_string($code) || preg_match(self::CODE_SHAPE, $code) !== 1) {
            $problems[] = 'malformed:code';
        } else {
            $taken = CountryPack::query()
                ->where('code', $code)
                ->when($existing !== null, fn ($q) => $q->whereKeyNot($existing?->id))
                ->exists();

            if ($taken) {
                $problems[] = 'already_taken:code';
            }
        }

        foreach (['title', 'title_ar'] as $field) {
            $value = $attributes[$field] ?? $existing?->{$field};

            if (! is_string($value) || trim($value) === '') {
                // Both languages, always. §3 asks for Arabic and English throughout, and a pack titled
                // in one of them is a pack half of this platform's readers meet untitled.
                $problems[] = 'missing:'.$field;
            } elseif (mb_strlen(trim($value)) > 255) {
                $problems[] = 'too_long:'.$field;
            }
        }

        if (is_string($topic) && in_array($topic, CountryPack::TOPICS, true) && $existing === null) {
            $duplicate = CountryPack::query()
                ->where('jurisdiction_id', $jurisdictionId)
                ->where('topic', $topic)
                ->where('test_only', (bool) ($attributes['test_only'] ?? false))
                ->exists();

            if ($duplicate) {
                $problems[] = 'already_covered:topic';
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * Create a pack. It holds no law: that arrives as a version.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?CountryPack, 1: list<string>}
     */
    public function createPack(array $attributes, User $by): array
    {
        $problems = $this->packProblemsWith($attributes);

        if ($problems !== []) {
            return [null, $problems];
        }

        /** @var CountryPack $pack */
        $pack = CountryPack::query()->create([
            'jurisdiction_id' => (int) $attributes['jurisdiction_id'],
            'topic' => (string) $attributes['topic'],
            'code' => (string) $attributes['code'],
            'title' => trim((string) $attributes['title']),
            'title_ar' => trim((string) $attributes['title_ar']),
            'test_only' => (bool) ($attributes['test_only'] ?? false),
            'notes' => $this->textOrNull($attributes['notes'] ?? null),
            'created_by' => $by->id,
        ]);

        return [$pack, []];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?CountryPack, 1: list<string>}
     */
    public function updatePack(CountryPack $pack, array $attributes): array
    {
        $problems = $this->packProblemsWith($attributes, $pack);

        if ($problems !== []) {
            return [null, $problems];
        }

        $writable = [];

        foreach (['code', 'title', 'title_ar'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $writable[$field] = trim((string) $attributes[$field]);
            }
        }

        if (array_key_exists('notes', $attributes)) {
            $writable['notes'] = $this->textOrNull($attributes['notes']);
        }

        if ($writable !== []) {
            $pack->forceFill($writable)->save();
        }

        return [$pack->fresh(), []];
    }

    // --------------------------------------------------------- pack versions

    /**
     * What is wrong with these version attributes, or an empty list.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function versionProblemsWith(CountryPack $pack, array $attributes, ?CountryPackVersion $existing = null): array
    {
        $problems = [];

        $label = $attributes['version_label'] ?? $existing?->version_label;

        if (! is_string($label) || trim($label) === '' || mb_strlen($label) > 64) {
            $problems[] = 'malformed:version_label';
        } else {
            $taken = CountryPackVersion::query()
                ->where('country_pack_id', $pack->id)
                ->where('version_label', trim($label))
                ->when($existing !== null, fn ($q) => $q->whereKeyNot($existing?->id))
                ->exists();

            if ($taken) {
                $problems[] = 'already_taken:version_label';
            }
        }

        foreach (['published_on', 'effective_from', 'effective_to'] as $field) {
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

        if (array_key_exists('status', $attributes)) {
            // A version's status is moved by publishing, withdrawing or superseding it, each of which
            // records who did it and on what authority. Setting it directly would be the one way to
            // reach `active` without an approval, which is exactly what §29 is for.
            $problems[] = 'status_is_not_set_by_hand';
        }

        foreach (['approval_id', 'activated_by', 'activated_at', 'recorded_by'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $problems[] = 'not_writable:'.$field;
            }
        }

        if (array_key_exists('supersedes_id', $attributes) && $attributes['supersedes_id'] !== null) {
            $predecessor = CountryPackVersion::query()->whereKey($attributes['supersedes_id'])->first();

            if ($predecessor === null || (int) $predecessor->country_pack_id !== (int) $pack->id) {
                // A version may only supersede one of its own pack's. Across packs it would be a
                // corporate tax version closing a VAT one.
                $problems[] = 'unknown:supersedes_id';
            } elseif ($existing !== null && (int) $predecessor->id === (int) $existing->id) {
                $problems[] = 'cannot_supersede_itself';
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * Record a version. It is a draft: recording what a law says is not publishing it.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?CountryPackVersion, 1: list<string>}
     */
    public function recordVersion(CountryPack $pack, array $attributes, User $by): array
    {
        $problems = $this->versionProblemsWith($pack, $attributes);

        if ($problems !== []) {
            return [null, $problems];
        }

        /** @var CountryPackVersion $version */
        $version = CountryPackVersion::query()->create([
            'country_pack_id' => $pack->id,
            'version_label' => trim((string) $attributes['version_label']),
            'status' => CountryPackVersion::DRAFT,
            'published_on' => $this->textOrNull($attributes['published_on'] ?? null),
            'effective_from' => $this->textOrNull($attributes['effective_from'] ?? null),
            'effective_to' => $this->textOrNull($attributes['effective_to'] ?? null),
            'summary' => $this->textOrNull($attributes['summary'] ?? null),
            'summary_ar' => $this->textOrNull($attributes['summary_ar'] ?? null),
            'supersedes_id' => $attributes['supersedes_id'] ?? null,
            'recorded_by' => $by->id,
            'recorded_at' => now(),
        ]);

        return [$version, []];
    }

    /**
     * Correct a version nobody has published: its name, its dates and what it says about itself.
     *
     * It goes back to being a draft. What was checked was the version as it stood.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?CountryPackVersion, 1: list<string>}
     */
    public function reviseVersion(CountryPackVersion $version, array $attributes): array
    {
        return $this->held($version, function (CountryPackVersion $version) use ($attributes): array {
            if ($version->isReadable()) {
                return [null, [$version->isActive() ? 'already_published' : 'what_was_in_force_stays_as_it_was']];
            }

            $problems = $this->versionProblemsWith($version->pack()->firstOrFail(), $attributes, $version);

            if ($problems !== []) {
                return [null, $problems];
            }

            $written = ['status' => CountryPackVersion::DRAFT, 'reviewed_by' => null, 'reviewed_at' => null];

            foreach (['version_label', 'published_on', 'effective_from', 'effective_to', 'summary', 'summary_ar'] as $field) {
                if (array_key_exists($field, $attributes)) {
                    $written[$field] = $this->textOrNull($attributes[$field]);
                }
            }

            if (array_key_exists('supersedes_id', $attributes)) {
                $written['supersedes_id'] = $attributes['supersedes_id'];
            }

            $version->forceFill($written)->save();
            $this->refreshCoverage($version);

            return [$version->fresh(), []];
        });
    }

    /**
     * Move a version along the states that need no authority: researched, draft, verified, reviewed.
     *
     * `active` is deliberately not reachable here. Reaching it is publication, which consumes an
     * approval, and a status-setting method that could also publish would be the hole §29 exists to
     * close.
     *
     * @return array{0: ?CountryPackVersion, 1: list<string>}
     */
    public function markVersion(CountryPackVersion $version, string $status, User $by, ?string $note = null): array
    {
        return $this->held($version, function (CountryPackVersion $version) use ($status, $by, $note): array {
            $reachable = [
                CountryPackVersion::RESEARCHED,
                CountryPackVersion::DRAFT,
                CountryPackVersion::VERIFIED,
                CountryPackVersion::REVIEWED,
                CountryPackVersion::UNAVAILABLE,
                CountryPackVersion::UNSUPPORTED,
            ];

            if (! in_array($status, $reachable, true)) {
                return [null, ['not_reachable_without_an_approval:'.$status]];
            }

            if ($version->isActive()) {
                // Taking a published version back is a withdrawal, which records a reason. Demoting it to
                // draft would leave the figures already computed from it with nothing behind them and
                // nothing saying why.
                return [null, ['already_published']];
            }

            if ($version->isReadable()) {
                // Replaced or withdrawn, it still says what the law was while it was in force.
                return [null, ['what_was_in_force_stays_as_it_was']];
            }

            $version->forceFill([
                'status' => $status,
                'status_note' => $note,
                'reviewed_by' => in_array($status, [CountryPackVersion::VERIFIED, CountryPackVersion::REVIEWED], true)
                    ? $by->id
                    : $version->reviewed_by,
                'reviewed_at' => in_array($status, [CountryPackVersion::VERIFIED, CountryPackVersion::REVIEWED], true)
                    ? now()
                    : $version->reviewed_at,
            ])->save();

            $this->refreshCoverage($version);

            return [$version->fresh(), []];
        });
    }

    /**
     * The payload an approval to publish this version must be bound to.
     *
     * §4 requires an approval "specific to recipient, payload, company, jurisdiction, version, expiry
     * and operation", and that "changes invalidate approval". The digest is of what the pack actually
     * holds — its rules and their expressions — so a rule added or edited between the request and the
     * publication moves the digest and the approval stops matching. It is computed here, never taken
     * from the caller: a checksum somebody else calculated is a claim about a checksum.
     *
     * @return array<string, mixed>
     */
    public function publicationPayload(CountryPackVersion $version): array
    {
        return [
            'country_pack_id' => (int) $version->country_pack_id,
            'version_id' => (int) $version->id,
            'version_label' => (string) $version->version_label,
            'content_digest' => $this->contentDigest($version),
            'effective_from' => $version->effective_from?->toDateString(),
            'effective_to' => $version->effective_to?->toDateString(),
            'rule_versions' => $this->ruleVersionIds($version),
            // What came of trying it out, so that whoever signs is told how much of it was tried.
            ...self::triedOut($version),
        ];
    }

    /** @return array{cases_passed: int, rules_without_cases: int}|array{} */
    private static function triedOut(CountryPackVersion $version): array
    {
        $run = PackDryRuns::last($version);

        return $run === null ? [] : [
            'cases_passed' => (int) $run->cases_passed,
            'rules_without_cases' => (int) $run->rules_without_cases,
        ];
    }

    /**
     * A digest of everything in this version a reviewer is approving.
     *
     * The rule versions it carries, each by its own expression digest and its outcome. Not the pack's
     * title or summary: those are description, and a reviewer re-reading a pack because somebody fixed
     * a typo in its summary is a reviewer learning to click through.
     */
    public function contentDigest(CountryPackVersion $version): string
    {
        $rules = LegalRuleVersion::query()
            ->where('country_pack_version_id', $version->id)
            ->orderBy('id')
            ->get(['id', 'legal_rule_id', 'version_label', 'status', 'expression_digest', 'inputs', 'outcome', 'cases', 'effective_from', 'effective_to']);

        $material = $rules->map(static fn (LegalRuleVersion $rule): array => [
            'rule_id' => (int) $rule->legal_rule_id,
            'label' => (string) $rule->version_label,
            'status' => (string) $rule->status,
            'expression' => (string) $rule->expression_digest,
            // The same §4 gap `LegalRuleRegistry::activationPayload()` had, one level up: a
            // reviewer publishing a pack was approving each rule's expression and not the
            // declarations it reads, and `inputs` is mutable until a version is active. A rule
            // whose `fact_key` moved from `licensed_activity` to `actual_activity` asks a different
            // question of the business while every digest a reviewer saw stays identical.
            'inputs' => RuleExpression::digest($rule->inputs),
            'outcome' => $rule->outcome,
            'cases' => RuleExpression::digest($rule->cases ?? []),
            'from' => $rule->effective_from?->toDateString(),
            'to' => $rule->effective_to?->toDateString(),
        ])->all();

        return hash('sha256', (string) json_encode([
            'version_label' => (string) $version->version_label,
            'effective_from' => $version->effective_from?->toDateString(),
            'effective_to' => $version->effective_to?->toDateString(),
            'rules' => $material,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Ask for permission to publish. Returns the approval to be decided, not a publication.
     *
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function requestPublication(CountryPackVersion $version, User $by): array
    {
        $problems = $this->publicationProblemsWith($version);

        if ($problems !== []) {
            return [null, $problems];
        }

        return $this->approvals->request(
            ApprovalOperation::COUNTRY_PACK_PUBLISH,
            $by,
            $this->publicationPayload($version),
            jurisdictionId: $version->pack?->jurisdiction_id,
            subjectType: 'country_pack_version',
            subjectId: (int) $version->id,
            subjectVersion: $this->contentDigest($version),
        );
    }

    /**
     * What stands in the way of publishing this version, or an empty list.
     *
     * @return list<string>
     */
    public function publicationProblemsWith(CountryPackVersion $version): array
    {
        $problems = [];

        if ($version->isActive()) {
            return ['already_published'];
        }

        if (! in_array($version->status, [CountryPackVersion::VERIFIED, CountryPackVersion::REVIEWED], true)) {
            // §4's chain is research, draft, verify, review, publish. Publishing a draft would make the
            // review optional, and a reviewer's signature is the only thing standing between a model's
            // reading of a law and a figure somebody files.
            $problems[] = 'not_reviewed';
        }

        if ($version->effective_from === null) {
            // §1 forbids inventing the date an obligation starts. A version in force from no particular
            // day makes every date it feeds a guess.
            $problems[] = 'missing:effective_from';
        }

        $rules = LegalRuleVersion::query()->where('country_pack_version_id', $version->id)->count();

        if ($rules === 0) {
            // A published pack with no rules reads as "this topic is covered" and answers nothing.
            // §4's "No coverage means unknown" is defeated as much by an empty pack as by a missing one.
            return ($version->pack?->isSynthetic() ?? false) ? $problems : [...$problems, 'carries_no_rules'];
        }

        // A rule that was put in force before its texts had to be compared would come to decide here
        // for the first time. The text can still be compared, and that is what is asked for.
        if (! ($version->pack?->isSynthetic() ?? false) && $version->ruleVersions()->where('status', LegalRuleVersion::ACTIVE)
            ->whereHas('sourceVersions', static fn ($text) => $text->whereIn('legal_source_versions.status', LegalSourceVersion::CITABLE)->notVerified())
            ->exists()) {
            $problems[] = 'carries_a_rule_on_a_text_nobody_compared';
        }

        // Last, because it is the last thing done: a version nobody tried out, tried out in another
        // wording, or that failed one of its own cases is not put in force.
        return [...$problems, ...PackDryRuns::problemsWith($version)];
    }

    /**
     * Publish a version, on an approval granted for exactly this content.
     *
     * One transaction, as `SourceRegistry::accept()` is: an approval spent against a version that did
     * not become active, or a version made active on an approval never spent, would leave §4's record
     * of what authorised the act unable to answer the only question it exists for.
     *
     * The predecessor is closed in the same transaction, and the jurisdiction's coverage is re-derived
     * from the packs afterwards — never set to a value the caller chose.
     *
     * @return array{0: ?CountryPackVersion, 1: list<string>}
     */
    public function publish(CountryPackVersion $version, User $by, int $approvalId): array
    {
        [$published, $refused] = $this->held($version, function (CountryPackVersion $version) use ($by, $approvalId): array {
            // Everything is asked of the row as it stands under its lock: its days, its rules and
            // their cases may have moved since it was looked at.
            $problems = $this->publicationProblemsWith($version);

            if ($problems !== []) {
                // An approval was given for the wording that was tried out. Once that moved, neither
                // the run nor the approval is of this one, and a reader told only of the first would
                // try it out again and be refused a second time.
                return [null, in_array('dry_run_is_stale', $problems, true) && $this->wasGivenForOtherRules($version, $approvalId)
                    ? [...$problems, 'digest_mismatch']
                    : $problems];
            }

            $live = CountryPackVersion::query()
                ->where('country_pack_id', $version->country_pack_id)
                ->where('status', CountryPackVersion::ACTIVE)
                ->whereKeyNot($version->id)
                ->lockForUpdate()
                ->first();

            if ($live !== null && (int) ($version->supersedes_id ?? 0) !== (int) $live->id) {
                // The partial unique index refuses two active versions, but it cannot say which of
                // them was meant. Making the supersession explicit is how the replacement says what
                // it replaces.
                return [null, ['another_version_is_live_and_this_does_not_supersede_it']];
            }

            [$consumed, $approvalProblems] = $this->approvals->consume(
                ApprovalOperation::COUNTRY_PACK_PUBLISH,
                $approvalId,
                $by,
                $this->publicationPayload($version),
            );

            if ($consumed === null) {
                return [null, $approvalProblems];
            }

            if ($live !== null) {
                $live->forceFill([
                    'status' => CountryPackVersion::SUPERSEDED,
                    'superseded_by_id' => $version->id,
                ])->save();
            }

            // One that was taken back had nothing in its place, and this is what came after it. Without
            // the link both would claim the days they share, and those days would go on reading as
            // withdrawn however many versions were approved since.
            CountryPackVersion::query()
                ->where('country_pack_id', $version->country_pack_id)
                ->whereNotNull('withdrawn_at')
                ->whereNull('superseded_by_id')
                ->whereKeyNot($version->id)
                ->update(['superseded_by_id' => $version->id]);

            $version->forceFill([
                'status' => CountryPackVersion::ACTIVE,
                'approval_id' => $consumed->id,
                'activated_by' => $by->id,
                'activated_at' => now(),
                'content_digest' => $this->contentDigest($version),
            ])->save();

            return [$version, []];
        });

        if ($published === null) {
            return [null, $refused];
        }

        $this->refreshCoverage($published);
        $this->tell($published);

        return [$published->fresh(), []];
    }

    /**
     * Do something to a version on its own row, read again under its lock: whoever changes it and
     * whoever publishes it wait for one another here.
     *
     * @template T
     *
     * @param  callable(CountryPackVersion): T  $do
     * @return T
     */
    private function held(CountryPackVersion $version, callable $do): mixed
    {
        return DB::transaction(static function () use ($version, $do): mixed {
            $row = CountryPackVersion::query()->whereKey($version->id)->lockForUpdate()->firstOrFail();
            $answer = $do($row);
            // The caller's copy says what the row says, whatever it said before.
            $version->setRawAttributes($row->getAttributes(), true);

            return $answer;
        });
    }

    /** Of an approval that is there. One that is not was given for nothing. */
    private function wasGivenForOtherRules(CountryPackVersion $version, int $approvalId): bool
    {
        $digest = Approval::query()->whereKey($approvalId)->value('payload_digest');

        return is_string($digest) && ! $this->approvals->covers($digest, $this->publicationPayload($version));
    }

    /**
     * Withdraw a published version, with a reason.
     *
     * The reason is a column rather than an audit entry alone, because a reader meeting a topic that
     * used to have an answer is owed the reason in the same place as the absence. §30 forbids silent
     * retroactive rewriting; a withdrawal is the opposite of silent.
     *
     * @return array{0: ?CountryPackVersion, 1: list<string>}
     */
    public function withdrawVersion(CountryPackVersion $version, User $by, string $reason): array
    {
        if (! $version->isActive()) {
            return [null, ['not_published']];
        }

        if (trim($reason) === '') {
            return [null, ['missing:withdrawal_reason']];
        }

        $version->forceFill([
            'status' => CountryPackVersion::SUPERSEDED,
            'withdrawal_reason' => trim($reason),
            'withdrawn_at' => now(),
        ])->save();

        $this->refreshCoverage($version);
        $this->tell($version);

        return [$version->fresh(), []];
    }

    /** Whoever outside of the law works with what is in force there. An invented place is nobody's. */
    private function tell(CountryPackVersion $version): void
    {
        $place = $version->pack?->jurisdiction;
        $place === null || $this->outside->stands($place);
    }

    // --------------------------------------------------------------- coverage

    /**
     * What this jurisdiction's coverage actually is, read from its packs.
     *
     * The highest state any **real** pack version has reached. A synthetic pack contributes nothing:
     * a fixture must never make a country look researched, which is the whole reason `test_only` is
     * part of a pack's identity.
     *
     * It answers "is there anything here a figure may be shown against", not "is this country fully
     * covered". Per-topic truth lives in the pack versions themselves, and per-rule truth in the rule
     * versions — `hasCoverage()` gates the jurisdiction, and each rule's own status gates the rule.
     * A country with one active VAT pack reads `active` and has no corporate tax answer at all, which
     * is why §4's sentence is about the *absence* of coverage rather than its presence.
     */
    public function coverageFor(Jurisdiction $jurisdiction): string
    {
        $statuses = CountryPackVersion::query()
            ->whereIn('country_pack_id', CountryPack::query()
                ->real()
                ->where('jurisdiction_id', $jurisdiction->id)
                ->select('id'))
            ->distinct()
            ->pluck('status')
            ->all();

        if ($statuses === []) {
            return Jurisdiction::COVERAGE_UNKNOWN;
        }

        $best = null;
        $bestRank = 0;

        foreach ($statuses as $status) {
            $rank = self::COVERAGE_RANK[$status] ?? 0;

            if ($rank > $bestRank) {
                $bestRank = $rank;
                $best = (string) $status;
            }
        }

        if ($best !== null) {
            return $best;
        }

        // Nothing ranked: every version is superseded, unavailable or unsupported. A deliberate
        // decision not to cover a topic is an answer and outranks a text nobody could obtain, which
        // outranks a pack whose only version was replaced by nothing.
        foreach ([CountryPackVersion::UNSUPPORTED, CountryPackVersion::UNAVAILABLE] as $answer) {
            if (in_array($answer, $statuses, true)) {
                return $answer;
            }
        }

        return Jurisdiction::COVERAGE_UNKNOWN;
    }

    /**
     * Re-derive and store the coverage of the jurisdiction this version belongs to.
     *
     * The only statement in the codebase that *moves* `jurisdictions.coverage_status`; the only other
     * writer is the `unknown` {@see JurisdictionRegistry::create()} stamps on a jurisdiction that has
     * no packs yet. Called after every change that could move it, and it writes only when the derived
     * value differs — so an unchanged publication does not touch the row or its `updated_at`, and the
     * audit trail never shows coverage moving on a day it did not.
     */
    public function refreshCoverage(CountryPackVersion $version): ?string
    {
        $jurisdiction = $version->pack?->jurisdiction;

        if ($jurisdiction === null) {
            return null;
        }

        $derived = $this->coverageFor($jurisdiction);

        if ($derived !== $jurisdiction->coverage_status) {
            $jurisdiction->forceFill(['coverage_status' => $derived])->save();
        }

        return $derived;
    }

    // ---------------------------------------------------------------- helpers

    /** @return list<int> */
    private function ruleVersionIds(CountryPackVersion $version): array
    {
        return LegalRuleVersion::query()
            ->where('country_pack_version_id', $version->id)
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    private function textOrNull(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function isDate(string $value): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match) !== 1) {
            return false;
        }

        return checkdate((int) $match[2], (int) $match[3], (int) $match[1]);
    }
}
