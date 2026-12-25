<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Ai\Attachments\LegalTextReader;
use App\Domain\Support\Reading\Folded;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Keeper;
use App\Domain\Workforce\Knowledge\KnowledgeDesk;
use App\Domain\Workforce\Knowledge\OfficeDay;
use App\Domain\Workforce\Knowledge\ToKeep;
use App\Models\AiAttachment;
use App\Models\User;
use App\Models\WorkforceKnowledge;
use App\Models\WorkforceMaterial;
use App\Models\WorkforceOffice;
use Illuminate\Http\UploadedFile;

/**
 * The papers an office teaches from. A paper comes in, is read by the readers and the screen every file goes through,
 * is read by a person who puts its words right, and holds from a day on. From then on what matters of it is remembered
 * and its text is found by whoever it is meant for. It stays somebody's words: it gives no right and changes no rule.
 */
final readonly class Materials
{
    public const LONGEST = 200000;

    /** What is remembered of a paper where nobody put it shorter. */
    private const IN_SHORT = 1000;

    public function __construct(private Shelf $shelf, private Attachments $files, private LegalTextReader $reader, private Keeper $keeper, private KnowledgeDesk $knowledge, private OfficeDay $day) {}

    /**
     * @param  array{kind: string, title: string, language: string, needs?: list<string>, department_id?: int|null, role?: string|null, deployment_id?: int|null, replaces?: int|null}  $says
     * @return array{0: WorkforceMaterial|null, 1: list<string>}
     */
    public function add(WorkforceOffice $office, array $says, ?UploadedFile $file, ?string $text, User $by): array
    {
        [$whose, $problems] = $this->shelf->whose($says);
        $before = isset($says['replaces']) ? WorkforceMaterial::query()->find($says['replaces']) : null;
        $this->shelf->may($by, $office) || $problems = ['not_permitted'];
        isset($says['replaces']) && $before?->state !== WorkforceMaterial::APPROVED && $problems[] = 'nothing_to_replace';
        $file === null && trim((string) $text) === '' && $problems[] = 'a_paper_or_its_words';

        if ($problems !== []) {
            return [null, $problems];
        }

        // A group has no papers of its own: whoever enters its office holds every company of it, and so the first will do.
        $paper = $file === null ? null : $this->files->storeForLegalEntity($office->companyIds()[0], $by, [], $file);

        return [$this->shelf->make($office, $by, 'workforce.material.added', static fn (): WorkforceMaterial => WorkforceMaterial::query()->create([
            ...$whose, 'office_id' => $office->id, 'kind' => $says['kind'], 'title' => trim($says['title']), 'language' => $says['language'], 'needs' => array_values(array_unique($says['needs'] ?? [])),
            'version' => $before === null ? 1 : $before->version + 1, 'replaces_id' => $before?->id, 'attachment_id' => $paper?->id, 'text' => $paper === null ? trim((string) $text) : null, 'made_by' => $by->id,
        ])), []];
    }

    /** What the paper seems to say, for a person to hold beside it. @return array{state: string, text: string|null, flags: list<string>, cut_off: bool} */
    public function proposed(WorkforceMaterial $one): array
    {
        $paper = $one->attachment;

        if ($paper === null) {
            $screened = $this->reader->screen((string) $one->text);

            return ['state' => $one->text === null ? 'gone' : 'read', 'text' => $one->text, 'flags' => $screened->flags, 'cut_off' => false];
        }

        if ($paper->isQuarantined() || $paper->awaitsAScan()) {
            return ['state' => $paper->isQuarantined() ? 'quarantined' : 'awaits_a_scan', 'text' => null, 'flags' => [], 'cut_off' => false];
        }

        if ($paper->state !== AiAttachment::EXTRACTED) {
            return ['state' => in_array($paper->state, [AiAttachment::WAITING, AiAttachment::READING_QUEUED], true) ? 'being_read' : 'not_readable', 'text' => null, 'flags' => [], 'cut_off' => false];
        }

        $read = $this->reader->ofFile($paper);

        return ['state' => $read->words === null ? 'not_readable' : 'read', 'text' => $read->words, 'flags' => $read->flags, 'cut_off' => $read->truncated];
    }

    /**
     * A person has read it, and these are its words.
     *
     * @return list<string>
     */
    public function read(WorkforceMaterial $one, ?string $text, int $seen, User $by): array
    {
        return $this->shelf->change($one, $seen, $by, 'workforce.material.read', function (WorkforceMaterial $row) use ($text, $by): array {
            $words = trim($text ?? (string) ($row->text ?? $this->proposed($row)['text']));
            $problems = array_keys(array_filter([
                'state_moved' => ! in_array($row->state, [WorkforceMaterial::DRAFT, WorkforceMaterial::READ], true),
                'nothing_to_read' => $words === '',
                'too_long' => mb_strlen($words) > self::LONGEST,
            ]));

            if ($problems === []) {
                $screened = $this->reader->screen($words);
                $row->fill([
                    'state' => WorkforceMaterial::READ, 'text' => $screened->words ?? $words, 'flags' => $screened->flags, 'digest' => hash('sha256', $screened->words ?? $words),
                    'folded' => mb_substr(Folded::text($row->title.' '.($screened->words ?? $words)), 0, self::LONGEST), 'read_by' => $by->id, 'read_at' => now(),
                ]);
            }

            return $problems;
        });
    }

    /**
     * From this day on it is taught. The paper it takes the place of ends the day before.
     *
     * @return list<string>
     */
    public function approve(WorkforceMaterial $one, string $from, ?string $until, ?string $inShort, int $seen, User $by): array
    {
        return $this->shelf->change($one, $seen, $by, 'workforce.material.approved', function (WorkforceMaterial $row) use ($from, $until, $inShort, $by): array {
            if ($row->state !== WorkforceMaterial::READ) {
                return ['read_it_first'];
            }

            if ($until !== null && $until < $from) {
                return ['ends_before_it_begins'];
            }

            $office = WorkforceOffice::query()->findOrFail($row->office_id);
            $short = trim($inShort ?? mb_substr((string) $row->text, 0, self::IN_SHORT));
            // Of a role there is no place in the memory, so what is meant for one is remembered for the office and says for whom.
            [$layer, $visibility] = $row->department_id !== null ? [WorkforceKnowledge::OF_THE_WORK, 'department'] : ($row->deployment_id !== null ? [WorkforceKnowledge::OF_AN_EMPLOYEE, 'close'] : [WorkforceKnowledge::OF_THE_COMPANY, 'office']);
            [$kept, $problems] = $this->keeper->remember(ActingFor::person($by, $office), new ToKeep(
                kind: in_array($row->kind, ['procedure', 'policy', 'standard'], true) ? 'instruction' : 'fact', about: $row->title, text: $short,
                source: ['kind' => TaughtPapers::KEY, 'id' => (int) $row->id, 'title' => $row->title, 'version' => (string) $row->version, 'on' => $from], restsOn: $row->needs, until: $until,
                layer: $layer, departmentId: $row->department_id, deploymentId: $row->deployment_id, visibility: $visibility, language: $row->language, appliesTo: $row->role, from: $from,
                replaces: $row->replaces_id === null ? null : WorkforceMaterial::query()->whateverItNeeds()->whereKey($row->replaces_id)->value('knowledge_id'),
            ));

            if ($kept === null) {
                return $problems;
            }

            $row->fill(['state' => WorkforceMaterial::APPROVED, 'effective_from' => $from, 'until' => $until, 'approved_by' => $by->id, 'approved_at' => now(), 'knowledge_id' => $kept]);

            if ($row->replaces_id !== null) {
                WorkforceMaterial::query()->whateverItNeeds()->whereKey($row->replaces_id)->where('state', WorkforceMaterial::APPROVED)
                    ->update(['state' => WorkforceMaterial::ENDED, 'ended_by' => $by->id, 'ended_at' => now(), 'ended_why' => 'replaced']);
            }

            return [];
        });
    }

    /** @return list<string> */
    public function end(WorkforceMaterial $one, string $why, int $seen, User $by): array
    {
        return $this->shelf->change($one, $seen, $by, 'workforce.material.ended', function (WorkforceMaterial $row) use ($why, $by): array {
            if ($row->state === WorkforceMaterial::ENDED) {
                return ['state_moved'];
            }

            $kept = $row->knowledge_id === null ? null : WorkforceKnowledge::query()->find($row->knowledge_id);

            // What was remembered of it is no longer taught either. Whoever may not end that is told so before anything ends.
            if ($kept !== null && in_array($kept->state, ['approved', 'proposed'], true)) {
                $problems = $this->shelf->may($by, $kept->office()->firstOrFail(), Permissions::WORKFORCE_KNOWLEDGE) ? $this->knowledge->end($kept, $why, $by) : ['its_knowledge_is_not_yours_to_end'];

                if ($problems !== []) {
                    return $problems;
                }
            }

            $row->fill(['state' => WorkforceMaterial::ENDED, 'ended_by' => $by->id, 'ended_at' => now(), 'ended_why' => $why]);

            return [];
        });
    }

    /** How it stands today, where the calendar says more than the row. */
    public function standing(WorkforceMaterial $one, WorkforceOffice $office): string
    {
        $today = $this->day->of($office);

        return match (true) {
            $one->state !== WorkforceMaterial::APPROVED => $one->state,
            $one->effective_from !== null && $one->effective_from->toDateString() > $today => 'coming',
            $one->until !== null && $one->until->toDateString() < $today => 'ran_out',
            default => WorkforceMaterial::APPROVED,
        };
    }
}
