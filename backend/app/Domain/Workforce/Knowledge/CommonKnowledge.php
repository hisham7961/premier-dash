<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Minimiser;
use App\Domain\Support\Redactor;
use App\Models\AuditLog;
use App\Models\LegalEntity;
use App\Models\StrategyBrand;
use App\Models\StrategyParty;
use App\Models\User;
use App\Models\WorkforcePublicKnowledge;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * What everybody may know. It becomes common after a person who runs the center has read it, and only if it names no
 * company, brand, person or secret this platform knows of. Who proposed it stands on the trail and not in the row.
 */
final readonly class CommonKnowledge
{
    public function __construct(private LegalEntityContext $entities, private AuditLogger $audit) {}

    /**
     * @param  array{kind: string, title_en: string, title_ar: string, text_en: string, text_ar: string, source_name: string, source_url?: string|null, as_of: string, valid_until?: string|null, replaces_id?: int|null}  $what
     * @return array{0: int|null, 1: list<string>}
     */
    public function propose(array $what, User $by): array
    {
        $what = array_map(static fn (mixed $one): mixed => is_string($one) ? trim($one) : $one, $what);
        $problems = $this->problems($what, $by);

        if (($what['replaces_id'] ?? null) !== null && ! WorkforcePublicKnowledge::query()->where('state', WorkforcePublicKnowledge::APPROVED)->whereKey($what['replaces_id'])->exists()) {
            $problems[] = 'not_found';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        try {
            return DB::transaction(function () use ($what, $by): array {
                $its = WorkforcePublicKnowledge::query()->create($what + [
                    'folded' => Words::line($what['title_en'], $what['title_ar'], $what['text_en'], $what['text_ar']), 'digest' => Words::digest($what['title_en'].$what['title_ar'], $what['text_en'].$what['text_ar']),
                ]);
                $this->audit->log('workforce.public_knowledge.proposed', $its, [], ['kind' => $its->kind], $by);

                return [(int) $its->id, []];
            });
        } catch (UniqueConstraintViolationException) {
            return [null, ['said_already']];
        }
    }

    /** @return list<string> */
    public function decide(WorkforcePublicKnowledge $one, bool $agrees, User $by): array
    {
        return DB::transaction(function () use ($one, $agrees, $by): array {
            $held = WorkforcePublicKnowledge::query()->lockForUpdate()->findOrFail($one->id);

            if ($held->state !== WorkforcePublicKnowledge::PROPOSED) {
                return ['decided_already'];
            }

            $isOwn = self::ownOf([(int) $held->id], $by) !== [];
            $problems = $agrees ? [...($isOwn && ! $by->actsAsOwner() ? ['not_ones_own'] : []), ...$this->problems($held->only(['title_en', 'title_ar', 'text_en', 'text_ar', 'source_name', 'source_url']), $by)] : [];
            $former = $agrees && $held->replaces_id !== null ? WorkforcePublicKnowledge::query()->lockForUpdate()->find($held->replaces_id) : null;

            if ($former !== null && $former->state !== WorkforcePublicKnowledge::APPROVED) {
                $problems[] = 'replaced_already';
            }

            if ($problems !== []) {
                return $problems;
            }

            $held->forceFill(['state' => $agrees ? WorkforcePublicKnowledge::APPROVED : WorkforcePublicKnowledge::REFUSED, 'decided_at' => now()])->save();
            $former?->forceFill(['state' => WorkforcePublicKnowledge::REPLACED])->save();
            $this->audit->log($agrees ? 'workforce.public_knowledge.approved' : 'workforce.public_knowledge.refused', $held, [], ['kind' => $held->kind], $by);

            return [];
        });
    }

    /** It is common no longer. @return list<string> */
    public function withdraw(WorkforcePublicKnowledge $one, User $by): array
    {
        return DB::transaction(function () use ($one, $by): array {
            $held = WorkforcePublicKnowledge::query()->lockForUpdate()->findOrFail($one->id);

            if ($held->state !== WorkforcePublicKnowledge::APPROVED) {
                return ['does_not_hold'];
            }

            $held->forceFill(['state' => WorkforcePublicKnowledge::WITHDRAWN])->save();
            $this->audit->log('workforce.public_knowledge.withdrawn', $held, [], ['kind' => $held->kind], $by);

            return [];
        });
    }

    /**
     * Which of these this person proposed. The record names nobody, the trail does.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private static function ownOf(array $ids, User $by): array
    {
        return AuditLog::query()->where('action', 'workforce.public_knowledge.proposed')->where('subject_type', (new WorkforcePublicKnowledge)->getMorphClass())->whereIn('subject_id', $ids)->where('user_id', $by->id)
            ->pluck('subject_id')->map(intval(...))->all();
    }

    /**
     * What this person may do with each of them now.
     *
     * @param  iterable<WorkforcePublicKnowledge>  $these
     * @return array<int, list<string>>
     */
    public static function mayOf(iterable $these, User $by): array
    {
        [$decides, $proposes] = [$by->hasPermission(Permissions::WORKFORCE_ADMINISTER), $by->hasPermission(Permissions::WORKFORCE_KNOWLEDGE)];
        $waiting = collect($these)->where('state', WorkforcePublicKnowledge::PROPOSED)->pluck('id')->map(intval(...))->all();
        $own = $decides && $waiting !== [] && ! $by->actsAsOwner() ? self::ownOf($waiting, $by) : [];

        return collect($these)->mapWithKeys(static fn (WorkforcePublicKnowledge $one): array => [(int) $one->id => match ($one->state) {
            WorkforcePublicKnowledge::PROPOSED => $decides ? [...(in_array((int) $one->id, $own, true) ? [] : ['approve']), 'refuse'] : [],
            WorkforcePublicKnowledge::APPROVED => [...($proposes ? ['correct'] : []), ...($decides ? ['withdraw'] : [])],
            default => [],
        }])->all();
    }

    /** Those who run the center read what waits. @return list<string> */
    public static function statesFor(User $reader): array
    {
        return $reader->hasPermission(Permissions::WORKFORCE_ADMINISTER) ? WorkforcePublicKnowledge::STATES : [WorkforcePublicKnowledge::APPROVED];
    }

    /**
     * Names are looked for among what this person has in reach. A name somebody else keeps is not told by a refusal.
     *
     * @param  array<string, mixed>  $what
     * @return list<string>
     */
    private function problems(array $what, User $by): array
    {
        $all = implode("\n", array_filter([$what['title_en'], $what['title_ar'], $what['text_en'], $what['text_ar'], $what['source_name']]));
        $spelled = ' '.preg_replace('/[^\p{L}\p{N}]+/u', ' ', Words::spelled($all)).' ';
        $names = $this->entities->runOverGranted($by, static fn (): array => [
            ...LegalEntity::query()->get()->flatMap(static fn (LegalEntity $one): array => [$one->displayName('en'), $one->displayName('ar')])->all(),
            ...StrategyBrand::query()->get()->flatMap(static fn (StrategyBrand $one): array => [$one->name, $one->name_ar])->all(),
            ...StrategyParty::query()->get()->flatMap(static fn (StrategyParty $one): array => [$one->name, $one->name_ar])->all(),
        ]);
        $isNamed = array_any($names, static function (?string $name) use ($spelled): bool {
            $name = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', Words::spelled((string) $name)));

            return mb_strlen($name) > 2 && str_contains($spelled, ' '.$name.' ');
        });
        $address = (string) ($what['source_url'] ?? '');

        return array_keys(array_filter([
            'names_a_company' => $isNamed,
            'names_a_person' => Minimiser::scrubContacts($all) !== $all,
            'holds_a_secret' => Redactor::string($all) !== $all || Redactor::string($address) !== $address || str_contains($address, '@') || str_contains($address, '?'),
        ]));
    }
}
