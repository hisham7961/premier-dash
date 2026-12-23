<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\JurisdictionRegistry;
use App\Domain\Legal\Rules\RuleCitation;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The places the owner asked for first, each with an empty pack for every subject.
 *
 * What a place is called, where it lies and the clock it keeps, and nothing about its law: no form,
 * no rate, no deadline, no authority. An empty pack has no version, so every subject of every one of
 * them reads as having nothing on record until somebody writes something down and has it approved.
 *
 * Any other place is a row somebody adds on the page. This list is only where the work begins.
 */
final readonly class FirstPlaces
{
    /** Code, level, the code it lies in, name, Arabic name, time zone, and whether it starts with empty packs. */
    private const PLACES = [
        ['US', 'country', null, 'United States', 'الولايات المتحدة', null, true],
        ['US-FED', 'federal', 'US', 'United States, federal', 'الولايات المتحدة، المستوى الاتحادي', null, true],
        ['US-WY', 'state', 'US', 'Wyoming', 'وايومنغ', 'America/Denver', true],
        ['US-NJ', 'state', 'US', 'New Jersey', 'نيوجيرسي', 'America/New_York', true],
        ['AE', 'country', null, 'United Arab Emirates', 'الإمارات العربية المتحدة', 'Asia/Dubai', true],
        ['AE-AZ', 'emirate', 'AE', 'Abu Dhabi', 'أبوظبي', null, false],
        ['AE-DU', 'emirate', 'AE', 'Dubai', 'دبي', null, false],
        ['AE-SH', 'emirate', 'AE', 'Sharjah', 'الشارقة', null, false],
        ['AE-AJ', 'emirate', 'AE', 'Ajman', 'عجمان', null, false],
        ['AE-UQ', 'emirate', 'AE', 'Umm Al Quwain', 'أم القيوين', null, false],
        ['AE-RK', 'emirate', 'AE', 'Ras Al Khaimah', 'رأس الخيمة', null, false],
        ['AE-FU', 'emirate', 'AE', 'Fujairah', 'الفجيرة', null, false],
        ['AE-AZ-ADGM', 'free_zone', 'AE-AZ', 'Abu Dhabi Global Market', 'سوق أبوظبي العالمي', null, false],
        ['AE-DU-DIFC', 'free_zone', 'AE-DU', 'Dubai International Financial Centre', 'مركز دبي المالي العالمي', null, false],
        ['AE-DU-DMCC', 'free_zone', 'AE-DU', 'Dubai Multi Commodities Centre', 'مركز دبي للسلع المتعددة', null, false],
        ['AE-DU-JAFZA', 'free_zone', 'AE-DU', 'Jebel Ali Free Zone', 'المنطقة الحرة بجبل علي', null, false],
        ['KW', 'country', null, 'Kuwait', 'الكويت', 'Asia/Kuwait', true],
        ['OM', 'country', null, 'Oman', 'عُمان', 'Asia/Muscat', true],
        ['SA', 'country', null, 'Saudi Arabia', 'المملكة العربية السعودية', 'Asia/Riyadh', true],
        ['IQ', 'country', null, 'Iraq', 'العراق', 'Asia/Baghdad', true],
        ['SY', 'country', null, 'Syria', 'سوريا', 'Asia/Damascus', true],
    ];

    public function __construct(
        private JurisdictionRegistry $places,
        private CountryPackRegistry $packs,
    ) {}

    /**
     * What is added, as it is added. None of it is about a law.
     *
     * @return list<array{code: string, level: string, within: ?string, name: string, name_ar: string, timezone: ?string, with_packs: bool}>
     */
    public static function all(): array
    {
        return array_map(static fn (array $place): array => array_combine(
            ['code', 'level', 'within', 'name', 'name_ar', 'timezone', 'with_packs'], $place,
        ), self::PLACES);
    }

    /** How many of them are not on record yet. */
    public function missing(): int
    {
        return count(array_diff(array_column(self::PLACES, 0), Jurisdiction::query()->pluck('code')->all()));
    }

    /**
     * Add those that are missing. A place already on record is left as whoever keeps it has it.
     *
     * @return array{places: list<Jurisdiction>, packs: int}
     */
    public function add(User $by): array
    {
        return DB::transaction(function () use ($by): array {
            $added = [];
            $packs = 0;

            foreach (self::PLACES as [$code, $level, $within, $name, $nameAr, $zone, $withPacks]) {
                $place = Jurisdiction::query()->where('code', $code)->first();

                if ($place === null) {
                    [$place, $problems] = $this->places->create([
                        'code' => $code,
                        'level' => $level,
                        'country_code' => substr($code, 0, 2),
                        'name' => $name,
                        'name_ar' => $nameAr,
                        'timezone' => $zone,
                        'parent_id' => $within === null ? null : Jurisdiction::query()->where('code', $within)->value('id'),
                    ], $by);

                    $added[] = $place ?? throw new RuntimeException($code.' could not be added: '.implode(', ', $problems));
                }

                $packs += $withPacks ? $this->emptyPacksOf($place, $by) : 0;
            }

            return ['places' => $added, 'packs' => $packs];
        });
    }

    private function emptyPacksOf(Jurisdiction $place, User $by): int
    {
        $added = 0;
        $there = CountryPack::query()->real()->where('jurisdiction_id', $place->id)->pluck('topic')->all();

        foreach (array_diff_key(RuleCitation::topics(), array_flip($there)) as $topic => $name) {
            [$pack, $problems] = $this->packs->createPack([
                'jurisdiction_id' => $place->id,
                'topic' => $topic,
                'code' => $place->code.'.'.$topic,
                'title' => $name['en'],
                'title_ar' => $name['ar'],
            ], $by);

            if ($pack === null && ! in_array('already_taken:code', $problems, true)) {
                throw new RuntimeException($place->code.'.'.$topic.' could not be added: '.implode(', ', $problems));
            }

            $added += $pack === null ? 0 : 1;
        }

        return $added;
    }
}
