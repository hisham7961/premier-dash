<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Correspondence;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Legal\Documents\CorrespondenceThread;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Products\WordsAboutAPerson;
use App\Models\LegalCorrespondence;
use App\Models\LegalCorrespondenceDraft;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The only writer of the words of a reply.
 *
 * Every saving is a new version and nothing is overwritten, so the text an approval was given to is
 * still there when somebody asks what was sent. A reply is written while it is a draft. Once it is
 * approved the words are settled: changing them means a new reply, which starts from a copy and
 * needs its own approval.
 */
final class ReplyDrafts
{
    public const MOST_PARAGRAPHS = 60;

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly CorrespondenceThread $letters,
        private readonly StatementSupport $support,
        private readonly WordsAboutAPerson $words,
        private readonly ReplyComposer $composer = new ReplyComposer,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * Open a reply to a letter, with a first version put together from what is on file.
     *
     * One reply at a time. Asking again while one is still unsent gives back that one.
     *
     * @return array{0: LegalCorrespondence|null, 1: list<string>}
     */
    public function prepare(LegalCorrespondence $notice, User $by): array
    {
        if (! $this->entities->isGranted((int) $notice->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if ($notice->isOutgoing() || $notice->isTerminal()) {
            return [null, ['not_answerable:'.($notice->isOutgoing() ? 'our_letter' : (string) $notice->state)]];
        }

        return self::together(function () use ($notice, $by): array {
            // Held, so that two people pressing the button make one reply between them.
            LegalCorrespondence::query()->whereKey($notice->id)->lockForUpdate()->first();

            $open = $notice->replies()
                ->whereIn('state', CorrespondenceVocabulary::NOT_SENT)
                ->orderByDesc('id')
                ->first();

            if ($open instanceof LegalCorrespondence) {
                return [$open, []];
            }

            [$reply, $problems] = $this->letters->open([
                'legal_entity_id' => (int) $notice->legal_entity_id,
                'company_id' => $notice->company_id,
                'jurisdiction_id' => $notice->jurisdiction_id,
                'authority_id' => $notice->authority_id,
                'authority_reference' => $notice->authority_reference,
                'direction' => CorrespondenceVocabulary::OUTGOING,
                'classification' => (string) $notice->classification,
                'subject' => mb_substr('Reply: '.$notice->subject, 0, 255),
                'subject_ar' => mb_substr('رد: '.$notice->subject_ar, 0, 255),
                'replies_to_id' => (int) $notice->id,
            ], $by);

            if ($reply === null) {
                return [null, $problems];
            }

            [$draft, $problems] = $this->write($reply, $this->composer->compose($notice), LegalCorrespondenceDraft::COMPOSED, $by);

            return $draft === null ? [null, $problems] : [$reply, []];
        });
    }

    /**
     * Open a letter of ours that answers nobody's, with a first version of its words.
     *
     * @param  array<string, mixed>  $attributes  what it is about and whom it goes to
     * @param  list<array<string, mixed>>  $paragraphs
     * @param  string  $composer  which composer put them together, and which version of it
     * @return array{0: LegalCorrespondence|null, 1: list<string>}
     */
    public function begin(array $attributes, array $paragraphs, string $composer, User $by): array
    {
        return self::together(function () use ($attributes, $paragraphs, $composer, $by): array {
            [$letter, $problems] = $this->letters->open([...$attributes, 'direction' => CorrespondenceVocabulary::OUTGOING], $by);

            if ($letter === null) {
                return [null, $problems];
            }

            [$draft, $problems] = $this->write($letter, $paragraphs, LegalCorrespondenceDraft::COMPOSED, $by, composer: $composer);

            return $draft === null ? [null, $problems] : [$letter, []];
        });
    }

    /**
     * Save the words as they now stand.
     *
     * `$basedOn` is the version the writer had open. Where somebody else has saved since, their
     * words would be lost under these, so it is refused.
     *
     * @param  list<array<string, mixed>>  $paragraphs
     * @return array{0: LegalCorrespondenceDraft|null, 1: list<string>}
     */
    public function save(LegalCorrespondence $reply, array $paragraphs, int $basedOn, User $by): array
    {
        if (! $this->entities->isGranted((int) $reply->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if (count($paragraphs) > self::MOST_PARAGRAPHS) {
            return [null, ['too_many:paragraphs']];
        }

        return self::together(function () use ($reply, $paragraphs, $basedOn, $by): array {
            $held = LegalCorrespondence::query()->whereKey($reply->id)->lockForUpdate()->firstOrFail();

            if (! $held->isOutgoing()) {
                return [null, ['not_editable:received']];
            }

            if (! $held->isDraft()) {
                return [null, ['not_editable:'.(string) $held->state]];
            }

            $latest = $held->latestDraft()->first();

            if ((int) ($latest?->version ?? 0) !== $basedOn) {
                return [null, ['stale:draft']];
            }

            return $this->write($held, $paragraphs, LegalCorrespondenceDraft::WRITTEN, $by);
        });
    }

    /**
     * Take an approved reply back to be changed, as a new reply that starts from the same words.
     *
     * The approved one is withdrawn and keeps its history. The new one has no approval, so nothing
     * can be sent on the strength of the old one.
     *
     * @return array{0: LegalCorrespondence|null, 1: list<string>}
     */
    public function revise(LegalCorrespondence $reply, User $by): array
    {
        if ((string) $reply->state !== CorrespondenceVocabulary::APPROVED) {
            return [null, ['not_approved:reply']];
        }

        return self::together(function () use ($reply, $by): array {
            [$next, $problems] = $this->letters->open($reply->only([
                'legal_entity_id', 'company_id', 'jurisdiction_id', 'authority_id', 'authority_reference',
                'direction', 'classification', 'subject', 'subject_ar', 'legal_document_id', 'replies_to_id',
                'product_adverse_event_id', 'product_recall_id',
            ]), $by);

            if ($next === null) {
                return [null, $problems];
            }

            foreach ($reply->requirements()->get() as $item) {
                $item->replicate()->forceFill(['legal_correspondence_id' => $next->id])->save();
            }

            $words = $reply->latestDraft()->first()?->paragraphs;

            if ($words !== null) {
                // One of its sources may have been marked privileged or lost since. The words still open.
                [$draft, $problems] = $this->write($next, $words, LegalCorrespondenceDraft::WRITTEN, $by, carriedOver: true);

                if ($draft === null) {
                    return [null, $problems];
                }
            }

            [, $problems] = $this->letters->move($reply, CorrespondenceVocabulary::WITHDRAWN, $by);

            return [$next, $problems];
        });
    }

    /** The hash of the words themselves, which is what two versions are compared by. */
    public static function hashOf(array $paragraphs): string
    {
        return ApprovalDigest::of(['paragraphs' => array_map(
            static fn (array $paragraph): array => ['en' => $paragraph['text'] ?? null, 'ar' => $paragraph['text_ar'] ?? null],
            array_values($paragraphs),
        )]);
    }

    /**
     * Several steps or none of them: a problem in a later one undoes the ones before it.
     *
     * @template T
     *
     * @param  Closure(): array{0: T|null, 1: list<string>}  $steps
     * @return array{0: T|null, 1: list<string>}
     */
    private static function together(Closure $steps): array
    {
        DB::beginTransaction();

        try {
            $answer = $steps();
        } catch (Throwable $broken) {
            DB::rollBack();

            throw $broken;
        }

        if ($answer[1] !== []) {
            DB::rollBack();

            return [null, $answer[1]];
        }

        DB::commit();

        return $answer;
    }

    /**
     * Paragraphs nobody typed just now, each one that would say something about a person left as a place
     * to write in: an authority that names them in its question is answered without repeating it.
     *
     * @param  list<array<string, mixed>>  $paragraphs
     * @return list<array<string, mixed>>
     */
    private function withoutThePerson(LegalCorrespondence $reply, array $paragraphs, User $by): array
    {
        return array_map(fn (array $paragraph): array => $this->words->repeatInLetter($reply, CorrespondenceThread::wordsOf([$paragraph]), $by)
            ? ReplyComposer::gap('about_the_person')
            : $paragraph, $paragraphs);
    }

    /**
     * @param  list<array<string, mixed>>  $paragraphs
     * @return array{0: LegalCorrespondenceDraft|null, 1: list<string>}
     */
    private function write(
        LegalCorrespondence $reply,
        array $paragraphs,
        string $method,
        User $by,
        bool $carriedOver = false,
        string $composer = ReplyComposer::VERSION,
    ): array {
        if ($method === LegalCorrespondenceDraft::COMPOSED || $carriedOver) {
            $paragraphs = $this->withoutThePerson($reply, $paragraphs, $by);
        } elseif ($this->words->repeatInLetter($reply, CorrespondenceThread::wordsOf($paragraphs), $by)) {
            return [null, [CorrespondenceThread::ABOUT_A_PERSON]];
        }

        [$checked, $problems] = $this->support->check($reply, $paragraphs, $carriedOver);

        if ($problems !== []) {
            return [null, $problems];
        }

        $draft = LegalCorrespondenceDraft::query()->create([
            'legal_entity_id' => (int) $reply->legal_entity_id,
            'legal_correspondence_id' => (int) $reply->id,
            'version' => 1 + (int) LegalCorrespondenceDraft::query()->where('legal_correspondence_id', $reply->id)->max('version'),
            'method' => $method,
            'method_version' => $method === LegalCorrespondenceDraft::COMPOSED ? $composer : null,
            'paragraphs' => $checked,
            'text_sha256' => self::hashOf($checked),
            'unsupported' => StatementSupport::unsupportedAmong($checked),
            'gaps' => count(array_filter($checked, static fn (array $paragraph): bool => $paragraph['kind'] === StatementSupport::GAP)),
            'authored_by' => $by->id,
            'authored_at' => CarbonImmutable::now(),
        ]);

        $this->audit->log('legal.correspondence.draft_saved', $reply, [], [
            'legal_entity_id' => (int) $reply->legal_entity_id,
            'version' => (int) $draft->version,
            'method' => $method,
            'text_sha256' => (string) $draft->text_sha256,
            'unsupported' => (int) $draft->unsupported,
            'gaps' => (int) $draft->gaps,
        ], $by);

        // Whoever was asked to approve the earlier words is not left deciding on them.
        $this->letters->contentsChanged($reply, $by);

        return [$draft, []];
    }
}
