<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use App\Domain\Ai\Attachments\LegalTextReader;
use App\Domain\Strategy\Standing;
use App\Domain\Workforce\Knowledge\AtSource;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\Source;
use App\Domain\Workforce\Knowledge\SourceAsk;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceMaterial;
use Illuminate\Database\Eloquent\Builder;

/** The papers an office teaches from, asked for by what they say. What comes back is the part that speaks of it, never the whole paper. */
final readonly class TaughtPapers implements Source
{
    public const KEY = 'material';

    private const LETTERS = 600;

    private const AT_MOST = 60;

    public function __construct(private LegalTextReader $reader) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function find(SourceAsk $ask): array
    {
        $found = [];

        foreach (self::taught($ask)->where(static function (Builder $q) use ($ask): void {
            foreach ($ask->words as $word) {
                $q->orWhereRaw('folded LIKE ?', ['%'.addcslashes($word, '%_\\').'%']);
            }
        })->orderByDesc('id')->limit(self::AT_MOST)->get() as $one) {
            [$meets, $part] = $this->part($one, $ask);
            $meets === 0 || $part === '' || $found[] = [$meets, $one, $part];
        }

        usort($found, static fn (array $a, array $b): int => [$b[0], $b[1]->id] <=> [$a[0], $a[1]->id]);

        return array_map(static fn (array $its): Known => new Known('company', $its[2], ['kind' => self::KEY, 'id' => (int) $its[1]->id, 'title' => $its[1]->title, 'version' => (string) $its[1]->version], Standing::OWNER_STATED,
            $its[1]->effective_from?->toDateString(), $its[1]->needs, key: self::KEY.':'.$its[1]->id, about: $its[1]->title, kind: in_array($its[1]->kind, ['procedure', 'policy', 'standard'], true) ? 'instruction' : 'fact',
            link: '/workforce/academy/materials/'.$its[1]->id), array_slice($found, 0, $ask->atMost));
    }

    public function stands(SourceAsk $ask, array $ids): array
    {
        // One that holds from a later day stands already. With one that ran out goes what was remembered of it.
        return self::meant($ask)->where(static fn (Builder $q): Builder => $q->whereNull('until')->orWhere('until', '>=', $ask->today))->whereKey(array_map(intval(...), $ids))->get()->mapWithKeys(static fn (WorkforceMaterial $one): array => [(string) $one->id => new AtSource(
            AtSource::markOf($one->digest), $one->title, (string) $one->version, $one->effective_from?->toDateString(), $one->needs, '/workforce/academy/materials/'.$one->id)])->all();
    }

    /** @return Builder<WorkforceMaterial> those that hold today, and for an employee those that are meant for it */
    private static function taught(SourceAsk $ask): Builder
    {
        return self::meant($ask)->where('effective_from', '<=', $ask->today)->where(static fn (Builder $q): Builder => $q->whereNull('until')->orWhere('until', '>=', $ask->today));
    }

    /** @return Builder<WorkforceMaterial> */
    private static function meant(SourceAsk $ask): Builder
    {
        $employee = $ask->acting->deployment;
        $role = $employee === null ? null : (WorkforceDeploymentVersion::query()->find($employee->version_id)?->terms['training']['curriculum'] ?? null);

        return WorkforceMaterial::query()->where('state', WorkforceMaterial::APPROVED)
            ->when($employee !== null, static fn (Builder $q): Builder => Curricula::for($q, $employee, is_string($role) ? $role : null));
    }

    /** @return array{0: int, 1: string} how well it meets, and the part that does. One that gives orders is not told to anybody. */
    private function part(WorkforceMaterial $one, SourceAsk $ask): array
    {
        $best = [$ask->meets($one->title), ''];

        foreach (preg_split('/\n\s*\n/u', (string) $one->text) ?: [] as $part) {
            $meets = $ask->meets($one->title, $part);
            ($meets > $best[0] || $best[1] === '') && trim($part) !== '' && ($one->flags === [] || $this->reader->screen($part)->flags === []) && $best = [max($meets, $best[0]), trim($part)];
        }

        return [$best[0], mb_substr($best[1], 0, self::LETTERS)];
    }
}
