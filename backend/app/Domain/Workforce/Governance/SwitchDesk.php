<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions as P;
use App\Domain\Research\Limits\ResearchPauses;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\LegalEntity;
use App\Models\ResearchPause;
use App\Models\User;
use App\Models\WorkforceOffice;
use Illuminate\Support\Facades\DB;

/**
 * Sources, providers and models have a switch each, on the pages of strategy and of models. The page of emergencies
 * turns the same ones, with the same rights: nothing about them is kept here.
 */
final readonly class SwitchDesk
{
    public const EVERYWHERE = 'research_everywhere';

    public const COMPANY = 'research_company';

    public const PROVIDER = 'provider';

    public const MODEL = 'model';

    /** Which right the older page asks for. @var array<string, string> */
    public const TAKES = [self::EVERYWHERE => P::STRATEGY_ADMINISTER, self::COMPANY => P::STRATEGY_MANAGE_RESEARCH, self::PROVIDER => P::AI_MANAGE, self::MODEL => P::AI_MANAGE];

    public function __construct(private ResearchPauses $pauses, private AuditLogger $audit) {}

    /**
     * Those this reader may turn. Where another stands still is said by the work that waits for it.
     *
     * @return list<array{what: string, id: int|null, name: array{en: string, ar: string}|null, on: bool, stopped: array{what: string, since: string|null, because: string|null}|null}>
     */
    public function of(?WorkforceOffice $office, User $reader): array
    {
        $found = [];

        if ($this->may(self::EVERYWHERE, null, $reader)) {
            $rests = $this->pauses->everywhere();
            $found[] = ['what' => self::EVERYWHERE, 'id' => null, 'name' => null, 'on' => $rests === null, 'stopped' => $rests === null ? null : ['what' => $rests['what'], 'since' => $rests['since'], 'because' => $rests['because']]];
        }

        foreach (LegalEntity::query()->withoutGlobalScopes()->whereKey($office?->companyIds() ?? [])->orderBy('id')->get() as $company) {
            if ($this->may(self::COMPANY, (int) $company->id, $reader, $office)) {
                $rests = ResearchPause::query()->withoutGlobalScopes()->where(['legal_entity_id' => $company->id, 'cause' => ResearchPause::BY_A_PERSON])->whereNull('resumed_at')->first();
                $found[] = ['what' => self::COMPANY, 'id' => (int) $company->id, 'name' => ['en' => $company->name, 'ar' => $company->name_ar ?? $company->name], 'on' => $rests === null,
                    'stopped' => $rests === null ? null : ['what' => $rests->what, 'since' => $rests->paused_at?->toIso8601String(), 'because' => $rests->because]];
            }
        }

        if ($this->may(self::PROVIDER, null, $reader)) {
            foreach ([self::PROVIDER => AiProvider::query()->orderBy('id')->get(), self::MODEL => AiModel::query()->orderBy('id')->get()] as $what => $rows) {
                foreach ($rows as $row) {
                    $found[] = ['what' => $what, 'id' => (int) $row->id, 'name' => ['en' => (string) ($row->name ?? $row->display_name ?? $row->key), 'ar' => (string) ($row->name_ar ?? $row->name ?? $row->display_name ?? $row->key)], 'on' => $row->is_enabled, 'stopped' => null];
                }
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $confirmed  the warnings this person has read
     * @return list<string>
     */
    public function turn(string $what, ?int $id, bool $on, string $why, User $by, ?WorkforceOffice $office = null, array $confirmed = []): array
    {
        if (! $this->may($what, $id, $by, $office)) {
            return ['not_permitted'];
        }

        if (trim($why) === '') {
            return ['say_why'];
        }

        // With research the reading of the law stands still as well.
        if (! $on && array_diff(self::warnings($what), $confirmed) !== []) {
            return ['confirm_what_it_means'];
        }

        match ($what) {
            self::EVERYWHERE => $this->pauses->everywhereIs($on ? null : ResearchPause::RESEARCH, $by, $why),
            self::COMPANY => $this->pauses->companyIs(LegalEntity::query()->withoutGlobalScopes()->findOrFail($id), $on ? null : ResearchPause::RESEARCH, $by, $why),
            default => null,
        };

        return in_array($what, [self::EVERYWHERE, self::COMPANY], true) ? [] : DB::transaction(function () use ($what, $id, $on, $why, $by): array {
            $row = ($what === self::MODEL ? AiModel::query() : AiProvider::query())->lockForUpdate()->find($id);

            if ($row === null) {
                return ['provider_is_not_there'];
            }

            if ($row->is_enabled !== $on) {
                $row->forceFill(['is_enabled' => $on])->save();
                $this->audit->log('ai.'.$what.'_saved', $row, ['is_enabled' => $on], ['because' => $why], $by);
            }

            return [];
        });
    }

    /** @return list<string> */
    public static function warnings(string $what): array
    {
        return in_array($what, [self::EVERYWHERE, self::COMPANY], true) ? [HoldDesk::RESEARCH_OF_THE_LAW] : [];
    }

    private function may(string $what, ?int $id, User $by, ?WorkforceOffice $office = null): bool
    {
        $takes = self::TAKES[$what] ?? null;

        return match (true) {
            $takes === null => false,
            $what === self::COMPANY => $office !== null && in_array($id, $office->companyIds(), true) && OfficesInReach::holdsFor($by, $takes, $office),
            default => $by->hasPermission($takes),
        };
    }
}
