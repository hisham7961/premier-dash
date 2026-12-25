<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Studio;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Staff\TermsCheck;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceTemplate as T;
use App\Models\WorkforceTemplateVersion;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The templates of one office, beside the roles that come with the product: written over a role, taken from an employee
 * or from another template. Only terms are taken along. Nothing an employee knew, did, was lent or was approved for is
 * among them, and no person: work goes to parts and not to somebody by name. Each change is a new version, and the
 * ones before stay readable for whoever was begun from them.
 *
 * It gives back what stood in the way, in the keys of `workforce_studio.problems` or `workforce_staff.problems`.
 */
final readonly class Templates
{
    private const WORDS = ['title_en' => 160, 'title_ar' => 160, 'about_en' => 1000, 'about_ar' => 1000];

    private const MOST = 200;

    public function __construct(private TermsCheck $terms, private OfficeTrail $trail) {}

    /**
     * @param  array<string, string|null>  $words
     * @param  array<string, mixed>  $terms  over those it is begun from
     * @param  array{role: string|null, department: string|null, terms: array<string, mixed>, words: array<string, string|null>, writers?: list<int>}  $from  `writers` wrote the terms it is begun from, where nobody approved those
     * @return array{0: T|null, 1: list<string>}
     */
    public function add(WorkforceOffice $office, array $words, array $terms, array $from, User $by): array
    {
        return DB::transaction(function () use ($office, $words, $terms, $from, $by): array {
            WorkforceOffice::query()->whateverTheOffice()->whereKey($office->id)->lockForUpdate()->first();
            $words = $this->words($words + $from['words']);
            [$whole, $wrong] = $this->terms->over($terms, self::withoutPeople($from['terms']), $office);
            $problems = [...array_keys(array_filter([
                'not_permitted' => ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_STAFF, $office),
                'role_not_known' => $from['role'] !== null && TemplateCatalogue::get($from['role']) === null,
                'too_many_templates' => T::query()->whereNull('archived_at')->count() >= self::MOST,
                'title_is_taken' => $this->isTaken($words, null),
            ])), ...$this->wrongWords($words), ...$wrong];

            if ($problems !== []) {
                return [null, array_values(array_unique($problems))];
            }

            $row = T::query()->create($words + ['office_id' => $office->id, 'role_key' => $from['role'], 'department_key' => $from['department'], 'made_by' => $by->id]);
            $this->keep($row, 1, self::withoutPeople($whole), $by, $from['writers'] ?? []);
            $this->trail->write('workforce.template.made', $office, $row, $by, ['role' => $row->role_key]);

            return [$row->refresh(), []];
        });
    }

    /**
     * @param  array<string, string|null>  $words
     * @param  array<string, mixed>  $terms
     * @return list<string>
     */
    public function change(WorkforceOffice $office, T $template, array $words, array $terms, int $seen, User $by): array
    {
        return $this->on($office, $template, $seen, $by, function (T $row) use ($office, $words, $terms, $by): array {
            $now = self::termsOf($row);
            $words = $this->words($words + $row->only(array_keys(self::WORDS)));
            [$whole, $wrong] = $this->terms->over($terms, $now, $office);
            $whole = self::withoutPeople($whole);
            $problems = [...array_keys(array_filter([
                'template_is_closed' => $row->archived_at !== null,
                'title_is_taken' => $this->isTaken($words, (int) $row->id),
            ])), ...$this->wrongWords($words), ...$wrong];

            if ($problems !== []) {
                return $problems;
            }

            $changed = Terms::between($now, $whole)['changed'];
            $before = self::version($row)->writers();
            $changed === [] || $this->keep($row, ++$row->version, $whole, $by, $before);
            $row->fill($words);
            $this->trail->write('workforce.template.changed', $office, $row, $by, ['version' => $row->version, 'changed' => [...array_keys($row->getDirty()), ...$changed]]);

            return [];
        });
    }

    /** @return list<string> */
    public function close(WorkforceOffice $office, T $template, bool $closed, int $seen, User $by): array
    {
        return $this->on($office, $template, $seen, $by, function (T $row) use ($office, $closed, $by): array {
            if (($row->archived_at !== null) === $closed) {
                return [$closed ? 'template_is_closed' : 'template_is_open'];
            }

            if (! $closed && $this->isTaken($row->only(array_keys(self::WORDS)), (int) $row->id)) {
                return ['title_is_taken'];
            }

            $row->fill(['archived_at' => $closed ? now() : null]);
            $this->trail->write($closed ? 'workforce.template.closed' : 'workforce.template.reopened', $office, $row, $by);

            return [];
        });
    }

    /** @return array<string, mixed> what it says now, or said in a version */
    public static function termsOf(T $template, ?int $version = null): array
    {
        return self::version($template, $version)->terms;
    }

    public static function version(T $template, ?int $version = null): WorkforceTemplateVersion
    {
        return WorkforceTemplateVersion::query()->where(['template_id' => $template->id, 'number' => $version ?? $template->version])->firstOrFail();
    }

    /**
     * Terms for somebody else. Whoever was named by number is told by the part they had, the skills come with the
     * version of the day they are tested, and money, which was allowed to one employee, is asked for again.
     *
     * @param  array<string, mixed>  $terms
     * @return array<string, mixed>
     */
    public static function withoutPeople(array $terms): array
    {
        $terms = Terms::whole($terms);

        return [
            'skills' => array_map(static fn (array $one): array => ['key' => $one['key'], 'version' => null], $terms['skills']),
            'results' => array_values(array_unique(array_map(static fn (array $one): array => ['kind' => $one['kind'], 'to' => is_int($one['to']) ? 'responsible' : $one['to']], $terms['results']), SORT_REGULAR)),
            'escalate_to' => is_int($terms['escalate_to']) ? 'responsible' : $terms['escalate_to'],
            'budget' => Terms::UNSAID['budget'],
        ] + $terms;
    }

    /**
     * @param  Closure(T): list<string>  $act
     * @return list<string>
     */
    private function on(WorkforceOffice $office, T $template, int $seen, User $by, Closure $act): array
    {
        return DB::transaction(function () use ($office, $template, $seen, $by, $act): array {
            WorkforceOffice::query()->whateverTheOffice()->whereKey($office->id)->lockForUpdate()->first();
            $row = T::query()->lockForUpdate()->findOrFail($template->id);
            $problems = match (true) {
                ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_STAFF, $office) => ['not_permitted'],
                $row->lock_version !== $seen => ['changed_meanwhile'],
                default => $act($row),
            };

            if ($problems === []) {
                $row->lock_version++;
                $row->save();
            }

            return array_values(array_unique($problems));
        });
    }

    /**
     * @param  array<string, mixed>  $terms
     * @param  list<int>  $before  whose words it goes on from
     */
    private function keep(T $template, int $number, array $terms, User $by, array $before): void
    {
        WorkforceTemplateVersion::query()->create(['office_id' => $template->office_id, 'template_id' => $template->id, 'number' => $number, 'terms' => $terms, 'made_by' => $by->id, 'written_by' => array_values(array_unique([(int) $by->id, ...$before]))]);
    }

    /**
     * @param  array<string, string|null>  $given
     * @return array<string, string|null>
     */
    private function words(array $given): array
    {
        $said = array_map(static fn (string $key): ?string => trim((string) ($given[$key] ?? '')) ?: null, array_combine(array_keys(self::WORDS), array_keys(self::WORDS)));

        foreach (['title', 'about'] as $what) {
            [$said[$what.'_en'], $said[$what.'_ar']] = [$said[$what.'_en'] ?? $said[$what.'_ar'], $said[$what.'_ar'] ?? $said[$what.'_en']];
        }

        return $said;
    }

    /**
     * @param  array<string, string|null>  $words
     * @return list<string>
     */
    private function wrongWords(array $words): array
    {
        return array_keys(array_filter([
            'give_it_a_title' => $words['title_en'] === null,
            'words_too_long' => array_any(array_keys(self::WORDS), static fn (string $key): bool => mb_strlen((string) $words[$key]) > self::WORDS[$key]),
            'a_secret_in_the_words' => TermsCheck::holdsASecret(implode("\n", array_filter($words))),
            'words_give_no_right' => WordsThatGive::in(implode("\n", array_filter($words))),
        ]));
    }

    /** @param  array<string, string|null>  $words */
    private function isTaken(array $words, ?int $but): bool
    {
        return $words['title_en'] !== null && T::query()->whereNull('archived_at')->when($but !== null, static fn ($all) => $all->whereKeyNot($but))
            ->where(static fn ($one) => $one->whereRaw('lower(title_en) = lower(?)', [$words['title_en']])->orWhereRaw('lower(title_ar) = lower(?)', [$words['title_ar']]))->exists();
    }
}
