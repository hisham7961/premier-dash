<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Worded;
use App\Models\Approval;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalEvidenceRequest;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What is on record for each jurisdiction, how far it was checked, and whether anybody signed for it.
 *
 * Adding a country certifies nothing. A signature is given by a qualified person for the file as it
 * stood, so it lapses when a text or a pack in the file changes, and it says so.
 */
final readonly class SourceCoverage
{
    public const UNKNOWN = 'unknown';

    public const UNCERTIFIED = 'uncertified';

    public const CERTIFIED = 'certified';

    public const LAPSED = 'lapsed';

    public const STATES = [self::UNKNOWN, self::UNCERTIFIED, self::CERTIFIED, self::LAPSED];

    public function __construct(private ApprovalGate $gate) {}

    /**
     * @param  ?list<int>  $only  the places asked about, and every place where nobody named one
     * @return list<array<string, mixed>>
     */
    public function report(?array $only = null): array
    {
        $sources = LegalSource::query()->whereNotIn('review_state', [LegalSource::OBSERVED, LegalSource::REJECTED])->get();
        $inForce = LegalSourceVersion::query()
            ->where('status', LegalSourceVersion::ACCEPTED)
            ->whereIn('legal_source_id', $sources->modelKeys())
            ->orderBy('effective_from')
            ->get(['id', 'legal_source_id', 'verification_state'])
            ->keyBy('legal_source_id');
        $asked = LegalEvidenceRequest::query()->where('state', LegalEvidenceRequest::OPEN)->pluck('why', 'legal_source_id');
        $changes = LegalSourceChange::query()->open()->selectRaw('legal_source_id, count(*) as waiting')
            ->groupBy('legal_source_id')->pluck('waiting', 'legal_source_id');
        $uncompared = UncomparedTexts::rulesByPlace();
        $toSign = Approval::query()->forOperation(ApprovalOperation::JURISDICTION_CERTIFY)
            ->where('status', Approval::PENDING)->with('requester:id,name')->orderBy('id')->get()->keyBy('subject_id');

        return Jurisdiction::query()->when($only !== null, static fn ($places) => $places->whereKey($only))
            ->orderBy('country_code')->orderBy('level')->orderBy('name')->get()
            ->map(function (Jurisdiction $jurisdiction) use ($sources, $inForce, $asked, $changes, $uncompared, $toSign): array {
                $own = $sources->where('jurisdiction_id', $jurisdiction->id);
                $certification = $this->certificationOf($jurisdiction);
                $state = $own->isEmpty() ? self::UNKNOWN : ($certification['state'] ?? self::UNCERTIFIED);

                return [
                    'jurisdiction' => $jurisdiction->only(['id', 'code', 'level', 'name', 'name_ar', 'country_code', 'coverage_status']),
                    'state' => Worded::of('certification', $state),
                    'worded' => ['state' => Worded::of('certification_name', $state)],
                    'certification' => $certification,
                    'request' => self::stillAsksFor($toSign->get($jurisdiction->id), $jurisdiction),
                    'sources' => [
                        'total' => $own->count(),
                        'accepted' => $own->where('review_state', LegalSource::ACCEPTED)->count(),
                        'stale' => $own->filter(SourceHealth::isStale(...))->count(),
                        'not_watched' => $own->filter(static fn (LegalSource $s): bool => SourceHealth::of($s) === SourceHealth::NOT_WATCHED)->count(),
                    ],
                    'texts' => self::verification($own, $inForce),
                    // Rules that decide today on a text nobody has compared with the original.
                    'rules_on_uncompared_texts' => $uncompared[(int) $jurisdiction->id] ?? 0,
                    'changes_waiting' => (int) $own->sum(static fn (LegalSource $s): int => (int) ($changes[$s->id] ?? 0)),
                    'texts_asked_for' => $own->filter(static fn (LegalSource $s): bool => isset($asked[$s->id]))->count(),
                ];
            })
            ->values()
            ->all();
    }

    /** @return array{0: ?Approval, 1: list<string>} */
    public function requestCertification(Jurisdiction $jurisdiction, User $by, ?string $note = null): array
    {
        $payload = self::fileOf($jurisdiction);

        if ($payload['source_versions'] === []) {
            return [null, ['no_accepted_text_to_sign_for']];
        }

        return $this->gate->request(
            ApprovalOperation::JURISDICTION_CERTIFY,
            $by,
            $payload,
            jurisdictionId: (int) $jurisdiction->id,
            subjectType: 'jurisdiction',
            subjectId: (int) $jurisdiction->id,
            note: $note,
        );
    }

    /**
     * Sign for the file as it stands now.
     *
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function certify(Jurisdiction $jurisdiction, User $by, string $qualification, ?string $note = null): array
    {
        return DB::transaction(function () use ($jurisdiction, $by, $qualification, $note): array {
            $payload = self::fileOf($jurisdiction);
            $digest = ApprovalDigest::of($payload);
            $approval = $this->approvals($jurisdiction)
                ->whereIn('status', [Approval::PENDING, Approval::APPROVED])
                ->whereNull('consumed_at')
                ->where('payload_digest', $digest)
                ->get()
                ->first(fn (Approval $open): bool => $open->isPending() || $this->gate->stillGivenBy($open));

            if (! $approval instanceof Approval) {
                [$approval, $problems] = $this->requestCertification($jurisdiction, $by, $note);

                if (! $approval instanceof Approval) {
                    return [null, $problems];
                }
            }

            if ($approval->isPending()) {
                [$approval, $problems] = $this->gate->approve((int) $approval->id, $by, $digest, $note, $qualification);

                if (! $approval instanceof Approval) {
                    return [null, $problems];
                }
            }

            return $this->gate->consume(ApprovalOperation::JURISDICTION_CERTIFY, (int) $approval->id, $by, $payload, 'jurisdiction:'.$jurisdiction->id);
        });
    }

    /**
     * Every place somebody has signed for, with whether the signature still covers what is held.
     *
     * @return array<int, array{state: string, by: ?string, qualification: ?string, at: ?string, note: ?string}>
     */
    public function certifications(): array
    {
        $signed = Approval::query()
            ->forOperation(ApprovalOperation::JURISDICTION_CERTIFY)
            ->whereNotNull('consumed_at')
            ->distinct()
            ->pluck('subject_id');

        return Jurisdiction::query()->whereKey($signed)->get()
            ->mapWithKeys(fn (Jurisdiction $place): array => [(int) $place->id => $this->certificationOf($place)])
            ->filter()
            ->all();
    }

    /** @return ?array{state: string, by: ?string, qualification: ?string, at: ?string, note: ?string} */
    public function certificationOf(Jurisdiction $jurisdiction): ?array
    {
        $signed = $this->approvals($jurisdiction)->whereNotNull('consumed_at')->with('decider:id,name')->first();

        if (! $signed instanceof Approval) {
            return null;
        }

        return [
            'state' => hash_equals((string) $signed->payload_digest, ApprovalDigest::of(self::fileOf($jurisdiction)))
                ? self::CERTIFIED
                : self::LAPSED,
            'by' => $signed->decider?->name,
            'qualification' => $signed->decider_qualification,
            'at' => $signed->consumed_at?->toIso8601String(),
            'note' => $signed->decision_note,
        ];
    }

    /**
     * Who asked for a signature and when, unless the file has changed since they asked.
     *
     * @return ?array{id: int, asked_by: ?string, asked_at: ?string}
     */
    private static function stillAsksFor(?Approval $request, Jurisdiction $jurisdiction): ?array
    {
        if ($request === null || ! hash_equals((string) $request->payload_digest, ApprovalDigest::of(self::fileOf($jurisdiction)))) {
            return null;
        }

        return [
            'id' => (int) $request->id,
            'asked_by' => $request->requester?->name,
            'asked_at' => $request->requested_at?->toIso8601String(),
        ];
    }

    /**
     * Everything the signature covers, by digest: the texts in force and the packs that answer.
     *
     * @return array<string, mixed>
     */
    private static function fileOf(Jurisdiction $jurisdiction): array
    {
        return [
            'jurisdiction_id' => (int) $jurisdiction->id,
            'source_versions' => LegalSourceVersion::query()
                ->where('status', LegalSourceVersion::ACCEPTED)
                ->whereHas('source', fn ($q) => $q->where('jurisdiction_id', $jurisdiction->id)->where('review_state', LegalSource::ACCEPTED))
                ->orderBy('id')
                ->pluck('content_digest', 'id')
                ->all(),
            'pack_versions' => CountryPackVersion::query()
                ->where('status', CountryPackVersion::ACTIVE)
                ->whereHas('pack', fn ($q) => $q->real()->where('jurisdiction_id', $jurisdiction->id))
                ->orderBy('id')
                ->pluck('content_digest', 'id')
                ->all(),
        ];
    }

    /** @return Builder<Approval> */
    private function approvals(Jurisdiction $jurisdiction): Builder
    {
        return Approval::query()
            ->where('operation', ApprovalOperation::JURISDICTION_CERTIFY)
            ->where('subject_type', 'jurisdiction')
            ->where('subject_id', $jurisdiction->id)
            ->orderByDesc('id');
    }

    /**
     * Texts by how far they were checked. A source with no accepted text counts as unknown, because
     * a list of sources is not a list of laws somebody read.
     *
     * @param  Collection<int, LegalSource>  $sources
     * @param  Collection<int, LegalSourceVersion>  $inForce
     * @return array<string, int>
     */
    private static function verification(Collection $sources, Collection $inForce): array
    {
        $counts = array_fill_keys([...LegalSourceVersion::VERIFICATION_STATES, self::UNKNOWN], 0);

        foreach ($sources as $source) {
            $counts[$inForce->get($source->id)->verification_state ?? self::UNKNOWN]++;
        }

        return $counts;
    }
}
