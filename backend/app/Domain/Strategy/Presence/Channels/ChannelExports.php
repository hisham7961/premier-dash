<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Channels;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Research\Extraction\Facts;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Presence\PublicWords;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Support\Reading\AmountsInText;
use App\Models\StrategyChannelFigure as Figure;
use App\Models\StrategyChannelImport as Import;
use App\Models\StrategyFeedbackSum;
use App\Models\StrategyPresencePlace;
use App\Models\StrategySocialPost;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Statistics of a channel of ours that the owner took out of it and brought here.
 *
 * Figures keep their days and where they came from. Of what people wrote only the sum is kept: how many, in
 * which language, about what and in which tone. A column with names of people is not read, and the file of
 * such a table is not kept either.
 */
final readonly class ChannelExports
{
    /** What a heading may be called, in small letters. */
    public const COLUMNS = [
        Import::FIGURES => [
            'day' => ['date', 'day', 'published', 'publish time', 'post date', 'التاريخ', 'اليوم', 'تاريخ النشر'],
            'address' => ['url', 'link', 'permalink', 'address', 'الرابط'],
            'title' => ['title', 'post', 'caption', 'video title', 'العنوان', 'المنشور'],
            'views' => ['views', 'video views', 'plays', 'المشاهدات'], 'likes' => ['likes', 'reactions', 'الاعجابات', 'التفاعلات'], 'comments' => ['comments', 'التعليقات'],
            'shares' => ['shares', 'المشاركات'], 'saves' => ['saves', 'saved', 'الحفظ'], 'followers' => ['followers', 'subscribers', 'المتابعون', 'المتابعين', 'المشتركون'],
            'reach' => ['reach', 'accounts reached', 'الوصول'], 'impressions' => ['impressions', 'الظهور', 'مرات الظهور'], 'clicks' => ['clicks', 'link clicks', 'النقرات'],
            'conversions' => ['conversions', 'purchases', 'orders', 'التحويلات', 'الطلبات'], 'spend' => ['spend', 'amount spent', 'cost', 'المصروف', 'المبلغ المنفق'], 'currency' => ['currency', 'العملة'],
        ],
        Import::FEEDBACK => [
            'text' => ['comment', 'comments', 'text', 'review', 'message', 'التعليق', 'النص', 'المراجعة'],
            'rating' => ['rating', 'stars', 'score', 'التقييم', 'النجوم'], 'day' => ['date', 'day', 'created', 'التاريخ'],
        ],
    ];

    private const MOST_PROBLEMS = 50;

    /** Under this many, a share is told as a few voices. */
    private const FEW = 20;

    private const MANY = 100;

    public function __construct(private AuditLogger $audit, private EntityClock $clock) {}

    public function before(StrategyPresencePlace $channel, string $kind, string $digest): bool
    {
        return Import::query()->whateverItNeeds()->where('strategy_presence_place_id', $channel->id)->where('kind', $kind)->where('file_digest', $digest)->exists();
    }

    /**
     * @param  list<array{line: int, cells: list<string>}>  $rows
     * @param  array<string, int>  $mapping  the place of each known column
     * @param  list<string>  $leftOut  headings that were not read
     * @param  array{file_name: string, file_digest: string, attachment_id: int|null, taken_from: string}  $file
     * @return array{0: Import|null, 1: list<string>}
     */
    public function bring(Knowledge $who, StrategyPresencePlace $channel, string $kind, array $rows, array $mapping, array $leftOut, array $file, User $by): array
    {
        [$taken, $problems] = $kind === Import::FEEDBACK ? self::voices($rows, $mapping) : self::figures($rows, $mapping);

        if ($taken === []) {
            return [null, [$kind === Import::FEEDBACK ? 'no_comment_in_it' : 'no_figure_in_it']];
        }

        $days = array_values(array_filter(array_column($taken, 'day')));
        $import = DB::transaction(function () use ($who, $channel, $kind, $rows, $taken, $problems, $leftOut, $file, $by, $days): Import {
            $import = Import::query()->create([
                'legal_entity_id' => $who->company->id, 'strategy_presence_place_id' => $channel->id, 'kind' => $kind, ...$file, 'file_name' => mb_substr($file['file_name'], 0, 255),
                'days_from' => $days === [] ? null : min($days), 'days_to' => $days === [] ? null : max($days), 'rows' => count($rows), 'taken' => count($taken),
                'problems' => array_slice($problems, 0, self::MOST_PROBLEMS), 'left_out' => $leftOut, 'brought_by' => $by->id, 'needs' => $channel->needs,
            ]);
            $kind === Import::FEEDBACK ? $this->keepVoices($import, $taken) : $this->keepFigures($import, $taken, $this->clock->today($who->company)->toDateString());

            return $import;
        });
        $this->audit->log('strategy.channel_export.brought', $import, context: ['legal_entity_id' => (int) $who->company->id, 'kind' => $kind, 'rows' => count($rows), 'taken' => count($taken), 'file_sha256' => $file['file_digest']], actor: $by);

        return [$import, []];
    }

    /**
     * What an export came to. Each stands by itself: two exports can be of the same days, so they are not added.
     *
     * @return list<array{metric: string, value: string, currency: string|null, days: int, is_the_last: bool}>
     */
    public function totals(Import $import): array
    {
        $rows = Figure::query()->where('strategy_channel_import_id', $import->id)->orderBy('days_from')->orderBy('id')->get()->groupBy(static fn (Figure $one): string => $one->metric.' '.$one->currency);

        return $rows->map(static function ($same): array {
            $first = $same->first();
            // How many follow is a level and not a flow: the last day counts.
            $isLevel = $first->metric === 'followers';

            return [
                'metric' => $first->metric, 'value' => (string) ($isLevel ? BigDecimal::of((string) $same->last()->value) : $same->reduce(static fn (BigDecimal $sum, Figure $one): BigDecimal => $sum->plus((string) $one->value), BigDecimal::zero()))->strippedOfTrailingZeros()->toBigDecimal(),
                'currency' => $first->currency, 'days' => $same->pluck('days_from')->filter()->map(static fn ($day): string => $day->toDateString())->unique()->count(), 'is_the_last' => $isLevel,
            ];
        })->values()->all();
    }

    /**
     * @param  list<array{line: int, cells: list<string>}>  $rows
     * @param  array<string, int>  $at
     * @return array{0: list<array<string, mixed>>, 1: list<array{line: int, column: string, code: string}>}
     */
    private static function figures(array $rows, array $at): array
    {
        [$taken, $problems] = [[], []];

        foreach ($rows as $row) {
            $cell = static fn (string $column): string => isset($at[$column]) ? trim((string) ($row['cells'][$at[$column]] ?? '')) : '';
            $wrong = static function (string $column, string $code) use (&$problems, $row): void {
                $problems[] = ['line' => $row['line'], 'column' => $column, 'code' => $code];
            };
            $day = $cell('day') === '' ? null : Facts::day($cell('day'));

            if ($day === null && $cell('day') !== '') {
                $wrong('day', 'day_not_clear');

                continue;
            }

            $currency = strtoupper($cell('currency'));
            $values = [];

            foreach (Figure::METRICS as $metric) {
                $said = $cell($metric);

                // An empty cell is a figure nobody gave, and no nought.
                if ($said === '' || $said === '-') {
                    continue;
                }

                $number = $metric === 'spend' ? (preg_match('/^\d{1,15}(\.\d{1,6})?$/', str_replace(',', '', $said)) === 1 ? str_replace(',', '', $said) : null) : Facts::count($said);

                if ($number === null) {
                    $wrong($metric, 'no_number');
                } elseif ($metric === 'spend' && ! in_array($currency, AmountsInText::inUse(), true)) {
                    $wrong('currency', 'amount_needs_a_currency');
                } else {
                    $values[$metric] = $number;
                }
            }

            if ($values !== []) {
                $taken[] = ['day' => $day, 'address' => str_starts_with($cell('address'), 'https://') ? mb_substr($cell('address'), 0, 2_048) : null, 'title' => $cell('title') === '' ? null : $cell('title'), 'values' => $values, 'currency' => $currency];
            }
        }

        return [$taken, $problems];
    }

    /**
     * @param  list<array{line: int, cells: list<string>}>  $rows
     * @param  array<string, int>  $at
     * @return array{0: list<array{day: string|null, language: string, tone: string, themes: list<string>, rating: string|null}>, 1: list<array{line: int, column: string, code: string}>}
     */
    private static function voices(array $rows, array $at): array
    {
        [$taken, $problems] = [[], []];

        foreach ($rows as $row) {
            $text = trim((string) ($row['cells'][$at['text'] ?? -1] ?? ''));
            $said = isset($at['rating']) ? trim((string) ($row['cells'][$at['rating']] ?? '')) : '';
            $rating = preg_match('/^[1-5](\.\d)?$/', $said) === 1 && bccomp($said, '5', 1) <= 0 ? $said : null;

            if ($said !== '' && $rating === null) {
                $problems[] = ['line' => $row['line'], 'column' => 'rating', 'code' => 'not_out_of_five'];
            }

            if ($text !== '' || $rating !== null) {
                // From here on the words are gone. What is left says how many and not who.
                $taken[] = [
                    'day' => isset($at['day']) ? Facts::day(trim((string) ($row['cells'][$at['day']] ?? ''))) : null, 'language' => PublicWords::language($text),
                    'tone' => PublicWords::tone($text, $rating), 'themes' => PublicWords::themes($text), 'rating' => $rating,
                ];
            }
        }

        return [$taken, $problems];
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function keepFigures(Import $import, array $rows, string $today): void
    {
        $its = ['legal_entity_id' => $import->legal_entity_id, 'strategy_presence_place_id' => $import->strategy_presence_place_id];

        foreach ($rows as $row) {
            $post = $row['address'] === null ? null : StrategySocialPost::query()->whateverItNeeds()->createOrFirst([...$its, 'address_digest' => hash('sha256', $row['address'])], [
                'address' => $row['address'], 'title' => $row['title'] === null ? null : mb_substr($row['title'], 0, 500), 'format' => 'unknown', 'language' => PublicWords::language((string) $row['title']),
                'topics' => PublicWords::topics((string) $row['title']), 'published_on' => $row['day'], 'origin' => Figure::EXPORT, 'first_seen_on' => $today, 'last_seen_on' => $today, 'needs' => $import->needs,
            ]);

            foreach ($row['values'] as $metric => $value) {
                Figure::query()->create([...$its,
                    'strategy_social_post_id' => $post?->id, 'strategy_channel_import_id' => $import->id, 'metric' => $metric, 'value' => $value, 'currency' => $metric === 'spend' ? $row['currency'] : null,
                    'origin' => Figure::EXPORT, 'days_from' => $row['day'], 'days_to' => $row['day'], 'seen_on' => $today,
                    'needs' => $metric === 'spend' ? array_values(array_unique([...$import->needs, Permissions::STRATEGY_VIEW_FINANCE])) : $import->needs,
                ]);
            }
        }
    }

    /** @param  list<array{day: string|null, language: string, tone: string, themes: list<string>, rating: string|null}>  $voices */
    private function keepVoices(Import $import, array $voices): void
    {
        foreach (collect($voices)->groupBy('language') as $language => $same) {
            $rated = $same->pluck('rating')->filter(static fn (?string $one): bool => $one !== null);
            $themes = [];

            foreach ($same as $one) {
                foreach ($one['themes'] as $theme) {
                    $themes[$theme] ??= ['count' => 0, 'bad' => 0];
                    $themes[$theme]['count']++;
                    $themes[$theme]['bad'] += $one['tone'] === PublicWords::BAD ? 1 : 0;
                }
            }

            uasort($themes, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);
            $tone = array_fill_keys([PublicWords::GOOD, PublicWords::NEUTRAL, PublicWords::BAD, PublicWords::UNCLEAR], 0);
            array_walk($tone, static function (int &$count, string $one) use ($same): void {
                $count = $same->where('tone', $one)->count();
            });
            StrategyFeedbackSum::query()->create([
                'legal_entity_id' => $import->legal_entity_id, 'strategy_presence_place_id' => $import->strategy_presence_place_id, 'strategy_channel_import_id' => $import->id, 'language' => $language,
                'sample' => $same->count(), 'with_rating' => $rated->count(), 'tone' => $tone, 'themes' => $themes,
                'rating' => $rated->isEmpty() ? null : (string) $rated->reduce(static fn (BigDecimal $sum, string $one): BigDecimal => $sum->plus($one), BigDecimal::zero())->dividedBy($rated->count(), 3, RoundingMode::HalfUp),
                'confidence' => self::sure($same->count(), $rated->count(), $tone[PublicWords::UNCLEAR])->toKept(),
                'days_from' => $same->pluck('day')->filter()->min(), 'days_to' => $same->pluck('day')->filter()->max(), 'needs' => $import->needs,
            ]);
        }
    }

    /** Words are counted and not understood, so this is never more than middling. */
    private static function sure(int $sample, int $rated, int $unclear): Confidence
    {
        $with = ['count' => $sample, 'rated' => $rated, 'unclear' => $unclear];

        return match (true) {
            $sample < self::FEW => Confidence::of(Confidence::LOW, Said::of('strategy_presence.sure.few_voices', $with)),
            $sample >= self::MANY && 2 * $rated >= $sample => Confidence::of(Confidence::MEDIUM, Said::of('strategy_presence.sure.many_rated', $with)),
            2 * $unclear >= $sample => Confidence::of(Confidence::LOW, Said::of('strategy_presence.sure.mostly_unclear', $with)),
            default => Confidence::of(Confidence::LOW, Said::of('strategy_presence.sure.words_counted', $with)),
        };
    }
}
