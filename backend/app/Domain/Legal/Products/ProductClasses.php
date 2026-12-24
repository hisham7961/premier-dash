<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Models\LegalSourceVersion;
use App\Models\ProductClassification;
use App\Models\ProductComplianceProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How a market classes a product: one class for each scheme, with the days it holds.
 *
 * A customs code and the class of a device are two answers, and a market can ask for both. A class is
 * taken from a text and never from memory, so each names the accepted text it was read in. The
 * product's category in the books is not one: it is how the business groups what it sells.
 *
 * Nothing is written over. A product classed differently from a day keeps what it was until then, and
 * a mistake is set aside with what took its place.
 */
final readonly class ProductClasses
{
    /** Where a class stands on a day. */
    public const NOW = 'now';

    public const LATER = 'later';

    public const EARLIER = 'earlier';

    /** Recorded by mistake: put right by another, or taken back with why. */
    public const PUT_RIGHT = 'put_right';

    public const TAKEN_BACK = 'taken_back';

    /** In the order a reader wants them. @var list<string> */
    public const STANDINGS = [self::NOW, self::LATER, self::EARLIER, self::PUT_RIGHT, self::TAKEN_BACK];

    public function __construct(private AuditLogger $audit, private EntityClock $clock) {}

    /**
     * The classes that hold on a day, the last recorded first.
     *
     * @return Collection<int, ProductClassification>
     */
    public static function on(ProductComplianceProfile $file, CarbonImmutable $day): Collection
    {
        return $file->loadMissing('classifications')->classifications
            ->filter(static fn (ProductClassification $class): bool => $class->holdsOn($day))
            ->sortByDesc('id')->values()->toBase();
    }

    /**
     * Record a class, or put one right with `replaces`.
     *
     * One that holds from a day on ends what the product was in that scheme until then. Anything else
     * that would leave two for one day is refused: which of them was meant is not for us to say.
     * What a wrong one had ended goes on, and the right one ends it on its own day.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: ProductClassification|null, 1: list<string>}
     */
    public function record(ProductComplianceProfile $file, array $values, User $by): array
    {
        $scheme = trim((string) ($values['scheme'] ?? ''));
        $code = trim((string) ($values['code'] ?? ''));
        $source = $values['source_version_id'] ?? null;
        [$from, $to] = [$values['effective_from'] ?? null, $values['effective_to'] ?? null];

        $problems = array_keys(array_filter([
            'a_classification_is_a_scheme_and_a_code_together' => $scheme === '' || $code === '',
            'a_classification_needs_the_accepted_text_it_was_read_in' => $source === null || ! LegalSourceVersion::query()
                ->whereKey((int) $source)->whereIn('status', LegalSourceVersion::CITABLE)->exists(),
            'the_end_is_before_the_start' => $from !== null && $to !== null && $to < $from,
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($file, $values, $scheme, $code, $source, $from, $to, $by): array {
            self::oneAtATime((int) $file->id);

            $held = self::counting($file);
            $wrong = isset($values['replaces']) ? $held->firstWhere('id', (int) $values['replaces']) : null;

            if (isset($values['replaces']) && $wrong === null) {
                return [null, ['that_class_no_longer_counts']];
            }

            $goesOn = $wrong === null ? null : self::goesOnWithout($wrong, $held);
            $meets = $held->filter(static fn (ProductClassification $other): bool => $other->isNot($wrong)
                && self::isOfScheme($other, $scheme) && self::meet($other, $from, $to));
            $until = $meets->count() === 1 && self::goesBefore($meets->first(), $from, $to) ? $meets->first() : null;

            if ($meets->contains(static fn (ProductClassification $other): bool => $other->code === $code && (int) $other->legal_source_version_id === (int) $source)) {
                return [null, ['the_product_already_has_that_class']];
            }

            if ($meets->isNotEmpty() && $until === null) {
                return [null, [$from === null ? 'say_from_when_the_new_class_holds' : 'another_class_of_that_scheme_holds_on_those_days']];
            }

            // Out of the way before the new one is written: a scheme has one class on any day.
            $wrong?->update(['set_aside_at' => CarbonImmutable::now(), 'set_aside_by' => (int) $by->id]);
            $goesOn?->save();
            $until?->update(['effective_to' => CarbonImmutable::parse($from)->subDay()->toDateString()]);

            /** @var ProductClassification $class */
            $class = ProductClassification::query()->create([
                'legal_entity_id' => (int) $file->legal_entity_id,
                'product_compliance_profile_id' => (int) $file->id,
                'scheme' => $scheme,
                'code' => $code,
                'legal_source_version_id' => (int) $source,
                'effective_from' => $from,
                'effective_to' => $to,
                'ended_by_id' => $to !== null && $wrong?->effective_to?->toDateString() === $to ? $wrong->ended_by_id : null,
                'recorded_by' => (int) $by->id,
                'recorded_at' => CarbonImmutable::now(),
            ]);

            $wrong?->update(['replaced_by_id' => (int) $class->id]);
            $until?->update(['ended_by_id' => (int) $class->id]);
            $file->unsetRelation('classifications');

            // Which class and not its words: whoever reads the trail need not be a reader of the file, and
            // no class ever leaves the file it stands in.
            $this->audit->log($wrong === null ? 'legal.product_classified' : 'legal.product_class_put_right', $class, context: array_filter([
                'product_compliance_profile_id' => (int) $file->id,
                'legal_source_version_id' => (int) $source,
                'effective_from' => $from,
                'effective_to' => $to,
                'was_classification_id' => ($wrong ?? $until)?->id,
            ], static fn (mixed $value): bool => $value !== null), actor: $by, companyId: (int) $file->company_id);

            return [$class, []];
        });
    }

    /**
     * Say when a product stopped being classed that way. The row stays, with its days.
     *
     * @return array{0: ProductClassification|null, 1: list<string>}
     */
    public function end(ProductClassification $class, string $lastDay, User $by): array
    {
        $problems = array_keys(array_filter([
            'that_class_no_longer_counts' => $class->isSetAside(),
            'that_class_has_already_ended' => $class->effective_to !== null,
            'the_end_is_before_the_start' => $class->effective_from !== null && $lastDay < $class->effective_from->toDateString(),
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        $class->update(['effective_to' => $lastDay]);
        $this->log('legal.product_class_ended', $class, ['effective_to' => $lastDay], $by);

        return [$class, []];
    }

    /**
     * Take back a class that never was one. It holds on no day from then on, it stays with why, and what
     * it had taken over from goes on.
     *
     * @return array{0: ProductClassification|null, 1: list<string>}
     */
    public function takeBack(ProductClassification $class, string $why, User $by): array
    {
        $problems = array_keys(array_filter([
            'that_class_no_longer_counts' => $class->isSetAside(),
            'say_why' => trim($why) === '',
        ]));

        return $problems === [] ? [$this->setAside($class, trim($why), $by), []] : [null, $problems];
    }

    /**
     * The class of a product said in one line and without a day, as a file was once told it.
     *
     * What it is now is meant, so another code in a scheme holds from today, and one recorded today is
     * put right. The first one of a scheme has no day, because none was given.
     *
     * @return array{0: ProductClassification|null, 1: list<string>}
     */
    public function say(ProductComplianceProfile $file, ?string $scheme, ?string $code, ?int $source, User $by): array
    {
        $today = $this->clock->date($file->loadMissing('legalEntity')->legalEntity);
        $said = ['scheme' => $scheme, 'code' => $code, 'source_version_id' => $source];

        if ($scheme === null && $code === null) {
            // Emptied: the one that was shown there no longer counts.
            $shown = self::on($file, $today)->first();

            return [$shown === null ? null : $this->setAside($shown, null, $by), []];
        }

        $inScheme = self::counting($file)->filter(static fn (ProductClassification $class): bool => self::isOfScheme($class, trim((string) $scheme)));
        $now = $inScheme->first(static fn (ProductClassification $class): bool => $class->holdsOn($today));

        if ($now !== null && $now->code === trim((string) $code) && (int) $now->legal_source_version_id === $source) {
            return [$now, []];
        }

        return $this->record($file, match (true) {
            $now === null => [...$said, 'effective_from' => $inScheme->isEmpty() ? null : $today->toDateString()],
            $now->code !== trim((string) $code) && $now->effective_from?->toDateString() !== $today->toDateString() => [...$said, 'effective_from' => $today->toDateString()],
            default => [
                ...$said, 'replaces' => (int) $now->id,
                'effective_from' => $now->effective_from?->toDateString(), 'effective_to' => $now->effective_to?->toDateString(),
            ],
        }, $by);
    }

    /** Where a class stands on a day: {@see self::STANDINGS}. */
    public static function standingOf(ProductClassification $class, CarbonImmutable $day): string
    {
        return match (true) {
            $class->replaced_by_id !== null => self::PUT_RIGHT,
            $class->isSetAside() => self::TAKEN_BACK,
            $class->holdsOn($day) => self::NOW,
            $class->effective_from !== null && $class->effective_from->toDateString() > $day->toDateString() => self::LATER,
            default => self::EARLIER,
        };
    }

    private function setAside(ProductClassification $class, ?string $why, User $by): ProductClassification
    {
        DB::transaction(function () use ($class, $why, $by): void {
            self::oneAtATime((int) $class->product_compliance_profile_id);

            $goesOn = self::goesOnWithout($class, self::counting($class->loadMissing('profile')->profile));

            $class->update(['set_aside_at' => CarbonImmutable::now(), 'set_aside_by' => (int) $by->id, 'set_aside_because' => $why]);
            $goesOn?->save();
            $this->log('legal.product_class_taken_back', $class, [], $by);
        });

        return $class;
    }

    /** Two people at the classes of one file at once would each find what the other is about to change. */
    private static function oneAtATime(int $fileId): void
    {
        ProductComplianceProfile::query()->whereKey($fileId)->lockForUpdate()->first(['id']);
    }

    /** @return Collection<int, ProductClassification> those of a file that nobody set aside, read afresh */
    private static function counting(ProductComplianceProfile $file): Collection
    {
        return ProductClassification::query()
            ->where('product_compliance_profile_id', $file->id)->whereNull('set_aside_at')->orderBy('id')->get()->toBase();
    }

    /**
     * What the product was until a class that is going, with the days it has back: up to the next class
     * there is, or on and on. Not saved here.
     *
     * @param  Collection<int, ProductClassification>  $held
     */
    private static function goesOnWithout(ProductClassification $gone, Collection $held): ?ProductClassification
    {
        $before = $held->firstWhere('ended_by_id', $gone->id);

        if ($before === null) {
            return null;
        }

        $next = $held
            ->filter(static fn (ProductClassification $other): bool => $other->isNot($gone) && $other->isNot($before)
                && self::isOfScheme($other, $before->scheme) && $other->effective_from?->greaterThan($before->effective_to) === true)
            ->sortBy(static fn (ProductClassification $other): string => $other->effective_from->toDateString())
            ->first();

        return $before->fill(['effective_to' => $next?->effective_from->subDay()->toDateString(), 'ended_by_id' => $next?->id]);
    }

    private static function isOfScheme(ProductClassification $class, string $scheme): bool
    {
        return mb_strtolower($class->scheme) === mb_strtolower($scheme);
    }

    /** Whether the days of a class and these have one in common. A day nobody gave is no limit. */
    private static function meet(ProductClassification $class, ?string $from, ?string $to): bool
    {
        return ($to === null || $class->effective_from === null || $class->effective_from->toDateString() <= $to)
            && ($from === null || $class->effective_to === null || $class->effective_to->toDateString() >= $from);
    }

    /**
     * Whether a class is what the product was until the new one took over, for all the days it had left.
     * A last day somebody stated is theirs, and is not moved for them.
     */
    private static function goesBefore(ProductClassification $class, ?string $from, ?string $to): bool
    {
        $last = $class->effective_to?->toDateString();

        return $from !== null
            && ($class->effective_from === null || $class->effective_from->toDateString() < $from)
            && ($last === null ? $to === null : $class->ended_by_id !== null && ($to === null || $to >= $last));
    }

    /** @param  array<string, mixed>  $context */
    private function log(string $act, ProductClassification $class, array $context, User $by): void
    {
        $this->audit->log($act, $class, context: [
            'product_compliance_profile_id' => (int) $class->product_compliance_profile_id,
            'scheme' => $class->scheme, 'code' => $class->code, ...$context,
        ], actor: $by, companyId: (int) $class->loadMissing('profile')->profile->company_id);
    }
}
