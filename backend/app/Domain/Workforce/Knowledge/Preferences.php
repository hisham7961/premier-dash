<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

use App\Domain\Access\AuditLogger;
use App\Domain\Support\Redactor;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\User;
use App\Models\WorkforcePreference;
use Illuminate\Support\Facades\DB;

/**
 * What one person wishes for, said by that person and by nobody for them, and taken back whenever they like. It is told
 * to nobody else, proves nothing and opens nothing.
 */
final readonly class Preferences
{
    public const AT_MOST = 40;

    public const LONGEST = 600;

    public function __construct(private OfficeContext $offices, private AuditLogger $audit) {}

    /** @return list<WorkforcePreference> of the reader in scope, for one office the way they hold there */
    public static function inForce(int $office): array
    {
        $all = WorkforcePreference::query()->where(static fn ($its) => $its->whereNull('office_id')->orWhere('office_id', $office))->orderByRaw('office_id is null')->orderBy('id')->get();
        $said = [];

        foreach ($all as $one) {
            // Said for this office it stands before what is said for all of them.
            if (in_array($one->kind, WorkforcePreference::ONE_OF, true)) {
                $said[$one->kind] ??= $one;
            } else {
                $said[] = $one;
            }
        }

        return array_values($said);
    }

    /**
     * @param  WorkforcePreference|null  $instead  whose words are changed
     * @return array{0: int|null, 1: list<string>}
     */
    public function say(User $by, string $kind, string $text, ?int $office, ?WorkforcePreference $instead = null): array
    {
        $text = trim($text);
        $problems = array_keys(array_filter([
            'kind_not_known' => ! in_array($kind, WorkforcePreference::KINDS, true),
            'say_something' => $text === '',
            'too_long' => mb_strlen($text) > self::LONGEST,
            'one_of_two_languages' => $kind === WorkforcePreference::LANGUAGE && ! in_array($text, ['ar', 'en'], true),
            'holds_a_secret' => Redactor::string($text) !== $text,
            // An office that is not open to them is not there.
            'not_found' => $this->offices->reader()?->id !== $by->id || ($office !== null && ! in_array($office, $this->offices->ids(), true)),
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($by, $kind, $text, $office, $instead): array {
            User::query()->whereKey($by->id)->lockForUpdate()->first(['id']);
            $its = $instead ?? (in_array($kind, WorkforcePreference::ONE_OF, true) ? WorkforcePreference::query()->where('kind', $kind)->where('office_id', $office)->first() : null) ?? new WorkforcePreference(['user_id' => $by->id]);

            if (! $its->exists && WorkforcePreference::query()->count() >= self::AT_MOST) {
                return [null, ['too_many']];
            }

            if (in_array($kind, WorkforcePreference::ONE_OF, true)) {
                WorkforcePreference::query()->where('kind', $kind)->where('office_id', $office)->when($its->exists, static fn ($others) => $others->whereKeyNot($its->id))->delete();
            }

            $its->forceFill(['kind' => $kind, 'text' => $text, 'office_id' => $office])->save();
            $this->audit->log('workforce.preference.said', null, [], ['kind' => $kind], $by);

            return [(int) $its->id, []];
        });
    }

    public function takeBack(WorkforcePreference $one, User $by): void
    {
        $one->delete();
        $this->audit->log('workforce.preference.taken_back', null, [], ['kind' => $one->kind], $by);
    }
}
