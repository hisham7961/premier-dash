<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\PublicUrl;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;
use App\Models\LegalTextComparison;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Whether the words on file are the words that were published, and who found that out.
 *
 * An authority's own publication is the original, so whoever holds the text beside it has verified it.
 * A text somebody brought, or one read where somebody reports the law, is a copy of something that
 * stands elsewhere: it is verified by naming the official place it was compared with.
 *
 * What a rule needs of its texts before it enters into force is answered here and in the database, by
 * one function they share.
 */
final readonly class TextComparisons
{
    public const NOBODY_COMPARED_IT = 'rests_on_a_text_nobody_compared';

    public const IT_DIFFERS = 'rests_on_a_text_that_differs';

    public const NO_OFFICIAL_PLACE = 'the_official_place_is_not_named';

    /** The texts that are still used for something, and so are worth comparing. */
    private const IN_USE = [
        LegalSourceVersion::DRAFT, LegalSourceVersion::PENDING_REVIEW, LegalSourceVersion::ACCEPTED, LegalSourceVersion::SUPERSEDED,
    ];

    public function __construct(private UncomparedTexts $uncompared) {}

    /**
     * What is wrong with a comparison somebody reports, or an empty list.
     *
     * @param  array<string, mixed>  $given
     * @return list<string>
     */
    public static function problemsWith(LegalSource $source, array $given): array
    {
        $url = self::words($given, 'compared_with_url');
        $day = self::words($given, 'compared_on');
        $outcome = $given['outcome'] ?? LegalTextComparison::SAME;
        $isDay = $day === null || self::isDate($day);

        return array_values(array_filter([
            in_array($outcome, LegalTextComparison::OUTCOMES, true) ? null : 'unknown:outcome',
            self::words($given, 'compared_with') === null && ! $source->isAuthoritative() ? 'missing:compared_with' : null,
            $url !== null && PublicUrl::hostOf($url) === null ? 'not_a_url:compared_with_url' : null,
            $isDay ? null : 'not_a_date:compared_on',
            $isDay && $day !== null && $day > BusinessTime::today()->toDateString() ? 'the_day_has_not_come:compared_on' : null,
            $outcome === LegalTextComparison::DIFFERS && self::words($given, 'note') === null ? 'missing:what_differs' : null,
        ]));
    }

    /**
     * Somebody held a text on file beside the original. What they found is how far it was checked.
     *
     * An accepted text may be compared like any other: it is what brings a rule that is in force on a
     * text nobody compared to where it should have been.
     *
     * @param  array<string, mixed>  $given
     * @return array{0: ?LegalTextComparison, 1: list<string>}
     */
    public function record(LegalSourceVersion $text, array $given, User $by): array
    {
        if (! in_array($text->status, self::IN_USE, true)) {
            return [null, ['the_text_is_no_longer_used']];
        }

        /** @var LegalSource $source */
        $source = $text->source;
        $problems = self::problemsWith($source, $given);

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($text, $source, $given, $by): array {
            /** @var LegalSourceVersion $row */
            $row = LegalSourceVersion::query()->lockForUpdate()->findOrFail($text->id);
            $comparison = self::write($row, $source, $given, $by);

            $row->forceFill([
                'verification_state' => $comparison->outcome === LegalTextComparison::SAME
                    ? LegalSourceVersion::HUMAN_VERIFIED
                    : LegalSourceVersion::DISPUTED,
                // A machine's hedge has no place beside what a person found.
                'confidence' => null,
            ])->save();

            $this->uncompared->follow($row, $by);

            return [$comparison, []];
        });
    }

    /**
     * The line itself, for a text that was compared while it was being recorded as well.
     *
     * @param  array<string, mixed>  $given
     */
    public static function write(LegalSourceVersion $text, LegalSource $source, array $given, User $by): LegalTextComparison
    {
        $url = self::words($given, 'compared_with_url');

        return LegalTextComparison::query()->create([
            'legal_source_version_id' => $text->id,
            'content_digest' => $text->content_digest,
            'outcome' => $given['outcome'] ?? LegalTextComparison::SAME,
            // With an address and no name it was the source's own publication: only there may it be left out.
            'compared_with' => self::words($given, 'compared_with') ?? ($url === null ? null : (string) $source->name),
            'compared_with_url' => $url,
            'compared_on' => self::words($given, 'compared_on') ?? BusinessTime::today()->toDateString(),
            'compared_by' => $by->id,
            'note' => self::words($given, 'note'),
        ]);
    }

    /**
     * What is missing of the accepted texts a rule quotes before it may enter into force.
     *
     * Every one of them, and not the best of them: a rule is as good as the weakest text it quotes.
     *
     * @return list<string>
     */
    public static function problemsBehind(LegalRuleVersion $version): array
    {
        return $version->sourceVersions()
            ->whereIn('legal_source_versions.status', LegalSourceVersion::CITABLE)
            ->notVerified()
            ->get(['legal_source_versions.id', 'legal_source_versions.verification_state'])
            ->map(self::whyNot(...))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /** How far a text was checked, in the word every page says it by. */
    public static function standing(LegalSourceVersion $text): string
    {
        return LegalSourceVersion::query()->whereKey($text->id)->verified()->exists()
            ? (string) $text->verification_state
            : UncomparedTexts::saidOf($text);
    }

    /**
     * How a text was compared last, with what and by whom, or null where nobody wrote one down.
     *
     * @return ?array<string, mixed>
     */
    public static function told(?LegalTextComparison $comparison): ?array
    {
        return $comparison === null ? null : [
            'outcome' => $comparison->outcome,
            'compared_with' => $comparison->compared_with,
            'compared_with_url' => $comparison->compared_with_url,
            'compared_on' => $comparison->compared_on->toDateString(),
            'by' => $comparison->comparer?->name,
            'note' => $comparison->note,
        ];
    }

    /** Why a text that is not verified is not, in the code of a refusal. */
    public static function whyNot(LegalSourceVersion $text): string
    {
        return match ($text->verification_state) {
            LegalSourceVersion::HUMAN_VERIFIED => self::NO_OFFICIAL_PLACE,
            LegalSourceVersion::DISPUTED => self::IT_DIFFERS,
            default => self::NOBODY_COMPARED_IT,
        };
    }

    /** @param  array<string, mixed>  $given */
    private static function words(array $given, string $field): ?string
    {
        $said = trim((string) ($given[$field] ?? ''));

        return $said === '' ? null : $said;
    }

    private static function isDate(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
