<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Access\AuditLogger;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Models\ConnectSource;
use App\Models\EnterpriseCreativeTheme;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** What a creative is about, said by a person. It stays here: the platform is not told. */
final readonly class ThemeDesk
{
    public function __construct(private AuditLogger $trail) {}

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function all(int $company, ?string $search, bool $without): LengthAwarePaginator
    {
        $like = $search === null ? null : '%'.addcslashes($search, '%_\\').'%';

        return DB::table('fabric_creatives as c')->join('connect_sources as s', 's.id', '=', 'c.connect_source_id')
            ->leftJoin('enterprise_creative_themes as t', static fn ($join) => $join->on('t.connect_source_id', '=', 'c.connect_source_id')->on('t.creative_key', '=', 'c.key'))
            ->where('c.legal_entity_id', $company)->whereNull('c.gone_at')->when($without, static fn ($all) => $all->whereNull('t.id'))
            ->when($like !== null, static fn ($all) => $all->where(static fn ($any) => $any->where('c.headline', 'ilike', $like)->orWhere('c.key', 'ilike', $like)->orWhere('t.theme', 'ilike', $like)))
            ->orderByDesc('c.id')->select(['c.connect_source_id as source', 's.name as account', 'c.key', 'c.headline', 'c.format', 'c.language', 't.theme'])->paginate(50)->withQueryString()
            ->through(static fn (object $one): array => ['source' => (int) $one->source] + (array) $one);
    }

    /** The words this company used so far, the most used first, so that one thing is not called by two names. @return list<string> */
    public function words(int $company): array
    {
        return EnterpriseCreativeTheme::query()->where('legal_entity_id', $company)->groupBy('theme')->orderByRaw('count(*) desc')->orderBy('theme')->limit(100)->pluck('theme')->all();
    }

    /** @param  list<string>  $creatives */
    public function say(int $company, int $source, array $creatives, ?string $theme, User $by): int
    {
        $theme = $theme === null ? null : trim((string) preg_replace('/\s+/u', ' ', $theme));

        return DB::transaction(function () use ($company, $source, $creatives, $theme, $by): int {
            $its = ConnectSource::query()->where('legal_entity_id', $company)->find($source);
            $known = $its === null ? 0 : DB::table('fabric_creatives')->where('legal_entity_id', $company)->where('connect_source_id', $source)->whereIn('key', $creatives)->count();
            $known === count($creatives) || throw new DecisionRefused('no_such_creative', 404);

            if ($theme === null || $theme === '') {
                $changed = EnterpriseCreativeTheme::query()->where('legal_entity_id', $company)->where('connect_source_id', $source)->whereIn('creative_key', $creatives)->delete();
            } else {
                $changed = EnterpriseCreativeTheme::query()->upsert(array_map(static fn (string $one): array => ['legal_entity_id' => $company, 'connect_source_id' => $source, 'creative_key' => $one, 'theme' => $theme, 'said_by' => $by->id, 'created_at' => now(), 'updated_at' => now()], $creatives), ['connect_source_id', 'creative_key'], ['theme', 'said_by', 'updated_at']);
            }

            $this->trail->log('enterprise.creative.themed', $its, [], ['legal_entity_id' => $company, 'has_theme' => $theme !== null && $theme !== '', 'creatives' => count($creatives)], actor: $by);

            return $changed;
        });
    }
}
